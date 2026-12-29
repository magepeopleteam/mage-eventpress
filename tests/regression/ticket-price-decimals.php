<?php
	/**
	 * Regression tests: attendee prices keep their decimals and the price paid.
	 *
	 * Attendee creation cast the ticket price and the line amount to whole numbers, so a
	 * 57.50 ticket was recorded as 57 on the attendee, in reports, exports and on PDF
	 * designs that read it. The price also came from the event as it is now, not from the
	 * order, so synchronizing an old order recorded today's price.
	 *
	 * Not loaded by the plugin. Run it explicitly on a development or staging site:
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/ticket-price-decimals.php
	 *
	 * Fixtures run in a transaction that is rolled back; no order emails are sent.
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI: wp eval-file ' . basename( __FILE__ ) );
	}
	if ( ! function_exists( 'WC' ) || ! class_exists( 'MPWEM_Woocommerce' ) ) {
		WP_CLI::error( 'WooCommerce and Event Booking Manager for WooCommerce must both be active.' );
	}

	$mep_tpd_checks   = 0;
	$mep_tpd_failures = 0;
	$mep_tpd_check    = static function ( $name, $actual, $expected ) use ( &$mep_tpd_checks, &$mep_tpd_failures ) {
		$mep_tpd_checks ++;
		$pass = is_float( $expected ) ? is_numeric( $actual ) && abs( (float) $actual - $expected ) < 0.00001 : $actual === $expected;
		$mep_tpd_failures += $pass ? 0 : 1;
		WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, $pass ? '' : ' - got ' . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected ) ) );
	};
	$mep_tpd_date  = gmdate( 'Y-m-d', time() + MONTH_IN_SECONDS ) . ' 20:00';
	$mep_tpd_event = static function ( $types ) use ( $mep_tpd_date ) {
		$event_id = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => 'Price fixture' ) );
		$rows     = array();
		foreach ( $types as $name => $price ) {
			$rows[] = array( 'option_name_t' => $name, 'option_price_t' => $price, 'option_qty_t' => 100, 'option_default_qty_t' => 0, 'option_rsv_t' => 0, 'option_qty_t_type' => 'inputbox' );
		}
		update_post_meta( $event_id, 'mep_event_ticket_type', $rows );
		update_post_meta( $event_id, 'event_start_datetime', $mep_tpd_date );
		return $event_id;
	};
	// An order as checkout leaves it: sold tickets on the line item, then the handler that creates attendees.
	$mep_tpd_order = static function ( $event_id, $tickets, $with_form = false, $date = null ) use ( $mep_tpd_date ) {
		$order = wc_create_order();
		$order->set_billing_first_name( 'Ann' );
		$item  = new WC_Order_Item_Product();
		$info  = array();
		$users = array();
		foreach ( $tickets as $ticket ) {
			list( $name, $price, $qty ) = $ticket;
			$info[] = array( 'ticket_name' => $name, 'ticket_price' => $price, 'ticket_qty' => $qty, 'event_date' => $date ? $date : $mep_tpd_date, 'event_id' => $event_id );
			for ( $i = 0; $with_form && $i < $qty; $i ++ ) {
				$users[] = array( 'user_name' => 'Guest ' . $i, 'user_ticket_type' => $name, 'ticket_name' => $name, 'user_ticket_qty' => 1, 'ticket_qty' => 1, 'ticket_price' => $price, 'user_event_date' => $date ? $date : $mep_tpd_date, 'user_event_id' => $event_id );
			}
		}
		$item->add_meta_data( '_event_ticket_info', $info );
		$item->add_meta_data( '_event_user_info', $users );
		$item->add_meta_data( 'event_id', $event_id );
		$order->add_item( $item );
		$order->save();
		MPWEM_Woocommerce::instance()->checkout_order_processed( $order->get_id() );
		return $order->get_id();
	};
	$mep_tpd_attendees = static function ( $order_id ) {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'mep_events_attendees', 'numberposts' => - 1, 'post_status' => 'any', 'meta_key' => 'ea_order_id', 'meta_value' => $order_id, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$out[] = $post->ID;
		}
		return $out;
	};
	$mep_tpd_meta = static function ( $id, $key ) {
		return get_post_meta( $id, $key, true );
	};

	global $wpdb;
	$wpdb->query( 'START TRANSACTION' );
	try {
		// New bookings.
		$event  = $mep_tpd_event( array( 'Adult' => '57.50', 'Child' => '52.50', 'Free' => '0' ) );
		$order  = $mep_tpd_order( $event, array( array( 'Adult', 57.5, 1 ), array( 'Child', 52.5, 1 ), array( 'Free', 0, 1 ) ), true );
		$ids    = $mep_tpd_attendees( $order );
		$mep_tpd_check( 'one attendee per ticket', count( $ids ), 3 );
		foreach ( array( 57.5, 52.5, 0.0 ) as $i => $price ) {
			$mep_tpd_check( "attendee price $price is stored in full", $mep_tpd_meta( $ids[ $i ] ?? 0, 'ea_ticket_price' ), $price );
			$mep_tpd_check( "attendee amount $price is stored in full", $mep_tpd_meta( $ids[ $i ] ?? 0, 'ea_ticket_order_amount' ), $price );
		}
		$order = $mep_tpd_order( $event, array( array( 'Adult', 57.5, 1 ) ) );
		$ids   = $mep_tpd_attendees( $order );
		$mep_tpd_check( 'booking without attendee form: price in full', $mep_tpd_meta( $ids[0], 'ea_ticket_price' ), 57.5 );
		$mep_tpd_check( 'booking without attendee form: amount in full', $mep_tpd_meta( $ids[0], 'ea_ticket_order_amount' ), 57.5 );

		// Reports read the stored amounts.
		foreach ( get_posts( array( 'post_type' => 'mep_events_attendees', 'numberposts' => - 1, 'post_status' => 'any', 'meta_key' => 'ea_event_id', 'meta_value' => $event ) ) as $post ) {
			update_post_meta( $post->ID, 'ea_order_status', 'completed' );
			wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'publish' ) );
		}
		$mep_tpd_check( 'revenue in Event Lists and Sales Report keeps the cents', MPWEM_Functions::registration_stats( '', '', $event )['revenue'], 167.5 );

		// The event's price changes afterwards; the order is processed again.
		$event = $mep_tpd_event( array( 'Adult' => '57.50' ) );
		$order = $mep_tpd_order( $event, array( array( 'Adult', 57.5, 1 ) ), true );
		update_post_meta( $event, 'mep_event_ticket_type', array( array( 'option_name_t' => 'Adult', 'option_price_t' => '80.25', 'option_qty_t' => 100 ) ) );
		MPWEM_Woocommerce::instance()->checkout_order_processed( $order );
		$ids = $mep_tpd_attendees( $order );
		$mep_tpd_check( 'a recreated attendee keeps the price that was paid', $mep_tpd_meta( end( $ids ), 'ea_ticket_price' ), 57.5 );

		// Price reader and typed prices.
		$event = $mep_tpd_event( array( 'Comma' => '49,50', 'Dot' => '11.115' ) );
		$mep_tpd_check( 'event price typed with a comma', mep_get_ticket_price_by_event( $event, 'Comma' ), 49.5 );
		$mep_tpd_check( 'tax helper accepts a comma price', mep_get_price_including_tax( $event, '49,50' ), 49.5 );
		$dutch = static function () {
			return '.';
		};
		$comma = static function () {
			return ',';
		};
		add_filter( 'wc_get_price_thousand_separator', $dutch );
		add_filter( 'wc_get_price_decimal_separator', $comma );
		$mep_tpd_check( 'three decimals are not read as thousands', mep_get_ticket_price_by_event( $event, 'Dot' ), 11.115 );
		$mep_tpd_check( 'typed thousands still work', mep_get_price_including_tax( $event, '1.249,50' ), 1249.5 );
		$order = $mep_tpd_order( $event, array( array( 'Comma', 49.5, 1 ) ), true );
		$ids   = $mep_tpd_attendees( $order );
		$mep_tpd_check( 'comma price: attendee price', $mep_tpd_meta( $ids[0], 'ea_ticket_price' ), 49.5 );
		$mep_tpd_check( 'comma price: attendee amount', $mep_tpd_meta( $ids[0], 'ea_ticket_order_amount' ), 49.5 );
		remove_filter( 'wc_get_price_thousand_separator', $dutch );
		remove_filter( 'wc_get_price_decimal_separator', $comma );

		if ( is_callable( array( 'MPWEM_Functions', 'get_order_ticket_price' ) ) && class_exists( 'MEP_Ticket_Price_Repair' ) ) {
			// Which sold ticket an attendee belongs to.
			$event = $mep_tpd_event( array( 'A+B' => '10.10', 'A B' => '20.20' ) );
			$other = gmdate( 'Y-m-d', time() + 2 * MONTH_IN_SECONDS ) . ' 20:00';
			$order = $mep_tpd_order( $event, array( array( 'A+B', 10.1, 1 ), array( 'A B', 20.2, 1 ) ), true );
			$mep_tpd_check( 'similar names: exact spelling wins', MPWEM_Functions::get_order_ticket_price( $order, $event, 'A B', $mep_tpd_date ), 20.2 );
			$mep_tpd_check( 'a ticket moved to another event is found by name', MPWEM_Functions::get_order_ticket_price( $order, 999999999, 'A+B', $other ), 10.1 );
			$mep_tpd_check( 'an unknown ticket type has no order price', MPWEM_Functions::get_order_ticket_price( $order, $event, 'VIP', $mep_tpd_date ), null );
			$mep_tpd_check( 'a missing order has no order price', MPWEM_Functions::get_order_ticket_price( 999999999, $event, 'A B', $mep_tpd_date ), null );
			$order = $mep_tpd_order( $event, array( array( 'A B', 20.2, 1 ), array( 'A B', 15.5, 1 ) ), true );
			$ids   = $mep_tpd_attendees( $order );
			$mep_tpd_check( 'one type sold at two prices is not guessed', MPWEM_Functions::get_order_ticket_price( $order, $event, 'A B', $mep_tpd_date ), null );
			$mep_tpd_check( 'one type sold at two prices: each attendee keeps its own', array( (float) $mep_tpd_meta( $ids[0], 'ea_ticket_price' ), (float) $mep_tpd_meta( $ids[1], 'ea_ticket_price' ) ), array( 20.2, 15.5 ) );

			// Attendees stored by older versions.
			$event = $mep_tpd_event( array( 'Adult' => '80.25' ) );
			$old   = static function ( $stored, $amount, $sold = 57.5, $qty = 1, $type = 'Adult' ) use ( $mep_tpd_order, $mep_tpd_attendees, $event ) {
				$id = $mep_tpd_attendees( $mep_tpd_order( $event, array( array( 'Adult', $sold, 1 ) ), true ) )[0];
				update_post_meta( $id, 'ea_ticket_price', $stored );
				update_post_meta( $id, 'ea_ticket_order_amount', $amount );
				update_post_meta( $id, 'ea_ticket_qty', $qty );
				update_post_meta( $id, 'ea_ticket_type', $type );
				return $id;
			};
			$pair  = static function ( $id ) use ( $mep_tpd_meta ) {
				return array( (float) $mep_tpd_meta( $id, 'ea_ticket_price' ), (float) $mep_tpd_meta( $id, 'ea_ticket_order_amount' ) );
			};
			$cases = array(
				'cents cut off are restored'                => array( $old( 57, 57 ), array( 57.5, 57.5 ) ),
				'amount of several tickets is restored'     => array( $old( 57, 172, 57.5, 3 ), array( 57.5, 172.5 ) ),
				'a price below one is restored'             => array( $old( 0, 0, 0.5 ), array( 0.5, 0.5 ) ),
				'an amount that lost its comma is restored' => array( $old( 49, 4950, 49.5 ), array( 49.5, 49.5 ) ),
				'a whole price is left alone'               => array( $old( 60, 60, 60 ), array( 60.0, 60.0 ) ),
				'a price edited by hand is left alone'      => array( $old( 40, 40 ), array( 40.0, 40.0 ) ),
				'a changed ticket type is left alone'       => array( $old( 57, 57, 57.5, 1, 'VIP' ), array( 57.0, 57.0 ) ),
				'an amount edited by hand is left alone'    => array( $old( 57, 20 ), array( 57.5, 20.0 ) ),
			);
			$gone = $old( 57, 57 );
			update_post_meta( $gone, 'ea_order_id', 999999999 );
			$cases['an attendee without its order is left alone'] = array( $gone, array( 57.0, 57.0 ) );

			delete_option( MEP_Ticket_Price_Repair::STATE_OPTION );
			delete_transient( MEP_Ticket_Price_Repair::LOCK_TRANSIENT );
			$small = static function () {
				return 3;
			};
			add_filter( 'mep_enable_ticket_price_repair', '__return_false' );
			MEP_Ticket_Price_Repair::run_batch();
			$mep_tpd_check( 'the repair can be switched off', MEP_Ticket_Price_Repair::get_state(), array() );
			remove_filter( 'mep_enable_ticket_price_repair', '__return_false' );
			add_filter( 'mep_ticket_price_repair_batch_size', $small );
			for ( $i = 0; $i < 5000 && empty( MEP_Ticket_Price_Repair::get_state()['done'] ); $i ++ ) {
				MEP_Ticket_Price_Repair::run_batch();
			}
			remove_filter( 'mep_ticket_price_repair_batch_size', $small );
			foreach ( $cases as $name => $case ) {
				$mep_tpd_check( 'repair: ' . $name, $pair( $case[0] ), $case[1] );
			}
			$mep_tpd_check( 'the repair finishes', ! empty( MEP_Ticket_Price_Repair::get_state()['done'] ), true );
			$again = 0;
			foreach ( $cases as $case ) {
				$again += MEP_Ticket_Price_Repair::repair( $case[0] ) ? 1 : 0;
			}
			$mep_tpd_check( 'a second run changes nothing', $again, 0 );
		} else {
			$mep_tpd_check( 'order price reader and repair are available', false, true );
		}
	} finally {
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
	}

	if ( $mep_tpd_failures ) {
		WP_CLI::error( sprintf( '%d of %d checks failed.', $mep_tpd_failures, $mep_tpd_checks ) );
	}
	WP_CLI::success( sprintf( '%d checks passed.', $mep_tpd_checks ) );
