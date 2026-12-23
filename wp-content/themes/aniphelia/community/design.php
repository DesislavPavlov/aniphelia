<?php
/**
 * One design from the gallery, to buy.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_design  = ani_view()[2];
$ani_product = wc_get_product( (int) $ani_design->product_id );
$ani_sizes   = ani_design_sizes( $ani_design );
$ani_open    = ani_studio_can_order( array_keys( $ani_design->data['areas'] ) );
$ani_color   = get_term_by( 'slug', $ani_design->color, 'pa_color' );
?>
<section class="wrap page page--wide">
	<nav class="crumbs" aria-label="Път"><a href="<?php echo esc_url( home_url( '/dizayni/' ) ); ?>">Дизайни от фенове</a></nav>
	<div class="dpage">
		<div class="dpage__imgs">
		<?php foreach ( $ani_design->data['areas'] as $ani_area ) : ?>
			<?php if ( ! empty( $ani_area['preview_token'] ) ) : ?><img src="<?php echo esc_url( ani_art_url( $ani_area['preview_token'], 'preview' ) ); ?>" width="480" height="580" alt="<?php echo esc_attr( $ani_design->name ); ?>"><?php endif; ?>
		<?php endforeach; ?>
		</div>
		<div class="dpage__info">
			<h1 class="h2"><?php echo esc_html( $ani_design->name ); ?></h1>
			<p class="dpage__by">от <?php echo ani_member( (int) $ani_design->user_id ); ?></p>
			<?php if ( $ani_product ) : ?><p class="muted"><?php echo esc_html( $ani_product->get_name() . ( $ani_color ? ", $ani_color->name" : '' ) ); ?></p><?php endif; ?>
			<?php if ( $ani_sizes ) : ?>
				<p class="price"><?php echo wc_price( ani_design_price( $ani_design ) ); ?></p>
				<?php foreach ( ani_studio_lines( $ani_design->data ) as $ani_what => $ani_size ) : ?><p class="muted"><?php echo esc_html( "$ani_what: $ani_size" ); ?></p><?php endforeach; ?>
				<form class="dbuy" data-design="<?php echo esc_attr( $ani_design->id ); ?>">
					<fieldset class="opt opt--size"><legend>Размер</legend><div class="opt__list">
					<?php foreach ( array_keys( $ani_sizes ) as $ani_size ) : ?>
						<label class="pick"><input type="radio" name="size" value="<?php echo esc_attr( $ani_size ); ?>" required><span><?php echo esc_html( $ani_size ); ?></span></label>
					<?php endforeach; ?>
					</div></fieldset>
					<p class="buybox__msg is-err" role="alert" hidden></p>
					<button class="btn btn--big"<?php disabled( ! $ani_open ); ?>><?php echo $ani_open ? 'Добави в количката' : 'Поръчките предстоят'; ?></button>
				</form>
			<?php else : ?>
				<p class="muted">В момента няма налични размери.</p>
			<?php endif; ?>
		</div>
	</div>
</section>
<?php
get_footer();
