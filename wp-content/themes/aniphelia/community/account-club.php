<?php
/**
 * Account: points, rank, badges, Discord, invitation and voting.
 *
 * @package Aniphelia
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- pieces are escaped where they are made.
$ani_me = get_current_user_id();
if ( ani_live( 'points' ) ) :
	$ani_have    = ani_lifetime( $ani_me );
	$ani_rank    = ani_rank( $ani_me );
	$ani_next    = ani_next_rank( $ani_me );
	$ani_waiting = ani_waiting( $ani_me );
	$ani_part    = $ani_next ? ( $ani_have - $ani_rank['min'] ) / max( 1, $ani_next['min'] - $ani_rank['min'] ) : 1;
	?>
	<section class="clubcard" style="--rank:<?php echo esc_attr( $ani_rank['color'] ); ?>">
		<div class="clubcard__top"><?php echo ani_avatar( $ani_me, 64 ); ?><div><strong><?php echo esc_html( ani_nick( $ani_me ) ); ?></strong><?php echo ani_rank_tag( $ani_me ); ?></div><a class="more" href="<?php echo esc_url( ani_member_url( $ani_me ) ); ?>">Моят профил</a></div>
		<p class="clubcard__n"><b><?php echo esc_html( number_format( ani_balance( $ani_me ), 0, ',', ' ' ) ); ?></b> точки <span>= <?php echo esc_html( ani_euro_text( ani_points_euro( ani_balance( $ani_me ) ) ) ); ?> отстъпка</span></p>
		<?php if ( $ani_waiting > 0 ) : ?><p class="muted">Още <?php echo esc_html( ani_points_text( $ani_waiting ) ); ?> чакат да мине срокът за връщане.</p><?php endif; ?>
		<div class="bar" role="img" aria-label="<?php echo esc_attr( $ani_next ? $ani_have . ' от ' . $ani_next['min'] . ' точки до ' . $ani_next['name'] : 'Най-високият ранг' ); ?>"><span style="width:<?php echo esc_attr( (string) round( 100 * min( 1, $ani_part ), 1 ) ); ?>%"></span></div>
		<p class="muted"><?php echo $ani_next ? 'Още ' . esc_html( ani_points_text( $ani_next['min'] - $ani_have ) ) . ' до ' . esc_html( $ani_next['name'] ) . ': ' . esc_html( mb_strtolower( implode( ', ', ani_rank_perks( $ani_next ) ) ) ) . '.' : 'Стигна най-високия ранг.'; ?></p>
	</section>
	<?php
endif;

if ( ani_dc_button() ) :
	$ani_link = ani_discord_of( $ani_me );
	?>
	<section class="panel"><h2>Discord</h2>
	<?php if ( $ani_link ) : ?>
		<p>Свързан като <strong><?php echo esc_html( $ani_link['name'] ); ?></strong>. Рангът ти е и роля в сървъра.</p>
		<?php echo ani_button_form( 'unlink', array(), 'Прекъсни връзката', 'linkbtn', 'Да прекъснем ли връзката с Discord? Ролите ти в сървъра ще изчезнат.' ); ?>
	<?php else : ?>
		<p>Свържи профила си, влез в сървъра и събирай точки и там.<?php echo ani_live( 'points' ) && ani_opt( 'discord_link' ) ? ' За старта получаваш ' . esc_html( ani_points_text( (int) ani_opt( 'discord_link' ) ) ) . '.' : ''; ?></p>
		<p><a class="btn btn--discord" rel="nofollow" href="<?php echo esc_url( ani_dc_login_url() ); ?>">Свържи Discord</a></p>
		<p class="muted">Пазим само Discord номера, името и снимката ти, и кога си писал последно в нашия сървър. Не пазим какво пишеш. Можеш да прекъснеш връзката по всяко време.</p>
	<?php endif; ?>
	</section>
	<?php
endif;

$ani_poll = ani_poll();
if ( $ani_poll ) :
	$ani_can   = ani_can_vote( $ani_poll, $ani_me );
	$ani_voted = get_user_meta( $ani_me, 'ani_vote_' . $ani_poll['id'], true );
	$ani_votes = ani_poll_votes( $ani_poll );
	$ani_all   = max( 1, array_sum( $ani_votes ) );
	?>
	<section class="panel"><h2><?php echo esc_html( $ani_poll['question'] ); ?></h2>
	<?php if ( $ani_can ) : ?>
		<form method="post" class="cform"><?php echo ani_form_fields( 'vote' ); ?>
		<?php foreach ( $ani_poll['options'] as $ani_i => $ani_option ) : ?>
			<label class="vote"><input type="radio" name="choice" value="<?php echo (int) $ani_i; ?>" required<?php checked( '' !== $ani_voted && (int) $ani_voted === $ani_i ); ?>><span><?php echo esc_html( $ani_option ); ?></span><?php echo '' !== $ani_voted ? '<b>' . (int) round( 100 * $ani_votes[ $ani_i ] / $ani_all ) . '%</b>' : ''; ?></label>
		<?php endforeach; ?>
			<button class="btn btn--line"><?php echo '' === $ani_voted ? 'Гласувай' : 'Промени гласа си'; ?></button>
		</form>
	<?php else : ?>
		<p class="muted">Гласуват хората с <?php echo esc_html( ani_rank_by_id( $ani_poll['rank'] )['name'] ?? '' ); ?> и нагоре.</p>
	<?php endif; ?>
	</section>
	<?php
endif;

if ( ani_live( 'points' ) ) :
	if ( ani_live( 'referral' ) ) :
		?>
		<section class="panel"><h2>Покани приятел</h2>
			<p>Получаваш <?php echo esc_html( ani_points_text( (int) ani_opt( 'friend' ) ) ); ?>, когато приятелят ти получи първата си поръчка за поне <?php echo esc_html( ani_euro_text( (float) ani_opt( 'friend_min' ) ) ); ?>.</p>
			<div class="copyrow"><input type="text" readonly value="<?php echo esc_attr( home_url( '/?pokana=' . ani_invite_code( $ani_me ) ) ); ?>" aria-label="Твоята връзка"><button type="button" class="btn btn--line" data-copy>Копирай</button></div>
		</section>
	<?php endif; ?>
	<section class="panel"><h2>Значки</h2><?php echo ani_badge_list( $ani_me, true ); ?></section>
	<section class="panel"><h2>История</h2>
		<ul class="history">
		<?php foreach ( ani_timeline( $ani_me, 40 ) as $ani_row ) : ?>
			<li><span><?php echo esc_html( ani_kind_text( $ani_row->kind ) ); ?><small><?php echo esc_html( $ani_row->note ? $ani_row->note . ' · ' : '' ) . ani_ago( $ani_row->created ); ?><?php echo $ani_row->ready > ani_now() ? ' · готови на ' . esc_html( get_date_from_gmt( $ani_row->ready, 'd.m.Y' ) ) : ''; ?></small></span><b class="<?php echo $ani_row->points > 0 ? 'is-plus' : ''; ?>"><?php echo esc_html( ( $ani_row->points > 0 ? '+' : '−' ) . abs( (int) $ani_row->points ) ); ?></b></li>
		<?php endforeach; ?>
		</ul>
	</section>
	<section class="panel"><h2>Как се събират точки</h2>
		<ul class="ways">
		<?php
		$ani_ways = array(
			array( 'Всеки 1 € от поръчка', ani_opt( 'per_euro' ) * $ani_rank['times'], true ),
			array( 'Първа поръчка', ani_opt( 'first_order' ), true ),
			array( 'Ревю със снимка', ani_opt( 'review' ), ani_live( 'reviews' ) ),
			array( 'Запазен дизайн в студиото', ani_opt( 'design' ), ani_live( 'designs' ) ),
			array( 'Някой купи твой дизайн', ani_opt( 'creator' ), ani_live( 'designs' ) ),
			array( 'Тема във форума', ani_opt( 'topic' ), ani_live( 'forum' ) ),
			array( 'Полезен отговор', ani_opt( 'helpful' ), ani_live( 'forum' ) ),
			array( 'Активност в Discord, до ' . ani_opt( 'discord_day' ) . ' на ден', ani_opt( 'message' ), ani_live( 'discord' ) ),
			array( 'Рожден ден, след първата поръчка', ani_opt( 'birthday' ), true ),
		);
		foreach ( $ani_ways as list( $ani_name, $ani_n, $ani_on ) ) {
			echo $ani_on && $ani_n > 0 ? '<li><span>' . esc_html( $ani_name ) . '</span><b>+' . esc_html( str_replace( '.', ',', (string) $ani_n ) ) . '</b></li>' : '';
		}
		?>
		</ul>
	</section>
	<?php
endif;
