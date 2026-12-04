<?php
/**
 * Film detail page (kinola-templates/film.php): the data it shows, read from the Kinola film and its events.
 */

use Kinola\KinolaWp\Event;
use Kinola\KinolaWp\Film;
use Kinola\KinolaWp\Helpers;

/** Is this a single Kinola film page? */
function hiiumaa_kino_is_film_page() {
	return class_exists( Helpers::class ) && is_singular( Helpers::get_films_post_type() );
}

/** "23. detsember 2026" */
function hiiumaa_kino_long_date( DateTimeInterface $d, $with_year = true ) {
	$months = array( 'jaanuar', 'veebruar', 'märts', 'aprill', 'mai', 'juuni', 'juuli', 'august', 'september', 'oktoober', 'november', 'detsember' );
	return $d->format( 'j' ) . '. ' . $months[ (int) $d->format( 'n' ) - 1 ] . ( $with_year ? ' ' . $d->format( 'Y' ) : '' );
}

/** YouTube video id from a watch, short or embed URL (or an <iframe> holding one), otherwise ''. */
function hiiumaa_kino_youtube_id( $text ) {
	if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:.*&)?v=|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', (string) $text, $m ) ) {
		return $m[1];
	}
	return '';
}

/** Everything the film page shows. */
function hiiumaa_kino_film_page_data( Film $film, array $events ) {
	$base  = hiiumaa_kino_film_data( $film );
	// "Linnud - 3. film" -> "Linnud – 3. film", as WordPress prints the post title.
	// A no-break space before the dash keeps "linnud —" together when the title wraps.
	$title = preg_replace( '/ ([—–])/u', "\u{00A0}$1", html_entity_decode( wptexturize( $base['title'] ), ENT_QUOTES, 'UTF-8' ) );

	// Facts, in the order a visitor checks them. Empty ones are left out.
	$facts    = array();
	$add_fact = function ( $label, $value, $key = '' ) use ( &$facts ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		if ( '' !== $value ) {
			$facts[] = array( 'label' => $label, 'value' => $value, 'key' => $key );
		}
	};
	$add_fact( __( 'Žanr', 'tailpress' ), $film->get_field( 'genres' ) );
	$original_raw = trim( (string) $film->get_field( 'title_original' ) );
	if ( ( ! $original_raw || 0 === strcasecmp( $original_raw, $base['title'] ) ) && ( $events || ! hiiumaa_kino_release_note_date( $film ) ) ) {
		// No original title line under the heading, so the year goes with the facts.
		$add_fact( __( 'Aasta', 'tailpress' ), $film->get_field( 'year' ) );
	}
	$add_fact( __( 'Pikkus', 'tailpress' ), $base['runtime'] );
	$add_fact( __( 'Keel', 'tailpress' ), $film->get_field( 'languages' ) );
	$add_fact( __( 'Subtiitrid', 'tailpress' ), $film->get_field( 'subtitles' ) );
	// Kinola sends "Not rated" for films without a rating yet; leave it out rather than show English.
	$rating = in_array( strtolower( trim( $base['rating'] ) ), array( 'not rated', 'nr', '-' ), true ) ? '' : $base['rating'];
	$add_fact( __( 'Vanusepiirang', 'tailpress' ), $rating, 'rating' );

	$original = trim( (string) $film->get_field( 'title_original' ) );
	if ( $original && 0 === strcasecmp( $original, $title ) ) {
		$original = '';
	}

	$release = null;
	if ( $film->get_field( 'release_date' ) ) {
		try {
			$release = new DateTimeImmutable( (string) $film->get_field( 'release_date' ), wp_timezone() );
		} catch ( Exception $e ) {
			$release = null;
		}
	}

	// Credits for the longer list below the story.
	$credits = array();
	$add_credit = function ( $label, $value ) use ( &$credits ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		if ( '' !== $value ) {
			$credits[] = array( 'label' => $label, 'value' => $value );
		}
	};
	$add_credit( __( 'Režissöör', 'tailpress' ), $film->get_director() );
	$add_credit( __( 'Osades', 'tailpress' ), $film->get_cast() );
	$add_credit( __( 'Riik', 'tailpress' ), $film->get_field( 'countries' ) );
	// The year is in the hero; a future release date is in the ticket when there are no screenings.
	$add_credit( __( 'Eesti kinodes', 'tailpress' ), $release && ( $events || ! hiiumaa_kino_release_note( $release ) ) ? hiiumaa_kino_long_date( $release ) : '' );
	$add_credit( __( 'Levitaja', 'tailpress' ), $film->get_field( 'distributor' ) );

	// Screenings.
	$screenings = array();
	foreach ( $events as $event ) {
		/* @var Event $event */
		$start        = Helpers::format_datetime( $event->get_field( 'time' ) );
		$screenings[] = array(
			'event_id' => $event->get_remote_id(),
			'start'    => $start,
			'iso'      => $start->format( 'Y-m-d\TH:i' ),
			'day'      => $start->format( 'Y-m-d' ),
			'venue'    => $event->get_venue_name(),
			'note'     => trim( rtrim( trim( (string) $event->get_field( 'note' ) ), '!' ) ),
			'checkout' => $event->get_checkout_url(),
		);
	}
	usort( $screenings, function ( $a, $b ) {
		return $a['start'] <=> $b['start'];
	} );

	// Gallery stills.
	$gallery = array();
	$raw     = $film->get_field( 'gallery', false );
	if ( is_array( $raw ) ) {
		foreach ( $raw as $image ) {
			if ( ! is_array( $image ) || empty( $image['src'] ) ) {
				continue;
			}
			$gallery[] = array(
				'full'   => $image['srcset'] ?? $image['src'],
				'thumb'  => hiiumaa_kino_resize_image( $image['src'], 720 ),
				'width'  => (int) ( $image['width'] ?? 0 ),
				'height' => (int) ( $image['height'] ?? 0 ),
				'alt'    => (string) ( $image['alt'] ?? '' ),
			);
		}
	}

	// Trailer: a YouTube video becomes a click-to-play preview; anything else is embedded as Kinola sends it.
	$embed      = (string) $film->get_field( 'embeddable_video' );
	$video      = (string) $film->get_field( 'video' );
	$youtube_id = hiiumaa_kino_youtube_id( $video ) ?: hiiumaa_kino_youtube_id( $embed );

	$data = array(
		'title'       => $title,
		'original'    => $original,
		'year'        => (string) $film->get_field( 'year' ),
		'poster'      => hiiumaa_kino_resize_image( $film->get_field( 'poster' ), 600 ),
		'backdrop'    => $base['backdrop'],
		'has_still'   => (bool) $gallery,
		'rating'      => $rating,
		'facts'       => $facts,
		'credits'     => $credits,
		'description' => (string) $film->get_field( 'description' ),
		'release'     => $release,
		'screenings'  => $screenings,
		'gallery'     => $gallery,
		'youtube_id'  => $youtube_id,
		'video_url'   => $video,
		'embed'       => $youtube_id ? '' : $embed,
	);

	return apply_filters( 'hiiumaa_kino_film_page_data', $data, $film );
}

