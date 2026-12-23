<?php
/**
 * Size guide. Text added to the page in wp-admin replaces the example table.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
the_post();
?>
<article class="wrap page">
	<h1 class="h1"><?php the_title(); ?></h1>
	<div class="page__body">
		<?php
		if ( trim( get_the_content() ) ) {
			the_content();
		} else {
			get_template_part( 'template-parts/size-table' );
		}
		?>
	</div>
</article>
<?php
get_footer();
