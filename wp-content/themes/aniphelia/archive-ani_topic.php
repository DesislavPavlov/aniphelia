<?php
/**
 * Forum home: boards in groups and the latest topics.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
?>
<section class="wrap page page--wide">
	<header class="club__head"><h1 class="h1">Форум</h1><p class="muted">Говорим за аниме, дрехи и дизайни.</p></header>
	<?php wc_print_notices(); ?>
	<div class="forum">
		<div class="forum__main">
		<?php foreach ( ani_board_groups() as list( $ani_group, $ani_boards ) ) : ?>
			<h2 class="eyebrow"><?php echo esc_html( $ani_group->name ); ?></h2>
			<ul class="boards">
			<?php
			foreach ( $ani_boards as $ani_board ) :
				$ani_anime = get_term( (int) get_term_meta( $ani_board->term_id, 'ani_anime', true ), 'ani_anime' );
				$ani_print = $ani_anime instanceof WP_Term ? ani_anime_print( $ani_anime->slug ) : 'lantern';
				?>
				<li><a href="<?php echo esc_url( get_term_link( $ani_board ) ); ?>">
					<span class="boards__art <?php echo $ani_anime instanceof WP_Term ? 'anime--' . esc_attr( $ani_anime->slug ) : ''; ?>"><svg viewBox="0 0 100 100" aria-hidden="true"><use href="#p-<?php echo esc_attr( $ani_print ); ?>"/></svg></span>
					<span><strong><?php echo esc_html( $ani_board->name ); ?></strong><span class="muted"><?php echo esc_html( $ani_board->description ); ?></span></span>
					<span class="topic__n"><b><?php echo (int) $ani_board->count; ?></b><span class="sr"> теми</span></span>
				</a></li>
			<?php endforeach; ?>
			</ul>
		<?php endforeach; ?>
		</div>
		<aside class="forum__side">
			<h2 class="eyebrow">Последно</h2>
			<?php $ani_latest = ani_topic_list( ani_topics( 0, 8 ) ); ?>
			<?php echo $ani_latest ? $ani_latest : '<p class="muted">Още няма теми. Избери раздел и започни първата.</p>'; ?>
		</aside>
	</div>
</section>
<?php
get_footer();
