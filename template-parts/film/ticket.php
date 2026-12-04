<?php
/**
 * The film's screenings as a ticket in the film page hero.
 * Each row links to that screening's Kinola checkout. refresh.js labels today/tomorrow
 * and drops screenings that have started (cached pages).
 *
 * @var array $args { film: array (hiiumaa_kino_film_page_data), programme: string }
 */

$f          = $args['film'];
$screenings = $f['screenings'];
$count      = count( $screenings );
?>
<aside class="ticket" aria-labelledby="ticket-title">
	<div class="ticket__head">
		<h2 id="ticket-title" class="ticket__title"><?php echo esc_html( $count ? __( 'Seansid', 'tailpress' ) : __( 'Hiiumaal veel seansse pole', 'tailpress' ) ); ?></h2>
	</div>

	<?php if ( $count ) : ?>
		<ol class="ticket__list">
			<?php foreach ( $screenings as $s ) : ?>
				<?php
				$start    = $s['start'];
				$relative = hiiumaa_kino_relative_day( $start );
				$label    = sprintf(
					/* translators: 1: day, 2: time, 3: venue */
					__( 'Osta pilet: %1$s kell %2$s, %3$s', 'tailpress' ),
					ucfirst( hiiumaa_kino_weekday_long( $start ) ) . ' ' . hiiumaa_kino_long_date( $start, false ),
					$start->format( 'H:i' ),
					$s['venue']
				);
				?>
				<li class="ticket__row" data-start="<?php echo esc_attr( $s['iso'] ); ?>">
					<a class="ticket__link" href="<?php echo esc_url( $s['checkout'] ); ?>" aria-label="<?php echo esc_attr( $label . ( $s['note'] ? '. ' . $s['note'] : '' ) ); ?>">
						<time class="ticket__date" datetime="<?php echo esc_attr( $s['iso'] ); ?>">
							<b class="ticket__day"><?php echo esc_html( $start->format( 'j' ) ); ?></b>
							<span class="ticket__mon"><?php echo esc_html( hiiumaa_kino_month_short( $start ) ); ?></span>
						</time>
						<span class="ticket__info">
							<span class="ticket__when">
								<span class="ticket__time"><?php echo esc_html( $start->format( 'H:i' ) ); ?></span>
								<span class="ticket__rel<?php echo $relative ? ' is-soon' : ''; ?>" data-rel-day="<?php echo esc_attr( $s['day'] ); ?>" data-rel-style="long"><?php echo esc_html( $relative ?: hiiumaa_kino_weekday_long( $start ) ); ?></span>
							</span>
							<span class="ticket__venue"><?php echo esc_html( $s['venue'] ); ?></span>
							<?php if ( $s['note'] ) : ?>
								<span class="ticket__note"><?php echo esc_html( $s['note'] ); ?></span>
							<?php endif; ?>
						</span>
						<span class="ticket__cta" aria-hidden="true"><?php esc_html_e( 'Osta pilet', 'tailpress' ); ?></span>
					</a>
					<?php hiiumaa_kino_screening_reminder_controls( $s, $f['title'] ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="ticket__foot" data-ticket-empty hidden><?php esc_html_e( 'Selle filmi seansid on läbi.', 'tailpress' ); ?> <a href="<?php echo esc_url( $args['programme'] ); ?>"><?php esc_html_e( 'Vaata kinokava', 'tailpress' ); ?></a></p>
		<p class="ticket__foot"><a href="<?php echo esc_url( home_url( '/piletiinfo/' ) ); ?>"><?php esc_html_e( 'Piletihinnad ja soodustused', 'tailpress' ); ?></a></p>
	<?php else : ?>
		<div class="ticket__empty">
			<?php $release_note = hiiumaa_kino_release_note( $f['release'] ); ?>
			<?php if ( $release_note ) : ?>
				<p class="ticket__release"><?php echo esc_html( $release_note ); ?></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'Lisame seansid kavasse niipea, kui need on kinnitatud. Seltskonnaga saad filmi vaadata ka Kärdla kinosaali privaatseansil.', 'tailpress' ); ?></p>
			<div class="ticket__empty-actions">
				<a class="btn btn--primary" href="<?php echo esc_url( $args['programme'] ); ?>"><?php esc_html_e( 'Vaata kinokava', 'tailpress' ); ?></a>
				<a class="btn btn--outline" href="<?php echo esc_url( home_url( '/soovikino/' ) ); ?>"><?php esc_html_e( 'Telli soovikino', 'tailpress' ); ?></a>
			</div>
		</div>
	<?php endif; ?>
</aside>