/** The film's release date when it is still ahead (the no-screenings ticket then shows it, year included). */
function hiiumaa_kino_release_note_date( Film $film ) {
	try {
		$release = $film->get_field( 'release_date' ) ? new DateTimeImmutable( (string) $film->get_field( 'release_date' ), wp_timezone() ) : null;
	} catch ( Exception $e ) {
		$release = null;
	}
	return $release && hiiumaa_kino_release_note( $release ) ? $release : null;
}

/** "Eesti kinodes alates 15. jaanuarist" (alates takes the elative) for a film without screenings, or '' when the date has passed or is unknown. */
function hiiumaa_kino_release_note( $release ) {
	if ( ! $release instanceof DateTimeInterface ) {
		return '';
	}
	$today = current_datetime()->setTime( 0, 0 );
	if ( $release < $today ) {
		return '';
	}
	$months = array( 'jaanuarist', 'veebruarist', 'märtsist', 'aprillist', 'maist', 'juunist', 'juulist', 'augustist', 'septembrist', 'oktoobrist', 'novembrist', 'detsembrist' );
	$date   = $release->format( 'j' ) . '. ' . $months[ (int) $release->format( 'n' ) - 1 ];
	if ( $release->format( 'Y' ) !== $today->format( 'Y' ) ) {
		$date .= ' ' . $release->format( 'Y' );
	}
	/* translators: %s: date in the elative, e.g. "15. jaanuarist" */
	return sprintf( __( 'Eesti kinodes alates %s', 'tailpress' ), $date );
}
