<?php
/**
 * One topic with its replies.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
the_post();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_topic  = get_post();
$ani_me     = get_current_user_id();
$ani_staff  = current_user_can( 'ani_moderate' );
$ani_boards = get_the_terms( $ani_topic, 'ani_board' );
$ani_board  = is_array( $ani_boards ) ? $ani_boards[0] : null;
$ani_page   = max( 1, absint( $_GET['str'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ani_query  = array(
	'post_id' => $ani_topic->ID,
	'type'    => 'ani_reply',
	'status'  => 'approve',
);
$ani_total  = (int) get_comments( $ani_query + array( 'count' => true ) );
$ani_pages  = max( 1, (int) ceil( $ani_total / ANI_REPLIES ) );
$ani_list   = get_comments( $ani_query + array( 'number' => ANI_REPLIES, 'offset' => ( $ani_page - 1 ) * ANI_REPLIES, 'orderby' => 'comment_date_gmt', 'order' => 'ASC' ) );
$ani_draft  = WC()->session ? (array) WC()->session->get( 'ani_draft', array() ) : array();

/**
 * One post with its buttons.
 */
$ani_post = static function ( int $author, string $text, string $gmt, array $what, bool $helpful = false, string $extra = '' ) use ( $ani_me, $ani_staff ): string {
	$buttons = $extra;
	if ( $ani_me && $ani_me !== $author ) {
		$buttons .= ani_button_form( 'forum', $what + array( 'what' => 'report' ), 'Докладвай', 'linkbtn', 'Да докладваме ли това на модератор?' );
	}
	if ( $ani_staff || ( $ani_me && $ani_me === $author ) ) {
		$buttons .= ani_button_form( 'forum', $what + array( 'what' => 'delete' ), 'Изтрий', 'linkbtn', 'Да го изтрием ли?' );
	}
	return '<header>' . ani_member( $author, 40 ) . ani_ago( $gmt ) . '</header>' . ( $helpful ? '<p class="mark mark--ok">✓ Полезен отговор</p>' : '' ) . '<div class="post__text">' . ani_forum_text( $text ) . '</div>' . ( $buttons ? '<footer>' . $buttons . '</footer>' : '' );
};
?>
<section class="wrap page forum--topic">
	<nav class="crumbs" aria-label="Път"><a href="<?php echo esc_url( get_post_type_archive_link( 'ani_topic' ) ); ?>">Форум</a><?php if ( $ani_board ) : ?><span>/</span><a href="<?php echo esc_url( get_term_link( $ani_board ) ); ?>"><?php echo esc_html( $ani_board->name ); ?></a><?php endif; ?></nav>
	<h1 class="h2"><?php echo esc_html( get_the_title() ); ?></h1>
	<?php wc_print_notices(); ?>
	<?php if ( 1 === $ani_page ) : ?>
		<?php
		$ani_extra = $ani_staff ? ani_button_form( 'forum', array( 'topic' => $ani_topic->ID, 'what' => 'pin' ), $ani_topic->menu_order ? 'Откачи' : 'Закачи' ) . ani_button_form( 'forum', array( 'topic' => $ani_topic->ID, 'what' => 'lock' ), 'open' === $ani_topic->comment_status ? 'Затвори' : 'Отвори' ) : '';
		?>
		<article class="post post--first"><?php echo $ani_post( (int) $ani_topic->post_author, $ani_topic->post_content, $ani_topic->post_date_gmt, array( 'topic' => $ani_topic->ID ), false, $ani_extra ); ?></article>
	<?php endif; ?>
	<p class="eyebrow"><?php echo esc_html( $ani_total . ( 1 === $ani_total ? ' отговор' : ' отговора' ) ); ?></p>
	<?php
	foreach ( $ani_list as $ani_reply ) {
		$ani_good  = (bool) get_comment_meta( (int) $ani_reply->comment_ID, '_ani_helpful', true );
		$ani_mark  = $ani_me && ( $ani_staff || (int) $ani_topic->post_author === $ani_me ) && (int) $ani_reply->user_id !== $ani_me;
		$ani_extra = $ani_mark ? ani_button_form( 'forum', array( 'reply' => $ani_reply->comment_ID, 'what' => 'helpful' ), $ani_good ? 'Не е полезен' : 'Полезен отговор' ) : '';
		printf( '<article class="post%s" id="o-%d">%s</article>', $ani_good ? ' post--good' : '', (int) $ani_reply->comment_ID, $ani_post( (int) $ani_reply->user_id, $ani_reply->comment_content, $ani_reply->comment_date_gmt, array( 'reply' => $ani_reply->comment_ID ), $ani_good, $ani_extra ) );
	}
	?>
	<div class="pages"><?php echo $ani_pages > 1 ? paginate_links( array( 'base' => add_query_arg( 'str', '%#%', get_permalink() ), 'format' => '', 'current' => $ani_page, 'total' => $ani_pages, 'prev_text' => 'Назад', 'next_text' => 'Напред' ) ) : ''; ?></div>

	<?php if ( 'open' !== $ani_topic->comment_status ) : ?>
		<p class="muted">Темата е затворена за нови отговори.</p>
	<?php elseif ( $ani_me ) : ?>
		<form method="post" class="cform cform--box">
			<?php echo ani_form_fields( 'reply' ); ?><input type="hidden" name="topic" value="<?php echo esc_attr( $ani_topic->ID ); ?>">
			<label>Твоят отговор<textarea name="text" rows="5" minlength="2" maxlength="10000" required><?php echo esc_textarea( $ani_draft['text'] ?? '' ); ?></textarea></label>
			<button class="btn">Отговори</button>
		</form>
	<?php else : ?>
		<?php echo ani_login_note( 'Влез, за да отговориш. Профилът е същият като в магазина.' ); ?>
	<?php endif; ?>
</section>
<?php
get_footer();
