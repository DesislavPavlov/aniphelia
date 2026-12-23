<?php
/**
 * Colour, size and add to cart. Used on the product page and in the quick pick window.
 * Without JavaScript it is an ordinary form that WooCommerce understands.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_product    = $args['product'];
$ani_photo      = (bool) $ani_product->get_image_id();
list( , $ani_print ) = ani_look( $ani_product );
$ani_attributes = $ani_product->is_type( 'variable' ) ? $ani_product->get_variation_attributes() : array();
$ani_defaults   = $ani_product->is_type( 'variable' ) ? $ani_product->get_default_attributes() : array();
$ani_uid        = wp_unique_id( 'b' );
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
?>
<form class="buybox" method="post" action="<?php echo esc_url( $ani_product->get_permalink() ); ?>" data-buybox data-id="<?php echo esc_attr( $ani_product->get_id() ); ?>" data-variations="<?php echo esc_attr( (string) wp_json_encode( ani_variations_data( $ani_product ) ) ); ?>">
	<?php
	foreach ( $ani_attributes as $ani_name => $ani_options ) :
		$ani_is_tax   = taxonomy_exists( $ani_name );
		$ani_is_color = 'pa_color' === $ani_name;
		$ani_choices  = array();
		if ( $ani_is_tax ) {
			foreach ( wc_get_product_terms( $ani_product->get_id(), $ani_name, array( 'fields' => 'all' ) ) as $ani_term ) {
				if ( in_array( $ani_term->slug, $ani_options, true ) ) {
					$ani_choices[ $ani_term->slug ] = $ani_term;
				}
			}
			if ( $ani_is_color ) {
				// Same order as on the product, so the first swatch matches the picture.
				$ani_choices = array_merge( array_intersect_key( array_column( ani_product_colors( $ani_product ), null, 'slug' ), $ani_choices ), $ani_choices );
			}
		} else {
			$ani_choices = array_combine( $ani_options, $ani_options );
		}
		$ani_checked = $ani_defaults[ $ani_name ] ?? ( $ani_is_color || 1 === count( $ani_choices ) ? array_key_first( $ani_choices ) : '' );
		$ani_field   = 'attribute_' . sanitize_title( $ani_name );
		?>
		<fieldset class="opt <?php echo $ani_is_color ? 'opt--color' : 'opt--size'; ?>" data-attr="<?php echo esc_attr( sanitize_title( $ani_name ) ); ?>">
			<legend><?php echo esc_html( wc_attribute_label( $ani_name, $ani_product ) ); ?>: <span class="opt__value"><?php echo esc_html( $ani_checked ? ( $ani_is_tax ? $ani_choices[ $ani_checked ]->name : $ani_checked ) : 'избери' ); ?></span></legend>
			<?php if ( 'pa_size' === $ani_name ) : ?>
				<a class="opt__help" href="<?php echo esc_url( ani_page( 'tablitsa-s-razmeri' ) ); ?>" data-size-guide>Таблица с размери</a>
			<?php endif; ?>
			<div class="opt__list">
			<?php
			foreach ( $ani_choices as $ani_slug => $ani_choice ) :
				$ani_label = $ani_is_tax ? $ani_choice->name : $ani_choice;
				$ani_hex   = $ani_is_color ? ani_color_hex( $ani_choice->term_id ) : '';
				?>
				<label class="pick"<?php echo $ani_is_color ? ' style="' . esc_attr( ani_garment_vars( $ani_print, $ani_hex ) ) . '" title="' . esc_attr( $ani_label ) . '"' : ''; ?>>
					<input type="radio" name="<?php echo esc_attr( $ani_field ); ?>" value="<?php echo esc_attr( $ani_slug ); ?>" data-label="<?php echo esc_attr( $ani_label ); ?>" id="<?php echo esc_attr( "$ani_uid-$ani_field-$ani_slug" ); ?>" required<?php checked( $ani_checked, $ani_slug ); ?>>
					<span class="<?php echo $ani_is_color ? 'sr' : ''; ?>"><?php echo esc_html( $ani_label ); ?></span>
				</label>
			<?php endforeach; ?>
			</div>
		</fieldset>
	<?php endforeach; ?>
	<p class="buybox__msg" role="status" hidden></p>
	<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $ani_product->get_id() ); ?>">
	<input type="hidden" name="variation_id" value="">
	<input type="hidden" name="quantity" value="1">
	<div class="buybox__row">
		<button type="submit" class="btn btn--big" <?php disabled( ! $ani_product->is_in_stock() ); ?>><?php echo $ani_product->is_in_stock() ? 'Добави в количката' : 'Изчерпан'; ?></button>
		<button type="button" class="fav fav--box" data-fav="<?php echo esc_attr( $ani_product->get_id() ); ?>" aria-pressed="false" aria-label="Любими"><?php echo ani_icon( 'heart' ); ?></button>
	</div>
</form>
