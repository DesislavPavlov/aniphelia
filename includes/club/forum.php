<?php
/**
 * The forum. Topics are posts, replies are comments and boards are categories, so WordPress already keeps, searches and
 * moderates them. Each anime gets its own board.
 *
 * @package AnipheliaHub
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		$cap = 'ani_moderate';
		register_taxonomy(
			'ani_board',
			'ani_topic',
			array(
				'labels'            => array(
					'name'          => 'Раздели',
					'singular_name' => 'Раздел',
					'add_new_item'  => 'Добави раздел',
					'edit_item'     => 'Редактирай раздел',
				),
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_in_rest'      => false,
				'rewrite'           => array( 'slug' => 'forum/razdel', 'with_front' => false ),
				'capabilities'      => array( 'manage_terms' => $cap, 'edit_terms' => $cap, 'delete_terms' => $cap, 'assign_terms' => $cap ),
			)
		);
		register_post_type(
			'ani_topic',
			array(
				'labels'              => array(
					'name'          => 'Форум',
					'singular_name' => 'Тема',
					'all_items'     => 'Теми',
					'edit_item'     => 'Редактирай тема',
					'search_items'  => 'Търси теми',
					'not_found'     => 'Няма теми',
				),
				'public'              => true,
				'exclude_from_search' => true,
				'show_in_rest'        => false,
				'show_in_menu'        => 'off' !== ani_module_state( 'forum' ),
				'show_in_admin_bar'   => false,
				'menu_icon'           => 'dashicons-format-chat',
				'menu_position'       => 57,
				'has_archive'         => 'forum',
				'rewrite'             => array( 'slug' => 'forum/tema', 'with_front' => false ),
				'supports'            => array( 'title', 'editor', 'author', 'comments' ),
				'taxonomies'          => array( 'ani_board' ),
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_published_posts'   => $cap,
					'edit_private_posts'     => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_published_posts' => $cap,
					'delete_private_posts'   => $cap,
					'create_posts'           => 'do_not_allow',
				),
			)
		);
	},
	6
);

/**
 * Creates the boards. Boards that exist stay as they are.
 */
function ani_forum_boards(): void {
	$add = static function ( string $name, string $slug, string $text, int $order, int $parent = 0 ): int {
		$term = get_term_by( 'slug', $slug, 'ani_board' );
		if ( $term ) {
			return $term->term_id;
		}
		$new = wp_insert_term( $name, 'ani_board', array( 'slug' => $slug, 'description' => $text, 'parent' => $parent ) );
		if ( is_wp_error( $new ) ) {
			return 0;
		}
		update_term_meta( $new['term_id'], 'ani_order', $order );
		return $new['term_id'];
	};
	$anime = $add( 'Аниме', 'anime', '', 1 );
	$terms = get_terms( array( 'taxonomy' => 'ani_anime', 'hide_empty' => false, 'orderby' => 'term_id' ) );
	foreach ( is_array( $terms ) ? $terms : array() as $i => $term ) {
		$id = $add( $term->name, $term->slug, "Теории, любими моменти и всичко за $term->name.", $i + 1, $anime );
		update_term_meta( $id, 'ani_anime', $term->term_id );
	}
	$add( 'Други анимета', 'drugi-animeta', 'Какво гледаш и какво да добавим.', 90, $anime );
	$club = $add( 'Aniphelia', 'aniphelia', '', 2 );
	$add( 'Дизайни и студио', 'dizayni-i-studio', 'Покажи какво си направил и вземи мнение.', 1, $club );
	$add( 'Поръчки и размери', 'poruchki-i-razmeri', 'Въпроси за дрехи, размери и доставка.', 2, $club );
	$add( 'Идеи за нови продукти', 'idei', 'Какво искаш да видиш в магазина.', 3, $club );
	$add( 'Офтопик', 'oftopik', 'Всичко останало.', 4, $club );
}
add_action( 'created_ani_anime', static fn () => 'off' !== ani_module_state( 'forum' ) && ani_forum_boards() );

/**
 * Boards in groups: array of [ group, boards ].
 */
function ani_board_groups(): array {
	$terms = get_terms( array( 'taxonomy' => 'ani_board', 'hide_empty' => false ) );
	$terms = is_array( $terms ) ? $terms : array();
	usort( $terms, static fn ( WP_Term $a, WP_Term $b ): int => array( (int) get_term_meta( $a->term_id, 'ani_order', true ), $a->term_id ) <=> array( (int) get_term_meta( $b->term_id, 'ani_order', true ), $b->term_id ) );
	$out = array();
	foreach ( $terms as $group ) {
		if ( ! $group->parent ) {
			$out[] = array( $group, array_values( array_filter( $terms, static fn ( WP_Term $t ): bool => $t->parent === $group->term_id ) ) );
		}
	}
	return $out;
}

