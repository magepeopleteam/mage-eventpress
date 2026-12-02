<?php
/**
 * Regression test: the related-events slider must only be initialised on markup the
 * plugin rendered (post content can contain `.mpwem_related_area` markup with a
 * data-slick attribute), and Slick must not load on every front-end page.
 *
 * Run via: wp --path=/var/www/html/magepeople eval-file wp-content/plugins/mage-eventpress/tests/regression/related-slider-content-markup.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$pass = 0;
$fail = 0;

$check = static function ( $cond, $label ) use ( &$pass, &$fail ) {
	if ( $cond ) {
		$pass++;
	} else {
		$fail++;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

$created_posts = array();

try {
	// --- Token ---------------------------------------------------------------
	$token = MPWEM_Hooks::related_slider_token();
	$check( is_string( $token ) && strlen( $token ) >= 20 && ctype_alnum( $token ), 'token is a long random alphanumeric string' );
	$check( MPWEM_Hooks::related_slider_token() === $token, 'token is stable within one request' );
	$attr = 'data-mpwem-related="' . $token . '"';

	// --- Stamping (plugin template and theme copies of it) --------------------
	$stamp = static function ( $html ) {
		return MPWEM_Hooks::stamp_related_area( $html );
	};
	$out = $stamp( '<div class="mpwem_related_area on_load_off"><div class="related_item"></div></div>' );
	$check( 0 === strpos( $out, '<div ' . $attr . ' class="mpwem_related_area on_load_off">' ), 'plugin markup is stamped' );
	$out = $stamp( "<section id='rel' class='x mpwem_related_area'><div class='mpwem_related_area'></div></section>" );
	$check( 1 === substr_count( $out, $attr ) && 0 === strpos( $out, '<section ' . $attr . " id='rel'" ), 'single-quoted theme copy is stamped once' );
	$out = $stamp( '<div class="mpwem_related_area_extra"></div><div class="x-mpwem_related_area"></div>' );
	$check( false === strpos( $out, $attr ), 'look-alike class names are not stamped' );
	$out = $stamp( '<p>No slider here</p>' );
	$check( '<p>No slider here</p>' === $out, 'markup without the class is unchanged' );

	// --- related() output ----------------------------------------------------
	$fut = date( 'Y-m-d', strtotime( '+10 days' ) );
	$rel_id = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => 'ZZ Related Slider Target' ) );
	$created_posts[] = $rel_id;
	update_post_meta( $rel_id, 'mep_enable_recurring', 'no' );
	update_post_meta( $rel_id, 'event_start_date', $fut );
	update_post_meta( $rel_id, 'event_start_time', '09:00' );
	update_post_meta( $rel_id, 'event_end_date', $fut );
	update_post_meta( $rel_id, 'event_end_time', '13:00' );
	update_post_meta( $rel_id, 'event_start_datetime', $fut . ' 09:00:00' );
	update_post_meta( $rel_id, 'event_end_datetime', $fut . ' 13:00:00' );
	update_post_meta( $rel_id, 'event_expire_datetime', $fut . ' 13:00:00' );
	$host_id = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => 'ZZ Related Slider Host' ) );
	$created_posts[] = $host_id;

	$hooks = new MPWEM_Hooks();
	ob_start();
	$hooks->related( $host_id, array( 'event_list' => array( $rel_id ), 'mep_related_event_status' => 'on' ) );
	$html = ob_get_clean();
	$check( false !== strpos( $html, 'mpwem_related_area' ), 'related() renders the slider for an upcoming related event' );
	$check( 1 === substr_count( $html, $attr ), 'related() stamps the area with this request\'s token' );
	ob_start();
	$hooks->related( $host_id, array( 'event_list' => array( $rel_id ), 'mep_related_event_status' => 'off' ) );
	$check( '' === trim( ob_get_clean() ), 'related() prints nothing when the section is off' );

	// --- Slick loading (hardening) ------------------------------------------
	$deps = null;
	global $wp_filter;
	if ( isset( $wp_filter['wp_enqueue_scripts'] ) ) {
		foreach ( $wp_filter['wp_enqueue_scripts']->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof MPWEM_Dependencies ) {
					$deps = $cb['function'][0];
				}
			}
		}
	}
	$check( null !== $deps, 'MPWEM_Dependencies front-end hook found' );
	if ( $deps ) {
		$deps->global_enqueue();
		$check( wp_script_is( 'mpwem_slick', 'registered' ), 'Slick stays registered on a non-event page' );
		$check( ! wp_script_is( 'mpwem_slick', 'enqueued' ), 'Slick is not enqueued on a non-event page' );
		add_filter( 'mpwem_load_slick', '__return_true' );
		$deps->global_enqueue();
		$check( wp_script_is( 'mpwem_slick', 'enqueued' ), 'mpwem_load_slick filter still loads Slick' );
		remove_filter( 'mpwem_load_slick', '__return_true' );
		wp_dequeue_script( 'mpwem_slick' );
		wp_dequeue_style( 'mpwem_slick' );
		wp_dequeue_style( 'mpwem_slick_theme' );
	}

	// --- Token handed to the script, Slick enqueued where the slider renders --
	if ( ! wp_script_is( 'mpwem_script', 'registered' ) ) {
		wp_register_script( 'mpwem_script', MPWEM_PLUGIN_URL . '/assets/frontend/mpwem_script.js', array( 'jquery' ), MPWEM_PLUGIN_VERSION, true );
	}
	MPWEM_Hooks::related_slider_assets();
	$before = wp_scripts()->get_data( 'mpwem_script', 'before' );
	$before = is_array( $before ) ? implode( "\n", $before ) : (string) $before;
	$check( false !== strpos( $before, 'window.mpwem_related_token="' . $token . '"' ), 'token is printed before mpwem_script.js' );
	$check( wp_script_is( 'mpwem_slick', 'enqueued' ), 'Slick is enqueued once the slider renders' );
	MPWEM_Hooks::related_slider_assets();
	$before2 = wp_scripts()->get_data( 'mpwem_script', 'before' );
	$before2 = is_array( $before2 ) ? implode( "\n", $before2 ) : (string) $before2;
	$check( substr_count( $before2, 'mpwem_related_token' ) === 1, 'token is printed once per request' );

	// --- Front-end script guards ----------------------------------------------
	$js = file_get_contents( MPWEM_PLUGIN_DIR . '/assets/frontend/mpwem_script.js' );
	$strip = strpos( $js, "\$slider.removeAttr('data-slick').removeData('slick');" );
	$init  = strpos( $js, '$slider.slick({' );
	$check( false !== $strip && false !== $init && $strip < $init, 'data-slick is removed before Slick initialises' );
	$check( false !== strpos( $js, "\$area.attr('data-mpwem-related') !== relatedToken" ), 'slider init requires the request token' );
	$check( false === strpos( $js, "target.html(target.data('hide-text'))" ) && false === strpos( $js, "target.html(target.data('active-text'))" ), 'date list toggle labels are written as text' );
	$check( false === strpos( $js, ".html(seat_name)" ), 'seat name is written as text' );
	$global_js = file_get_contents( MPWEM_PLUGIN_DIR . '/assets/helper/mp_style/mpwem_global.js' );
	$check( false !== strpos( $global_js, "mpwem_safe_href(\$(this).attr('data-href'))" ), 'data-href navigation goes through mpwem_safe_href' );
	$check( false === strpos( $global_js, '$(parent_target_close)' ), 'collapse-close-inside is never parsed as HTML' );
	$check( false === strpos( $global_js, ".html(openText)" ) && false === strpos( $global_js, ".html(closeText)" ), 'open/close text is written as text' );
	$check( false === strpos( $global_js, '$(this).html(input_value)' ), 'mirrored input is written as text' );
	$dash_js = file_get_contents( MPWEM_PLUGIN_DIR . '/assets/frontend/mpwem_account_dashboard.js' );
	$check( false === strpos( $dash_js, '${orderId}' ), 'cancel modal never interpolates the order number into markup' );
} finally {
	foreach ( $created_posts as $pid ) {
		wp_delete_post( $pid, true );
	}
}

echo "PASS: {$pass}, FAIL: {$fail}\n";
if ( $fail > 0 ) {
	exit( 1 );
}
