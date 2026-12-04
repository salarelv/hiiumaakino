<?php
/** Store one-time reminders and deliver them through the browser's push service. */

use Kinola\KinolaWp\Event;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

function hiiumaa_kino_push_load_library() {
	$autoload = get_template_directory() . '/vendor/autoload.php';
	if ( PHP_VERSION_ID < 80100 || PHP_INT_SIZE < 8 || ! extension_loaded( 'curl' ) || ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'openssl' ) || ! is_readable( $autoload ) ) {
		return false;
	}
	require_once $autoload;
	return class_exists( WebPush::class );
}

function hiiumaa_kino_push_available() {
	return defined( 'HIIUMAA_KINO_PUSH_PUBLIC_KEY' ) && HIIUMAA_KINO_PUSH_PUBLIC_KEY
		&& defined( 'HIIUMAA_KINO_PUSH_PRIVATE_KEY' ) && HIIUMAA_KINO_PUSH_PRIVATE_KEY
		&& class_exists( Event::class ) && get_option( 'hiiumaa_kino_reminders_installed' )
		&& hiiumaa_kino_push_load_library();
}

function hiiumaa_kino_reminders_table() {
	global $wpdb;
	return $wpdb->prefix . 'hiiumaa_kino_reminders';
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'hiiumaa-kino/v1', '/reminders', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'hiiumaa_kino_reminder_request',
	) );
} );

/** A browser's full subscription, including its auth secret, identifies its reminders. */
function hiiumaa_kino_push_subscription( $data ) {
	$endpoint = $data['endpoint'] ?? '';
	$public   = $data['keys']['p256dh'] ?? '';
	$auth     = $data['keys']['auth'] ?? '';
	if ( ! is_string( $endpoint ) || strlen( $endpoint ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $endpoint )
		|| ! is_string( $public ) || ! preg_match( '/\A[A-Za-z0-9_-]{87}\z/', $public )
		|| ! is_string( $auth ) || ! preg_match( '/\A[A-Za-z0-9_-]{22}\z/', $auth ) ) {
		return null;
	}
	$url  = wp_parse_url( $endpoint );
	$host = strtolower( $url['host'] ?? '' );
	$path = $url['path'] ?? '';
	if ( 'https' !== ( $url['scheme'] ?? '' ) || ! $path || isset( $url['user'] ) || isset( $url['pass'] ) || isset( $url['port'] ) || isset( $url['fragment'] ) ) {
		return null;
	}
	// Only send to browser push services. Never follow redirects from subscription endpoints.
	if ( ! ( 'fcm.googleapis.com' === $host && ( 0 === strpos( $path, '/fcm/send/' ) || 0 === strpos( $path, '/wp/' ) ) )
		&& 'updates.push.services.mozilla.com' !== $host && 'push.services.mozilla.com' !== $host
		&& ! preg_match( '/\A(?:[a-z0-9-]+\.)+push\.apple\.com\z/', $host )
		&& ! preg_match( '/\A(?:[a-z0-9-]+\.)+(?:notify|wns)\.windows\.com\z/', $host ) ) {
		return null;
	}
	$point = base64_decode( strtr( $public, '-_', '+/' ), true );
	if ( ! $point || "\x04" !== $point[0] ) {
		return null;
	}
	// Verify the browser's uncompressed P-256 point before accepting a reminder.
	$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $point;
	$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	if ( ! openssl_pkey_get_public( $pem ) ) {
		return null;
	}
	return array(
		'subscription_id' => hash( 'sha256', $endpoint . "\n" . $public . "\n" . $auth ),
		'endpoint'        => $endpoint,
		'public_key'      => $public,
		'auth_secret'     => $auth,
	);
}