/**
 * Board of an anime from the shop.
 */
function ani_board_of_anime( int $anime_id ): ?WP_Term {
	$found = get_terms(
		array(
			'taxonomy'   => 'ani_board',
			'hide_empty' => false,
			'meta_key'   => 'ani_anime', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $anime_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			'number'     => 1,
		)
	);
	return is_array( $found ) && $found ? $found[0] : null;
}

/**
 * Latest topics, by last answer.
 */
function ani_topics( int $board = 0, int $limit = 5 ): array {
	return get_posts(
		array(
			'post_type'   => 'ani_topic',
			'numberposts' => $limit,
			'orderby'     => 'modified',
			'tax_query'   => $board ? array( array( 'taxonomy' => 'ani_board', 'terms' => $board ) ) : array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

function ani_is_forum(): bool {
	return is_post_type_archive( 'ani_topic' ) || is_tax( 'ani_board' ) || is_singular( 'ani_topic' );
}

// While the forum is off its addresses do not exist.
add_action(
	'template_redirect',
	static function (): void {
		if ( ani_is_forum() && ! ani_live( 'forum' ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		} elseif ( is_singular( 'ani_topic' ) && is_comment_feed() ) {
			wp_safe_redirect( get_permalink() );
			exit;
		}
	},
	1
);
foreach ( array( 'wp_sitemaps_post_types' => 'ani_topic', 'wp_sitemaps_taxonomies' => 'ani_board' ) as $ani_hook => $ani_name ) {
	add_filter(
		$ani_hook,
		static function ( array $list ) use ( $ani_name ): array {
			if ( 'on' !== ani_module_state( 'forum' ) ) {
				unset( $list[ $ani_name ] );
			}
			return $list;
		}
	);
}

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! ( $query->is_post_type_archive( 'ani_topic' ) || $query->is_tax( 'ani_board' ) ) ) {
			return;
		}
		$query->set( 'posts_per_page', 20 );
		$query->set( 'orderby', array( 'menu_order' => 'DESC', 'modified' => 'DESC' ) );
		$query->set( 'ignore_sticky_posts', true );
	}
);

/* Writing */

/**
 * Whether a member's posts show up at once: staff, or somebody with an approved post before.
 */
function ani_forum_trusted( int $user_id ): bool {
	if ( ! ani_opt( 'hold_first' ) || user_can( $user_id, 'ani_moderate' ) ) {
		return true;
	}
	return (int) count_user_posts( $user_id, 'ani_topic', true ) > 0 || get_comments( array( 'user_id' => $user_id, 'type' => 'ani_reply', 'status' => 'approve', 'count' => true ) ) > 0;
}

/**
 * Reasons not to accept a text now, or an empty string.
 */
function ani_forum_refuse( int $user_id, string $text ): string {
	if ( ! ani_live( 'forum', $user_id ) ) {
		return 'Форумът не работи в момента.';
	}
	if ( get_user_meta( $user_id, 'ani_banned', true ) ) {
		return 'Не можеш да пишеш във форума. Ако смяташ, че е грешка, пиши ни.';
	}
	if ( mb_strlen( $text ) < 2 || mb_strlen( $text ) > 10000 ) {
		return 'Напиши нещо, до 10 000 знака.';
	}
	if ( user_can( $user_id, 'ani_moderate' ) ) {
		return '';
	}
	if ( time() - (int) get_user_meta( $user_id, 'ani_forum_last', true ) < 20 ) {
		return 'Твърде бързо. Изчакай 20 секунди и опитай пак.';
	}
	if ( preg_match_all( '#https?://#i', $text ) > ( ani_forum_trusted( $user_id ) ? 5 : 1 ) ) {
		return 'Твърде много връзки в един текст.';
	}
	return '';
}

/**
 * Forum text for the page: plain text with paragraphs and links.
 */
function ani_forum_text( string $text ): string {
	return wpautop( make_clickable( esc_html( $text ) ) );
}
add_filter( 'make_clickable_rel', static fn ( string $rel ): string => ani_is_forum() ? 'nofollow ugc noopener' : $rel );

add_filter(
	'ani_do_topic',
	static function ( mixed $to, int $user_id ): mixed {
		$title = mb_substr( ani_post( 'title' ), 0, 120 );
		$text  = ani_post( 'text', true );
		$board = get_term( (int) ani_post( 'board' ), 'ani_board' );
		$error = ani_forum_refuse( $user_id, $text );
		if ( ! $error && ( mb_strlen( $title ) < 5 || mb_strlen( $text ) < 20 ) ) {
			$error = 'Заглавието е поне 5 знака, а текстът поне 20.';
		}
		if ( ! $error && ( ! $board instanceof WP_Term || ! $board->parent ) ) {
			$error = 'Избери раздел.';
		}
		if ( $error ) {
			wc_add_notice( $error, 'error' );
			WC()->session->set( 'ani_draft', compact( 'title', 'text' ) );
			return $to;
		}
		$up = ani_forum_trusted( $user_id );
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => 'ani_topic',
					'post_title'     => $title,
					'post_name'      => mb_substr( sanitize_title( ani_latin( $title ) ), 0, 80 ),
					'post_content'   => $text,
					'post_status'    => 'pending',
					'post_author'    => $user_id,
					'comment_status' => 'open',
				)
			)
		);
		wp_set_object_terms( $id, array( $board->term_id ), 'ani_board' );
		update_user_meta( $user_id, 'ani_forum_last', time() );
		WC()->session->set( 'ani_draft', null );
		if ( ! $up ) {
			wc_add_notice( 'Благодарим! Първата ти публикация ще се появи, след като модератор я прегледа.' );
			return get_term_link( $board );
		}
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		return get_permalink( $id );
	},
	10,
	2
);

