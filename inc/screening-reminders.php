<?php
/** Browser push and calendar reminders for individual Kinola screenings. */

use Kinola\KinolaWp\Event;
use Kinola\KinolaWp\Film;
use Kinola\KinolaWp\Helpers;

const HIIUMAA_KINO_REMINDER_LEAD = 3600;
const HIIUMAA_KINO_REMINDER_INTERVAL = 900;

/** Read the latest published import without running Kinola's duplicate cleanup. */
function hiiumaa_kino_reminder_screening( $event_id ) {
	if ( ! is_string( $event_id ) || ! preg_match( '/\A[a-zA-Z0-9_-]{1,64}\z/', $event_id ) || ! class_exists( Event::class ) ) {
		return null;
	}
	$posts = get_posts( array(
		'post_type'        => Helpers::get_events_post_type(),
		'post_status'      => 'publish',
		'numberposts'      => 1,
		'meta_key'         => Event::FIELD_ID,
		'meta_value'       => $event_id,
	) );
	if ( ! $posts ) {
		return null;
	}
	$event = new Event( $posts[0] );
	$time  = $event->get_field( 'time' );
	if ( ! $time ) {
		return null;
	}
	try {
		$start = Helpers::format_datetime( $time );
	} catch ( Exception $e ) {
		return null;
	}
	// Kinola's film runtime in minutes. Event::get_film() is avoided: it throws for a missing film.
	$film_id = $event->get_field( Film::FIELD_ID );
	$film    = $film_id ? get_posts( array(
		'post_type'   => Helpers::get_films_post_type(),
		'post_status' => 'any',
		'numberposts' => 1,
		'fields'      => 'ids',
		'meta_key'    => Film::FIELD_ID,
		'meta_value'  => $film_id,
	) ) : array();
	$runtime = $film ? absint( get_post_meta( $film[0], 'runtime', true ) ) : 0;
	return array(
		'start'   => $start,
		'runtime' => $runtime,
		'title'   => wp_strip_all_tags( $event->get_field( 'production_title' ) ?: get_the_title( $posts[0] ) ),
		'venue'   => $event->get_venue_name(),
		'url'     => $event->get_checkout_url(),
	);
}

function hiiumaa_kino_reminder_url( $asset ) {
	return add_query_arg( 'kino_reminder', $asset, home_url( '/' ) );
}

function hiiumaa_kino_screening_reminder_controls( array $screening, $title ) {
	if ( empty( $screening['event_id'] ) ) {
		return;
	}
	$calendar = add_query_arg( 'screening', $screening['event_id'], hiiumaa_kino_reminder_url( 'calendar' ) );
	$label    = sprintf( '%s, %s, %s', $title, $screening['start']->format( 'd.m.Y H:i' ), $screening['venue'] );
	?>
	<div class="screening-reminder" role="group" aria-label="<?php echo esc_attr( $label ); ?>">
		<button type="button" class="screening-reminder__action" data-reminder="<?php echo esc_attr( $screening['event_id'] ); ?>" hidden><?php esc_html_e( 'Tuleta meelde', 'tailpress' ); ?></button>
		<a class="screening-reminder__calendar" href="<?php echo esc_url( $calendar ); ?>" aria-label="<?php esc_attr_e( 'Lisa kalendrisse', 'tailpress' ); ?>" title="<?php esc_attr_e( 'Lisa kalendrisse', 'tailpress' ); ?>">
			<svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="14" height="12.5" rx="2"/><path d="M3 8.5h14M7 2.75v3.5M13 2.75v3.5M10 10.75v4M8 12.75h4"/></svg>
		</a>
		<span class="screening-reminder__status" role="status"></span>
	</div>
	<?php
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! hiiumaa_kino_is_refreshed_page() || ! hiiumaa_kino_push_available() ) {
		return;
	}
	wp_enqueue_script( 'hiiumaa-kino-reminders', get_theme_file_uri( 'assets/screening-reminders.js' ), array( 'hiiumaa-kino-refresh' ), filemtime( get_theme_file_path( 'assets/screening-reminders.js' ) ), array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_localize_script( 'hiiumaa-kino-reminders', 'kinoReminders', array(
		'worker' => hiiumaa_kino_reminder_url( 'worker' ),
		'api'    => rest_url( 'hiiumaa-kino/v1/reminders' ),
		'key'    => HIIUMAA_KINO_PUSH_PUBLIC_KEY,
		'labels' => array(
			'add'      => __( 'Tuleta meelde', 'tailpress' ),
			'cancel'   => __( 'Tühista meeldetuletus', 'tailpress' ),
			'cancelShort' => __( 'Tühista', 'tailpress' ),
			'saved'    => __( 'Meeldetuletus on sisse lülitatud.', 'tailpress' ),
			'removed'  => __( 'Meeldetuletus on tühistatud.', 'tailpress' ),
			'sent'     => __( 'Meeldetuletus on saadetud.', 'tailpress' ),
			'permissionTitle' => __( 'Teavitus enne seanssi', 'tailpress' ),
			'permissionText'  => __( 'Saadame sulle teavituse tund enne seansi algust. Selleks küsib brauser järgmisena luba teavituste näitamiseks. Vali seal „Luba“.', 'tailpress' ),
			'continue'        => __( 'Jätka', 'tailpress' ),
			'dismiss'         => __( 'Loobu', 'tailpress' ),
			'installTitle'    => __( 'Lisa Hiiumaa Kino avakuvale', 'tailpress' ),
			'installText'     => __( 'iPhone’is ja iPadis saab teavitusi saata ainult avakuvale lisatud lehelt.', 'tailpress' ),
			'installSteps'    => array(
				__( 'Vajuta brauseri jagamisnuppu', 'tailpress' ),
				__( 'Vali „Lisa avakuvale“', 'tailpress' ),
				__( 'Ava Hiiumaa Kino avakuvalt ja vajuta uuesti „Tuleta meelde“', 'tailpress' ),
			),
			'calendar'        => __( 'Lisa kalendrisse', 'tailpress' ),
			'close'           => __( 'Selge', 'tailpress' ),
			'blocked'  => __( 'Luba teavitused seadetes või lisa seanss kalendrisse.', 'tailpress' ),
			'tooLate'  => __( 'Seanss algab peagi. Lisa see kalendrisse.', 'tailpress' ),
			'missing'  => __( 'Seda seanssi enam kavas ei ole.', 'tailpress' ),
			'error'    => __( 'Meeldetuletuse seadistamine ei õnnestunud. Proovi uuesti või lisa seanss kalendrisse.', 'tailpress' ),
		),
	) );
} );

