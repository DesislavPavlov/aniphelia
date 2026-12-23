<?php
/**
 * Shop, category, anime, collection and search results.
 *
 * @package Aniphelia
 * @version 8.6.0
 */

defined( 'ABSPATH' ) || exit;

get_header( 'shop' );

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- cards and icons are escaped where they are made.
global $wp_query;
$ani_active = ani_active_filters();
$ani_term   = is_product_taxonomy() ? get_queried_object() : null;
$ani_total  = (int) $wp_query->found_posts;
$ani_page   = max( 1, (int) get_query_var( 'paged' ) );
$ani_pages  = (int) $wp_query->max_num_pages;
$ani_base   = ani_current_archive_url();
$ani_text   = $ani_term ? $ani_term->description : '';
$ani_is_a   = $ani_term && 'ani_anime' === $ani_term->taxonomy;
$ani_groups = array_diff_key(
	array(
		'vid'    => 'Дреха',
		'anime'  => 'Аниме',
		'razmer' => 'Размер',
		'cvyat'  => 'Цвят',
		'kroika' => 'Кройка',
	),
	// A category page needs no filter for its own kind.
	$ani_term ? array_flip( array_keys( ani_filter_taxonomies(), $ani_term->taxonomy, true ) ) : array()
);
$ani_sort   = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'menu_order'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

do_action( 'woocommerce_before_main_content' );
?>
<header class="shophead<?php echo $ani_is_a ? ' shophead--anime anime--' . esc_attr( $ani_term->slug ) : ''; ?>">
	<div class="wrap">
		<?php woocommerce_breadcrumb(); ?>
		<h1 class="h1"><?php echo esc_html( is_search() ? 'Търсене: ' . get_search_query( false ) : ( $ani_term ? $ani_term->name : 'Всички дрехи' ) ); ?></h1>
		<?php if ( $ani_text ) : ?>
			<p><?php echo esc_html( $ani_text ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( $ani_is_a ) : ?>
		<svg class="shophead__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-<?php echo esc_attr( ani_anime_print( $ani_term->slug ) ); ?>"/></svg>
	<?php endif; ?>
</header>

<nav class="pills wrap" aria-label="Дрехи">
	<a href="<?php echo esc_url( ani_shop() ); ?>"<?php echo ! $ani_term && ! is_search() ? ' aria-current="page"' : ''; ?>>Всички</a>
	<?php foreach ( ani_terms( 'product_cat' ) as $ani_t ) : ?>
		<a href="<?php echo esc_url( get_term_link( $ani_t ) ); ?>"<?php echo $ani_term && $ani_term->term_id === $ani_t->term_id ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $ani_t->name ); ?></a>
	<?php endforeach; ?>
</nav>

