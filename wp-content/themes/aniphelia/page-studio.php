<?php
/**
 * The 3D design studio. The page holds the frame and the shop data; assets/js/studio.js runs it.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_products = function_exists( 'ani_studio_products' ) ? ani_studio_products() : array();
$ani_data     = array(
	'products' => array(),
	'garments' => array(),
	'limits'   => $ani_products ? ani_studio_limits() : array(),
	'models'   => array(),
	'samples'  => array(),
	'viewer'   => add_query_arg( 'v', filemtime( get_theme_file_path( '/assets/js/studio-3d.js' ) ), get_theme_file_uri( '/assets/js/studio-3d.js' ) ),
	'flat'     => add_query_arg( 'v', filemtime( get_theme_file_path( '/assets/js/studio-2d.js' ) ), get_theme_file_uri( '/assets/js/studio-2d.js' ) ),
);
foreach ( $ani_products as $ani_product ) {
	$ani_type       = ani_studio_garment( $ani_product );
	$ani_variations = array();
	foreach ( $ani_product->get_children() as $ani_id ) {
		$ani_variation = wc_get_product( $ani_id );
		if ( $ani_variation && $ani_variation->variation_is_visible() ) {
			$ani_attrs        = $ani_variation->get_attributes();
			$ani_variations[] = array(
				'id'    => $ani_id,
				'color' => $ani_attrs['pa_color'] ?? '',
				'size'  => $ani_attrs['pa_size'] ?? '',
				'stock' => $ani_variation->is_in_stock() && $ani_variation->is_purchasable(),
				'price' => (float) wc_get_price_to_display( $ani_variation ),
			);
		}
	}
	$ani_sizes = array_filter( wc_get_product_terms( $ani_product->get_id(), 'pa_size', array( 'fields' => 'all' ) ), static fn ( WP_Term $t ): bool => in_array( $t->slug, array_column( $ani_variations, 'size' ), true ) );
	if ( ! $ani_variations ) {
		continue;
	}
	$ani_data['products'][] = array(
		'id'         => $ani_product->get_id(),
		'name'       => $ani_product->get_name(),
		'garment'    => $ani_type,
		'colors'     => array_map(
			static fn ( WP_Term $t ): array => array(
				'slug' => $t->slug,
				'name' => $t->name,
				'hex'  => ani_color_hex( $t->term_id ),
			),
			array_values( array_filter( ani_product_colors( $ani_product ), static fn ( WP_Term $t ): bool => in_array( $t->slug, array_column( $ani_variations, 'color' ), true ) ) )
		),
		'sizes'      => array_map(
			static fn ( WP_Term $t ): array => array(
				'slug' => $t->slug,
				'name' => $t->name,
			),
			array_values( $ani_sizes )
		),
		'variations' => $ani_variations,
	);
}
foreach ( $ani_products ? ani_studio_garments() : array() as $ani_type => $ani_areas ) {
	$ani_file                        = "/assets/models/$ani_type.glb";
	$ani_data['models'][ $ani_type ] = add_query_arg( 'v', filemtime( get_theme_file_path( $ani_file ) ), get_theme_file_uri( $ani_file ) );
	foreach ( $ani_areas as $ani_id => $ani_area ) {
		$ani_data['garments'][ $ani_type ][] = array(
			'id'    => $ani_id,
			'label' => $ani_area[0],
			'w'     => $ani_area[1],
			'h'     => $ani_area[2],
			'yaw'   => $ani_area[3],
			'fee'   => ani_studio_fee( $ani_id ),
			'open'  => ani_studio_can_order( array( $ani_id ) ),
		);
	}
}
foreach ( array(
	'moon'    => 'Луна',
	'flame'   => 'Пламък',
	'lantern' => 'Фенер',
) as $ani_print => $ani_name ) {
	$ani_data['samples'][ $ani_print ] = array(
		'name'  => $ani_name,
		'dark'  => ani_inks( $ani_print, '#151924' ),
		'light' => ani_inks( $ani_print, '#ffffff' ),
	);
}

if ( function_exists( 'ani_live' ) && ani_live( 'designs' ) ) {
	$ani_data['save'] = is_user_logged_in() ? array( 'nonce' => wp_create_nonce( 'ani_design' ) ) : array( 'login' => wc_get_page_permalink( 'myaccount' ) );
}

get_header();
?>
<?php if ( ! $ani_data['products'] ) : ?>
<section class="wrap page">
	<div class="empty">
		<svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-lantern"/></svg>
		<h1 class="h1">Aniphelia Studio</h1>
		<p>В момента няма дрехи, които можеш да персонализираш.</p>
		<a class="btn" href="<?php echo esc_url( ani_shop() ); ?>">Разгледай дрехите</a>
	</div>
</section>
<?php else : ?>
<div class="st" data-tab="wear">
	<section class="st__stage" aria-label="Преглед на дрехата">
		<canvas class="st__canvas" tabindex="0" role="img" aria-label="Дреха в 3D. Със стрелките я въртиш."></canvas>
		<p class="st__load" role="status"><span></span>Зареждаме дрехата…</p>
		<div class="st__views" role="group" aria-label="Изглед">
			<button type="button" data-view="0">Отпред</button>
			<button type="button" data-view="180">Отзад</button>
			<button type="button" data-view="72">Ляво</button>
			<button type="button" data-view="-72">Дясно</button>
		</div>
		<div class="st__tools" role="group" aria-label="Въртене и мащаб">
			<button type="button" data-turn="1" aria-label="Завърти наляво">↺</button>
			<button type="button" data-zoom="0.8" aria-label="Отдалечи">−</button>
			<button type="button" data-zoom="1.25" aria-label="Приближи">+</button>
			<button type="button" data-turn="-1" aria-label="Завърти надясно">↻</button>
		</div>
		<p class="st__hint">Влачи, за да завъртиш</p>
		<div class="st__drop" hidden>Пусни PNG файла тук</div>
	</section>

	<form class="st__panel" novalidate>
		<header class="st__title">
			<p class="eyebrow">Aniphelia Studio</p>
			<h1 class="h3">Създай свой дизайн</h1>
		</header>
		<div class="st__tabs" role="group" aria-label="Стъпки">
			<button type="button" data-tab="wear" aria-pressed="true"><b>1</b>Дреха</button>
			<button type="button" data-tab="art" aria-pressed="false"><b>2</b>Дизайн</button>
			<button type="button" data-tab="fit" aria-pressed="false"><b>3</b>Нагласи</button>
		</div>

		<section class="st__box st__box--wear" aria-label="Дреха">
			<fieldset class="opt st__garments">
				<legend class="sr">Модел</legend>
				<div class="opt__list">
				<?php foreach ( $ani_data['products'] as $ani_i => $ani_row ) : ?>
					<label class="pick">
						<input type="radio" name="product" value="<?php echo esc_attr( $ani_row['id'] ); ?>"<?php checked( 0, $ani_i ); ?>>
						<?php echo ani_garment( $ani_row['garment'], 'blank', '#e9e7f2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $ani_row['name'] ); ?></span>
					</label>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<fieldset class="opt opt--color"><legend>Цвят: <span class="opt__value"></span></legend><div class="opt__list" data-colors></div></fieldset>
			<fieldset class="opt opt--size">
				<legend>Размер: <span class="opt__value">избери</span></legend>
				<a class="opt__help" href="<?php echo esc_url( ani_page( 'tablitsa-s-razmeri' ) ); ?>" target="_blank">Таблица с размери</a>
				<div class="opt__list" data-sizes></div>
			</fieldset>
			<button type="button" class="btn btn--line btn--wide st__next" data-tab="art">Напред: качи дизайн</button>
		</section>

		<div class="st__areas" role="group" aria-label="Къде да е печатът" data-areas></div>

		<section class="st__box st__box--art" aria-label="Дизайн">
			<label class="st__file">
				<input type="file" accept="image/png,.png" class="sr">
				<?php echo ani_icon( 'plus', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<strong>Качи PNG</strong>
				<span>Най-добре с прозрачен фон, до <?php echo esc_html( $ani_data['limits']['mb'] ); ?> MB</span>
			</label>
			<div class="st__art" hidden>
				<span class="st__thumb"><canvas width="112" height="112"></canvas></span>
				<div><strong data-art-name></strong><span data-art-info></span><progress max="1" value="0" hidden aria-label="Качване"></progress></div>
				<div class="st__artbtns"><button type="button" data-do="replace">Смени</button><button type="button" data-do="remove">Махни</button></div>
			</div>
			<p class="st__msg" data-art-msg role="status" hidden></p>
			<div class="st__samples">
				<p class="muted">Нямаш файл? Пробвай с наша рисунка:</p>
				<div>
				<?php foreach ( $ani_data['samples'] as $ani_print => $ani_sample ) : ?>
					<button type="button" data-sample="<?php echo esc_attr( $ani_print ); ?>" aria-label="<?php echo esc_attr( $ani_sample['name'] ); ?>" style="--g:#151924;--i1:<?php echo esc_attr( $ani_sample['dark'][0] ); ?>;--i2:<?php echo esc_attr( $ani_sample['dark'][1] ); ?>"><svg viewBox="0 0 100 100" aria-hidden="true"><use href="#p-<?php echo esc_attr( $ani_print ); ?>"/></svg></button>
				<?php endforeach; ?>
				</div>
			</div>
		</section>

		<section class="st__box st__box--fit" aria-label="Нагласи">
			<p class="muted st__nofit">Първо качи дизайн за това място.</p>
			<div class="st__fit" hidden>
				<label class="st__range"><span>Размер <b data-size></b></span><input type="range" name="w" min="3" max="30" step="0.1"></label>
				<label class="st__range"><span>Завъртане <b data-rot></b></span><input type="range" name="rot" min="-180" max="180" step="1"></label>
				<div class="st__nudge" role="group" aria-label="Премести">
					<button type="button" data-nudge="-1,0" aria-label="Наляво">←</button>
					<button type="button" data-nudge="0,1" aria-label="Нагоре">↑</button>
					<button type="button" data-nudge="0,-1" aria-label="Надолу">↓</button>
					<button type="button" data-nudge="1,0" aria-label="Надясно">→</button>
					<button type="button" data-do="center">Центрирай</button>
					<button type="button" data-do="max">Най-голям</button>
				</div>
				<p class="st__quality" role="status"></p>
				<p class="muted st__tip">Можеш и да влачиш дизайна направо върху дрехата.</p>
			</div>
		</section>

		<footer class="st__foot">
			<div class="st__sum" data-sum></div>
			<p class="st__msg" data-msg role="alert" hidden></p>
			<div class="st__buy">
				<p><span data-total-label></span><strong data-total></strong></p>
				<button type="submit" class="btn btn--big">Добави в количката</button>
			</div>
			<?php if ( ! empty( $ani_data['save'] ) ) : ?><button type="button" class="st__save" data-save>Запази дизайна в профила си</button><?php endif; ?>
		</footer>
		<p class="st__legal">С добавянето потвърждаваш, че дизайнът е твой или имаш право да го печаташ. Цветовете на екрана може леко да се различават от печата.</p>
	</form>
</div>
<script type="application/json" id="studio-data"><?php echo wp_json_encode( $ani_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
<noscript><p class="wrap page">Студиото има нужда от JavaScript. Включи го и презареди страницата.</p></noscript>
	<?php
endif;
get_footer();
