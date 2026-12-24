<?php
/**
 * One board: its topics, a form for a new one, and products of the same anime.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
global $wp_query;
$ani_board  = get_queried_object();
$ani_anime  = get_term( (int) get_term_meta( $ani_board->term_id, 'ani_anime', true ), 'ani_anime' );
$ani_anime  = $ani_anime instanceof WP_Term ? $ani_anime : null;
$ani_draft  = WC()->session ? (array) WC()->session->get( 'ani_draft', array() ) : array();
$ani_topics = ani_topic_list( $wp_query->posts, false );
?>
<section class="wrap page page--wide">
	<nav class="crumbs" aria-label="Път"><a href="<?php echo esc_url( get_post_type_archive_link( 'ani_topic' ) ); ?>">Форум</a><span>/</span><span><?php echo esc_html( $ani_board->name ); ?></span></nav>
	<header class="club__head"><h1 class="h1"><?php echo esc_html( $ani_board->name ); ?></h1><p class="muted"><?php echo esc_html( $ani_board->description ); ?></p></header>
	<?php wc_print_notices(); ?>
	<?php echo $ani_topics ? $ani_topics : '<p class="muted">Още няма теми тук. Започни първата.</p>'; ?>
	<div class="pages"><?php echo paginate_links( array( 'prev_text' => 'Назад', 'next_text' => 'Напред' ) ); ?></div>

	<?php if ( $ani_board->parent ) : ?>
		<?php if ( is_user_logged_in() ) : ?>
		<details class="cform--box" id="nova"<?php echo $ani_draft ? ' open' : ''; ?>>
			<summary class="btn">Нова тема</summary>
			<form method="post" class="cform">
				<?php echo ani_form_fields( 'topic' ); ?><input type="hidden" name="board" value="<?php echo esc_attr( $ani_board->term_id ); ?>">
				<label>Заглавие<input type="text" name="title" minlength="5" maxlength="120" required value="<?php echo esc_attr( $ani_draft['title'] ?? '' ); ?>"></label>
				<label>Текст<textarea name="text" rows="7" minlength="20" maxlength="10000" required><?php echo esc_textarea( $ani_draft['text'] ?? '' ); ?></textarea></label>
				<p class="muted">Пишеш като <?php echo esc_html( ani_nick( get_current_user_id() ) ); ?>. <a href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>">Смени прякора</a></p>
				<button class="btn">Публикувай</button>
			</form>
		</details>
		<?php else : ?>
			<?php echo ani_login_note( 'Влез, за да започнеш тема. Профилът е същият като в магазина.' ); ?>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	$ani_products = $ani_anime ? wc_get_products( array( 'limit' => 4, 'status' => 'publish', 'visibility' => 'catalog', 'tax_query' => array( array( 'taxonomy' => 'ani_anime', 'terms' => $ani_anime->term_id ) ) ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( $ani_products ) :
		?>
		<section class="sec" aria-labelledby="pr-h">
			<div class="sec__head"><h2 class="h2" id="pr-h">Дрехи <?php echo esc_html( $ani_anime->name ); ?></h2><a class="more" href="<?php echo esc_url( get_term_link( $ani_anime ) ); ?>">Виж всички</a></div>
			<div class="grid"><?php echo ani_cards( $ani_products ); ?></div>
		</section>
	<?php endif; ?>
</section>
<?php
get_footer();
