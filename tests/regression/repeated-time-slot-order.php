<?php
/**
 * Regression test: a repeated (everyday) event lists its time slots by start time.
 *
 * Slots are saved in the order they are typed in the admin. An event whose 6 pm slot
 * was entered before its 2 pm slot used to show "6 pm, 2 pm" on the event page, in
 * the time dropdown and in the Event Schedule list, and pre-selected 6 pm.
 *
 * Run with:
 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/repeated-time-slot-order.php
 *
 * @package mage-eventpress
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	die( 'Run this through WP-CLI.' );
}
if ( ! class_exists( 'MPWEM_Functions' ) ) {
	WP_CLI::error( 'Event Booking Manager for WooCommerce must be active.' );
}

$results = array();
$check   = function ( $name, $pass, $detail = '' ) use ( &$results ) {
	$results[] = (bool) $pass;
	WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
};
$starts = function ( $times ) {
	return implode( ',', array_map( function ( $t ) {
		return is_array( $t ) && isset( $t['start']['time'] ) ? $t['start']['time'] : '?';
	}, (array) $times ) );
};

$event_ids = array();
$filter    = null;
try {
	$day  = gmdate( 'Y-m-d', strtotime( '+30 days', current_time( 'timestamp' ) ) );
	$base = array(
		'mep_enable_recurring'    => 'everyday',
		'mep_reg_status'          => 'on',
		'event_start_date'        => $day,
		'event_start_time'        => '09:00',
		'event_end_date'          => $day,
		'event_end_time'          => '22:00',
		'event_start_datetime'    => "$day 09:00:00",
		'event_end_datetime'      => "$day 22:00:00",
		'mep_repeated_periods'    => 1,
		'mep_disable_ticket_time' => 'yes',
	);

	// 1. Global slots entered later-first.
	$event_ids[] = $global_id = wp_insert_post( array(
		'post_type'   => 'mep_events',
		'post_status' => 'publish',
		'post_title'  => 'ZZ Repeated Slot Order Global',
		'meta_input'  => $base + array(
			'mep_ticket_times_global' => array(
				array( 'mep_ticket_time_name' => 'Evening', 'mep_ticket_time' => '18:00' ),
				array( 'mep_ticket_time_name' => 'Afternoon', 'mep_ticket_time' => '14:00' ),
				array( 'mep_ticket_time_name' => 'Morning', 'mep_ticket_time' => '10:30' ),
			),
		),
	) );
	$all_dates = MPWEM_Functions::get_dates( $global_id );
	$times     = MPWEM_Functions::get_times( $global_id, $all_dates, $day );
	$check( 'get_times orders global slots by start', '10:30,14:00,18:00' === $starts( $times ), $starts( $times ) );
	$check( 'labels travel with their slot', 'Morning' === ( $times[0]['start']['label'] ?? '' ) && 'Evening' === ( $times[2]['start']['label'] ?? '' ) );
	$all_times = MPWEM_Functions::get_all_times( $global_id, $day );
	$check( 'get_all_times orders global slots by start', '10:30,14:00,18:00' === $starts( $all_times ), $starts( $all_times ) );
	$upcoming = MPWEM_Functions::get_upcoming_date_time( $global_id, $all_dates, $times );
	$check( 'next session is the earliest slot', 0 === strpos( (string) $upcoming, "$day 10:30" ), (string) $upcoming );
	$check( 'saved slot meta is left untouched', '18:00' === get_post_meta( $global_id, 'mep_ticket_times_global', true )[0]['mep_ticket_time'] );

	// 2. Day-specific slots and special-date slots are ordered too.
	$day_key     = strtolower( gmdate( 'D', strtotime( $day ) ) );
	$event_ids[] = $day_id = wp_insert_post( array(
		'post_type'   => 'mep_events',
		'post_status' => 'publish',
		'post_title'  => 'ZZ Repeated Slot Order Day',
		'meta_input'  => $base + array(
			'mep_ticket_times_' . $day_key => array(
				array( 'mep_ticket_time_name' => '', 'mep_ticket_time' => '20:00' ),
				array( 'mep_ticket_time_name' => '', 'mep_ticket_time' => '09:15' ),
			),
		),
	) );
	$times = MPWEM_Functions::get_times( $day_id, MPWEM_Functions::get_dates( $day_id ), $day );
	$check( 'weekday slots ordered by start', '09:15,20:00' === $starts( $times ), $starts( $times ) );

	$event_ids[] = $special_id = wp_insert_post( array(
		'post_type'   => 'mep_events',
		'post_status' => 'publish',
		'post_title'  => 'ZZ Repeated Slot Order Special',
		'meta_input'  => $base + array(
			'mep_special_date_info' => array(
				array(
					'date_label' => 'Special',
					'start_date' => $day,
					'end_date'   => $day,
					'time'       => array(
						array( 'mep_ticket_time_name' => 'Late', 'mep_ticket_time' => '21:00' ),
						array( 'mep_ticket_time_name' => 'Early', 'mep_ticket_time' => '11:00' ),
					),
				),
			),
		),
	) );
	$times = MPWEM_Functions::get_times( $special_id, MPWEM_Functions::get_dates( $special_id ), $day );
	$check( 'special-date slots ordered by start', '11:00,21:00' === $starts( $times ), $starts( $times ) );

	// 3. Slots an add-on adds through mpwem_repeated_event_times are ordered as well.
	$filter = function ( $times, $event_id ) use ( $global_id ) {
		if ( (int) $event_id === (int) $global_id ) {
			$times[] = array( 'start' => array( 'label' => 'Added', 'time' => '12:00' ) );
		}
		return $times;
	};
	add_filter( 'mpwem_repeated_event_times', $filter, 99, 2 );
	$times = MPWEM_Functions::get_times( $global_id, MPWEM_Functions::get_dates( $global_id ), $day );
	$check( 'add-on slots are sorted in', '10:30,12:00,14:00,18:00' === $starts( $times ), $starts( $times ) );
	remove_filter( 'mpwem_repeated_event_times', $filter, 99 );
	$filter = null;

	// 4. Equal or unreadable starts keep their saved order; unreadable go last.
	$sorter = new ReflectionMethod( 'MPWEM_Functions', 'sort_times_by_start' );
	$sorter->setAccessible( true );
	$mixed = $sorter->invoke( null, array(
		array( 'start' => array( 'label' => 'B', 'time' => 'nonsense' ) ),
		array( 'start' => array( 'label' => 'X', 'time' => '15:00' ) ),
		array( 'start' => array( 'label' => 'Y', 'time' => '15:00' ) ),
		array( 'start' => array( 'label' => 'A', 'time' => '' ) ),
		array( 'start' => array( 'label' => 'E', 'time' => '08:00' ) ),
	), $day );
	$labels = implode( ',', array_map( function ( $t ) { return $t['start']['label']; }, $mixed ) );
	$check( 'stable for ties and unreadable starts', 'E,X,Y,B,A' === $labels, $labels );
	$check( 'non-array input passes through', '' === $sorter->invoke( null, '', $day ) );

	// 5. The event page lists and pre-selects the earliest slot first.
	$GLOBALS['post'] = get_post( $global_id );
	setup_postdata( $GLOBALS['post'] );
	$event_id = $global_id;
	ob_start();
	include MPWEM_PLUGIN_DIR . '/templates/layout/date_select.php';
	$html = ob_get_clean();
	wp_reset_postdata();
	preg_match( '/<select[^>]*name="mpwem_time"[^>]*>(.*?)<\/select>/s', $html, $m );
	preg_match_all( '/<option value="([^"]*)"([^>]*)>/', $m[1] ?? '', $opts );
	$values = isset( $opts[1] ) ? array_map( function ( $v ) { return substr( $v, -5 ); }, $opts[1] ) : array();
	$check( 'time dropdown lists 10:30, 14:00, 18:00', '10:30,14:00,18:00' === implode( ',', $values ), implode( ',', $values ) );
	$selected = '';
	foreach ( (array) ( $opts[2] ?? array() ) as $i => $attrs ) {
		if ( false !== strpos( $attrs, 'selected' ) ) {
			$selected = $values[ $i ];
		}
	}
	$check( 'time dropdown pre-selects 10:30', '10:30' === $selected, $selected );
} finally {
	if ( $filter ) {
		remove_filter( 'mpwem_repeated_event_times', $filter, 99 );
	}
	foreach ( $event_ids as $id ) {
		if ( $id ) {
			wp_delete_post( $id, true );
		}
	}
}

$passed = count( array_filter( $results ) );
$total  = count( $results );
if ( $passed === $total ) {
	WP_CLI::success( "$passed/$total checks passed." );
} else {
	WP_CLI::error( "$passed/$total checks passed." );
}
