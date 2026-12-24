<?php
/**
 * Public profile of a member.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_id      = ani_view()[2];
$ani_fav     = get_term( (int) get_user_meta( $ani_id, 'ani_favourite', true ), 'ani_anime' );
$ani_designs = ani_live( 'designs' ) ? ani_designs( array( 'user' => $ani_id, 'status' => 'public' ), 8 ) : array();
$ani_topics  = ani_live( 'forum' ) ? get_posts( array( 'post_type' => 'ani_topic', 'author' => $ani_id, 'numberposts' => 5 ) ) : array();
?>
<section class="wrap page page--wide">
	<header class="fan">
		<?php echo ani_avatar( $ani_id, 88 ); ?>
		<div><h1 class="h2"><?php echo esc_html( ani_nick( $ani_id ) ); ?></h1><p><?php echo ani_rank_tag( $ani_id ); ?> <?php echo esc_html( ani_points_text( ani_lifetime( $ani_id ) ) ); ?> общо</p>
		<?php if ( $ani_fav instanceof WP_Term ) : ?><p class="muted">Любимо аниме: <a class="ul" href="<?php echo esc_url( get_term_link( $ani_fav ) ); ?>"><?php echo esc_html( $ani_fav->name ); ?></a></p><?php endif; ?></div>
	</header>
	<?php if ( ! ani_is_public( $ani_id ) ) : ?><p class="muted">Само ти виждаш тази страница, докато не направиш профила си публичен.</p><?php endif; ?>
	<?php echo ani_badge_list( $ani_id ); ?>
	<?php if ( $ani_designs ) : ?><section class="sec"><h2 class="h2">Дизайни</h2><ul class="dgrid"><?php echo implode( '', array_map( 'ani_design_card', $ani_designs ) ); ?></ul></section><?php endif; ?>
	<?php if ( $ani_topics ) : ?><section class="sec"><h2 class="h2">Теми във форума</h2><?php echo ani_topic_list( $ani_topics ); ?></section><?php endif; ?>
</section>
<?php
get_footer();
