<?php
/**
 * Page not found.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="wrap page empty">
	<svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-compass"/></svg>
	<h1 class="h1">Тази глава липсва</h1>
	<p>Страницата я няма или адресът е сгрешен.</p>
	<a class="btn" href="<?php echo esc_url( ani_shop() ); ?>">Към магазина</a>
</section>
<?php
get_footer();
