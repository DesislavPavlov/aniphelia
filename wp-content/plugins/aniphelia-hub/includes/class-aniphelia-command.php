<?php
/**
 * WP-CLI: shop settings, pages and demo products. Safe to run again.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sets up the Aniphelia shop.
 */
class Aniphelia_Command {

	private const SIZES  = array( 'S', 'M', 'L', 'XL', 'XXL' );
	private const COLORS = array(
		'cheren'  => array( 'Черен', '#151924' ),
		'ekryu'   => array( 'Екрю', '#e9e7f2' ),
		'indigo'  => array( 'Индиго', '#3b3f8f' ),
		'grafit'  => array( 'Графит', '#2a2f3d' ),
		'maslina' => array( 'Маслина', '#5b6b4e' ),
		'bordo'   => array( 'Бордо', '#6e1f34' ),
	);

	/**
	 * Creates the shop settings, pages, categories, anime, sizes and colours.
	 *
	 * Pages that already exist keep their content. Settings are written only the first time,
	 * so a second run does not undo changes made in wp-admin.
	 *
	 * ## OPTIONS
	 *
	 * [--reset-settings]
	 * : Write all shop settings again, over any changes made since.
	 */
	public function setup( array $args, array $flags ): void {
		if ( ! get_option( 'ani_setup_done' ) || isset( $flags['reset-settings'] ) ) {
			$this->settings();
			update_option( 'ani_setup_done', 1 );
		}
		$this->terms();
		$this->pages();
		$this->shipping_and_payment();
		flush_rewrite_rules();
		WP_CLI::success( 'Магазинът е настроен.' );
	}

	/**
	 * Adds the demo products. Existing demo products (SKU DEMO-…) are skipped.
	 */
	public function demo(): void {
		$count = 0;
		foreach ( $this->demo_products() as $i => $row ) {
			$count += $this->demo_product( $i + 1, $row ) ? 1 : 0;
		}
		update_option( 'ani_demo_notice', 'yes' );
		wc_update_product_lookup_tables();
		delete_transient( 'wc_term_counts' );
		WP_CLI::success( "Добавени демо продукти: $count" );
	}

