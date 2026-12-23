<?php
/**
 * Reviews with a photo, only from people who received the product. Each one waits for approval, and points come with it.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

// The review list in wp-admin follows this switch, not WooCommerce's own setting.
add_filter( 'pre_option_woocommerce_enable_reviews', static fn ( mixed $value ): mixed => 'off' === ani_module_state( 'reviews' ) ? $value : 'yes' );

/**
 * Whether the member may review: received the product and has not reviewed it.
 */
function ani_can_review( int $user_id, int $product_id ): bool {
	return $user_id && wc_customer_bought_product( '', $user_id, $product_id ) && ! get_comments(
		array(
			'user_id' => $user_id,
			'post_id' => $product_id,
			'type'    => 'review',
			'status'  => 'all',
			'count'   => true,
		)
	);
}

/**
 * Approved reviews of a product, newest first.
 */
function ani_reviews( int $product_id ): array {
	return get_comments(
		array(
			'post_id' => $product_id,
			'type'    => 'review',
			'status'  => 'approve',
			'number'  => 30,
		)
	);
}

/**
 * Saves an uploaded photo. It is drawn again, so location data and anything hidden in the file are left out.
 */
function ani_save_photo( array $file, int $product_id ): int|WP_Error {
	$bad = new WP_Error( 'ani_photo', 'Снимката не се отвори. Избери друга (JPG, PNG или WebP).' );
	if ( UPLOAD_ERR_OK !== ( $file['error'] ?? 4 ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return in_array( $file['error'] ?? 4, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? new WP_Error( 'ani_photo', 'Снимката е твърде голяма.' ) : $bad;
	}
	$info = getimagesize( $file['tmp_name'] );
	if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) || $info[0] * $info[1] > 50000000 || min( $info[0], $info[1] ) < 200 ) {
		return $bad;
	}
	$editor = wp_get_image_editor( $file['tmp_name'] );
	if ( is_wp_error( $editor ) ) {
		return $bad;
	}
	$editor->maybe_exif_rotate();
	$editor->resize( 1600, 1600 );
	add_filter( 'image_strip_meta', '__return_true' );
	$dir   = wp_upload_dir();
	$saved = $editor->save( $dir['path'] . '/revyu-' . bin2hex( random_bytes( 12 ) ) . '.jpg', 'image/jpeg' );
	if ( is_wp_error( $saved ) ) {
		return $bad;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => 'Снимка към ревю',
			'post_status'    => 'inherit',
		),
		$saved['path'],
		$product_id
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $saved['path'] ) );
	return $id;
}

add_filter(
	'ani_do_review',
	static function ( mixed $to, int $user_id ): mixed {
		$product = wc_get_product( (int) ani_post( 'product' ) );
		$stars   = (int) ani_post( 'stars' );
		$text    = ani_post( 'text', true );
		if ( ! $product || ! ani_live( 'reviews' ) || ! ani_can_review( $user_id, $product->get_id() ) ) {
			wc_add_notice( 'Ревю може да остави само човек, получил тази дреха, и само веднъж.', 'error' );
			return $to;
		}
		if ( $stars < 1 || $stars > 5 || mb_strlen( $text ) < 10 || mb_strlen( $text ) > 2000 ) {
			wc_add_notice( 'Избери звезди и напиши поне едно изречение.', 'error' );
			return $to;
		}
		$photo = 0;
		// phpcs:ignore WordPress.Security -- the nonce is checked before this runs, and the file is checked in ani_save_photo().
		$file = $_FILES['photo'] ?? array( 'error' => UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_NO_FILE !== $file['error'] ) {
			$photo = ani_save_photo( $file, $product->get_id() );
			if ( is_wp_error( $photo ) ) {
				wc_add_notice( $photo->get_error_message(), 'error' );
				return $to;
			}
		}
		wp_insert_comment(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_type'     => 'review',
				'comment_content'  => wp_slash( $text ),
				'comment_author'   => wp_slash( ani_nick( $user_id ) ),
				'user_id'          => $user_id,
				'comment_approved' => 0,
				'comment_meta'     => array(
					'rating'     => $stars,
					'verified'   => 1,
					'_ani_photo' => $photo,
				),
			)
		);
		wc_add_notice( 'Благодарим! Ревюто ще се появи, след като го прегледаме.' );
		return get_permalink( $product->get_id() ) . '#revyuta';
	},
	10,
	2
);

/**
 * Points follow the review: they come when it is approved with a photo, and go when it is taken down.
 */
function ani_review_sync( WP_Comment $review, bool $up ): void {
	$user_id = (int) $review->user_id;
	$ref     = "review:$review->comment_post_ID";
	if ( ! $user_id ) {
		return;
	}
	if ( $up && (int) get_comment_meta( (int) $review->comment_ID, '_ani_photo', true ) ) {
		ani_award( $user_id, $ref, 'review', (int) ani_opt( 'review' ), array( 'note' => get_the_title( (int) $review->comment_post_ID ) ) );
	} elseif ( ! $up ) {
		ani_points_set( $user_id, $ref, 'review', 0, array( 'note' => 'Свалено ревю' ) );
	}
}
add_action(
	'transition_comment_status',
	static function ( string $new, string $old, WP_Comment $comment ): void {
		if ( 'review' === $comment->comment_type ) {
			ani_review_sync( $comment, 'approved' === $new );
		}
	},
	10,
	3
);
add_action(
	'delete_comment',
	static function ( mixed $id, WP_Comment $comment ): void {
		if ( 'review' === $comment->comment_type ) {
			ani_review_sync( $comment, false );
			$photo = (int) get_comment_meta( (int) $id, '_ani_photo', true );
			if ( $photo ) {
				wp_delete_attachment( $photo, true );
			}
		}
	},
	10,
	2
);

// The photo next to the text, for the person who approves it.
add_filter(
	'comment_text',
	static function ( string $text, ?WP_Comment $comment = null ): string {
		$photo = is_admin() && $comment && 'review' === $comment->comment_type ? (int) get_comment_meta( (int) $comment->comment_ID, '_ani_photo', true ) : 0;
		return $photo ? $text . '<p><a href="' . esc_url( (string) wp_get_attachment_url( $photo ) ) . '" target="_blank">' . wp_get_attachment_image( $photo, array( 160, 160 ) ) . '</a></p>' : $text;
	},
	10,
	2
);
