<?php
/**
 * Favourites. They are kept in the visitor's browser, so main.js fills the grid.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="wrap page page--wide">
	<h1 class="h1">Любими</h1>
	<div class="grid" id="favs" aria-live="polite"></div>
	<div class="empty" id="favs-empty" hidden>
		<svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-blossom"/></svg>
		<p class="empty__title">Още нямаш любими</p>
		<p>Докосни сърцето на дреха и тя ще се появи тук. Пазят се само на това устройство.</p>
		<a class="btn" href="<?php echo esc_url( ani_shop() ); ?>">Разгледай дрехите</a>
	</div>
	<noscript><p>Любими работи с включен JavaScript.</p></noscript>
</section>
<?php
get_footer();
