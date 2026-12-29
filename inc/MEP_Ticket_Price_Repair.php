<?php
/**
 * Restores the decimals of attendee ticket prices and amounts.
 *
 * Attendee creation used to cast the ticket price and the line amount to whole
 * numbers, so a 57.50 ticket was recorded as 57. The WooCommerce order was always
 * right. This walks the attendees once, newest first, in small WP-Cron batches, and
 * takes the missing decimals from the order line.
 *
 * A value is changed only when it is exactly the order's value with the decimals cut
 * off (or, for an amount, with the decimal comma dropped: 49,50 saved as 4950). Anything else (an edited price, a changed ticket type, an order that is gone
 * or that sold one ticket type at two prices) is left alone, so a second run changes
 * nothing.
 *
 * Opt out:          add_filter( 'mep_enable_ticket_price_repair', '__return_false' );
 * Run once more:    delete_option( 'mep_ticket_price_repair_state' );
 *
 * @package mage-eventpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MEP_Ticket_Price_Repair {

	/** Option holding the cursor and counters. */
	const STATE_OPTION = 'mep_ticket_price_repair_state';

	/** Cron hook that runs one batch. */
	const CRON_HOOK = 'mep_repair_ticket_prices';

	/** Short-lived lock so two runs never overlap. */
	const LOCK_TRANSIENT = 'mep_ticket_price_repair_lock';

	/** Attendees inspected per batch. Filter with 'mep_ticket_price_repair_batch_size'. */
	const BATCH_SIZE = 100;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_batch' ) );
	}

	/** @return bool Whether there is work left that may run. */
	private static function pending() {
		$state = self::get_state();
		return empty( $state['done'] ) && apply_filters( 'mep_enable_ticket_price_repair', true );
	}

	/** Queue the next batch. Never performs work inline. */
	public static function maybe_schedule() {
		if ( self::pending() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
		}
	}

	/** Check one batch of attendees, then queue the next one. */
	public static function run_batch() {
		global $wpdb;

		if ( ! self::pending() || ! function_exists( 'wc_get_order' ) || get_transient( self::LOCK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::LOCK_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );

		$state  = self::get_state();
		$batch  = max( 1, (int) apply_filters( 'mep_ticket_price_repair_batch_size', self::BATCH_SIZE ) );
		$cursor = isset( $state['cursor'] ) ? (int) $state['cursor'] : PHP_INT_MAX;
		$ids    = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'mep_events_attendees' AND ID < %d ORDER BY ID DESC LIMIT %d",
					$cursor,
					$batch
				)
			)
		);

		$state['repaired'] = isset( $state['repaired'] ) ? (int) $state['repaired'] : 0;
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			foreach ( $ids as $attendee_id ) {
				$state['repaired'] += self::repair( $attendee_id ) ? 1 : 0;
			}
			$state['cursor'] = min( $ids );
		} else {
			$state['done'] = true;
		}
		$state['updated'] = time();
		update_option( self::STATE_OPTION, $state, false );
		delete_transient( self::LOCK_TRANSIENT );

		if ( $ids && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_HOOK );
		}
	}

	/**
	 * Restore the decimals of one attendee's price and amount.
	 *
	 * @param int $attendee_id Attendee post id.
	 * @return bool Whether anything was changed.
	 */
	public static function repair( $attendee_id ) {
		$order_id = (int) get_post_meta( $attendee_id, 'ea_order_id', true );
		$stored   = get_post_meta( $attendee_id, 'ea_ticket_price', true );
		$amount   = get_post_meta( $attendee_id, 'ea_ticket_order_amount', true );
		// Most rows need nothing: skip them before loading the order.
		if ( ! $order_id || ( ! self::is_whole( $stored ) && ! self::is_whole( $amount ) ) ) {
			return false;
		}
		$price = MPWEM_Functions::get_order_ticket_price(
			$order_id,
			(int) get_post_meta( $attendee_id, 'ea_event_id', true ),
			(string) get_post_meta( $attendee_id, 'ea_ticket_type', true ),
			(string) get_post_meta( $attendee_id, 'ea_event_date', true )
		);
		if ( is_null( $price ) ) {
			return false;
		}
		$changed = false;
		if ( self::is_cut_off( $stored, $price ) ) {
			update_post_meta( $attendee_id, 'ea_ticket_price', $price );
			$changed = true;
		} elseif ( ! is_numeric( $stored ) || abs( (float) $stored - $price ) > 0.00001 ) {
			return false; // Not the order's price: this ticket was edited since.
		}
		$total = $price * (int) get_post_meta( $attendee_id, 'ea_ticket_qty', true );
		// A price typed as "49,50" also lost its comma in the amount, which became 4950.
		$lost_comma = $total > 0 && self::is_whole( $amount ) && (int) $amount === (int) round( $total * 100 );
		if ( $lost_comma || self::is_cut_off( $amount, $total ) ) {
			update_post_meta( $attendee_id, 'ea_ticket_order_amount', MPWEM_Functions::round_price( $total ) );
			$changed = true;
		}
		return $changed;
	}

	/** @return bool Whether a stored value is a whole number. */
	private static function is_whole( $value ) {
		return is_scalar( $value ) && preg_match( '/^\d+$/', (string) $value );
	}

	/** @return bool Whether a stored value is this price with its decimals cut off. */
	private static function is_cut_off( $stored, $price ) {
		return self::is_whole( $stored ) && (int) $stored === (int) $price && MPWEM_Functions::round_price( $price ) !== (float) $stored;
	}

	/** @return array The repair state. */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}
}
