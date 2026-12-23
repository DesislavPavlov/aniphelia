<?php
/**
 * What the 3D design studio will do. The studio itself comes in a later stage.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="wrap page page--wide">
	<div class="studio cut">
		<div class="studio__text">
			<p class="eyebrow">Очаквай скоро</p>
			<h1 class="h1">Aniphelia <em>Studio</em></h1>
			<p>Качваш своята рисунка като PNG, слагаш я върху дреха и я въртиш в 3D, преди да поръчаш. Правим го в момента.</p>
			<ol class="steps">
				<li><strong>Избери дреха</strong> модел, цвят, размер</li>
				<li><strong>Качи PNG</strong> прозрачността се запазва</li>
				<li><strong>Нагласи в 3D</strong> върти, мести, увеличавай</li>
				<li><strong>Поръчай</strong> и я облечи</li>
			</ol>
			<a class="btn" href="<?php echo esc_url( ani_shop( array( 'dizain' => 1 ) ) ); ?>">Дрехи, които ще можеш да персонализираш</a>
		</div>
		<div class="studio__art"><?php echo ani_garment( 'tee', 'blank', '#e9e7f2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	</div>
</section>
<?php
get_footer();