function hiiumaa_kino_reminder_request( WP_REST_Request $request ) {
	global $wpdb;
	if ( ! hiiumaa_kino_push_available() ) {
		return new WP_Error( 'push_unavailable', '', array( 'status' => 503 ) );
	}
	$data = $request->get_json_params();
	$sub  = hiiumaa_kino_push_subscription( $data['subscription'] ?? null );
	$op   = $data['action'] ?? '';
	if ( ! $sub || ! in_array( $op, array( 'list', 'save', 'cancel' ), true ) ) {
		return new WP_Error( 'invalid_subscription', '', array( 'status' => 400 ) );
	}
	$table = hiiumaa_kino_reminders_table();
	$id    = $sub['subscription_id'];
	if ( 'list' === $op ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT screening_id, sent FROM $table WHERE subscription_id = %s", $id ), OBJECT_K );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'storage_failed', '', array( 'status' => 500 ) );
		}
		$reminders = array_map( static function ( $row ) { return $row->sent ? 'sent' : 'saved'; }, $rows );
		return array( 'reminders' => (object) $reminders );
	}

	$screening_id = $data['screening'] ?? '';
	if ( ! is_string( $screening_id ) || ! preg_match( '/\A[a-zA-Z0-9_-]{1,64}\z/', $screening_id ) ) {
		return new WP_Error( 'invalid_screening', '', array( 'status' => 400 ) );
	}
	if ( 'cancel' === $op ) {
		$deleted = $wpdb->delete( $table, array( 'subscription_id' => $id, 'screening_id' => $screening_id, 'sent' => 0 ) );
		if ( false === $deleted ) {
			return new WP_Error( 'storage_failed', '', array( 'status' => 500 ) );
		}
		if ( $deleted ) {
			return array( 'state' => 'removed' );
		}
		$sent = $wpdb->get_var( $wpdb->prepare( "SELECT sent FROM $table WHERE subscription_id = %s AND screening_id = %s", $id, $screening_id ) );
		return $wpdb->last_error ? new WP_Error( 'storage_failed', '', array( 'status' => 500 ) ) : array( 'state' => $sent ? 'sent' : 'removed' );
	}

	$screening = hiiumaa_kino_reminder_screening( $screening_id );
	if ( ! $screening ) {
		return new WP_Error( 'screening_missing', '', array( 'status' => 404 ) );
	}
	$next_check = ( intdiv( time(), HIIUMAA_KINO_REMINDER_INTERVAL ) + 1 ) * HIIUMAA_KINO_REMINDER_INTERVAL;
	if ( $screening['start']->getTimestamp() <= $next_check ) {
		return new WP_Error( 'screening_too_soon', '', array( 'status' => 409 ) );
	}
	$inserted = $wpdb->query( $wpdb->prepare(
		"INSERT INTO $table (subscription_id, screening_id, endpoint, public_key, auth_secret)
		 VALUES (%s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE sent = sent",
		$id, $screening_id, $sub['endpoint'], $sub['public_key'], $sub['auth_secret']
	) );
	if ( false === $inserted ) {
		return new WP_Error( 'storage_failed', '', array( 'status' => 500 ) );
	}
	$sent = $wpdb->get_var( $wpdb->prepare( "SELECT sent FROM $table WHERE subscription_id = %s AND screening_id = %s", $id, $screening_id ) );
	return $wpdb->last_error ? new WP_Error( 'storage_failed', '', array( 'status' => 500 ) ) : array( 'state' => $sent ? 'sent' : 'saved' );
}