add_action( 'wp_head', function () {
	if ( hiiumaa_kino_push_available() ) {
		printf( '<link rel="manifest" href="%s">' . "\n", esc_url( hiiumaa_kino_reminder_url( 'manifest' ) ) );
	}
} );

add_action( 'template_redirect', function () {
	$asset = $_GET['kino_reminder'] ?? '';
	if ( 'calendar' === $asset ) {
		$event_id  = wp_unslash( $_GET['screening'] ?? '' );
		$screening = hiiumaa_kino_reminder_screening( $event_id );
		if ( ! $screening || $screening['start']->getTimestamp() <= time() ) {
			wp_die( esc_html__( 'Seda seanssi enam kavas ei ole.', 'tailpress' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="hiiumaa-kino.ics"' );
		echo hiiumaa_kino_screening_calendar( $event_id, $screening );
		exit;
	}
	if ( ! hiiumaa_kino_push_available() ) {
		return;
	}
	if ( 'worker' === $asset ) {
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		readfile( get_theme_file_path( 'assets/screening-reminders-sw.js' ) );
		exit;
	}
	if ( 'manifest' === $asset ) {
		$icon = get_theme_file_uri( 'assets/img/kino-app-512.png' );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( array(
			'id'               => home_url( '/' ),
			'name'             => 'Hiiumaa Kino',
			'short_name'       => 'Hiiumaa Kino',
			'lang'             => 'et',
			'start_url'        => home_url( '/' ),
			'scope'            => home_url( '/' ),
			'display'          => 'standalone',
			'icons'            => array(
				array( 'src' => get_theme_file_uri( 'assets/img/kino-app-192.png' ), 'sizes' => '192x192', 'type' => 'image/png' ),
				array( 'src' => $icon, 'sizes' => '512x512', 'type' => 'image/png' ),
			),
		) );
		exit;
	}
}, 0 );

/** RFC 5545 calendar download with an alarm. The event lasts the film's runtime, or has no end when Kinola has none. */
function hiiumaa_kino_screening_calendar( $event_id, array $screening ) {
	$text = static function ( $value ) {
		return str_replace( array( '\\', "\r\n", "\r", "\n", ',', ';' ), array( '\\\\', '\n', '\n', '\n', '\,', '\;' ), $value );
	};
	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Hiiumaa Kino//Screening reminders//ET',
		'BEGIN:VEVENT',
		'UID:' . $event_id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $screening['start']->getTimestamp() ),
		$screening['runtime'] ? 'DTEND:' . gmdate( 'Ymd\THis\Z', $screening['start']->getTimestamp() + $screening['runtime'] * 60 ) : null,
		'SUMMARY:' . $text( $screening['title'] ),
		'LOCATION:' . $text( $screening['venue'] ),
		'URL:' . esc_url_raw( $screening['url'] ),
		'BEGIN:VALARM',
		'ACTION:DISPLAY',
		'TRIGGER:-PT' . ( HIIUMAA_KINO_REMINDER_LEAD / 60 ) . 'M',
		'DESCRIPTION:' . $text( $screening['title'] ),
		'END:VALARM',
		'END:VEVENT',
		'END:VCALENDAR',
	);
	$lines = array_values( array_filter( $lines ) );
	foreach ( $lines as &$line ) {
		// Fold long lines at UTF-8 character boundaries, counting bytes including the continuation space.
		$folded = '';
		while ( strlen( $line ) > 75 ) {
			$end = 75;
			while ( ( ord( $line[ $end ] ) & 0xC0 ) === 0x80 ) {
				--$end;
			}
			$folded .= substr( $line, 0, $end ) . "\r\n";
			$line = ' ' . substr( $line, $end );
		}
		$line = $folded . $line;
	}
	return implode( "\r\n", $lines ) . "\r\n";
}

require_once __DIR__ . '/screening-push.php';