<div class="shop wrap" id="shop">
	<aside class="shop__side" aria-label="Филтри">
		<form class="filters" id="filters" action="<?php echo esc_url( strtok( $ani_base, '?' ) ); ?>">
			<?php if ( is_search() ) : ?>
				<input type="hidden" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>"><input type="hidden" name="post_type" value="product">
			<?php endif; ?>
			<?php
			foreach ( $ani_groups as $ani_key => $ani_title ) :
				$ani_options = get_terms(
					array(
						'taxonomy'   => ani_filter_taxonomies()[ $ani_key ],
						'hide_empty' => true,
						'orderby'    => in_array( $ani_key, array( 'anime' ), true ) ? 'term_id' : 'menu_order',
					)
				);
				if ( ! is_array( $ani_options ) || ! $ani_options ) {
					continue;
				}
				?>
				<fieldset class="fgroup fgroup--<?php echo esc_attr( $ani_key ); ?>">
					<legend><?php echo esc_html( $ani_title ); ?></legend>
					<div>
					<?php foreach ( $ani_options as $ani_o ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $ani_key ); ?>[]" value="<?php echo esc_attr( $ani_o->slug ); ?>"<?php checked( in_array( $ani_o->slug, $ani_active[ $ani_key ] ?? array(), true ) ); ?>>
							<?php if ( 'cvyat' === $ani_key ) : ?>
								<span class="dot" style="--g:<?php echo esc_attr( ani_color_hex( $ani_o->term_id ) ); ?>"></span>
							<?php endif; ?>
							<span><?php echo esc_html( $ani_o->name ); ?></span>
						</label>
					<?php endforeach; ?>
					</div>
				</fieldset>
			<?php endforeach; ?>
			<fieldset class="fgroup fgroup--price">
				<legend>Цена в €</legend>
				<div>
					<label><span class="sr">От</span><input type="number" name="ot" min="0" step="1" inputmode="numeric" placeholder="От" value="<?php echo esc_attr( $ani_active['ot'] ?? '' ); ?>"></label>
					<span aria-hidden="true">–</span>
					<label><span class="sr">До</span><input type="number" name="do" min="0" step="1" inputmode="numeric" placeholder="До" value="<?php echo esc_attr( $ani_active['do'] ?? '' ); ?>"></label>
				</div>
			</fieldset>
			<fieldset class="fgroup">
				<legend class="sr">Още</legend>
				<div>
					<label><input type="checkbox" name="nalichni" value="1"<?php checked( isset( $ani_active['nalichni'] ) ); ?>><span>Само налични</span></label>
					<label><input type="checkbox" name="dizain" value="1"<?php checked( isset( $ani_active['dizain'] ) ); ?>><span>Може с твой дизайн</span></label>
				</div>
			</fieldset>
			<noscript><button class="btn">Покажи</button></noscript>
		</form>
	</aside>

	<div class="shop__main">
		<div class="shop__bar">
			<button type="button" class="btn btn--line shop__filter" data-open="filter-sheet"><?php echo ani_icon( 'filter', 18 ); ?>Филтри<span class="bag__n" id="filter-n" hidden></span></button>
			<p class="shop__count" aria-live="polite" id="count" data-total="<?php echo esc_attr( $ani_total ); ?>"><?php echo esc_html( ani_count( $ani_total ) ); ?></p>
			<label class="shop__sort"><span class="sr">Подреди</span>
				<select name="orderby" form="filters">
					<?php foreach ( apply_filters( 'woocommerce_catalog_orderby', array() ) as $ani_value => $ani_label ) : ?>
						<option value="<?php echo esc_attr( $ani_value ); ?>"<?php selected( $ani_sort, $ani_value ); ?>><?php echo esc_html( $ani_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<div id="results">
			<?php $ani_chips = ani_filter_chips(); ?>
			<?php if ( $ani_chips ) : ?>
				<div class="chips">
					<?php foreach ( $ani_chips as $ani_chip ) : ?>
						<a class="chip" rel="nofollow" href="<?php echo esc_url( $ani_chip[1] ); ?>"><span class="sr">Махни </span><?php echo esc_html( $ani_chip[0] ); ?><?php echo ani_icon( 'close', 14 ); ?></a>
					<?php endforeach; ?>
					<a class="chip chip--clear" href="<?php echo esc_url( $ani_base ); ?>">Изчисти</a>
				</div>
			<?php endif; ?>
			<?php woocommerce_output_all_notices(); ?>
			<?php if ( have_posts() ) : ?>
				<div class="grid grid--shop" id="grid">
					<?php
					$ani_i = 0;
					while ( have_posts() ) {
						the_post();
						$ani_product = wc_get_product( get_the_ID() );
						if ( $ani_product && $ani_product->is_visible() ) {
							echo ani_card( $ani_product, $ani_i++ < 2 );
						}
					}
					?>
				</div>
				<div class="pager" id="pager">
					<?php if ( $ani_pages > 1 ) : ?>
						<p class="muted"><?php echo esc_html( sprintf( 'Показани %d от %d', min( $ani_total, $ani_page * (int) $wp_query->get( 'posts_per_page' ) ), $ani_total ) ); ?></p>
						<?php if ( $ani_page < $ani_pages ) : ?>
							<a class="btn btn--line" id="more" rel="next" href="<?php echo esc_url( get_pagenum_link( $ani_page + 1, false ) ); ?>">Зареди още</a>
						<?php endif; ?>
						<?php if ( $ani_page > 1 ) : ?>
							<a class="more" id="prev" rel="prev" href="<?php echo esc_url( get_pagenum_link( $ani_page - 1, false ) ); ?>">Предишна страница</a>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="empty">
					<svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-wave"/></svg>
					<p class="empty__title">Няма такива дрехи</p>
					<p><?php echo $ani_chips ? 'Махни някой от филтрите и опитай пак.' : 'Опитай с друга дума или разгледай по аниме.'; ?></p>
					<a class="btn" href="<?php echo esc_url( $ani_chips ? $ani_base : ani_shop() ); ?>"><?php echo $ani_chips ? 'Изчисти филтрите' : 'Всички дрехи'; ?></a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
<dialog class="sheet sheet--filters" id="filter-sheet" aria-label="Филтри">
	<div class="sheet__head"><p class="drawer__title">Филтри</p><button type="button" class="ibtn" data-close aria-label="Затвори филтрите"><?php echo ani_icon( 'close' ); ?></button></div>
	<div class="sheet__body"></div>
	<div class="sheet__foot"><a class="btn btn--line" href="<?php echo esc_url( $ani_base ); ?>">Изчисти</a><button type="button" class="btn" data-close id="show-n">Покажи <?php echo esc_html( ani_count( $ani_total ) ); ?></button></div>
</dialog>
<?php
do_action( 'woocommerce_after_main_content' );
wp_enqueue_script( 'ani-shop', get_theme_file_uri( '/assets/js/shop.js' ), array( 'ani-main' ), (string) filemtime( get_theme_file_path( '/assets/js/shop.js' ) ), array( 'strategy' => 'defer', 'in_footer' => true ) );
get_footer( 'shop' );
