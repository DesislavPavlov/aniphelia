<?php
/**
 * Gallery of approved designs by members.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_page  = max( 1, absint( $_GET['str'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ani_pages = max( 1, (int) ceil( ani_design_count( 'public' ) / 24 ) );
$ani_list  = ani_designs( array( 'status' => 'public' ), 24, ( $ani_page - 1 ) * 24 );
?>
<section class="wrap page page--wide">
	<header class="club__head"><h1 class="h1">Дизайни от фенове</h1><p class="muted">Направени в студиото от хора като теб.<?php echo ani_live( 'points' ) && ani_opt( 'creator' ) ? ' Авторът получава ' . esc_html( ani_points_text( (int) ani_opt( 'creator' ) ) ) . ' за всяка продадена дреха.' : ''; ?></p></header>
	<?php if ( $ani_list ) : ?>
		<ul class="dgrid"><?php echo implode( '', array_map( 'ani_design_card', $ani_list ) ); ?></ul>
		<div class="pages"><?php echo $ani_pages > 1 ? paginate_links( array( 'base' => home_url( '/dizayni/?str=%#%' ), 'format' => '', 'current' => $ani_page, 'total' => $ani_pages, 'prev_text' => 'Назад', 'next_text' => 'Напред' ) ) : ''; ?></div>
	<?php else : ?>
		<p class="muted">Галерията още е празна.</p>
	<?php endif; ?>
	<p><a class="btn" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">Създай свой дизайн</a></p>
</section>
<?php
get_footer();
