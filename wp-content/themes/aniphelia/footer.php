<?php
/**
 * Footer.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_help = array(
	'tablitsa-s-razmeri' => 'Таблица с размери',
	'dostavka'           => 'Доставка',
	'vrashtane'          => 'Връщане и замяна',
	'prosledi'           => 'Проследи поръчка',
	'kontakti'           => 'Контакти',
);
$ani_more = array(
	'za-nas'          => 'За нас',
	'kak-pechatame'   => 'Как печатаме',
	'studio'          => 'Създай свой дизайн',
	'obshti-usloviya' => 'Общи условия',
	'poveritelnost'   => 'Поверителност',
);
?>
</main>
<footer class="foot">
	<div class="foot__in wrap">
		<div class="foot__brand">
			<p class="foot__logo">ANIPHELIA</p>
			<p>Аниме дрехи, направени от фенове за фенове. Не сме свързани с аниме студиа или притежатели на права.</p>
			<?php echo ani_theme_switch(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<nav aria-label="Магазин">
			<p class="eyebrow">Магазин</p>
			<a class="ul" href="<?php echo esc_url( ani_shop() ); ?>">Всички дрехи</a>
			<?php foreach ( ani_terms( 'product_cat' ) as $ani_term ) : ?>
				<a class="ul" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
			<?php endforeach; ?>
		</nav>
		<nav aria-label="Помощ">
			<p class="eyebrow">Помощ</p>
			<?php foreach ( $ani_help as $ani_slug => $ani_label ) : ?>
				<a class="ul" href="<?php echo esc_url( ani_page( $ani_slug ) ); ?>"><?php echo esc_html( $ani_label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<nav aria-label="Aniphelia">
			<p class="eyebrow">Aniphelia</p>
			<?php foreach ( function_exists( 'ani_club_links' ) ? ani_club_links() : array() as $ani_url => $ani_label ) : ?>
				<a class="ul" href="<?php echo esc_url( $ani_url ); ?>"><?php echo esc_html( $ani_label ); ?></a>
			<?php endforeach; ?>
			<?php foreach ( $ani_more as $ani_slug => $ani_label ) : ?>
				<a class="ul" href="<?php echo esc_url( ani_page( $ani_slug ) ); ?>"><?php echo esc_html( $ani_label ); ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<p class="foot__legal wrap">© <?php echo esc_html( wp_date( 'Y' ) ); ?> Aniphelia</p>
</footer>
<?php wp_footer(); ?>
</body>
</html>
