<?php
/**
 * Regression tests: stored values stay text in the city list widget, the Analytics table,
 * the event Venue tab and the organizer edit form.
 *
 * Run with:
 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/admin-output-escaping.php
 *
 * The widget checks need Elementor and the Analytics orders checks need WooCommerce;
 * without them those checks are reported as skipped.
 *
 * @package mage-eventpress
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	die( 'Run this through WP-CLI.' );
}
if ( ! class_exists( 'MPWEM_Shortcodes' ) ) {
	WP_CLI::error( 'Event Booking Manager for WooCommerce must be active.' );
}
$mep_aoe_args = isset( $args ) && is_array( $args ) ? $args : array();
if ( 'production' === wp_get_environment_type() && ! in_array( 'allow-production', $mep_aoe_args, true ) ) {
	WP_CLI::error( 'This site reports a production environment; pass allow-production to override.' );
}

$results = array();
$check   = function ( $name, $pass, $detail = '' ) use ( &$results ) {
	$results[] = (bool) $pass;
	WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, $pass || '' === $detail ? '' : ' - ' . $detail ) );
};

$created_posts = array();
$created_users = array();
$created_order = null;
$term_id       = 0;
$old_user      = get_current_user_id();
$saved_post    = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

try {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	require_once ABSPATH . 'wp-admin/includes/template.php';
	$suffix = strtolower( wp_generate_password( 8, false ) );
	foreach ( array( 'administrator', 'contributor' ) as $role ) {
		$created_users[ $role ] = wp_insert_user( array(
			'user_login' => 'zz_aoe_' . $role . '_' . $suffix,
			'user_pass'  => wp_generate_password( 24 ),
			'user_email' => 'zz_aoe_' . $role . '_' . $suffix . '@example.test',
			'role'       => $role,
		) );
	}

	// The title is saved by a contributor, so WordPress applies its usual content filter.
	wp_set_current_user( $created_users['contributor'] );
	$titles = array(
		'markup'  => 'ZZ &lt;img src=x onerror=zzmark()&gt; Night',
		'regular' => 'ZZ Tom & Jerry\'s "Live" <3',
	);
	$events = array();
	foreach ( $titles as $key => $title ) {
		$events[ $key ]  = wp_insert_post( wp_slash( array( 'post_type' => 'mep_events', 'post_status' => 'pending', 'post_title' => $title ) ) );
		$created_posts[] = $events[ $key ];
	}
	wp_set_current_user( $created_users['administrator'] );
	foreach ( $events as $event_id ) {
		wp_publish_post( $event_id );
		update_post_meta( $event_id, 'mep_city', 'Zz Test City' );
	}

	// City list shortcode.
	$pin = function ( $html ) {
		return preg_match_all( '#<span class="mep-city-list__pin"><i class="([^"]*)" aria-hidden="true"></i></span>#', $html, $m ) ? array_values( array_unique( $m[1] ) ) : array();
	};
	$check( 'shortcode shows the default icon', array( 'fas fa-map-marker-alt' ) === $pin( do_shortcode( '[event-city-list]' ) ) );
	$check( 'shortcode accepts another icon', array( 'far fa-check-circle' ) === $pin( do_shortcode( '[event-city-list icon="far fa-check-circle"]' ) ) );
	$html = do_shortcode( '[event-city-list icon=\'x"onmouseover="zzmark()\']' );
	$check( 'shortcode reduces an icon to class names', array( 'xonmouseoverzzmark' ) === $pin( $html ) && false === strpos( $html, 'zzmark()' ) );

	// City list Elementor widget, saved by a contributor through Elementor's own save.
	if ( class_exists( '\Elementor\Plugin' ) ) {
		$widget_html = function ( $settings ) use ( $created_users, &$created_posts ) {
			wp_set_current_user( $created_users['contributor'] );
			$page_id         = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'ZZ widget page' ) );
			$created_posts[] = $page_id;
			update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
			$widget = array( 'id' => 'zzw0001', 'elType' => 'widget', 'widgetType' => 'mep-event-city-list-widget', 'settings' => $settings, 'elements' => array() );
			$saved  = \Elementor\Plugin::$instance->documents->get( $page_id, false )->save( array(
				'elements' => array( array( 'id' => 'zzs0001', 'elType' => 'container', 'settings' => array(), 'elements' => array( $widget ) ) ),
			) );
			wp_set_current_user( $created_users['administrator'] );
			$html = \Elementor\Plugin::$instance->frontend->get_builder_content( $page_id, true );
			return $saved ? $html : '';
		};
		$html = $widget_html( array( 'mep_event_city_list_icon' => 'fas fa-calendar-check' ) );
		$check( 'widget prints the chosen icon in the page', array( 'fas fa-calendar-check' ) === $pin( $html ), substr( $html, 0, 300 ) );
		$check( 'widget prints no inline script', '' !== $html && false === stripos( $html, '<script' ) );
		$check( 'widget keeps its default icon', array( 'fas fa-map-marker-alt' ) === $pin( $widget_html( array() ) ) );
		$check( 'widget can be saved without an icon', array( '' ) === $pin( $widget_html( array( 'mep_event_city_list_icon' => '' ) ) ) );
		$check( 'widget keeps an icon saved by an old version', array( 'fa fa-map-marker' ) === $pin( $widget_html( array( 'mep_event_city_list_icon' => 'fa fa-map-marker' ) ) ) );
		$bad_icons = array(
			'JavaScript escapes' => '\x22\x3e\x3cimg src=x onerror=zzmark()\x3e',
			'unicode escapes'    => '\u0022\u003e\u003cimg src=x onerror=zzmark()\u003e',
			'trailing backslash' => 'fas\\',
			'line break'         => "fas fa-map\n",
			'shortcode brackets' => 'fas"][event-list]',
			'array value'        => array( 'value' => '\x22\x3e' ),
		);
		foreach ( $bad_icons as $name => $icon ) {
			$html = $widget_html( array( 'mep_event_city_list_icon' => $icon ) );
			$check( "widget falls back to the default icon: $name", array( 'fas fa-map-marker-alt' ) === $pin( $html ) && false === strpos( $html, 'zzmark' ) && false === strpos( $html, '\x' ), substr( $html, 0, 300 ) );
		}
	} else {
		WP_CLI::log( 'SKIP  widget checks: Elementor is not active' );
	}

	// Analytics: the server sends plain text and the script inserts it as text.
	if ( class_exists( 'WooCommerce' ) ) {
		$created_order = wc_create_order();
		foreach ( $events as $event_id ) {
			$product_id      = wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'ZZ hidden product' ) );
			$created_posts[] = $product_id;
			update_post_meta( $event_id, 'link_wc_product', $product_id );
			$created_order->add_product( wc_get_product( $product_id ), 1, array( 'subtotal' => 10, 'total' => 10 ) );
		}
		$created_order->set_status( 'completed' );
		$created_order->save();
		$rows = mep_analytics_collect_from_orders( array_map( 'get_post', array_values( $events ) ), time() - DAY_IN_SECONDS, time() + DAY_IN_SECONDS, array( 'completed' ) );
		$rows = wp_list_pluck( $rows['detailed'], 'event' );
		$check( 'Analytics sends an ordinary title as readable text', in_array( $titles['regular'], $rows, true ), wp_json_encode( $rows ) );
		$check( 'Analytics lists every booked event', 2 === count( $rows ), wp_json_encode( $rows ) );
	} else {
		WP_CLI::log( 'SKIP  Analytics orders checks: WooCommerce is not active' );
	}
	$script = file_get_contents( dirname( __DIR__, 2 ) . '/assets/admin/mep_event_stats.js' );
	$script = substr( $script, (int) strpos( $script, 'function updateDataTable' ) );
	$script = substr( $script, 0, (int) strpos( $script, 'function exportToCsv' ) );
	$check( 'Analytics table builds no HTML from row values', '' !== $script && 0 === preg_match( '/<t[dr]>[^`\']*\$\{/', $script ) );
	$check( 'Analytics table inserts row values as text', false !== strpos( $script, ".text(String(value))" ) );

	// Venue tab and organizer form, with values an organizer manager can save.
	$values = array(
		'org_location' => "O'Brien's Hall');zzmark();('",
		'org_street'   => '1 "High" St & Co\\',
		'org_city'     => "x' onfocus='zzmark()",
		'org_state'    => '\x3cimg\x3e',
		'org_postcode' => 'AB1 2CD',
		'org_country'  => 'UK',
	);
	$term    = wp_insert_term( 'ZZ Organizer ' . $suffix, 'mep_org' );
	$term_id = $term['term_id'];
	foreach ( $values as $key => $value ) {
		update_term_meta( $term_id, $key, wp_slash( $value ) );
	}
	update_term_meta( $term_id, 'latitude', 'zzmark()' );
	update_term_meta( $term_id, 'longitude', '-0.1278' );
	wp_set_object_terms( $events['regular'], array( $term_id ), 'mep_org' );
	update_post_meta( $events['regular'], 'mep_street', "5 King's Rd" );

	$venue = new ReflectionClass( 'MPWEM_Venue_Settings' );
	$venue = $venue->newInstanceWithoutConstructor();
	ob_start();
	$venue->venue_settings( $events['regular'], MPWEM_Functions::get_all_info( $events['regular'] ) );
	$html = ob_get_clean();
	// Each field is set twice: first from the organizer, then from the event itself.
	$js_value = function ( $field, $index ) use ( $html ) {
		preg_match_all( '/jQuery\(\'\[name="' . $field . '"\]\'\)\.val\((.+)\);\s*$/m', $html, $m );
		return isset( $m[1][ $index ] ) ? json_decode( $m[1][ $index ] ) : null;
	};
	foreach ( array( 'mep_location_venue' => 'org_location', 'mep_street' => 'org_street', 'mep_city' => 'org_city', 'mep_state' => 'org_state', 'mep_postcode' => 'org_postcode', 'mep_country' => 'org_country' ) as $field => $key ) {
		$check( "Venue tab passes the organizer value unchanged as a script string: $key", $values[ $key ] === $js_value( $field, 0 ), wp_json_encode( $js_value( $field, 0 ) ) );
	}
	$check( 'Venue tab passes the event street unchanged as a script string', "5 King's Rd" === $js_value( 'mep_street', 1 ), wp_json_encode( $js_value( 'mep_street', 1 ) ) );

	$options       = get_option( 'general_setting_sec' );
	$with_map      = is_array( $options ) ? $options : array();
	$with_map['google-map-api'] = 'zz-test-key';
	$filter        = function () use ( $with_map ) {
		return $with_map;
	};
	add_filter( 'pre_option_general_setting_sec', $filter );
	ob_start();
	mep_edit_feature_group_field( get_term( $term_id, 'mep_org' ), 'mep_org' );
	$html = ob_get_clean();
	remove_filter( 'pre_option_general_setting_sec', $filter );
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?><table>' . $html . '</table>' );
	libxml_clear_errors();
	$inputs = array();
	$extra  = 0;
	foreach ( $dom->getElementsByTagName( 'input' ) as $input ) {
		$inputs[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		$extra += $input->hasAttribute( 'onfocus' ) ? 1 : 0;
	}
	foreach ( $values as $key => $value ) {
		$check( "organizer form shows the saved value: $key", isset( $inputs[ $key ] ) && $value === $inputs[ $key ], isset( $inputs[ $key ] ) ? $inputs[ $key ] : 'missing' );
	}
	$check( 'organizer form adds no attribute from a saved value', 0 === $extra );
	$check( 'organizer map gets numbers only', 0 === preg_match( '/\b(lat|lng): *+(?!-?[0-9.]+,?\s)/', $html ) && false !== strpos( $html, 'lng: -0.1278' ) );
} finally {
	wp_set_current_user( $old_user );
	$GLOBALS['post'] = $saved_post;
	if ( $created_order ) {
		$created_order->delete( true );
	}
	if ( $term_id ) {
		wp_delete_term( $term_id, 'mep_org' );
	}
	foreach ( $created_posts as $pid ) {
		wp_delete_post( $pid, true );
	}
	foreach ( $created_users as $uid ) {
		if ( ! is_wp_error( $uid ) ) {
			wp_delete_user( $uid );
		}
	}
}

$passed = count( array_filter( $results ) );
$total  = count( $results );
WP_CLI::log( sprintf( 'Summary: %d/%d checks passed.', $passed, $total ) );
if ( $passed !== $total ) {
	WP_CLI::error( 'One or more output escaping regression checks failed.' );
}