add_filter(
	'ani_do_reply',
	static function ( mixed $to, int $user_id ): mixed {
		$topic = get_post( (int) ani_post( 'topic' ) );
		$text  = ani_post( 'text', true );
		$error = ani_forum_refuse( $user_id, $text );
		if ( ! $error && ( ! $topic || 'ani_topic' !== $topic->post_type || 'publish' !== $topic->post_status || 'open' !== $topic->comment_status ) ) {
			$error = 'Тази тема е затворена.';
		}
		if ( $error ) {
			wc_add_notice( $error, 'error' );
			WC()->session->set( 'ani_draft', array( 'text' => $text ) );
			return $to;
		}
		$up = ani_forum_trusted( $user_id );
		$id = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'  => $topic->ID,
					'comment_type'     => 'ani_reply',
					'comment_content'  => $text,
					'comment_author'   => ani_nick( $user_id ),
					'user_id'          => $user_id,
					'comment_approved' => $up ? 1 : 0,
				)
			)
		);
		update_user_meta( $user_id, 'ani_forum_last', time() );
		WC()->session->set( 'ani_draft', null );
		if ( ! $up ) {
			wc_add_notice( 'Благодарим! Първата ти публикация ще се появи, след като модератор я прегледа.' );
			return get_permalink( $topic );
		}
		ani_topic_bump( $topic->ID );
		return ani_reply_url( (int) $id );
	},
	10,
	2
);

const ANI_REPLIES = 30;

/**
 * Address of a reply, on the right page of its topic.
 */
function ani_reply_url( int $id ): string {
	$reply  = get_comment( $id );
	$before = (int) get_comments( array( 'post_id' => $reply->comment_post_ID, 'type' => 'ani_reply', 'status' => 'approve', 'count' => true, 'date_query' => array( array( 'before' => $reply->comment_date, 'inclusive' => false ) ) ) );
	$page   = intdiv( $before, ANI_REPLIES ) + 1;
	return ( $page > 1 ? add_query_arg( 'str', $page, get_permalink( (int) $reply->comment_post_ID ) ) : get_permalink( (int) $reply->comment_post_ID ) ) . "#o-$id";
}

/**
 * Moves a topic to the top of its board.
 */
function ani_topic_bump( int $id ): void {
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
	clean_post_cache( $id );
}

/* Buttons under a post: helpful, report, delete, and for moderators pin, lock and hide */

