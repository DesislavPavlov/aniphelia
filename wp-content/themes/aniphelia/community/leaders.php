<?php
/**
 * Leaderboard of the members who agreed to be in it.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
$ani_when = 'all' === ( $_GET['za'] ?? '' ) ? 'all' : 'month'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ani_list = ani_leaders( $ani_when );
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
?>
<section class="wrap page">
	<header class="club__head"><h1 class="h1">Класация</h1><p class="muted">Точки от поръчки, ревюта, форума, студиото и Discord.</p></header>
	<nav class="pills" aria-label="Период">
		<a href="<?php echo esc_url( home_url( '/klasatsiya/' ) ); ?>"<?php echo 'month' === $ani_when ? ' aria-current="page"' : ''; ?>>Този месец</a>
		<a href="<?php echo esc_url( home_url( '/klasatsiya/?za=all' ) ); ?>"<?php echo 'all' === $ani_when ? ' aria-current="page"' : ''; ?>>От началото</a>
	</nav>
	<?php if ( $ani_list ) : ?>
		<ol class="leaders">
		<?php foreach ( $ani_list as $ani_i => $ani_row ) : ?>
			<li<?php echo (int) $ani_row->user_id === get_current_user_id() ? ' class="is-me"' : ''; ?>><b><?php echo (int) $ani_i + 1; ?></b><?php echo ani_member( (int) $ani_row->user_id, 40 ); ?><strong><?php echo esc_html( number_format( (int) $ani_row->points, 0, ',', ' ' ) ); ?></strong></li>
		<?php endforeach; ?>
		</ol>
	<?php else : ?>
		<p class="muted">Още няма никого. Бъди първият.</p>
	<?php endif; ?>
	<?php if ( is_user_logged_in() && ! ani_is_public( get_current_user_id() ) ) : ?>
		<p class="muted">Ти не се виждаш тук. <a class="more" href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>">Включи се от профила си</a></p>
	<?php endif; ?>
</section>
<?php
get_footer();
