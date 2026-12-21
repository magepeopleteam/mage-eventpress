<?php
/**
 * Regression test: visitor text stored on event order lines before 5.7.18 is
 * shown as text, not markup, wherever WooCommerce prints order item meta.
 *
 * sanitize_text_field() keeps "<" followed by a space, and WooCommerce's
 * wp_kses_post() display turns "< div ..." into a real element (order screen,
 * emails, My Account). 5.7.18 saves new lines safely; this covers older orders.
 *
 * Run with:
 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/stored-order-meta-markup.php
 *
 * @package mage-eventpress
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	die( 'Run this through WP-CLI.' );
}
if ( ! class_exists( 'MPWEM_Woocommerce' ) || ! class_exists( 'WC_Order_Item_Product' ) ) {
	WP_CLI::error( 'WooCommerce and Event Booking Manager for WooCommerce must be active.' );
}
if ( 'production' === wp_get_environment_type() ) {
	WP_CLI::error( 'This site reports a production environment.' );
}

$results = array();
$check   = function ( $name, $pass, $detail = '' ) use ( &$results ) {
	$results[] = (bool) $pass;
	WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
};

$payload = '< span id="tagsdiv-post_tag">< div class="tagsdiv" id="x&quot;&gt;&lt;img src=x onerror=&quot;alert(document.domain)&quot;&gt;&lt;span id=&quot;">< span class="tagchecklist">< textarea class="the-tags">a';
// A real element built from the payload (the plugin's own price <span> is fine).
$markup  = '/<(div|span|textarea|img)\b[^>]*(tagsdiv|tagchecklist|the-tags|onerror)/i';

// What the admin order screen prints (woocommerce/includes/admin/meta-boxes/views/html-order-item-meta.php).
$admin_render = function ( $display_value ) {
	return wp_kses_post( force_balance_tags( $display_value ) );
};
$display_of = function ( WC_Order_Item_Product $item, $key ) {
	foreach ( $item->get_formatted_meta_data( '' ) as $meta ) {
		if ( $meta->key === $key ) {
			return $meta->display_value;
		}
	}
	return null;
};

$order = null;
try {
	$order = wc_create_order( array( 'status' => 'pending' ) );

	// An event line saved by 5.7.17: raw visitor text in Location and an attendee field.
	$event_item = new WC_Order_Item_Product();
	$event_item->set_name( 'ZZ Stored Markup Event' );
	$event_item->set_quantity( 1 );
	$event_item->add_meta_data( 'General   x 1  =  ', wc_price( 10 ) );
	$event_item->add_meta_data( 'Location', $payload );
	$event_item->add_meta_data( $payload . ' x 1 = ', wc_price( 0 ) );
	$event_item->add_meta_data( 'Name', $payload );
	$event_item->add_meta_data( 'Company', 'Smith & Sons < 10 staff' );
	$event_item->add_meta_data( 'Venue', 'Grand Hall, Dhaka' );
	$event_item->add_meta_data( 'event_id', 999999 );
	$order->add_item( $event_item );

	// A line that is not an event booking: the guard must leave it alone.
	$other_item = new WC_Order_Item_Product();
	$other_item->set_name( 'ZZ Other Product' );
	$other_item->set_quantity( 1 );
	$other_item->add_meta_data( 'Note', $payload );
	$order->add_item( $other_item );
	$order->save();

	$order      = wc_get_order( $order->get_id() );
	$event_item = null;
	$other_item = null;
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( 'event_id' ) ) {
			$event_item = $item;
		} else {
			$other_item = $item;
		}
	}

	foreach ( array( 'Location', 'Name' ) as $key ) {
		$shown = $display_of( $event_item, $key );
		$html  = $admin_render( (string) $shown );
		$check( "stored $key renders no element on the order screen", ! preg_match( $markup, $html ), $html );
		$check( "stored $key keeps the visitor text readable", false !== strpos( $html, '&lt; div class=' ) && false !== strpos( $html, 'tagsdiv' ), $html );
	}

	$label = null;
	foreach ( $event_item->get_formatted_meta_data( '' ) as $meta ) {
		if ( $meta->key === $payload . ' x 1 = ' ) {
			$label = $meta->display_key;
		}
	}
	$html = wp_kses_post( (string) $label );
	$check( 'stored ticket name in the label renders no element', null !== $label && ! preg_match( $markup, $html ), $html );

	$shown = $display_of( $event_item, 'General   x 1  =  ' );
	$check( 'price markup from the plugin still renders', false !== strpos( (string) $shown, 'woocommerce-Price-amount' ), (string) $shown );

	$shown = $display_of( $event_item, 'Company' );
	$html  = $admin_render( (string) $shown );
	$check( 'plain text with & and < shows as typed', 'Smith &amp; Sons &lt; 10 staff' === trim( wp_strip_all_tags( $html, true ) ) || 'Smith & Sons < 10 staff' === html_entity_decode( trim( wp_strip_all_tags( $html, true ) ) ), $html );

	$shown = $display_of( $event_item, 'Venue' );
	$check( 'ordinary value is unchanged', 'Grand Hall, Dhaka' === trim( wp_strip_all_tags( (string) $shown ) ), (string) $shown );

	$shown        = $display_of( $other_item, 'Note' );
	$expected = wpautop( make_clickable( wp_kses_post( $payload ) ) );
	$check( 'non-event lines are left to WooCommerce', (string) $shown === $expected, (string) $shown );

	// Emails and My Account read the same formatted meta.
	$email_html = wc_display_item_meta( $event_item, array( 'echo' => false ) );
	$check( 'wc_display_item_meta (emails, My Account) renders no element', ! preg_match( $markup, (string) $email_html ), (string) $email_html );
} catch ( Throwable $e ) {
	$check( 'test ran without errors', false, $e->getMessage() );
} finally {
	if ( $order ) {
		$order->delete( true );
	}
}

$failed = count( array_filter( $results, function ( $r ) { return ! $r; } ) );
WP_CLI::log( sprintf( '%d/%d checks passed', count( $results ) - $failed, count( $results ) ) );
if ( $failed ) {
	WP_CLI::halt( 1 );
}
