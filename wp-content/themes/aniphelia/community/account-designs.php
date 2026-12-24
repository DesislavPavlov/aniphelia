<?php
/**
 * Account: designs saved from the studio.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_list = ani_designs( array( 'user' => get_current_user_id() ), 200 );
if ( ! $ani_list ) :
	?>
	<div class="empty"><svg class="empty__art" viewBox="0 0 100 100" aria-hidden="true"><use href="#p-star"/></svg><p class="empty__title">Още нямаш запазени дизайни</p><p>Направи нещо в студиото и натисни „Запази“.</p><a class="btn" href="<?php echo esc_url( ani_page( 'studio' ) ); ?>">Към студиото</a></div>
	<?php
	return;
endif;
$ani_states = array(
	'saved'   => 'Само за теб',
	'waiting' => 'Чака одобрение',
	'public'  => 'В галерията',
	'refused' => 'Не е одобрен',
);
?>
<ul class="mydesigns">
<?php foreach ( $ani_list as $ani_design ) : ?>
	<li>
		<img src="<?php echo esc_url( ani_design_image( $ani_design ) ); ?>" width="120" height="145" alt="" loading="lazy">
		<div>
			<strong><?php echo esc_html( $ani_design->name ); ?></strong>
			<p class="muted"><?php echo esc_html( $ani_states[ $ani_design->status ] ?? '' ); ?><?php echo $ani_design->sold ? ' · продадени: ' . (int) $ani_design->sold : ''; ?><?php echo $ani_design->note ? '<br>' . esc_html( $ani_design->note ) : ''; ?></p>
			<div class="mydesigns__do">
				<a class="linkbtn" href="<?php echo esc_url( add_query_arg( 'dizain', $ani_design->id, ani_page( 'studio' ) ) ); ?>">Отвори в студиото</a>
				<?php if ( 'public' === $ani_design->status ) : ?><a class="linkbtn" href="<?php echo esc_url( home_url( "/dizayni/$ani_design->id/" ) ); ?>">Виж в галерията</a><?php endif; ?>
				<?php echo in_array( $ani_design->status, array( 'public', 'waiting' ), true ) ? ani_button_form( 'design', array( 'id' => $ani_design->id, 'what' => 'hide' ), 'waiting' === $ani_design->status ? 'Оттегли' : 'Свали от галерията' ) : ''; ?>
				<?php echo ani_button_form( 'design', array( 'id' => $ani_design->id, 'what' => 'delete' ), 'Изтрий', 'linkbtn', 'Да изтрием ли този дизайн?' ); ?>
			</div>
			<?php if ( in_array( $ani_design->status, array( 'saved', 'refused' ), true ) ) : ?>
			<details>
				<summary>Предложи го за галерията</summary>
				<form method="post" class="cform"><?php echo ani_form_fields( 'design' ); ?><input type="hidden" name="id" value="<?php echo esc_attr( $ani_design->id ); ?>"><input type="hidden" name="what" value="offer">
					<label>Име на дизайна<input type="text" name="name" minlength="3" maxlength="60" required></label>
					<label class="check"><input type="checkbox" name="agree" value="yes" required><span>Рисунката е моя. Позволявам на Aniphelia да я показва и печата за други клиенти, докато е в галерията.</span></label>
					<p class="muted">Другите виждат прякора ти и готовата дреха, но не и оригиналния файл.</p>
					<button class="btn btn--line">Изпрати за одобрение</button>
				</form>
			</details>
			<?php endif; ?>
		</div>
	</li>
<?php endforeach; ?>
</ul>