/** Resolve the screening at send time so reschedules need no updates to reminder rows. */
function hiiumaa_kino_send_due_reminders( $now ) {
	global $wpdb;
	$table = hiiumaa_kino_reminders_table();
	$lock  = 'kino_push_' . md5( DB_NAME . '.' . $table );
	$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
	if ( null === $acquired ) {
		throw new RuntimeException( 'Could not acquire the reminder job lock.' );
	}
	if ( 1 !== (int) $acquired ) {
		return null;
	}
	try {
		$push = new WebPush( array( 'VAPID' => array(
			'subject'    => home_url( '/' ),
			'publicKey'  => HIIUMAA_KINO_PUSH_PUBLIC_KEY,
			'privateKey' => HIIUMAA_KINO_PUSH_PRIVATE_KEY,
		) ), array(), 8, array( 'allow_redirects' => false ) );
		$push->setReuseVAPIDHeaders( true );
		$counts = array( 'sent' => 0, 'expired' => 0, 'failed' => 0 );
		$ids    = $wpdb->get_col( "SELECT DISTINCT screening_id FROM $table" );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Could not load screening reminders.' );
		}
		foreach ( $ids as $event_id ) {
			$screening = hiiumaa_kino_reminder_screening( $event_id );
			if ( $wpdb->last_error ) {
				throw new RuntimeException( 'Could not look up the screening.' );
			}
			$starts    = $screening ? $screening['start']->getTimestamp() : 0;
			if ( $starts <= $now ) {
				if ( false === $wpdb->delete( $table, array( 'screening_id' => $event_id ) ) ) {
					throw new RuntimeException( 'Could not clear obsolete reminders.' );
				}
				continue;
			}
			if ( $starts - HIIUMAA_KINO_REMINDER_LEAD > $now ) {
				continue;
			}
			// A screening just after midnight is announced the evening before.
			$today   = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $screening['start']->getTimezone() )->format( 'Y-m-d' );
			$day     = $screening['start']->format( 'Y-m-d' ) === $today ? 'Täna' : 'Homme';
			$payload = wp_json_encode( array(
				'title' => $screening['title'],
				'body'  => sprintf( '%s kell %s%s', $day, $screening['start']->format( 'H:i' ), $screening['venue'] ? ' · ' . $screening['venue'] : '' ),
				'icon'  => get_theme_file_uri( 'assets/img/kino-app-192.png' ),
				'url'   => $screening['url'],
				'tag'   => 'kino-' . $event_id,
			) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE screening_id = %s AND sent = 0", $event_id ) );
			if ( $wpdb->last_error ) {
				throw new RuntimeException( 'Could not load due screening reminders.' );
			}
			foreach ( $rows as $row ) {
				$ttl = $starts - max( $now, time() );
				if ( $ttl <= 0 ) {
					break;
				}
				$sub = Subscription::create( array(
					'endpoint'        => $row->endpoint,
					'publicKey'       => $row->public_key,
					'authToken'       => $row->auth_secret,
					'contentEncoding' => 'aes128gcm',
				) );
				try {
					$report = $push->sendOneNotification( $sub, $payload, array( 'TTL' => $ttl, 'topic' => substr( hash( 'sha256', $event_id ), 0, 32 ) ) );
				} catch ( Exception $e ) {
					++$counts['failed'];
					continue;
				}
				if ( $report->isSuccess() ) {
					if ( false === $wpdb->update( $table, array( 'sent' => 1 ), array( 'subscription_id' => $row->subscription_id, 'screening_id' => $event_id ) ) ) {
						throw new RuntimeException( 'Could not record a delivered reminder.' );
					}
					++$counts['sent'];
				} elseif ( $report->isSubscriptionExpired() ) {
					if ( false === $wpdb->delete( $table, array( 'subscription_id' => $row->subscription_id ) ) ) {
						throw new RuntimeException( 'Could not clear an expired push subscription.' );
					}
					++$counts['expired'];
				} else {
					// Temporary failures stay pending until the next check or until the screening starts.
					++$counts['failed'];
				}
			}
		}
		return $counts;
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'hiiumaa-reminders keys', function () {
		if ( ! hiiumaa_kino_push_load_library() ) {
			WP_CLI::error( 'Install the Web Push dependencies first.' );
		}
		$keys = VAPID::createVapidKeys();
		WP_CLI::line( "define( 'HIIUMAA_KINO_PUSH_PUBLIC_KEY', '{$keys['publicKey']}' );" );
		WP_CLI::line( "define( 'HIIUMAA_KINO_PUSH_PRIVATE_KEY', '{$keys['privateKey']}' );" );
	} );
	WP_CLI::add_command( 'hiiumaa-reminders install', function () {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = hiiumaa_kino_reminders_table();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $table (
			subscription_id char(64) NOT NULL,
			screening_id varchar(64) NOT NULL,
			endpoint text NOT NULL,
			public_key varchar(87) NOT NULL,
			auth_secret varchar(22) NOT NULL,
			sent tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (subscription_id,screening_id),
			KEY screening_id (screening_id)
		) $charset;" );
		if ( $wpdb->last_error || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			WP_CLI::error( 'Could not create the screening reminders table.' );
		}
		update_option( 'hiiumaa_kino_reminders_installed', true );
		WP_CLI::success( 'Screening reminders table is ready.' );
	} );
	WP_CLI::add_command( 'hiiumaa-reminders send', function () {
		if ( ! hiiumaa_kino_push_available() ) {
			WP_CLI::error( 'Screening reminders require Kinola, the Web Push dependencies, VAPID keys and an installed reminders table.' );
		}
		try {
			$result = hiiumaa_kino_send_due_reminders( time() );
		} catch ( Exception $e ) {
			WP_CLI::error( 'The screening reminder job could not finish. Check the Web Push configuration and database.' );
		}
		if ( null === $result ) {
			WP_CLI::line( 'Another screening reminder job is running.' );
			return;
		}
		WP_CLI::line( sprintf( 'Screening reminders sent %d, expired %d, failed %d.', $result['sent'], $result['expired'], $result['failed'] ) );
		if ( $result['failed'] ) {
			WP_CLI::halt( 1 );
		}
	} );
}