add_filter(
	'ani_do_forum',
	static function ( mixed $to, int $user_id ): mixed {
		$what  = ani_post( 'what' );
		$reply = ani_post( 'reply' ) ? get_comment( (int) ani_post( 'reply' ) ) : null;
		$topic = get_post( $reply ? (int) $reply->comment_post_ID : (int) ani_post( 'topic' ) );
		$staff = user_can( $user_id, 'ani_moderate' );
		if ( ! ani_live( 'forum' ) || ! $topic || 'ani_topic' !== $topic->post_type || ( ! $staff && 'publish' !== $topic->post_status ) || ( $reply && 'ani_reply' !== $reply->comment_type ) ) {
			return $to;
		}
		$owner = (int) ( $reply ? $reply->user_id : $topic->post_author );
		if ( 'helpful' === $what && $reply && ( $staff || (int) $topic->post_author === $user_id ) && $owner !== $user_id ) {
			if ( get_comment_meta( (int) $reply->comment_ID, '_ani_helpful', true ) ) {
				delete_comment_meta( (int) $reply->comment_ID, '_ani_helpful' );
			} else {
				update_comment_meta( (int) $reply->comment_ID, '_ani_helpful', 1 );
			}
			ani_reply_sync( $reply );
			return ani_reply_url( (int) $reply->comment_ID );
		}
		if ( 'report' === $what && $owner !== $user_id ) {
			$type = $reply ? 'comment' : 'post';
			$id   = $reply ? (int) $reply->comment_ID : $topic->ID;
			$who  = array_unique( array_merge( (array) get_metadata( $type, $id, '_ani_reports', true ), array( $user_id ) ) );
			update_metadata( $type, $id, '_ani_reports', array_values( array_filter( $who ) ) );
			// Three different people are enough to hide it until a moderator looks.
			if ( count( array_filter( $who ) ) >= 3 && ! user_can( $owner, 'ani_moderate' ) ) {
				if ( $reply ) {
					wp_set_comment_status( $id, 'hold' );
				} else {
					wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) );
					$to = get_post_type_archive_link( 'ani_topic' );
				}
			}
			wc_add_notice( 'Благодарим. Модератор ще го прегледа.' );
			return $to;
		}
		if ( 'delete' === $what && ( $staff || $owner === $user_id ) ) {
			if ( $reply ) {
				wp_trash_comment( $reply );
			} elseif ( $staff || ! $topic->comment_count ) {
				wp_trash_post( $topic->ID );
				$to = get_post_type_archive_link( 'ani_topic' );
			} else {
				wc_add_notice( 'Темата вече има отговори. Ако трябва да се махне, докладвай я на модератор.', 'error' );
				return $to;
			}
			wc_add_notice( 'Изтрито.' );
			return $to;
		}
		if ( $staff && in_array( $what, array( 'pin', 'lock' ), true ) && ! $reply ) {
			global $wpdb;
			// A direct update, so that pinning does not count as a new answer.
			$wpdb->update( $wpdb->posts, 'pin' === $what ? array( 'menu_order' => $topic->menu_order ? 0 : 1 ) : array( 'comment_status' => 'open' === $topic->comment_status ? 'closed' : 'open' ), array( 'ID' => $topic->ID ) ); // phpcs:ignore WordPress.DB
			clean_post_cache( $topic->ID );
		}
		return $to;
	},
	10,
	2
);

/* Points: only for posts that are visible. A post that is taken down takes its points with it. */

add_action(
	'transition_post_status',
	static function ( string $new, string $old, WP_Post $post ): void {
		if ( 'ani_topic' !== $post->post_type || $new === $old || ! $post->post_author ) {
			return;
		}
		if ( 'publish' === $new && ani_old_enough( (int) $post->post_author ) ) {
			ani_award( (int) $post->post_author, "topic:$post->ID", 'topic', (int) ani_opt( 'topic' ), array( 'note' => $post->post_title, 'cap' => ani_forum_cap() ) );
		} elseif ( 'publish' === $old ) {
			ani_points_set( (int) $post->post_author, "topic:$post->ID", 'topic', 0, array( 'note' => 'Свалена тема' ) );
		}
	},
	10,
	3
);

function ani_forum_cap(): array {
	return array( ani_opt( 'forum_day' ), array( 'topic', 'helpful' ), ani_since( 'day' ) );
}

function ani_reply_sync( WP_Comment $reply, ?bool $up = null ): void {
	$user_id = (int) $reply->user_id;
	$id      = (int) $reply->comment_ID;
	$up      = $up ?? 'approved' === wp_get_comment_status( $id );
	if ( ! $user_id ) {
		return;
	}
	if ( $up && get_comment_meta( $id, '_ani_helpful', true ) && ani_old_enough( $user_id ) ) {
		ani_award( $user_id, "helpful:$id", 'helpful', (int) ani_opt( 'helpful' ), array( 'note' => get_the_title( (int) $reply->comment_post_ID ), 'cap' => ani_forum_cap() ) );
	} else {
		ani_points_set( $user_id, "helpful:$id", 'helpful', 0 );
	}
}
add_action(
	'transition_comment_status',
	static function ( string $new, string $old, WP_Comment $comment ): void {
		if ( 'ani_reply' === $comment->comment_type ) {
			ani_reply_sync( $comment, 'approved' === $new );
			if ( 'approved' === $new ) {
				ani_topic_bump( (int) $comment->comment_post_ID );
			}
		}
	},
	10,
	3
);

// WordPress must not answer to the public through its own comment form or mail the author about it.
add_filter( 'comments_open', static fn ( bool $open, int $id ): bool => $open && ( 'ani_topic' !== get_post_type( $id ) || is_admin() ), 10, 2 );
add_filter( 'comment_row_actions', static function ( array $actions, WP_Comment $comment ): array {
	$reports = (array) get_comment_meta( (int) $comment->comment_ID, '_ani_reports', true );
	return array_filter( $reports ) ? array( 'reports' => '<strong style="color:#b32d2e">Докладван от ' . count( array_filter( $reports ) ) . '</strong>' ) + $actions : $actions;
}, 10, 2 );
