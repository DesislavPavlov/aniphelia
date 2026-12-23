<?php
/**
 * Home page. The hero shows the products marked as featured in wp-admin.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
if ( ! function_exists( 'ani_card' ) ) {
	echo '<section class="wrap page"><h1 class="h1">Aniphelia</h1><p>Очаквай скоро.</p></section>';
	get_footer();
	return;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- cards and drawings are escaped where they are made.
$ani_base   = array(
	'status'     => 'publish',
	'visibility' => 'catalog',
	'orderby'    => 'date',
	'order'      => 'DESC',
);
$ani_new    = wc_get_products( $ani_base + array( 'limit' => 8 ) );
$ani_slides = wc_get_products(
	$ani_base + array(
		'limit'    => 5,
		'featured' => true,
	)
);
$ani_slides = $ani_slides ? $ani_slides : array_slice( $ani_new, 0, 5 );
$ani_sfx    = array(
	'moon'    => 'Шшшт…',
	'compass' => 'Пляс!',
	'wave'    => 'Буууум!',
	'star'    => 'Бам!',
	'menace'  => 'Го го го',
	'flame'   => 'Фуууш!',
	'blossom' => 'Шшшум',
	'wall'    => 'Тряс!',
	'blades'  => 'Дзън!',
	'lantern' => 'Пуф!',
);
// The newest product that is not already in the big panel.
$ani_side = array_values( array_udiff( $ani_new, $ani_slides, static fn ( $a, $b ): int => $a->get_id() <=> $b->get_id() ) )[0] ?? $ani_slides[0] ?? null;
?>
<section class="hero wrap" aria-labelledby="hero-h">
	<div class="hero__main" id="hero" tabindex="-1">
		<canvas class="hero__lines" aria-hidden="true"></canvas>
		<?php foreach ( $ani_slides as $ani_i => $ani_product ) : ?>
			<?php
			list( , $ani_print, $ani_fabric ) = ani_look( $ani_product );
			$ani_term = array_merge( (array) ( get_the_terms( $ani_product->get_id(), 'ani_anime' ) ?: array() ), (array) ( get_the_terms( $ani_product->get_id(), 'ani_collection' ) ?: array() ) )[0] ?? null;
			?>
			<div class="slide<?php echo $ani_i ? '' : ' is-on'; ?>" style="<?php echo esc_attr( ani_garment_vars( $ani_print, $ani_fabric ) ); ?>"<?php echo $ani_i ? ' inert' : ''; ?>>
				<span class="slide__disc" aria-hidden="true"></span>
				<span class="slide__tone" aria-hidden="true"></span>
				<div class="slide__art"><?php echo ani_picture( $ani_product, 'woocommerce_single', 0 === $ani_i ); ?></div>
				<span class="slide__sfx" aria-hidden="true"><?php echo esc_html( $ani_sfx[ $ani_print ] ?? 'Бам!' ); ?></span>
				<p class="slide__label"><?php echo esc_html( sprintf( 'Глава %02d', $ani_i + 1 ) . ( $ani_term instanceof WP_Term ? ' · ' . $ani_term->name : '' ) ); ?></p>
				<a class="slide__buy" href="<?php echo esc_url( $ani_product->get_permalink() ); ?>"><span><?php echo esc_html( $ani_product->get_name() ); ?></span><strong><?php echo wp_kses_post( $ani_product->get_price_html() ); ?></strong></a>
			</div>
		<?php endforeach; ?>
		<h1 id="hero-h" class="hero__h"><span>Облечи</span><span>своята</span><em>арка.</em></h1>
		<?php if ( count( $ani_slides ) > 1 ) : ?>
			<div class="hero__pages" role="group" aria-label="Глави">
				<?php foreach ( $ani_slides as $ani_i => $ani_product ) : ?>
					<button type="button" data-slide="<?php echo esc_attr( $ani_i ); ?>" aria-label="<?php echo esc_attr( 'Глава ' . ( $ani_i + 1 ) . ': ' . $ani_product->get_name() ); ?>" aria-pressed="<?php echo $ani_i ? 'false' : 'true'; ?>"></button>
				<?php endforeach; ?>
				<button type="button" class="hero__next" data-slide="next">Обърни<span class="sr"> страницата</span><?php echo ani_icon( 'right', 18 ); ?></button>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $ani_side ) : ?>
	<a class="panel hero__side" href="<?php echo esc_url( $ani_side->get_permalink() ); ?>">
		<?php echo ani_picture( $ani_side ); ?>
		<span class="panel__name"><?php echo esc_html( $ani_side->get_name() ); ?></span>
		<span class="panel__price"><?php echo wp_kses_post( $ani_side->get_price_html() ); ?></span>
	</a>
	<?php endif; ?>
	<a class="panel hero__studio" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">
		<?php echo ani_garment( 'tee', 'blank', '#e9e7f2' ); ?>
		<strong>Създай<br>свой дизайн</strong>
	</a>
	<div class="panel hero__note">
		<strong>Рисувано от фенове.</strong>
		<span>Само оригинални рисунки. Без копирани кадри от сериите.</span>
	</div>
	<div class="hero__cta">
		<a class="btn btn--big" href="<?php echo esc_url( ani_shop() ); ?>">Разгледай дрехите</a>
		<a class="btn btn--big btn--line" href="#anime">Избери аниме</a>
	</div>
</section>

<div class="strip" aria-hidden="true"><div class="strip__in">
	<?php
	$ani_words = array_merge( wp_list_pluck( ani_terms( 'product_cat' ), 'name' ), wp_list_pluck( ani_terms( 'ani_anime' ), 'name' ) );
	echo str_repeat( '<span>' . implode( ' ✦ ', array_map( 'esc_html', $ani_words ) ) . ' ✦ </span>', 2 );
	?>
</div></div>

<section class="sec wrap" aria-labelledby="cats-h" data-reveal>
	<h2 class="h2" id="cats-h">По дреха</h2>
	<div class="cats"><?php echo implode( '', array_map( 'ani_category_card', ani_terms( 'product_cat' ) ) ); ?></div>
</section>

<section class="sec wrap" id="anime" aria-labelledby="anime-h" data-reveal>
	<h2 class="h2" id="anime-h">По аниме</h2>
	<div class="animes"><?php echo implode( '', array_map( 'ani_anime_card', ani_terms( 'ani_anime' ) ) ); ?></div>
</section>

<section class="sec wrap" aria-labelledby="new-h" data-reveal>
	<div class="sec__head"><h2 class="h2" id="new-h">Ново</h2><a class="more" href="<?php echo esc_url( ani_shop() ); ?>">Виж всички</a></div>
	<div class="grid"><?php echo ani_cards( $ani_new ); ?></div>
</section>

<section class="sec wrap" aria-labelledby="studio-h" data-reveal>
	<div class="studio cut">
		<div class="studio__text">
			<p class="eyebrow">Aniphelia Studio · скоро</p>
			<h2 class="h1" id="studio-h">Твоят дизайн. Върху истинска дреха. <em>В 3D.</em></h2>
			<ol class="steps">
				<li><strong>Избери дреха</strong> модел, цвят, размер</li>
				<li><strong>Качи PNG</strong> прозрачността се запазва</li>
				<li><strong>Нагласи в 3D</strong> върти, мести, увеличавай</li>
				<li><strong>Поръчай</strong> и я облечи</li>
			</ol>
			<a class="btn btn--line" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">Виж какво предстои</a>
		</div>
		<div class="studio__art"><?php echo ani_garment( 'tee', 'blank', '#e9e7f2' ); ?></div>
	</div>
</section>

<?php foreach ( array_slice( ani_terms( 'ani_collection' ), 0, 1 ) as $ani_term ) : ?>
	<?php
	$ani_looks = wc_get_products(
		$ani_base + array(
			'limit'     => 3,
			'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'ani_collection',
					'terms'    => $ani_term->term_id,
				),
			),
		)
	);
	?>
	<section class="sec wrap look" aria-labelledby="look-h" data-reveal>
		<div class="look__text">
			<p class="eyebrow">Колекция</p>
			<h2 class="h1" id="look-h"><?php echo esc_html( $ani_term->name ); ?></h2>
			<p><?php echo esc_html( $ani_term->description ); ?></p>
			<a class="btn" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>">Виж колекцията</a>
		</div>
		<?php foreach ( $ani_looks as $ani_product ) : ?>
			<a class="look__panel" href="<?php echo esc_url( $ani_product->get_permalink() ); ?>"><?php echo ani_picture( $ani_product, 'woocommerce_single' ); ?><span><?php echo esc_html( $ani_product->get_name() ); ?></span></a>
		<?php endforeach; ?>
	</section>
<?php endforeach; ?>

<nav class="info wrap" aria-label="Полезно">
	<a href="<?php echo esc_url( ani_page( 'tablitsa-s-razmeri' ) ); ?>"><strong>Таблица с размери</strong><span>Мерки в сантиметри и как да премериш любимата си тениска.</span></a>
	<a href="<?php echo esc_url( ani_page( 'kak-pechatame' ) ); ?>"><strong>Как печатаме</strong><span>Метод, материали и грижа за дрехите.</span></a>
	<a href="<?php echo esc_url( ani_page( 'dostavka' ) ); ?>"><strong>Доставка</strong><span>Куриери, срокове и цени.</span></a>
</nav>
<?php
get_footer();
