<?php
/**
 * Under a product: reviews and the latest topics about its anime.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_id = get_the_ID();
if ( ani_live( 'reviews' ) ) :
	$ani_reviews = ani_reviews( $ani_id );
	$ani_can     = ani_can_review( get_current_user_id(), $ani_id );
	if ( $ani_reviews || $ani_can ) :
		$ani_stars = array_map( static fn ( WP_Comment $r ): int => (int) get_comment_meta( (int) $r->comment_ID, 'rating', true ), $ani_reviews );
		?>
		<section class="sec wrap" id="revyuta" aria-labelledby="rev-h">
			<div class="sec__head"><h2 class="h2" id="rev-h">Ревюта</h2><?php echo $ani_stars ? '<p><strong>' . esc_html( number_format( array_sum( $ani_stars ) / count( $ani_stars ), 1, ',', '' ) ) . '</strong> <span class="stars">★</span> (' . count( $ani_stars ) . ')</p>' : ''; ?></div>
			<?php if ( $ani_reviews ) : ?>
				<ul class="reviews">
				<?php foreach ( $ani_reviews as $ani_i => $ani_review ) : ?>
					<li>
						<?php $ani_photo = (int) get_comment_meta( (int) $ani_review->comment_ID, '_ani_photo', true ); ?>
						<?php echo $ani_photo ? wp_get_attachment_image( $ani_photo, 'medium_large', false, array( 'alt' => 'Снимка от клиент', 'loading' => 'lazy' ) ) : ''; ?>
						<p class="stars" aria-label="<?php echo esc_attr( "$ani_stars[$ani_i] от 5" ); ?>"><?php echo str_repeat( '★', $ani_stars[ $ani_i ] ) . str_repeat( '☆', 5 - $ani_stars[ $ani_i ] ); ?></p>
						<?php echo wpautop( esc_html( $ani_review->comment_content ) ); ?>
						<p class="reviews__by"><?php echo ani_member( (int) $ani_review->user_id, 28 ); ?> · <?php echo ani_ago( $ani_review->comment_date_gmt ); ?></p>
					</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $ani_can ) : ?>
				<form method="post" enctype="multipart/form-data" class="cform cform--box">
					<h3 class="h3">Ти имаш тази дреха. Как е?</h3>
					<?php echo ani_form_fields( 'review' ); ?><input type="hidden" name="product" value="<?php echo esc_attr( $ani_id ); ?>">
					<fieldset class="starpick"><legend>Оценка</legend>
						<?php for ( $ani_n = 5; $ani_n > 0; $ani_n-- ) : ?><input type="radio" name="stars" id="st<?php echo (int) $ani_n; ?>" value="<?php echo (int) $ani_n; ?>" required><label for="st<?php echo (int) $ani_n; ?>" aria-label="<?php echo (int) $ani_n; ?> от 5">★</label><?php endfor; ?>
					</fieldset>
					<label>Мнение<textarea name="text" rows="4" minlength="10" maxlength="2000" required></textarea></label>
					<label>Снимка<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-shrink></label>
					<?php if ( ani_live( 'points' ) && ani_opt( 'review' ) ) : ?><p class="muted">Ревю със снимка носи <?php echo esc_html( ani_points_text( (int) ani_opt( 'review' ) ) ); ?> след одобрение.</p><?php endif; ?>
					<button class="btn">Изпрати ревюто</button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	endif;
endif;

if ( ani_live( 'forum' ) ) :
	$ani_terms  = get_the_terms( $ani_id, 'ani_anime' );
	$ani_board  = is_array( $ani_terms ) && $ani_terms ? ani_board_of_anime( $ani_terms[0]->term_id ) : null;
	$ani_topics = $ani_board ? ani_topics( $ani_board->term_id, 3 ) : array();
	if ( $ani_topics ) :
		?>
		<section class="sec wrap" aria-labelledby="top-h">
			<div class="sec__head"><h2 class="h2" id="top-h">Във форума</h2><a class="more" href="<?php echo esc_url( get_term_link( $ani_board ) ); ?>">Всички теми за <?php echo esc_html( $ani_terms[0]->name ); ?></a></div>
			<?php echo ani_topic_list( $ani_topics, false ); ?>
		</section>
		<?php
	endif;
endif;
