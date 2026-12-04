<?php
	/**
	 * Regression tests: per-ticket sale periods (Sale Starts / Sale Ends, "Early Bird").
	 *
	 * - The Modern editor has no Early Bird switch, so it derives the event-level
	 *   mep_enable_early_bird_status from the ticket dates when the event is saved.
	 * - A blank Sale Starts / Sale Ends (saved as ' ') sets no limit. The booking calendar
	 *   reads the raw rows, and strtotime( ' ' ) is "now", so it dropped a ticket with no
	 *   Sale Ends (sites ahead of UTC) or no Sale Starts (sites behind it).
	 * - A ticket outside its sale period cannot be booked: not from a hand-made add to
	 *   cart, not by keeping it in the cart past its Sale Ends, not through the native
	 *   checkout. With the switch off, dates are still ignored (PR #703).
	 *
	 * Run explicitly through WP-CLI:
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/ticket-sale-period.php allow-production
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI: wp eval-file ' . basename( __FILE__ ) );
	}
	if ( ! function_exists( 'WC' ) || ! class_exists( 'MPWEM_Woocommerce' ) || ! class_exists( 'MPWEM_Event_Edit_Page' ) ) {
		WP_CLI::error( 'WooCommerce and Event Booking Manager for WooCommerce must both be active.' );
	}
	$mep_tsp_args = isset( $args ) && is_array( $args ) ? $args : array();
	if ( 'production' === wp_get_environment_type() && ! in_array( 'allow-production', $mep_tsp_args, true ) ) {
		WP_CLI::error( 'This site reports a production environment. Run these tests on a test site, or pass allow-production to override.' );
	}

	final class MEP_TSP_Run {
		public static $results = array();
		public static $events  = array();

		public static function check( $name, $pass, $detail = '' ) {
			self::$results[] = (bool) $pass;
			WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, $detail ? ' - ' . $detail : '' ) );
		}
	}

	/** A ticket type row. $start / $end are 'Y-m-d H:i', '' or the legacy ' '. */
	function mep_tsp_ticket( $name, $price, $start = ' ', $end = ' ' ) {
		return array(
			'option_name_t'            => $name,
			'option_details_t'         => '',
			'option_price_t'           => $price,
			'option_qty_t'             => 10,
			'option_rsv_t'             => 0,
			'option_default_qty_t'     => 0,
			'option_qty_t_type'        => 'inputbox',
			'option_ticket_enable'     => 'yes',
			'option_ticket_mode_t'     => 'inperson',
			'option_sale_start_date'   => trim( substr( $start, 0, 10 ) ),
			'option_sale_start_time'   => trim( substr( $start, 11, 5 ) ),
			'option_sale_start_date_t' => $start,
			'option_sale_end_date'     => trim( substr( $end, 0, 10 ) ),
			'option_sale_end_time'     => trim( substr( $end, 11, 5 ) ),
			'option_sale_end_date_t'   => $end,
		);
	}

	function mep_tsp_event( $title, $tickets, $switch_on ) {
		$day  = gmdate( 'Y-m-d', strtotime( '+40 days' ) );
		$meta = array(
			'mep_reg_status'               => 'on',
			'mep_enable_recurring'         => 'no',
			'event_start_date'             => $day,
			'event_start_time'             => '09:00',
			'event_end_date'               => $day,
			'event_end_time'               => '17:00',
			'event_start_datetime'         => "$day 09:00:00",
			'event_end_datetime'           => "$day 17:00:00",
			'event_expire_datetime'        => "$day 17:00:00",
			'event_upcoming_datetime'      => "$day 09:00:00",
			'mep_available_seat'           => 'on',
			'mep_enable_early_bird_status' => $switch_on ? 'on' : 'off',
			'mep_event_ticket_type'        => $tickets,
		);
		$event_id = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => $title, 'meta_input' => $meta ) );
		$product_id = (int) get_post_meta( $event_id, 'link_wc_product', true );
		if ( ( ! $product_id || 'product' !== get_post_type( $product_id ) ) && class_exists( 'MPWEM_Hidden_Product' ) ) {
			MPWEM_Hidden_Product::create_hidden_wc_product( $event_id, $title );
			$product_id = (int) get_post_meta( $event_id, 'link_wc_product', true );
		}
		MEP_TSP_Run::$events[] = array( 'event_id' => $event_id, 'product_id' => $product_id );

		return array( 'event_id' => $event_id, 'product_id' => $product_id, 'date' => "$day 09:00" );
	}

	/** What the event page offers per ticket: on_sale, available_on, sale_closed or hidden. */
	function mep_tsp_page( $fixture ) {
		wp_cache_flush();
		$html  = do_shortcode( '[event-add-cart-section event="' . (int) $fixture['event_id'] . '"]' );
		$state = array();
		foreach ( get_post_meta( $fixture['event_id'], 'mep_event_ticket_type', true ) as $ticket ) {
			$state[ $ticket['option_name_t'] ] = 'hidden';
		}
		if ( preg_match_all( '#<div class="mep_ticket_item">(.*?)<div class="ticket-price">#s', $html, $rows ) ) {
			foreach ( $rows[1] as $row ) {
				if ( ! preg_match( "#name='option_name\[\]' value='([^']*)'#", $row, $name ) ) {
					continue;
				}
				if ( false !== strpos( $row, 'Available On' ) ) {
					$state[ $name[1] ] = 'available_on';
				} elseif ( false !== strpos( $row, 'Sale close On' ) ) {
					$state[ $name[1] ] = 'sale_closed';
				} else {
					$state[ $name[1] ] = 'on_sale';
				}
			}
		}

		return $state;
	}

	function mep_tsp_add( $fixture, $ticket ) {
		WC()->cart->empty_cart();
		wc_clear_notices();
		$_POST = $_REQUEST = array(
			'option_name'          => array( $ticket ),
			'option_qty'           => array( 1 ),
			'max_qty'              => array( 10 ),
			'mep_event_start_date' => array( $fixture['date'] ),
		);
		$added = false;
		try {
			$added = (bool) WC()->cart->add_to_cart( $fixture['product_id'], 1 );
		} catch ( Exception $e ) {
			wc_add_notice( $e->getMessage(), 'error' );
		}
		$_POST = $_REQUEST = array();

		return array( 'added' => $added, 'notices' => wp_json_encode( wc_get_notices( 'error' ) ) );
	}

	/** Native checkout handler, in process: its wp_send_json_* reply, decoded. */
	function mep_tsp_native( $fixture, $ticket ) {
		$_POST = $_REQUEST = array(
			'nonce'           => wp_create_nonce( 'mep_native_checkout_nonce' ),
			'event_id'        => $fixture['event_id'],
			'event_date'      => $fixture['date'],
			'billing_name'    => 'Sale Period Guest',
			'billing_email'   => 'sale-period@example.com',
			'billing_phone'   => '5550100',
			'ticket_data'     => wp_json_encode( array( array( 'ticket_name' => $ticket, 'ticket_qty' => 1 ) ) ),
			'attendee_fields' => '',
			'payment_method'  => '',
		);
		$die = function () {
			return function () {
				throw new RuntimeException( 'mep_tsp_die' );
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			( new ReflectionClass( 'MEP_Pro_Native_Checkout' ) )->newInstanceWithoutConstructor()->process_checkout();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		$out = ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $die );
		$_POST = $_REQUEST = array();
		$json  = json_decode( (string) $out, true );

		return array(
			'success' => is_array( $json ) && ! empty( $json['success'] ),
			'message' => is_array( $json ) && isset( $json['data']['message'] ) ? (string) $json['data']['message'] : substr( (string) $out, 0, 160 ),
		);
	}

	$mep_tsp_tz = get_option( 'timezone_string' );
	$mep_tsp_gmt = get_option( 'gmt_offset' );
	try {
		// A site ahead of UTC, like the Australian site that reported this.
		update_option( 'timezone_string', 'Australia/Sydney' );
		wp_set_current_user( 0 );
		wc_load_cart();

		$fmt  = 'Y-m-d H:i';
		$now  = current_time( 'timestamp' );
		$past = date( $fmt, $now - 10 * DAY_IN_SECONDS );
		$hour = date( $fmt, $now - HOUR_IN_SECONDS );
		$soon = date( $fmt, $now + 5 * DAY_IN_SECONDS );

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Reading saved sale dates' );
		// ---------------------------------------------------------------------
		$read = function ( $value ) {
			return method_exists( 'MPWEM_Functions', 'get_ticket_sale_datetime' ) ? MPWEM_Functions::get_ticket_sale_datetime( array( 'option_sale_end_date_t' => $value ), 'end' ) : null;
		};
		$derive = function ( $post ) {
			return method_exists( 'MPWEM_Event_Edit_Page', 'posted_tickets_have_sale_dates' ) ? MPWEM_Event_Edit_Page::posted_tickets_have_sale_dates( $post ) : null;
		};
		MEP_TSP_Run::check( "' ' (no date, as saved) is no limit", '' === $read( ' ' ) );
		MEP_TSP_Run::check( "'' is no limit", '' === $read( '' ) );
		MEP_TSP_Run::check( 'a date and time are kept', '2027-01-15 17:00' === $read( '2027-01-15 17:00' ) );
		MEP_TSP_Run::check( 'unparseable text is no limit', '' === $read( 'not a date' ) );

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Modern editor: the switch follows the ticket dates' );
		// ---------------------------------------------------------------------
		$posted = function ( $start_dates, $end_dates, $names = array( 'Early Bird', 'General', '' ), $prices = array( '30', '50', '' ) ) {
			return array( 'option_name_t' => $names, 'option_price_t' => $prices, 'option_sale_start_date' => $start_dates, 'option_sale_end_date' => $end_dates, 'option_sale_start_time' => array( '09:00', '', '' ) );
		};
		MEP_TSP_Run::check( 'no ticket dates: switch off', false === $derive( $posted( array( '', '', '' ), array( '', '', '' ) ) ) );
		MEP_TSP_Run::check( 'one ticket with a Sale Ends: switch on', true === $derive( $posted( array( '', '', '' ), array( '2027-01-15', '', '' ) ) ) );
		MEP_TSP_Run::check( 'one ticket with a Sale Starts: switch on', true === $derive( $posted( array( '', '2027-01-15', '' ), array( '', '', '' ) ) ) );
		MEP_TSP_Run::check( 'a date on the blank template row is ignored', false === $derive( $posted( array( '', '', '2027-01-15' ), array( '', '', '' ) ) ) );
		MEP_TSP_Run::check( 'a time without a date does not switch it on', false === $derive( $posted( array( '', '', '' ), array( '', '', '' ) ) ) );
		MEP_TSP_Run::check( 'malformed (non-array) date fields are ignored', false === $derive( array( 'option_name_t' => array( 'A' ), 'option_price_t' => array( '1' ), 'option_sale_start_date' => '2027-01-15', 'option_sale_end_date' => array( array( 'x' ) ) ) ) );

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Event page: Early Bird open now, General opens when it closes' );
		// ---------------------------------------------------------------------
		$open = mep_tsp_event( 'TSP open early bird', array(
			mep_tsp_ticket( 'Early Bird', 30, $past, $soon ),
			mep_tsp_ticket( 'General', 50, $soon, ' ' ),
			mep_tsp_ticket( 'Door', 60 ),
		), true );
		$page = mep_tsp_page( $open );
		MEP_TSP_Run::check( 'Early Bird is on sale inside its window', 'on_sale' === $page['Early Bird'], wp_json_encode( $page ) );
		MEP_TSP_Run::check( 'General shows "Available On" before its Sale Starts', 'available_on' === $page['General'] );
		MEP_TSP_Run::check( 'a ticket with no sale dates is on sale (not "Sale close On")', 'on_sale' === $page['Door'] );

		$closed = mep_tsp_event( 'TSP closed early bird', array(
			mep_tsp_ticket( 'Early Bird', 30, $past, $hour ),
			mep_tsp_ticket( 'General', 50, $hour, ' ' ),
		), true );
		$page = mep_tsp_page( $closed );
		MEP_TSP_Run::check( 'Early Bird is off the page once its Sale Ends has passed', in_array( $page['Early Bird'], array( 'hidden', 'sale_closed' ), true ), wp_json_encode( $page ) );
		MEP_TSP_Run::check( 'General with a Sale Starts and no Sale Ends is on sale after it opens', 'on_sale' === $page['General'] );

		$off = mep_tsp_event( 'TSP switch off', array(
			mep_tsp_ticket( 'Early Bird', 30, $past, $hour ),
			mep_tsp_ticket( 'General', 50, $soon, ' ' ),
		), false );
		$page = mep_tsp_page( $off );
		MEP_TSP_Run::check( 'switch off: dates are ignored (PR #703), both on sale', 'on_sale' === $page['Early Bird'] && 'on_sale' === $page['General'], wp_json_encode( $page ) );

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Booking calendar (reads the raw saved rows, blank dates as \' \')' );
		// ---------------------------------------------------------------------
		if ( class_exists( 'MPWEM_Calendar_Ajax' ) && method_exists( 'MPWEM_Calendar_Ajax', 'should_include_ticket_in_calendar' ) ) {
			$cal     = ( new ReflectionClass( 'MPWEM_Calendar_Ajax' ) )->newInstanceWithoutConstructor();
			$include = new ReflectionMethod( 'MPWEM_Calendar_Ajax', 'should_include_ticket_in_calendar' );
			$include->setAccessible( true );
			$raw     = get_post_meta( $open['event_id'], 'mep_event_ticket_type', true );
			MEP_TSP_Run::check( 'a ticket with no sale dates stays in the calendar (site ahead of UTC)', true === $include->invoke( $cal, $open['event_id'], $raw[2] ) );
			update_option( 'timezone_string', 'America/Los_Angeles' );
			MEP_TSP_Run::check( 'a ticket with no sale dates stays in the calendar (site behind UTC)', true === $include->invoke( $cal, $open['event_id'], $raw[2] ) );
			update_option( 'timezone_string', 'Australia/Sydney' );
			$raw_closed = get_post_meta( $closed['event_id'], 'mep_event_ticket_type', true );
			MEP_TSP_Run::check( 'a closed Early Bird is left out of the calendar', false === $include->invoke( $cal, $closed['event_id'], $raw_closed[0] ) );
		} else {
			MEP_TSP_Run::check( 'calendar class present', false );
		}

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Add to cart' );
		// ---------------------------------------------------------------------
		$r = mep_tsp_add( $closed, 'Early Bird' );
		MEP_TSP_Run::check( 'Early Bird after its Sale Ends is refused', ! $r['added'] && false !== strpos( $r['notices'], 'not on sale' ), $r['notices'] );
		MEP_TSP_Run::check( 'nothing is left in the cart', 0 === count( WC()->cart->get_cart() ) );
		$r = mep_tsp_add( $open, 'General' );
		MEP_TSP_Run::check( 'General before its Sale Starts is refused', ! $r['added'] && false !== strpos( $r['notices'], 'not on sale' ), $r['notices'] );
		$r = mep_tsp_add( $open, 'Early Bird' );
		MEP_TSP_Run::check( 'Early Bird inside its window is added', $r['added'], $r['notices'] );
		$r = mep_tsp_add( $open, 'Door' );
		MEP_TSP_Run::check( 'a ticket with no sale dates is added', $r['added'], $r['notices'] );
		$r = mep_tsp_add( $closed, 'General' );
		MEP_TSP_Run::check( 'General after it opened is added', $r['added'], $r['notices'] );
		$r = mep_tsp_add( $off, 'Early Bird' );
		MEP_TSP_Run::check( 'switch off: an expired-date ticket is still added (PR #703)', $r['added'], $r['notices'] );

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Checkout: an Early Bird kept in the cart past its Sale Ends' );
		// ---------------------------------------------------------------------
		$kept = mep_tsp_event( 'TSP kept in cart', array(
			mep_tsp_ticket( 'Early Bird', 30, $past, $soon ),
			mep_tsp_ticket( 'General', 50, $soon, ' ' ),
		), true );
		$r = mep_tsp_add( $kept, 'Early Bird' );
		MEP_TSP_Run::check( 'added while on sale', $r['added'], $r['notices'] );
		do_action( 'woocommerce_check_cart_items' );
		MEP_TSP_Run::check( 'still in the cart while on sale', 1 === count( WC()->cart->get_cart() ) );
		$types = get_post_meta( $kept['event_id'], 'mep_event_ticket_type', true );
		$types[0]['option_sale_end_date_t'] = $hour;
		update_post_meta( $kept['event_id'], 'mep_event_ticket_type', $types );
		wc_clear_notices();
		do_action( 'woocommerce_check_cart_items' );
		MEP_TSP_Run::check( 'removed at checkout once its Sale Ends has passed', 0 === count( WC()->cart->get_cart() ) );
		MEP_TSP_Run::check( 'customer is told why', false !== strpos( wp_json_encode( wc_get_notices( 'error' ) ), 'no longer on sale' ), wp_json_encode( wc_get_notices( 'error' ) ) );
		WC()->cart->empty_cart();
		wc_clear_notices();

		// ---------------------------------------------------------------------
		WP_CLI::log( 'Native checkout' );
		// ---------------------------------------------------------------------
		// Loaded only while WooCommerce payment is switched off (MPWEM_Dependencies).
		if ( ! class_exists( 'MEP_Pro_Native_Checkout' ) && file_exists( MPWEM_PLUGIN_DIR . '/inc/MEP_Pro_Native_Checkout.php' ) ) {
			require_once MPWEM_PLUGIN_DIR . '/inc/MPWEM_Booking_Confirmation.php';
			require_once MPWEM_PLUGIN_DIR . '/inc/MEP_Pro_Native_Checkout.php';
		}
		if ( class_exists( 'MEP_Pro_Native_Checkout' ) ) {
			$n = mep_tsp_native( $closed, 'Early Bird' );
			MEP_TSP_Run::check( 'native checkout refuses Early Bird after its Sale Ends', ! $n['success'] && false !== strpos( $n['message'], 'not on sale' ), $n['message'] );
			$n = mep_tsp_native( $open, 'General' );
			MEP_TSP_Run::check( 'native checkout refuses General before its Sale Starts', ! $n['success'] && false !== strpos( $n['message'], 'not on sale' ), $n['message'] );
			$n = mep_tsp_native( $open, 'Early Bird' );
			MEP_TSP_Run::check( 'native checkout lets Early Bird past the sale check inside its window', false === strpos( $n['message'], 'not on sale' ), $n['message'] );
		} else {
			MEP_TSP_Run::check( 'native checkout class present', false );
		}
	} finally {
		WC()->cart->empty_cart();
		update_option( 'timezone_string', $mep_tsp_tz );
		update_option( 'gmt_offset', $mep_tsp_gmt );
		foreach ( MEP_TSP_Run::$events as $fixture ) {
			foreach ( array( 'mep_temp_attendee' => 'event_id', 'mep_events_attendees' => 'ea_event_id', 'mep_custom_order' => '_mep_event_id' ) as $post_type => $meta_key ) {
				foreach ( get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $meta_key, 'meta_value' => $fixture['event_id'] ) ) as $id ) {
					wp_delete_post( $id, true );
				}
			}
			wp_delete_post( $fixture['product_id'], true );
			wp_delete_post( $fixture['event_id'], true );
		}
	}

	$mep_tsp_failed = count( array_filter( MEP_TSP_Run::$results, function ( $r ) { return ! $r; } ) );
	$mep_tsp_total  = count( MEP_TSP_Run::$results );
	if ( $mep_tsp_failed ) {
		WP_CLI::error( sprintf( '%d of %d checks failed.', $mep_tsp_failed, $mep_tsp_total ) );
	}
	WP_CLI::success( sprintf( 'All %d checks passed.', $mep_tsp_total ) );
