<?php
/**
 * This template is rendered inside the_content of a single Film post type.
 * The film's hero with its screenings ("ticket"), then the story, trailer, stills and credits.
 * Data: hiiumaa_kino_film_page_data() in inc/film.php.
 */

/* @var $film \Kinola\KinolaWp\Film */
/* @var $events \Kinola\KinolaWp\Event[] */

$f         = hiiumaa_kino_film_page_data( $film, $events );
$programme = get_post( get_option( 'page_on_front' ) ) ? home_url( '/#kava' ) : home_url( '/' );
$has_video = $f['youtube_id'] || $f['embed'] || $f['video_url'];
?>
<div class="film-page">
	<section class="film-hero<?php echo $f['has_still'] ? '' : ' film-hero--poster'; ?>" aria-labelledby="film-title">
		<?php if ( $f['backdrop'] ) : ?>
			<img class="film-hero__backdrop" src="<?php echo esc_url( $f['backdrop'] ); ?>" alt="" fetchpriority="high">
		<?php endif; ?>
		<div class="wrap film-hero__inner">
			<a class="film-hero__back" href="<?php echo esc_url( $programme ); ?>"><svg aria-hidden="true" viewBox="0 0 20 20"><path d="M12.5 4.5 7 10l5.5 5.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><?php esc_html_e( 'Kinokava', 'tailpress' ); ?></a>

			<div class="film-hero__main">
				<?php if ( $f['poster'] ) : ?>
					<img class="film-hero__poster" src="<?php echo esc_url( $f['poster'] ); ?>" alt="<?php echo esc_attr( sprintf( __( 'Filmi „%s” plakat', 'tailpress' ), $f['title'] ) ); ?>" width="400" height="593">
				<?php endif; ?>
				<div class="film-hero__text">
					<div class="film-hero__heading">
						<h1 id="film-title" class="film-hero__title"><?php echo esc_html( $f['title'] ); ?></h1>
						<?php if ( $f['original'] ) : ?>
							<p class="film-hero__original"><?php echo esc_html( implode( ",\u{00A0}", array_filter( array( $f['original'], $f['year'] ) ) ) ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( $f['facts'] ) : ?>
						<dl class="film-facts">
							<?php foreach ( $f['facts'] as $fact ) : ?>
								<div>
									<dt><?php echo esc_html( $fact['label'] ); ?></dt>
									<?php if ( 'rating' === $fact['key'] ) : ?>
										<dd><span class="age age--<?php echo esc_attr( hiiumaa_kino_age_class( $f['rating'] ) ); ?>"><?php echo esc_html( $fact['value'] ); ?></span></dd>
									<?php else : ?>
										<dd><?php echo esc_html( $fact['value'] ); ?></dd>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
					<?php if ( $has_video ) : ?>
						<a class="btn btn--ghost-light film-hero__trailer film-hero__trailer--wide" href="#treiler"><svg aria-hidden="true" viewBox="0 0 20 20"><path d="M7 4.5v11l9-5.5z" fill="currentColor"/></svg><?php esc_html_e( 'Vaata treilerit', 'tailpress' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php get_template_part( 'template-parts/film/ticket', null, array( 'film' => $f, 'programme' => $programme ) ); ?>

			<?php if ( $has_video ) : ?>
				<a class="btn btn--ghost-light film-hero__trailer film-hero__trailer--narrow" href="#treiler"><svg aria-hidden="true" viewBox="0 0 20 20"><path d="M7 4.5v11l9-5.5z" fill="currentColor"/></svg><?php esc_html_e( 'Vaata treilerit', 'tailpress' ); ?></a>
			<?php endif; ?>
		</div>
	</section>

	<div class="wrap film-body">
		<div class="film-body__story">
			<?php if ( trim( wp_strip_all_tags( $f['description'] ) ) ) : ?>
				<h2 class="film-section-title"><?php esc_html_e( 'Filmist', 'tailpress' ); ?></h2>
				<div class="film-story"><?php echo wp_kses_post( $f['description'] ); ?></div>
			<?php endif; ?>
			<?php if ( $f['credits'] ) : ?>
				<dl class="film-credits">
					<?php foreach ( $f['credits'] as $c ) : ?>
						<div><dt><?php echo esc_html( $c['label'] ); ?></dt><dd><?php echo esc_html( $c['value'] ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>

		<?php if ( $has_video ) : ?>
			<section class="film-trailer" id="treiler" aria-labelledby="trailer-title">
				<h2 id="trailer-title" class="film-section-title"><?php esc_html_e( 'Treiler', 'tailpress' ); ?></h2>
				<?php if ( $f['youtube_id'] ) : ?>
					<a class="film-trailer__frame film-trailer__play" href="<?php echo esc_url( 'https://www.youtube.com/watch?v=' . $f['youtube_id'] ); ?>" data-youtube="<?php echo esc_attr( $f['youtube_id'] ); ?>" data-title="<?php echo esc_attr( $f['title'] ); ?>">
						<img src="<?php echo esc_url( 'https://i.ytimg.com/vi/' . $f['youtube_id'] . '/maxresdefault.jpg' ); ?>" data-fallback="<?php echo esc_url( 'https://i.ytimg.com/vi/' . $f['youtube_id'] . '/hqdefault.jpg' ); ?>" alt="" loading="lazy">
						<span class="film-trailer__button"><svg aria-hidden="true" viewBox="0 0 20 20"><path d="M7 4.5v11l9-5.5z" fill="currentColor"/></svg><?php esc_html_e( 'Vaata treilerit', 'tailpress' ); ?></span>
					</a>
				<?php elseif ( $f['embed'] ) : ?>
					<div class="film-trailer__frame"><?php echo $f['embed']; // phpcs:ignore WordPress.Security.EscapeOutput -- Kinola's own embed code. ?></div>
				<?php else : ?>
					<a class="btn btn--outline" href="<?php echo esc_url( $f['video_url'] ); ?>"><?php esc_html_e( 'Vaata treilerit', 'tailpress' ); ?></a>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( count( $f['gallery'] ) > 1 ) : ?>
			<section class="film-stills" aria-labelledby="stills-title">
				<h2 id="stills-title" class="film-section-title"><?php esc_html_e( 'Kaadrid', 'tailpress' ); ?></h2>
				<div class="film-stills__grid" id="kinola-film-gallery">
					<?php foreach ( $f['gallery'] as $image ) : ?>
						<a href="<?php echo esc_url( $image['full'] ); ?>" data-pswp-width="<?php echo esc_attr( $image['width'] ); ?>" data-pswp-height="<?php echo esc_attr( $image['height'] ); ?>" target="_blank">
							<img src="<?php echo esc_url( $image['thumb'] ); ?>" alt="<?php echo esc_attr( $image['alt'] ); ?>" loading="lazy">
						</a>
					<?php endforeach; ?>
				</div>
				<script type="module">
					import PhotoSwipeLightbox from '<?php echo esc_url( \Kinola\KinolaWp\Helpers::get_assets_url( 'scripts/photoswipe/photoswipe-lightbox.esm.min.js' ) ); ?>';
					new PhotoSwipeLightbox({
						gallery: '#kinola-film-gallery',
						children: 'a',
						pswpModule: () => import('<?php echo esc_url( \Kinola\KinolaWp\Helpers::get_assets_url( 'scripts/photoswipe/photoswipe.esm.min.js' ) ); ?>')
					}).init();
				</script>
			</section>
		<?php endif; ?>
	</div>
</div>
