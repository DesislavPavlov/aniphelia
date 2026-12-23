<?php
/**
 * Header, menus and the windows that open over the page.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- icons and cards are escaped where they are made.
$ani_cats        = ani_terms( 'product_cat' );
$ani_anime       = ani_terms( 'ani_anime' );
$ani_collections = ani_terms( 'ani_collection' );
$ani_account     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
$ani_cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '#';
$ani_club        = function_exists( 'ani_club_links' ) ? ani_club_links() : array();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> data-theme="lime">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Към съдържанието</a>
<?php if ( 'yes' === get_option( 'ani_demo_notice' ) ) : ?>
	<p class="demo-note">Тестов магазин: продуктите и цените са примерни, поръчки не се изпращат.</p>
<?php endif; ?>
<header class="head" id="head">
	<div class="head__bar wrap">
		<button type="button" class="ibtn head__burger" data-open="menu" aria-label="Меню"><?php echo ani_icon( 'menu' ); ?></button>
		<a class="logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="logo__mark" aria-hidden="true"></span>ANIPHELIA</a>
		<nav class="nav" aria-label="Основно меню">
			<span class="nav__shop" data-mega>
				<a class="ul" href="<?php echo esc_url( ani_shop() ); ?>">Магазин</a>
				<button type="button" class="nav__more" aria-expanded="false" aria-controls="mega" aria-label="Отвори категориите"><?php echo ani_icon( 'down', 16 ); ?></button>
			</span>
			<?php foreach ( array_slice( $ani_collections, 0, 1 ) as $ani_term ) : ?>
				<a class="ul" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
			<?php endforeach; ?>
			<a class="ul nav__studio" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>"><?php echo ani_icon( 'spark', 16 ); ?>Създай свой дизайн</a>
			<?php foreach ( array_slice( $ani_club, 0, 1 ) as $ani_url => $ani_label ) : ?>
				<a class="ul" href="<?php echo esc_url( $ani_url ); ?>"><?php echo esc_html( $ani_label ); ?></a>
			<?php endforeach; ?>
			<a class="ul" href="<?php echo esc_url( ani_page( 'za-nas' ) ); ?>">За нас</a>
		</nav>
		<div class="head__tools">
			<button type="button" class="head__search" data-open="search"><?php echo ani_icon( 'search', 20 ); ?><span>Търси дрехи и аниме</span></button>
			<?php echo ani_theme_switch(); ?>
			<a class="ibtn head__desk" href="<?php echo esc_url( $ani_account ); ?>" aria-label="Профил"><?php echo ani_icon( 'user' ); ?></a>
			<a class="ibtn head__desk" href="<?php echo esc_url( ani_page( 'lyubimi' ) ); ?>" aria-label="Любими"><?php echo ani_icon( 'heart' ); ?><span class="badge" data-fav-count hidden></span></a>
			<a class="bag" href="<?php echo esc_url( $ani_cart_url ); ?>" data-open="cart" aria-label="Количка"><?php echo ani_icon( 'bag' ); ?><span class="bag__n" data-cart-count hidden></span></a>
		</div>
	</div>

	<div class="mega" id="mega">
		<div class="mega__in wrap">
			<nav class="mega__cats" aria-label="Дрехи">
				<p class="eyebrow">Дрехи</p>
				<?php foreach ( $ani_cats as $ani_term ) : ?>
					<a href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
				<?php endforeach; ?>
				<a href="<?php echo esc_url( ani_shop() ); ?>">Всички дрехи</a>
			</nav>
			<nav class="mega__anime" aria-label="Аниме">
				<p class="eyebrow">Аниме</p>
				<div><?php echo implode( '', array_map( 'ani_anime_card', $ani_anime ) ); ?></div>
			</nav>
			<nav class="mega__side" aria-label="Още">
				<p class="eyebrow">Колекции</p>
				<?php foreach ( $ani_collections as $ani_term ) : ?>
					<a class="ul" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
				<?php endforeach; ?>
				<a class="ul" href="<?php echo esc_url( ani_shop( array( 'orderby' => 'date' ) ) ); ?>">Най-нови</a>
				<?php if ( $ani_club ) : ?>
					<p class="eyebrow">Клуб</p>
					<?php foreach ( $ani_club as $ani_url => $ani_label ) : ?>
						<a class="ul" href="<?php echo esc_url( $ani_url ); ?>"><?php echo esc_html( $ani_label ); ?></a>
					<?php endforeach; ?>
				<?php endif; ?>
				<p class="eyebrow">Помощ</p>
				<a class="ul" href="<?php echo esc_url( ani_page( 'tablitsa-s-razmeri' ) ); ?>">Таблица с размери</a>
				<a class="ul" href="<?php echo esc_url( ani_page( 'kak-pechatame' ) ); ?>">Как печатаме</a>
				<a class="ul" href="<?php echo esc_url( ani_page( 'dostavka' ) ); ?>">Доставка</a>
			</nav>
			<a class="mega__studio cut" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">
				<?php echo ani_garment( 'tee', 'blank', '#e9e7f2' ); ?>
				<strong>Създай<br>свой дизайн</strong><span>Качи PNG и го виж в 3D.</span>
			</a>
		</div>
	</div>
</header>

<dialog class="sheet sheet--menu" id="menu" aria-label="Меню">
	<div class="sheet__head"><span class="logo"><span class="logo__mark" aria-hidden="true"></span>ANIPHELIA</span><button type="button" class="ibtn" data-close aria-label="Затвори менюто"><?php echo ani_icon( 'close' ); ?></button></div>
	<div class="levels">
		<nav class="level is-on" data-level="main" aria-label="Основно меню">
			<button type="button" class="level__big" data-go="shop">По дреха<?php echo ani_icon( 'right' ); ?></button>
			<button type="button" class="level__big" data-go="anime">По аниме<?php echo ani_icon( 'right' ); ?></button>
			<?php foreach ( $ani_collections as $ani_term ) : ?>
				<a class="level__big" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
			<?php endforeach; ?>
			<a class="level__big level__big--acc" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">Твой дизайн<?php echo ani_icon( 'spark' ); ?></a>
			<?php foreach ( $ani_club as $ani_url => $ani_label ) : ?>
				<a href="<?php echo esc_url( $ani_url ); ?>"><?php echo esc_html( $ani_label ); ?></a>
			<?php endforeach; ?>
			<a href="<?php echo esc_url( $ani_account ); ?>">Профил и поръчки</a>
			<a href="<?php echo esc_url( ani_page( 'lyubimi' ) ); ?>">Любими</a>
			<a href="<?php echo esc_url( ani_page( 'tablitsa-s-razmeri' ) ); ?>">Таблица с размери</a>
			<a href="<?php echo esc_url( ani_page( 'za-nas' ) ); ?>">За нас</a>
			<p class="eyebrow">Тема</p>
			<?php echo ani_theme_switch( true ); ?>
		</nav>
		<nav class="level" data-level="shop" aria-label="По дреха" inert>
			<button type="button" class="level__back" data-go="main"><?php echo ani_icon( 'left', 18 ); ?>Назад</button>
			<p class="level__title">По дреха</p>
			<div class="level__grid"><?php echo implode( '', array_map( 'ani_category_card', $ani_cats ) ); ?></div>
			<a href="<?php echo esc_url( ani_shop() ); ?>">Всички дрехи</a>
			<a href="<?php echo esc_url( ani_shop( array( 'orderby' => 'date' ) ) ); ?>">Най-нови</a>
			<a href="<?php echo esc_url( ani_shop( array( 'dizain' => 1 ) ) ); ?>">Може с твой дизайн</a>
		</nav>
		<nav class="level" data-level="anime" aria-label="По аниме" inert>
			<button type="button" class="level__back" data-go="main"><?php echo ani_icon( 'left', 18 ); ?>Назад</button>
			<p class="level__title">По аниме</p>
			<div class="level__grid"><?php echo implode( '', array_map( 'ani_anime_card', $ani_anime ) ); ?></div>
		</nav>
	</div>
</dialog>

<dialog class="sheet sheet--search" id="search" aria-label="Търсене">
	<form class="search wrap" role="search" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<div class="search__row">
			<?php echo ani_icon( 'search' ); ?>
			<label class="sr" for="q">Търсене</label>
			<input type="search" id="q" name="s" placeholder="Например: суитшърт, ван пийс" autocomplete="off" enterkeyhint="search" required>
			<input type="hidden" name="post_type" value="product">
			<button type="button" class="ibtn" data-close aria-label="Затвори търсенето"><?php echo ani_icon( 'close' ); ?></button>
		</div>
		<div class="search__out" aria-live="polite"></div>
		<div class="search__hints">
			<?php foreach ( array_merge( $ani_anime, $ani_cats ) as $ani_term ) : ?>
				<a class="chip" href="<?php echo esc_url( get_term_link( $ani_term ) ); ?>"><?php echo esc_html( $ani_term->name ); ?></a>
			<?php endforeach; ?>
		</div>
	</form>
</dialog>

<?php if ( function_exists( 'ani_drawer' ) ) : ?>
<dialog class="drawer" id="cart" aria-label="Количка">
	<div class="sheet__head"><p class="drawer__title">Количка</p><button type="button" class="ibtn" data-close aria-label="Затвори количката"><?php echo ani_icon( 'close' ); ?></button></div>
	<p class="drawer__msg" role="status" hidden></p>
	<?php echo ani_drawer(); ?>
</dialog>
<dialog class="modal" id="quick" aria-label="Избери размер"><button type="button" class="ibtn modal__x" data-close aria-label="Затвори"><?php echo ani_icon( 'close' ); ?></button><div class="modal__body"></div></dialog>
<dialog class="modal" id="size-guide" aria-label="Таблица с размери"><button type="button" class="ibtn modal__x" data-close aria-label="Затвори"><?php echo ani_icon( 'close' ); ?></button><div class="modal__body"><h2 class="h3">Таблица с размери</h2><?php get_template_part( 'template-parts/size-table' ); ?></div></dialog>
<?php endif; ?>

<main id="main">
