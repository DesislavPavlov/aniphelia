<?php
/**
 * Catalogue data: anime and collection taxonomies, colour values, "own design" flag.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		$shared = array(
			'hierarchical'      => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'capabilities'      => array(
				'manage_terms' => 'manage_product_terms',
				'edit_terms'   => 'edit_product_terms',
				'delete_terms' => 'delete_product_terms',
				'assign_terms' => 'assign_product_terms',
			),
		);

		register_taxonomy(
			'ani_anime',
			'product',
			$shared + array(
				'labels'  => array(
					'name'          => 'Аниме',
					'singular_name' => 'Аниме',
					'add_new_item'  => 'Добави аниме',
					'edit_item'     => 'Редактирай аниме',
					'search_items'  => 'Търси аниме',
					'all_items'     => 'Всички аниме',
				),
				'rewrite' => array( 'slug' => 'anime' ),
			)
		);

		register_taxonomy(
			'ani_collection',
			'product',
			$shared + array(
				'labels'  => array(
					'name'          => 'Колекции',
					'singular_name' => 'Колекция',
					'add_new_item'  => 'Добави колекция',
					'edit_item'     => 'Редактирай колекция',
					'search_items'  => 'Търси колекция',
					'all_items'     => 'Всички колекции',
				),
				'rewrite' => array( 'slug' => 'kolekciya' ),
			)
		);
	},
	5
);

/**
 * Hex value of a colour term.
 */
function ani_color_hex( int $term_id ): string {
	$hex = sanitize_hex_color( (string) get_term_meta( $term_id, 'ani_color', true ) );
	return $hex ? $hex : '#2a2f3d';
}

/**
 * Whether customers may put their own design on the product.
 */
function ani_is_customizable( WC_Product $product ): bool {
	return 'yes' === $product->get_meta( '_ani_custom' );
}

// Term fields in wp-admin: colour value for colours, other spellings for anime search.
foreach ( array(
	'pa_color'  => array( 'ani_color', 'Цвят (HEX)', 'color', 'Показва се като кръгче в магазина.' ),
	'ani_anime' => array( 'ani_aliases', 'Други изписвания', 'text', 'За търсачката, разделени със запетая. Пример: ван пийс, уан пийс' ),
) as $ani_tax => $ani_field ) {
	add_action(
		"{$ani_tax}_add_form_fields",
		static function () use ( $ani_field ): void {
			printf(
				'<div class="form-field"><label for="%1$s">%2$s</label><input type="%3$s" name="%1$s" id="%1$s"><p>%4$s</p></div>',
				esc_attr( $ani_field[0] ),
				esc_html( $ani_field[1] ),
				esc_attr( $ani_field[2] ),
				esc_html( $ani_field[3] )
			);
		}
	);
	add_action(
		"{$ani_tax}_edit_form_fields",
		static function ( WP_Term $term ) use ( $ani_field ): void {
			printf(
				'<tr class="form-field"><th><label for="%1$s">%2$s</label></th><td><input type="%3$s" name="%1$s" id="%1$s" value="%5$s"><p class="description">%4$s</p></td></tr>',
				esc_attr( $ani_field[0] ),
				esc_html( $ani_field[1] ),
				esc_attr( $ani_field[2] ),
				esc_html( $ani_field[3] ),
				esc_attr( (string) get_term_meta( $term->term_id, $ani_field[0], true ) )
			);
		}
	);
	$ani_save = static function ( int $term_id ) use ( $ani_field ): void {
		// WordPress has already checked the nonce and capability for this term form.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST[ $ani_field[0] ] ) ) {
			$value = sanitize_text_field( wp_unslash( $_POST[ $ani_field[0] ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_term_meta( $term_id, $ani_field[0], $value );
		}
	};
	add_action( "created_{$ani_tax}", $ani_save );
	add_action( "edited_{$ani_tax}", $ani_save );
}

// "Може с твой дизайн" checkbox on the product screen.
add_action(
	'woocommerce_product_options_general_product_data',
	static function (): void {
		woocommerce_wp_checkbox(
			array(
				'id'          => '_ani_custom',
				'label'       => 'С твой дизайн',
				'description' => 'Клиентът може да качи свой дизайн върху тази дреха.',
			)
		);
	}
);
add_action(
	'woocommerce_admin_process_product_object',
	static function ( WC_Product $product ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks the nonce first.
		$product->update_meta_data( '_ani_custom', isset( $_POST['_ani_custom'] ) ? 'yes' : 'no' );
	}
);
