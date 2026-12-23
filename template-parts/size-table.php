<?php
/**
 * Example measurements until the shop has real ones.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

$ani_rows = array(
	'S'   => array( 52, 70, 60 ),
	'M'   => array( 55, 72, 62 ),
	'L'   => array( 58, 74, 64 ),
	'XL'  => array( 61, 76, 65 ),
	'XXL' => array( 64, 78, 66 ),
);
?>
<p class="todo">Мерките са примерни. Реалните предстоят.</p>
<table class="sizes">
	<caption>Мерки на дрехата в сантиметри</caption>
	<thead><tr><th scope="col">Размер</th><th scope="col">Гърди</th><th scope="col">Дължина</th><th scope="col">Ръкав</th></tr></thead>
	<tbody>
	<?php foreach ( $ani_rows as $ani_size => $ani_row ) : ?>
		<tr><th scope="row"><?php echo esc_html( $ani_size ); ?></th><?php foreach ( $ani_row as $ani_cm ) : ?><td><?php echo esc_html( $ani_cm ); ?></td><?php endforeach; ?></tr>
	<?php endforeach; ?>
	</tbody>
</table>
<p><strong>Как да премериш:</strong> сложи любимата си тениска на равно и измери от подмишница до подмишница за гърдите и от рамото до долния ръб за дължината.</p>
