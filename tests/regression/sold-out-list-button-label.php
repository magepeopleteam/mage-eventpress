<?php
/**
 * Regression test: sold-out bookable events must display "Sold Out" instead of
 * "Book" / "Book Now" on the event-list card CTA and hover overlay.
 *
 * Run with:
 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/sold-out-list-button-label.php
 *
 * @package mage-eventpress
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	die( 'Run this through WP-CLI.' );
}
if ( ! class_exists( 'MPWEM_Global_Function' ) ) {
	WP_CLI::error( 'Event Booking Manager for WooCommerce must be active.' );
}

$results = array();
$check   = function ( $name, $pass, $detail = '' ) use ( &$results ) {
	$results[] = (bool) $pass;
	WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
};

$created_ids       = array();
$orig_general_opts = get_option( 'general_setting_sec', null );
try {
	$day = gmdate( 'Y-m-d', strtotime( '+30 days' ) );

	$make_event = function ( $title, $meta ) use ( &$created_ids, $day ) {
		$defaults = array(
			'mep_enable_recurring' => 'no',
			'mep_reg_status'       => 'on',
			'event_start_date'     => $day,
			'event_start_time'     => '10:00',
			'event_end_date'       => $day,
			'event_end_time'       => '12:00',
			'event_start_datetime' => "$day 10:00:00",
			'event_end_datetime'   => "$day 12:00:00",
		);
		$id = wp_insert_post( array(
			'post_type'   => 'mep_events',
			'post_status' => 'publish',
			'post_title'  => $title,
			'meta_input'  => array_merge( $defaults, $meta ),
		) );
		if ( $id && ! is_wp_error( $id ) ) {
			$created_ids[] = $id;
		}
		return $id;
	};

	// 1. Available seats -> Book
	$available_id = $make_event( 'ZZ Available Event', array(
		'mep_event_ticket_type' => array(
			array( 'option_name_t' => 'Standard', 'option_price_t' => '49', 'option_qty_t' => '10', 'option_rsv_t' => '2', 'option_qty_t_unlimited' => 'no' ),
		),
	) );
	$check( 'available event is not sold out', ! MPWEM_Global_Function::is_sold_out_event( $available_id ) );
	$check( 'available event CTA is Book', 'Book' === MPWEM_Global_Function::get_list_button_label( $available_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $available_id ) );

	// 2. Sold out via ticket reserve == capacity -> Sold Out
	$sold_out_id = $make_event( 'ZZ Sold Out Ticket Event', array(
		'mep_event_ticket_type' => array(
			array( 'option_name_t' => 'Standard', 'option_price_t' => '49', 'option_qty_t' => '8', 'option_rsv_t' => '8', 'option_qty_t_unlimited' => 'no' ),
		),
	) );
	$check( 'sold-out ticket event is_sold_out_event', MPWEM_Global_Function::is_sold_out_event( $sold_out_id ) );
	$check( 'sold-out ticket event CTA is Sold Out', 'Sold Out' === MPWEM_Global_Function::get_list_button_label( $sold_out_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $sold_out_id ) );

	// 3. Sold out via Global Quantity -> Sold Out
	$gq_sold_out_id = $make_event( 'ZZ Sold Out Global Qty Event', array(
		'enable_global_qty'     => 'on',
		'mep_gq_total_seat'     => '8',
		'mep_gq_total_resv_seat'=> '8',
		'mep_event_ticket_type' => array(
			array( 'option_name_t' => 'Eine Person', 'option_price_t' => '49', 'option_qty_t' => '12', 'option_rsv_t' => '0', 'option_qty_t_unlimited' => 'no' ),
		),
	) );
	$check( 'global-qty sold-out event is_sold_out_event', MPWEM_Global_Function::is_sold_out_event( $gq_sold_out_id ) );
	$check( 'global-qty sold-out event CTA is Sold Out', 'Sold Out' === MPWEM_Global_Function::get_list_button_label( $gq_sold_out_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $gq_sold_out_id ) );

	// 4. Unlimited ticket (with global unlimited setting enabled) -> Book
	$opts = is_array( $orig_general_opts ) ? $orig_general_opts : array();
	$opts['mep_enable_unlimited_ticket'] = 'yes';
	update_option( 'general_setting_sec', $opts );
	$unlimited_id = $make_event( 'ZZ Unlimited Event', array(
		'mep_event_ticket_type' => array(
			array( 'option_name_t' => 'Unlimited', 'option_price_t' => '10', 'option_qty_t' => '0', 'option_rsv_t' => '0', 'option_qty_t_unlimited' => 'yes' ),
		),
	) );
	$check( 'unlimited event is not sold out', ! MPWEM_Global_Function::is_sold_out_event( $unlimited_id ) );
	$check( 'unlimited event CTA is Book', 'Book' === MPWEM_Global_Function::get_list_button_label( $unlimited_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $unlimited_id ) );

	// 5. Cancelled event with 0 seats -> View More
	$cancelled_id = $make_event( 'ZZ Cancelled Event', array(
		'mep_event_cancelled'   => 'yes',
		'mep_event_ticket_type' => array(
			array( 'option_name_t' => 'Standard', 'option_price_t' => '49', 'option_qty_t' => '8', 'option_rsv_t' => '8', 'option_qty_t_unlimited' => 'no' ),
		),
	) );
	$check( 'cancelled event is not sold out', ! MPWEM_Global_Function::is_sold_out_event( $cancelled_id ) );
	$check( 'cancelled event CTA is View More', 'View More' === MPWEM_Global_Function::get_list_button_label( $cancelled_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $cancelled_id ) );

	// 6. Listing-only event -> View More
	$off_id = $make_event( 'ZZ Listing Only Event', array(
		'mep_reg_status' => 'off',
	) );
	$check( 'listing-only event CTA is View More', 'View More' === MPWEM_Global_Function::get_list_button_label( $off_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $off_id ) );

	// 7. RSVP event with no ticket types -> Book
	$rsvp_id = $make_event( 'ZZ RSVP Event', array(
		'mep_reg_status' => 'rsvp',
	) );
	$check( 'rsvp event is not sold out', ! MPWEM_Global_Function::is_sold_out_event( $rsvp_id ) );
	$check( 'rsvp event CTA is Book', 'Book' === MPWEM_Global_Function::get_list_button_label( $rsvp_id ), 'got=' . MPWEM_Global_Function::get_list_button_label( $rsvp_id ) );

	// 8. list_hover() renders Sold Out for sold-out event and Book Now for available event
	$hooks = new MPWEM_Hooks();
	ob_start();
	$hooks->list_hover( array( 'event_id' => $gq_sold_out_id, 'event_list_setting_sec' => array( 'mep_hide_event_hover_btn' => 'yes' ) ) );
	$hover_sold_out = ob_get_clean();
	$check( 'list_hover shows Sold Out when sold out', false !== strpos( $hover_sold_out, '>Sold Out<' ) );

	ob_start();
	$hooks->list_hover( array( 'event_id' => $available_id, 'event_list_setting_sec' => array( 'mep_hide_event_hover_btn' => 'yes' ) ) );
	$hover_available = ob_get_clean();
	$check( 'list_hover shows Book Now when available', false !== strpos( $hover_available, '>Book Now<' ) );
} finally {
	if ( null === $orig_general_opts ) {
		delete_option( 'general_setting_sec' );
	} else {
		update_option( 'general_setting_sec', $orig_general_opts );
	}
	foreach ( $created_ids as $id ) {
		wp_delete_post( $id, true );
	}
}

$passed = count( array_filter( $results ) );
$total  = count( $results );
WP_CLI::log( sprintf( 'Summary: %d/%d checks passed.', $passed, $total ) );
if ( $passed !== $total ) {
	WP_CLI::error( 'Sold-out list button label regression checks failed.' );
}
