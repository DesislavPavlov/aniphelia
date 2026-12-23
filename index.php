<?php
/**
 * Ordinary pages.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) {
	the_post();
	$ani_wide = ani_is_woo_form_page();
	?>
	<article <?php post_class( 'wrap page' . ( $ani_wide ? ' page--wide' : '' ) ); ?>>
		<?php if ( ! ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) : ?>
			<h1 class="h1"><?php the_title(); ?></h1>
		<?php endif; ?>
		<div class="page__body"><?php the_content(); ?></div>
	</article>
	<?php
}
get_footer();