	/**
	 * Permanently deletes only the demo products (SKU DEMO-…) and hides the test notice.
	 *
	 * @subcommand demo-remove
	 */
	public function demo_remove(): void {
		$count = 0;
		foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'any' ) ) as $product ) {
			if ( str_starts_with( $product->get_sku(), 'DEMO-' ) ) {
				$product->delete( true );
				++$count;
			}
		}
		update_option( 'ani_demo_notice', 'no' );
		WP_CLI::success( "Изтрити демо продукти: $count" );
	}

	private function settings(): void {
		$options = array(
			'timezone_string'                             => 'Europe/Sofia',
			'date_format'                                 => 'd.m.Y',
			'time_format'                                 => 'H:i',
			'blogname'                                    => 'Aniphelia',
			'blogdescription'                             => 'Аниме дрехи, направени от фенове за фенове',
			'default_comment_status'                      => 'closed',
			'permalink_structure'                         => '/%postname%/',
			'woocommerce_default_country'                 => 'BG',
			'woocommerce_allowed_countries'               => 'specific',
			'woocommerce_specific_allowed_countries'      => array( 'BG' ),
			'woocommerce_ship_to_countries'               => '',
			'woocommerce_default_customer_address'        => 'base',
			'woocommerce_ship_to_destination'             => 'billing_only',
			'woocommerce_currency'                        => 'EUR',
			'woocommerce_currency_pos'                    => 'right_space',
			'woocommerce_price_thousand_sep'              => ' ',
			'woocommerce_price_decimal_sep'               => ',',
			'woocommerce_price_num_decimals'              => '2',
			'woocommerce_weight_unit'                     => 'kg',
			'woocommerce_dimension_unit'                  => 'cm',
			'woocommerce_calc_taxes'                      => 'no',
			'woocommerce_enable_reviews'                  => 'no',
			'woocommerce_enable_ajax_add_to_cart'         => 'yes',
			'woocommerce_cart_redirect_after_add'         => 'no',
			'woocommerce_enable_guest_checkout'           => 'yes',
			'woocommerce_enable_checkout_login_reminder'  => 'yes',
			'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
			'woocommerce_enable_myaccount_registration'   => 'yes',
			'woocommerce_registration_generate_username'  => 'yes',
			'woocommerce_registration_generate_password'  => 'yes',
			'woocommerce_enable_shipping_calc'            => 'no',
			'woocommerce_checkout_company_field'          => 'hidden',
			'woocommerce_checkout_address_2_field'        => 'hidden',
			'woocommerce_checkout_phone_field'            => 'required',
			'woocommerce_registration_privacy_policy_text' => 'Използваме данните ти само за профила и поръчките. Виж [privacy_policy].',
			'woocommerce_checkout_privacy_policy_text'    => 'Използваме данните ти само за да изпълним поръчката. Виж [privacy_policy].',
			'woocommerce_catalog_columns'                 => '3',
			'woocommerce_catalog_rows'                    => '4',
			'woocommerce_coming_soon'                     => 'no',
			'woocommerce_feature_order_attribution_enabled' => 'no',
			'woocommerce_attribute_lookup_direct_updates' => 'yes',
			'woocommerce_allow_tracking'                  => 'no',
			'woocommerce_show_marketplace_suggestions'    => 'no',
			'woocommerce_email_base_color'                => '#0b0d13',
			'woocommerce_email_background_color'          => '#f4f5f7',
			'woocommerce_email_from_name'                 => 'Aniphelia',
			'woocommerce_email_footer_text'               => 'Aniphelia',
			'woocommerce_permalinks'                      => array(
				'product_base'           => 'produkt',
				'category_base'          => 'drehi',
				'tag_base'               => 'etiket',
				'attribute_base'         => '',
				'use_verbose_page_rules' => false,
			),
			'woocommerce_myaccount_orders_endpoint'       => 'poruchki',
			'woocommerce_myaccount_view_order_endpoint'   => 'poruchka',
			'woocommerce_myaccount_edit_address_endpoint' => 'adresi',
			'woocommerce_myaccount_edit_account_endpoint' => 'danni',
			'woocommerce_myaccount_downloads_endpoint'    => '',
			'woocommerce_myaccount_lost_password_endpoint' => 'zabravena-parola',
			'woocommerce_logout_endpoint'                 => 'izhod',
			'woocommerce_checkout_pay_endpoint'           => 'plati',
			'woocommerce_checkout_order_received_endpoint' => 'prieta-poruchka',
		);
		foreach ( $options as $name => $value ) {
			update_option( $name, $value );
		}
		delete_option( 'woocommerce_task_list_welcome_modal_dismissed' );
		// The test site must not show up in search engines.
		update_option( 'blog_public', 0 );
		update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
	}

	private function terms(): void {
		foreach ( array(
			'color' => array( 'Цвят', array_map( static fn ( $c ) => $c[0], self::COLORS ) ),
			'size'  => array( 'Размер', array_combine( array_map( 'strtolower', self::SIZES ), self::SIZES ) ),
			'fit'   => array(
				'Кройка',
				array(
					'oversized'   => 'Oversized',
					'klasicheska' => 'Класическа',
				),
			),
		) as $slug => $attribute ) {
			if ( ! wc_attribute_taxonomy_id_by_name( $slug ) ) {
				wc_create_attribute(
					array(
						'name'     => $attribute[0],
						'slug'     => $slug,
						'order_by' => 'menu_order',
					)
				);
			}
			$taxonomy = 'pa_' . $slug;
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, 'product' );
			}
			$order = 0;
			foreach ( $attribute[1] as $term_slug => $name ) {
				$id = $this->term( $taxonomy, $term_slug, $name );
				update_term_meta( $id, 'order', $order++ );
				if ( 'color' === $slug && ! get_term_meta( $id, 'ani_color', true ) ) {
					update_term_meta( $id, 'ani_color', self::COLORS[ $term_slug ][1] );
				}
			}
		}

		$order = 0;
		foreach ( array(
			'teniski'   => array( 'Тениски', 'Класически и oversized кройки с оригинални дизайни.' ),
			'bluzi'     => array( 'Блузи', 'Дълъг ръкав за дните между сезоните и сезони между епизодите.' ),
			'suitsharti' => array( 'Суитшърти', 'С качулка, джоб кенгуру и достатъчно място за цял маратон.' ),
			'antsuzi'   => array( 'Анцузи', 'Долнища и комплекти за дивана, залата и последния влак.' ),
		) as $slug => $cat ) {
			$id = $this->term( 'product_cat', $slug, $cat[0], $cat[1] );
			update_term_meta( $id, 'order', $order++ );
		}

		foreach ( array(
			'one-piece'       => array( 'One Piece', 'Дрехи за хора, които вярват, че пътят е съкровището.', 'ван пийс, уан пийс, уанпийс, onepiece' ),
			'jojo'            => array( 'JoJo', 'Силни пози, силни цветове, нула скромност.', 'джоджо, джожо, jojos bizarre adventure' ),
			'demon-slayer'    => array( 'Demon Slayer', 'Огън, вода и цветя след полунощ.', 'демон слейър, демон слеър, убиец на демони, kimetsu no yaiba' ),
			'attack-on-titan' => array( 'Attack on Titan', 'За онези, които гледат какво има зад стената.', 'атака на титаните, атак он тайтън, титани, aot, shingeki' ),
		) as $slug => $anime ) {
			$id = $this->term( 'ani_anime', $slug, $anime[0], $anime[1] );
			if ( ! get_term_meta( $id, 'ani_aliases', true ) ) {
				update_term_meta( $id, 'ani_aliases', $anime[2] );
			}
		}

		$this->term( 'ani_collection', 'night-shift', 'Night Shift', 'За последния влак в 3 сутринта и епизода, който уж беше последен. Плътни тъмни дрехи с линейна графика.' );
	}

	private function term( string $taxonomy, string $slug, string $name, string $description = '' ): int {
		$term = get_term_by( 'slug', $slug, $taxonomy );
		if ( $term ) {
			return $term->term_id;
		}
		$new = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'        => $slug,
				'description' => $description,
			)
		);
		if ( is_wp_error( $new ) ) {
			WP_CLI::error( "$taxonomy/$slug: " . $new->get_error_message() );
		}
		return $new['term_id'];
	}

	private function pages(): void {
		// WooCommerce pages: Bulgarian names and the light classic cart and checkout.
		foreach ( array(
			'shop'           => array( 'Магазин', 'magazin', '' ),
			'cart'           => array( 'Количка', 'kolichka', '[woocommerce_cart]' ),
			'checkout'       => array( 'Плащане', 'plashtane', '[woocommerce_checkout]' ),
			'myaccount'      => array( 'Профил', 'profil', '[woocommerce_my_account]' ),
			'refund_returns' => array( 'Връщане и замяна', 'vrashtane', $this->todo( 'срок за връщане, адрес, кой плаща обратната доставка и как се връща сумата' ) ),
			'terms'          => array( 'Общи условия', 'obshti-usloviya', $this->todo( 'данни за фирмата и общи условия, прегледани от юрист' ) ),
		) as $key => $page ) {
			$id   = (int) get_option( "woocommerce_{$key}_page_id" );
			$post = $id > 0 ? get_post( $id ) : null;
			if ( $post && $post->post_name === $page[1] && 'publish' === $post->post_status ) {
				continue;
			}
			$new = wp_insert_post(
				array(
					'ID'             => $post ? $id : 0,
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $page[0],
					'post_name'      => $page[1],
					'post_content'   => $page[2],
					'comment_status' => 'closed',
				)
			);
			update_option( "woocommerce_{$key}_page_id", $new );
		}

		foreach ( array(
			'studio'             => array( 'Aniphelia Studio', '' ),
			'lyubimi'            => array( 'Любими', '' ),
			'tablitsa-s-razmeri' => array( 'Таблица с размери', '' ),
			'za-nas'             => array( 'За нас', '<p>Aniphelia прави аниме дрехи от фенове за фенове. Рисунките са оригинални, а не кадри от сериите.</p>' . $this->todo( 'историята на марката' ) ),
			'dostavka'           => array( 'Доставка', $this->todo( 'куриери, срокове и цени' ) ),
			'kak-pechatame'      => array( 'Как печатаме', $this->todo( 'метод на печат, материали и грижа за дрехите' ) ),
			'kontakti'           => array( 'Контакти', $this->todo( 'имейл, телефон, работно време и данни за фирмата' ) ),
			'prosledi'           => array( 'Проследи поръчка', '[woocommerce_order_tracking]' ),
		) as $slug => $page ) {
			if ( ! get_page_by_path( $slug ) ) {
				wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => $page[0],
						'post_name'    => $slug,
						'post_content' => $page[1],
					)
				);
			}
		}

		$privacy = get_post( (int) get_option( 'wp_page_for_privacy_policy' ) );
		if ( ! $privacy || 'poveritelnost' !== $privacy->post_name ) {
			update_option(
				'wp_page_for_privacy_policy',
				wp_insert_post(
					array(
						'ID'           => $privacy ? $privacy->ID : 0,
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => 'Поверителност',
						'post_name'    => 'poveritelnost',
						'post_content' => $this->todo( 'политика за лични данни, прегледана от юрист' ),
					)
				)
			);
		}

		// WordPress's own example page.
		$sample = get_page_by_path( 'sample-page' );
		if ( $sample ) {
			wp_trash_post( $sample->ID );
		}
	}

	private function todo( string $what ): string {
		return '<p class="todo">Предстои да добавим: ' . esc_html( $what ) . '.</p>';
	}

	private function shipping_and_payment(): void {
		$has_zone = false;
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			$has_zone = $has_zone || 'България' === $zone['zone_name'];
		}
		if ( ! $has_zone ) {
			$zone = new WC_Shipping_Zone();
			$zone->set_zone_name( 'България' );
			$zone->add_location( 'BG', 'country' );
			$zone->save();
			// No price yet, and the name says so. WooCommerce shows a price only when it is above zero.
			foreach ( array( 'До адрес (цената предстои)', 'До офис или автомат (цената предстои)' ) as $title ) {
				$instance = $zone->add_shipping_method( 'flat_rate' );
				update_option(
					"woocommerce_flat_rate_{$instance}_settings",
					array(
						'title'      => $title,
						'tax_status' => 'none',
						'cost'       => '0',
					)
				);
			}
		}

		if ( ! get_option( 'woocommerce_cod_settings' ) ) {
			update_option(
				'woocommerce_cod_settings',
				array(
					'enabled'            => 'yes',
					'title'              => 'Наложен платеж',
					'description'        => 'Плащаш при получаване.',
					'instructions'       => 'Плащаш при получаване.',
					'enable_for_methods' => array(),
					'enable_for_virtual' => 'no',
				)
			);
		}
	}

	/**
	 * Rows: name, category, anime, collection, fit, price, colours, print, own design, days old.
	 */
	private function demo_products(): array {
		$t = 'teniski';
		$b = 'bluzi';
		$h = 'suitsharti';
		$a = 'antsuzi';
		return array(
			array( 'Суитшърт Night Shift Oversized', $h, '', 'night-shift', 'oversized', 69, 'cheren ekryu indigo', 'moon', false, 1 ),
			array( 'Тениска Grand Compass', $t, 'one-piece', '', 'klasicheska', 34, 'indigo cheren ekryu', 'compass', false, 2 ),
			array( 'Суитшърт Golden Menace', $h, 'jojo', '', 'oversized', 72, 'bordo cheren', 'menace', false, 3 ),
			array( 'Тениска First Flame', $t, 'demon-slayer', '', 'oversized', 36, 'cheren ekryu', 'flame', false, 4 ),
			array( 'Блуза Crossed Steel', $b, 'attack-on-titan', '', 'klasicheska', 44, 'maslina cheren', 'blades', false, 5 ),
			array( 'Анцуг Rogue Wave', $a, 'one-piece', '', 'klasicheska', 52, 'cheren indigo', 'wave', false, 6 ),
			array( 'Тениска Kitsune Lantern', $t, '', '', 'klasicheska', 34, 'ekryu cheren indigo', 'lantern', false, 40 ),
			array( 'Суитшърт Outer Wall', $h, 'attack-on-titan', '', 'oversized', 69, 'grafit maslina', 'wall', false, 41 ),
			array( 'Блуза Wisteria Night', $b, 'demon-slayer', '', 'klasicheska', 46, 'indigo cheren', 'blossom', false, 42 ),
			array( 'Тениска Strike a Pose', $t, 'jojo', '', 'oversized', 36, 'ekryu bordo', 'star', false, 43 ),
			array( 'Блуза Paper Moon', $b, '', 'night-shift', 'klasicheska', 44, 'indigo cheren', 'moon', false, 44 ),
			array( 'Суитшърт Storm Tide', $h, 'one-piece', '', 'oversized', 69, 'ekryu indigo', 'wave', false, 45 ),
			array( 'Анцуг Night Watch', $a, 'attack-on-titan', '', 'klasicheska', 52, 'maslina cheren', 'blades', false, 46 ),
			array( 'Тениска Blank Canvas', $t, '', '', 'klasicheska', 29, 'ekryu cheren indigo grafit', 'blank', true, 47 ),
			array( 'Анцуг Petal Step', $a, 'demon-slayer', '', 'klasicheska', 52, 'grafit bordo', 'blossom', false, 48 ),
			array( 'Блуза Loud Silence', $b, 'jojo', '', 'klasicheska', 44, 'cheren', 'star', false, 49 ),
			array( 'Тениска Last Rampart', $t, 'attack-on-titan', '', 'klasicheska', 34, 'ekryu maslina', 'wall', false, 50 ),
			array( 'Суитшърт Ember Walk', $h, 'demon-slayer', '', 'oversized', 72, 'cheren bordo', 'flame', false, 51 ),
			array( 'Анцуг Diagonal', $a, 'jojo', '', 'klasicheska', 52, 'cheren indigo', 'menace', false, 52 ),
			array( 'Блуза Storm Chart', $b, 'one-piece', '', 'klasicheska', 44, 'cheren ekryu', 'compass', false, 53 ),
			array( 'Тениска Night Shift', $t, '', 'night-shift', 'oversized', 36, 'cheren grafit', 'moon', false, 54 ),
			array( 'Анцуг Night Shift', $a, '', 'night-shift', 'klasicheska', 52, 'cheren', 'moon', false, 55 ),
			array( 'Блуза Blank Canvas', $b, '', '', 'klasicheska', 39, 'ekryu cheren indigo grafit', 'blank', true, 56 ),
			array( 'Суитшърт Blank Canvas', $h, '', '', 'oversized', 59, 'cheren ekryu indigo grafit', 'blank', true, 57 ),
			array( 'Анцуг Blank Canvas', $a, '', '', 'klasicheska', 45, 'grafit cheren ekryu indigo', 'blank', true, 58 ),
		);
	}

	private function demo_product( int $number, array $row ): bool {
		list( $name, $cat, $anime, $collection, $fit, $price, $colors, $print, $custom, $age ) = $row;

		$sku = sprintf( 'DEMO-%02d', $number );
		if ( wc_get_product_id_by_sku( $sku ) ) {
			return false;
		}

		$colors  = explode( ' ', $colors );
		$product = new WC_Product_Variable();
		$product->set_name( $name );
		$product->set_slug( 'demo-' . sanitize_title( substr( $name, strpos( $name, ' ' ) + 1 ) ) . '-' . $cat );
		$product->set_sku( $sku );
		$product->set_status( 'publish' );
		$product->set_date_created( time() - $age * DAY_IN_SECONDS );
		$product->set_featured( $age < 10 );
		$product->set_reviews_allowed( false );
		$product->set_description( 'Демо продукт: името, цената и описанието са примерни. Тук ще стоят съставът, грамажът и историята на дизайна.' );
		$product->set_category_ids( array( get_term_by( 'slug', $cat, 'product_cat' )->term_id ) );
		$product->update_meta_data( '_ani_print', $print );
		$product->update_meta_data( '_ani_custom', $custom ? 'yes' : 'no' );

		$sizes      = array_map( 'strtolower', self::SIZES );
		$attributes = array();
		foreach ( array(
			'color' => array( $colors, true ),
			'size'  => array( $sizes, true ),
			'fit'   => array( array( $fit ), false ),
		) as $slug => $data ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_id( wc_attribute_taxonomy_id_by_name( $slug ) );
			$attribute->set_name( 'pa_' . $slug );
			$attribute->set_options( array_map( static fn ( $term ) => get_term_by( 'slug', $term, 'pa_' . $slug )->term_id, $data[0] ) );
			$attribute->set_position( count( $attributes ) );
			$attribute->set_visible( true );
			$attribute->set_variation( $data[1] );
			$attributes[] = $attribute;
		}
		$product->set_attributes( $attributes );
		$product->set_default_attributes( array( 'pa_color' => $colors[0] ) );
		$id = $product->save();

		wp_set_object_terms( $id, $anime ? array( $anime ) : array(), 'ani_anime' );
		wp_set_object_terms( $id, $collection ? array( $collection ) : array(), 'ani_collection' );

		foreach ( $colors as $c => $color ) {
			foreach ( $sizes as $s => $size ) {
				// A fixed mix of sold out, low and normal stock. "Loud Silence" is sold out completely.
				$mix   = ( $number * 7 + $c * 3 + $s * 5 ) % 9;
				$stock = 'Блуза Loud Silence' === $name || 0 === $mix ? 0 : ( 1 === $mix ? 2 : 12 );

				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $id );
				$variation->set_attributes(
					array(
						'pa_color' => $color,
						'pa_size'  => $size,
					)
				);
				$variation->set_regular_price( (string) $price );
				$variation->set_manage_stock( true );
				$variation->set_stock_quantity( $stock );
				$variation->save();
			}
		}
		WC_Product_Variable::sync( $id );
		return true;
	}
}
