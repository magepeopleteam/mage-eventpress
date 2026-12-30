<?php
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	$event_id = $event_id ?? 0;
	$date     = $date ?? '';
	if ( $event_id > 0 ) {
		$event_mode = MPWEM_Global_Function::get_event_mode( $event_id );
		if ( in_array( $event_mode, array( 'rsvp', 'announcement' ), true ) ) {
			return;
		}
		$date = date('Y-m-d H:i', strtotime($date));
		$show_available_seat = MPWEM_Global_Function::get_post_info( $event_id, 'mep_available_seat', 'on' );
		$total_sold          = MPWEM_Functions::get_total_sold( $event_id, $date );
		$total_ticket        = MPWEM_Functions::get_total_ticket( $event_id, $date );
		$total_reserve       = MPWEM_Functions::get_reserve_ticket( $event_id, $date );
		$temp_count = mep_temp_attendee_count( $event_id, '', $date );
		$total_available     = max( 0, $total_ticket - ($total_sold + $temp_count + $total_reserve ) );
		// An unlimited ticket type leaves no total to count down from.
		$is_unlimited        = MPWEM_Functions::has_unlimited_capacity( $event_id );
		if ( ! $is_unlimited && (int) $total_ticket <= 0 ) {
			return;
		}
		?>
		<div class="mep-default-sidrbar-price-seat">
			<div class="setas-info">
				<div class="total-seats">
					<div><?php esc_html_e( 'Total Seats', 'mage-eventpress' ); ?></div>
					<strong><?php echo $is_unlimited ? esc_html__( 'Unlimited', 'mage-eventpress' ) : esc_html( $total_ticket ); ?></strong>
				</div>
				<?php if ( $show_available_seat == 'on' ) { ?>
					<div class="available-seats">
						<div><?php esc_html_e( 'Available Seats', 'mage-eventpress' ); ?></div>
						<strong><?php echo $is_unlimited ? esc_html__( 'Unlimited', 'mage-eventpress' ) : esc_html( $total_available ); ?></strong>
					</div>
				<?php } ?>
			</div>
		</div>
		<?php
	}

