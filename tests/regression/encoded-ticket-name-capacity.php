<?php
	/**
	 * Regression tests: an encoded ticket name cannot book past the ticket type's seats.
	 *
	 * The booking form posts option_name[] with the configured ticket type name. A posted
	 * name was accepted after URL and HTML decoding ("Early+Bird" is "Early Bird") but the
	 * row kept the posted spelling, and the seat check looked that spelling up exactly,
	 * found no ticket type, and treated it as unlimited. A visitor could therefore book any
	 * number of a capacity-limited ticket type whose name has a space, at add to cart, at
	 * checkout and through the native checkout.
	 *
	 * Each case sends the request a visitor would send, to this site, over HTTP.
	 *
	 * Not loaded by the plugin. Run it explicitly on a development or staging site - it
	 * places real orders (Cash on delivery) while the vulnerability is present:
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/encoded-ticket-name-capacity.php
	 *
	 * Needs WooCommerce with guest checkout enabled; Cash on delivery is switched on for the
	 * run. A "production" site is refused unless `allow-production` is passed. Every
	 * event, order, attendee, cart hold, native order and cart session the run creates is
	 * deleted afterwards, and the settings it switches are restored. Exits 1 on any failure.
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI: wp eval-file ' . basename( __FILE__ ) );
	}
	if ( ! function_exists( 'WC' ) || ! class_exists( 'MPWEM_Woocommerce' ) ) {
		WP_CLI::error( 'WooCommerce and Event Booking Manager for WooCommerce must both be active.' );
	}
	$mep_etn_args = isset( $args ) && is_array( $args ) ? $args : array();
	if ( 'production' === wp_get_environment_type() && ! in_array( 'allow-production', $mep_etn_args, true ) ) {
		WP_CLI::error( 'This site reports a production environment. These tests place real orders; run them on a test site, or pass allow-production to override.' );
	}

	final class MEP_ETN_Run {
		/** @var bool[] */
		public static $results = array();
		/** @var string[] */
		public static $session_keys = array();

		public static function check( $name, $pass, $detail = '' ) {
			self::$results[] = (bool) $pass;
			WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
		}
	}

	/**
	 * A visitor with its own cookies (or Store API Cart-Token) across requests.
	 */
	final class MEP_ETN_Client {
		private $cookies = array();
		private $cart_token = '';
		private $nonce = '';
		private $use_token;

		public function __construct( $use_token = false ) {
			$this->use_token = $use_token;
		}

		public function send( $method, $url, $body = null, $json = false ) {
			$request = array(
				'method'      => $method,
				'timeout'     => 60,
				'redirection' => 0,
				'sslverify'   => false,
				'cookies'     => $this->cookies,
				'headers'     => array(),
			);
			if ( $this->use_token && $this->cart_token ) {
				$request['headers']['Cart-Token'] = $this->cart_token;
			}
			if ( ! $this->use_token && $this->nonce ) {
				$request['headers']['Nonce'] = $this->nonce;
			}
			if ( null !== $body ) {
				if ( $json ) {
					$request['headers']['Content-Type'] = 'application/json';
					$request['body']                    = wp_json_encode( $body );
				} else {
					$request['body'] = $body;
				}
			}
			$response = wp_remote_request( $url, $request );
			if ( is_wp_error( $response ) ) {
				WP_CLI::error( 'HTTP request to ' . $url . ' failed: ' . $response->get_error_message() );
			}
			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				if ( $cookie->expires && $cookie->expires < time() ) {
					unset( $this->cookies[ $cookie->name ] );
					continue;
				}
				$this->cookies[ $cookie->name ] = $cookie->value;
				if ( 0 === strpos( $cookie->name, 'wp_woocommerce_session_' ) ) {
					// WooCommerce 11 joins the parts with "|", older versions with "||".
					$parts                       = explode( '|', urldecode( $cookie->value ) );
					MEP_ETN_Run::$session_keys[] = $parts[0];
				}
			}
			$nonce = wp_remote_retrieve_header( $response, 'nonce' );
			if ( $nonce ) {
				$this->nonce = $nonce;
			}
			$token = wp_remote_retrieve_header( $response, 'cart-token' );
			if ( $this->use_token && $token ) {
				$this->cart_token            = $token;
				MEP_ETN_Run::$session_keys[] = mep_etn_token_customer( $token );
			}
			$raw = wp_remote_retrieve_body( $response );

			return array(
				'code' => (int) wp_remote_retrieve_response_code( $response ),
				'json' => json_decode( $raw, true ),
				'body' => $raw,
			);
		}

		public function token() {
			return $this->cart_token;
		}

		/**
		 * The cart as the Store API reports it (runs woocommerce_check_cart_items).
		 *
		 * @return array{count:int,total:float}
		 */
		public function cart() {
			$cart  = $this->send( 'GET', mep_etn_store_url( 'cart' ) )['json'];
			$items = is_array( $cart ) && isset( $cart['items'] ) && is_array( $cart['items'] ) ? $cart['items'] : array();
			$minor = is_array( $cart ) && isset( $cart['totals']['currency_minor_unit'] ) ? (int) $cart['totals']['currency_minor_unit'] : 2;
			$total = is_array( $cart ) && isset( $cart['totals']['total_price'] ) ? (int) $cart['totals']['total_price'] : 0;

			return array(
				'count' => count( $items ),
				'total' => $total / pow( 10, $minor ),
			);
		}
	}

	function mep_etn_store_url( $route ) {
		return add_query_arg( 'rest_route', '/wc/store/v1/' . $route, home_url( '/' ) );
	}

	function mep_etn_token_customer( $token ) {
		$parts   = explode( '.', (string) $token );
		$payload = isset( $parts[1] ) ? json_decode( base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ) : null;

		return is_array( $payload ) && isset( $payload['user_id'] ) ? (string) $payload['user_id'] : '';
	}

	function mep_etn_ticket_type( $name, $price, $capacity, $extra = array() ) {
		return $extra + array(
			'option_name_t'        => $name,
			'option_price_t'       => (string) $price,
			'option_qty_t'         => (string) $capacity,
			'option_rsv_t'         => '0',
			'option_default_qty_t' => '0',
			'option_qty_t_type'    => 'inputbox',
			'option_ticket_enable' => 'yes',
		);
	}

	/**
	 * An event with its hidden helper product, the way the editor saves one.
	 *
	 * @return array{event_id:int,product_id:int,date:string}
	 */
	function mep_etn_create_event( $title, $ticket_types, $meta_extra = array() ) {
		$start_ts = strtotime( current_time( 'Y-m-d H:i:s' ) ) + 30 * DAY_IN_SECONDS;
		$end_ts   = $start_ts + 2 * HOUR_IN_SECONDS;
		$event_id = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => $title ), true );
		if ( is_wp_error( $event_id ) ) {
			WP_CLI::error( 'Could not create test event: ' . $event_id->get_error_message() );
		}
		$meta = $meta_extra + array(
			'event_start_date'        => gmdate( 'Y-m-d', $start_ts ),
			'event_start_time'        => gmdate( 'H:i', $start_ts ),
			'event_end_date'          => gmdate( 'Y-m-d', $end_ts ),
			'event_end_time'          => gmdate( 'H:i', $end_ts ),
			'event_start_datetime'    => gmdate( 'Y-m-d H:i:s', $start_ts ),
			'event_end_datetime'      => gmdate( 'Y-m-d H:i:s', $end_ts ),
			'event_expire_datetime'   => gmdate( 'Y-m-d H:i:s', $end_ts ),
			'event_upcoming_datetime' => gmdate( 'Y-m-d H:i:s', $start_ts ),
			'mep_enable_recurring'    => 'no',
			'mep_reg_status'          => 'on',
			'mep_event_ticket_type'   => $ticket_types,
			'mep_events_extra_prices' => array(),
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $event_id, $key, $value );
		}
		$product_id = (int) get_post_meta( $event_id, 'link_wc_product', true );
		if ( ( ! $product_id || 'product' !== get_post_type( $product_id ) ) && class_exists( 'MPWEM_Hidden_Product' ) ) {
			MPWEM_Hidden_Product::create_hidden_wc_product( $event_id, $title );
			$product_id = (int) get_post_meta( $event_id, 'link_wc_product', true );
		}
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_delete_post( $event_id, true );
			WP_CLI::error( 'The test event got no linked WooCommerce product.' );
		}
		wp_update_post( array( 'ID' => $product_id, 'post_status' => 'publish' ) );

		return array(
			'event_id'   => (int) $event_id,
			'product_id' => $product_id,
			'date'       => gmdate( 'Y-m-d H:i', $start_ts ),
		);
	}

	/**
	 * Classic event page add-to-cart post. Names are sent as PHP must receive them: the
	 * body is form-encoded, so "Early+Bird" reaches PHP as the literal "Early+Bird".
	 *
	 * @param array $rows List of array( ticket name, quantity ).
	 */
	function mep_etn_add( $client, $fixture, $rows ) {
		$body = array(
			'add-to-cart'             => $fixture['product_id'],
			'mep_event_start_date[0]' => $fixture['date'],
			'mep_event_location_cart' => '',
			'mep_same_attendee'       => 'no',
		);
		foreach ( array_values( $rows ) as $i => $row ) {
			$body[ 'option_name[' . $i . ']' ] = $row[0];
			$body[ 'option_qty[' . $i . ']' ]  = (string) $row[1];
		}
		$client->send( 'POST', home_url( '/' ), $body );

		return $client->cart();
	}

	/** Ticket names stored on the newest session's event cart line. */
	function mep_etn_stored_names() {
		global $wpdb;
		$key   = end( MEP_ETN_Run::$session_keys );
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT session_value FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", $key ) );
		$data  = $value ? maybe_unserialize( $value ) : array();
		$cart  = is_array( $data ) && isset( $data['cart'] ) ? maybe_unserialize( $data['cart'] ) : array();
		$names = array();
		foreach ( is_array( $cart ) ? $cart : array() as $line ) {
			foreach ( isset( $line['event_ticket_info'] ) ? (array) $line['event_ticket_info'] : array() as $ticket ) {
				$names[] = $ticket['ticket_name'];
			}
			foreach ( isset( $line['event_user_info'] ) ? (array) $line['event_user_info'] : array() as $user ) {
				$names[] = 'attendee:' . $user['user_ticket_type'];
			}
		}

		return array_values( array_unique( $names ) );
	}

	/** Cart holds of an event: ticket type => quantity. */
	function mep_etn_holds( $event_id ) {
		$holds = array();
		foreach ( get_posts( array( 'post_type' => 'mep_temp_attendee', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'event_id', 'meta_value' => $event_id ) ) as $id ) {
			$type           = (string) get_post_meta( $id, 'ticket_type', true );
			$holds[ $type ] = ( isset( $holds[ $type ] ) ? $holds[ $type ] : 0 ) + (int) get_post_meta( $id, 'ticket_qty', true );
		}
		ksort( $holds );

		return $holds;
	}

	/** Attendee records of an event: ticket type => count. */
	function mep_etn_attendees( $event_id ) {
		global $wpdb;
		$rows   = $wpdb->get_col( $wpdb->prepare(
			"SELECT pm.meta_value FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = 'ea_event_id' AND e.meta_value = %s
			 JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'ea_ticket_type'
			 WHERE p.post_type = 'mep_events_attendees' AND p.post_status <> 'trash'",
			(string) $event_id
		) );
		$counts = array();
		foreach ( $rows as $type ) {
			$counts[ $type ] = ( isset( $counts[ $type ] ) ? $counts[ $type ] : 0 ) + 1;
		}
		ksort( $counts );

		return $counts;
	}

	function mep_etn_describe( $counts ) {
		$out = array();
		foreach ( $counts as $type => $n ) {
			$out[] = $type . ' x' . $n;
		}

		return $out ? implode( ', ', $out ) : 'none';
	}

	function mep_etn_checkout_body() {
		$address = array(
			'first_name' => 'Encoded',
			'last_name'  => 'Name',
			'address_1'  => '1 Main St',
			'city'       => 'San Francisco',
			'state'      => 'CA',
			'postcode'   => '94105',
			'country'    => 'US',
			'phone'      => '5550100',
		);

		return array(
			'billing_address'  => $address + array( 'email' => 'encoded-ticket-name-regression@example.com' ),
			'shipping_address' => $address,
			'payment_method'   => 'cod',
		);
	}

	/**
	 * Seeds a cart line into a session: a cart saved before the fix, under a given name.
	 */
	function mep_etn_seed_session( $customer_id, $fixture, $ticket_name, $qty, $price ) {
		global $wpdb;
		$product  = wc_get_product( $fixture['product_id'] );
		$key      = md5( 'mep-etn-seeded-' . $fixture['product_id'] . $ticket_name );
		$attendee = array( 'user_ticket_type' => $ticket_name, 'ticket_name' => $ticket_name, 'user_ticket_qty' => 1, 'ticket_qty' => 1, 'ticket_price' => $price, 'user_event_date' => $fixture['date'], 'user_event_id' => $fixture['event_id'] );
		$cart     = array(
			$key => array(
				'key'                 => $key,
				'product_id'          => $fixture['product_id'],
				'variation_id'        => 0,
				'variation'           => array(),
				'quantity'            => 1,
				'data_hash'           => wc_get_cart_item_data_hash( $product ),
				'line_tax_data'       => array( 'subtotal' => array(), 'total' => array() ),
				'line_subtotal'       => $price * $qty,
				'line_subtotal_tax'   => 0,
				'line_total'          => $price * $qty,
				'line_tax'            => 0,
				'event_ticket_info'   => array( array( 'ticket_name' => $ticket_name, 'ticket_price' => $price, 'ticket_qty' => $qty, 'max_qty' => 0, 'event_date' => $fixture['date'], 'event_id' => $fixture['event_id'] ) ),
				'event_user_info'     => array_fill( 0, $qty, $attendee ),
				'event_tp'            => $price * $qty,
				'event_extra_service' => array(),
				'event_cart_location' => '',
				'event_cart_date'     => $fixture['date'],
				'event_id'            => $fixture['event_id'],
			),
		);
		$wpdb->replace(
			$wpdb->prefix . 'woocommerce_sessions',
			array(
				'session_key'    => $customer_id,
				'session_value'  => maybe_serialize( array( 'cart' => maybe_serialize( $cart ) ) ),
				'session_expiry' => time() + DAY_IN_SECONDS,
			)
		);
		wp_cache_delete( WC_Cache_Helper::get_cache_prefix( WC_SESSION_CACHE_GROUP ) . $customer_id, WC_SESSION_CACHE_GROUP );
	}

	/** Checkout of a seeded cart: order id (0 when refused) and the HTTP code. */
	function mep_etn_seeded_checkout( $fixture, $ticket_name, $qty, $price ) {
		$client = new MEP_ETN_Client( true );
		$client->send( 'GET', mep_etn_store_url( 'cart' ) );
		mep_etn_seed_session( mep_etn_token_customer( $client->token() ), $fixture, $ticket_name, $qty, $price );
		$res = $client->send( 'POST', mep_etn_store_url( 'checkout' ), mep_etn_checkout_body(), true );

		return array(
			'order_id' => is_array( $res['json'] ) && isset( $res['json']['order_id'] ) ? (int) $res['json']['order_id'] : 0,
			'code'     => $res['code'],
		);
	}

	/** Native checkout AJAX call as the registration modal sends it. */
	function mep_etn_native( $fixture, $tickets ) {
		$client = new MEP_ETN_Client();
		$res    = $client->send( 'POST', admin_url( 'admin-ajax.php' ), array(
			'action'          => 'mep_native_checkout',
			'nonce'           => wp_create_nonce( 'mep_native_checkout_nonce' ),
			'event_id'        => $fixture['event_id'],
			'event_date'      => $fixture['date'],
			'billing_name'    => 'Native Guest',
			'billing_email'   => 'encoded-ticket-name-native@example.com',
			'billing_phone'   => '5550100',
			'ticket_data'     => wp_json_encode( $tickets ),
			'attendee_fields' => '',
			'payment_method'  => '',
		) );

		return array(
			'success' => is_array( $res['json'] ) && ! empty( $res['json']['success'] ),
			'message' => is_array( $res['json'] ) && isset( $res['json']['data']['message'] ) ? (string) $res['json']['data']['message'] : substr( $res['body'], 0, 160 ),
		);
	}

	function mep_etn_orders( $product_ids, $since ) {
		$found = array();
		foreach ( wc_get_orders( array( 'limit' => -1, 'date_created' => '>=' . $since, 'type' => 'shop_order' ) ) as $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( in_array( (int) $item->get_product_id(), $product_ids, true ) ) {
					$found[ $order->get_id() ] = $order;
				}
			}
		}

		return $found;
	}

	function mep_etn_cleanup( $fixtures, $since ) {
		global $wpdb;
		$product_ids = array_map( 'intval', wp_list_pluck( $fixtures, 'product_id' ) );
		foreach ( mep_etn_orders( $product_ids, $since ) as $order ) {
			$order->delete( true );
		}
		foreach ( $fixtures as $fixture ) {
			foreach ( array( 'mep_temp_attendee' => 'event_id', 'mep_events_attendees' => 'ea_event_id', 'mep_custom_order' => '_mep_event_id' ) as $post_type => $meta_key ) {
				$ids = get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => $meta_key, 'meta_value' => $fixture['event_id'] ) );
				foreach ( $ids as $id ) {
					wp_delete_post( $id, true );
				}
			}
			wp_delete_post( $fixture['product_id'], true );
			wp_delete_post( $fixture['event_id'], true );
		}
		foreach ( array_unique( array_filter( MEP_ETN_Run::$session_keys ) ) as $session_key ) {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $session_key ) );
		}
	}

	/* ------------------------------------------------------------------------------------ */

	$mep_etn_since       = time() - MINUTE_IN_SECONDS;
	$mep_etn_fixtures    = array();
	$mep_etn_payment_opt = get_option( 'payment_setting_sec', null );
	$mep_etn_cod_opt     = get_option( 'woocommerce_cod_settings', null );

	try {
		// The checkout cases pay by Cash on delivery, which must be on for virtual orders.
		update_option( 'woocommerce_cod_settings', array_merge( (array) $mep_etn_cod_opt, array( 'enabled' => 'yes', 'enable_for_virtual' => 'yes', 'enable_for_methods' => array() ) ) );

		// The report: one ticket type "Early Bird", $10, capacity 1, Global Quantity off.
		$off    = $mep_etn_fixtures[] = mep_etn_create_event( 'ETN regression - per ticket type', array( mep_etn_ticket_type( 'Early Bird', 10, 1 ) ) );
		$global = $mep_etn_fixtures[] = mep_etn_create_event( 'ETN regression - global quantity', array( mep_etn_ticket_type( 'Early Bird', 10, 1 ) ), array( 'enable_global_qty' => 'on', 'mep_total_seat_qty' => '1' ) );
		$names  = $mep_etn_fixtures[] = mep_etn_create_event( 'ETN regression - name spellings', array(
			mep_etn_ticket_type( "Kid's Pass", 5, 1 ),
			mep_etn_ticket_type( 'R&B Night', 7, 1 ),
			mep_etn_ticket_type( 'A+B', 20, 5 ),
			mep_etn_ticket_type( 'A B', 30, 5 ),
			mep_etn_ticket_type( 'Walk In', 3, '' ),
		) );
		$native = $mep_etn_fixtures[] = mep_etn_create_event( 'ETN regression - native', array( mep_etn_ticket_type( 'Early Bird', 0, 1 ) ) );
		WP_CLI::log( sprintf( 'Fixtures: per type #%d, global #%d, spellings #%d, native #%d', $off['event_id'], $global['event_id'], $names['event_id'], $native['event_id'] ) );

		// --- The seat count itself --------------------------------------------------------

		$left = MPWEM_Functions::ticket_type_seats_left( $off['event_id'], 'Early+Bird', $off['date'] );
		MEP_ETN_Run::check( 'seats left for "Early+Bird" are those of Early Bird (1)', 1 === $left, wp_json_encode( $left ) );
		$left = MPWEM_Functions::ticket_type_seats_left( $off['event_id'], 'No Such Ticket', $off['date'] );
		MEP_ETN_Run::check( 'a ticket name that matches no ticket type has no seats (0, not unlimited)', 0 === $left, wp_json_encode( $left ) );
		$left = MPWEM_Functions::ticket_type_seats_left( $names['event_id'], 'Walk In', $names['date'] );
		MEP_ETN_Run::check( 'a ticket type with no capacity entered stays unlimited (null)', null === $left, wp_json_encode( $left ) );

		// --- Add to cart: the reported request and its controls -----------------------------

		$cart = mep_etn_add( new MEP_ETN_Client(), $off, array( array( 'Early Bird', 2 ) ) );
		MEP_ETN_Run::check( 'control: "Early Bird" 2 of 1 is refused', 0 === $cart['count'], sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $off, array( array( 'Early+Bird', 2 ) ) );
		MEP_ETN_Run::check( 'reported: "Early+Bird" 2 of 1 is refused', 0 === $cart['count'], sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );
		MEP_ETN_Run::check( 'and leaves no cart hold', array() === mep_etn_holds( $off['event_id'] ), mep_etn_describe( mep_etn_holds( $off['event_id'] ) ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $off, array( array( 'Early&#32;Bird', 2 ) ) );
		MEP_ETN_Run::check( 'an HTML-entity spelling 2 of 1 is refused', 0 === $cart['count'], sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $off, array( array( 'Early Bird', 1 ), array( 'Early+Bird', 1 ) ) );
		MEP_ETN_Run::check( 'two spellings of one type (1 + 1 of 1) are added up and refused', 0 === $cart['count'], sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $global, array( array( 'Early+Bird', 2 ) ) );
		MEP_ETN_Run::check( 'Global Quantity event: "Early+Bird" 2 of 1 is refused', 0 === $cart['count'], sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );

		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $off, array( array( 'Early+Bird', 1 ) ) );
		$stored = mep_etn_stored_names();
		MEP_ETN_Run::check( '"Early+Bird" 1 of 1 is booked at $10 under the configured name', 1 === $cart['count'] && abs( $cart['total'] - 10 ) < 0.001 && array( 'Early Bird', 'attendee:Early Bird' ) === $stored, sprintf( '%d line(s), total %.2f, stored %s', $cart['count'], $cart['total'], wp_json_encode( $stored ) ) );
		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $off, array( array( 'Early Bird', 1 ) ) );
		MEP_ETN_Run::check( 'control: "Early Bird" 1 of 1 is booked at $10', 1 === $cart['count'] && abs( $cart['total'] - 10 ) < 0.001 && array( 'Early Bird', 'attendee:Early Bird' ) === mep_etn_stored_names(), sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );

		// The cart hold of an encoded booking counts against the configured ticket type.
		$hold   = $mep_etn_fixtures[] = mep_etn_create_event( 'ETN regression - cart hold', array( mep_etn_ticket_type( 'Early Bird', 10, 1 ) ) );
		$cart   = mep_etn_add( new MEP_ETN_Client(), $hold, array( array( 'Early+Bird', 1 ) ) );
		MEP_ETN_Run::check( 'the cart hold of "Early+Bird" 1 names Early Bird', 1 === $cart['count'] && array( 'Early Bird' => 1 ) === mep_etn_holds( $hold['event_id'] ), mep_etn_describe( mep_etn_holds( $hold['event_id'] ) ) );

		// --- Ticket names with an apostrophe, an ampersand, "+" and no capacity ------------

		$cart = mep_etn_add( new MEP_ETN_Client(), $names, array( array( "Kid's Pass", 2 ) ) );
		MEP_ETN_Run::check( "\"Kid's Pass\" 2 of 1 is refused", 0 === $cart['count'], sprintf( '%d line(s)', $cart['count'] ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $names, array( array( "Kid&#039;s+Pass", 2 ) ) );
		MEP_ETN_Run::check( "an encoded \"Kid's Pass\" 2 of 1 is refused", 0 === $cart['count'], sprintf( '%d line(s)', $cart['count'] ) );
		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $names, array( array( "Kid's Pass", 1 ) ) );
		MEP_ETN_Run::check( "\"Kid's Pass\" 1 of 1 is booked at $5 under its own name", 1 === $cart['count'] && abs( $cart['total'] - 5 ) < 0.001 && array( "Kid's Pass", "attendee:Kid's Pass" ) === mep_etn_stored_names(), wp_json_encode( mep_etn_stored_names() ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $names, array( array( 'R&amp;B+Night', 2 ) ) );
		MEP_ETN_Run::check( 'an encoded "R&B Night" 2 of 1 is refused', 0 === $cart['count'], sprintf( '%d line(s)', $cart['count'] ) );
		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $names, array( array( 'R&B Night', 1 ) ) );
		MEP_ETN_Run::check( '"R&B Night" 1 of 1 is booked at $7 under its own name', 1 === $cart['count'] && abs( $cart['total'] - 7 ) < 0.001 && array( 'R&B Night', 'attendee:R&B Night' ) === mep_etn_stored_names(), wp_json_encode( mep_etn_stored_names() ) );
		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $names, array( array( 'A+B', 1 ) ) );
		MEP_ETN_Run::check( '"A+B" stays its own ticket type ($20), not "A B"', 1 === $cart['count'] && abs( $cart['total'] - 20 ) < 0.001 && array( 'A+B', 'attendee:A+B' ) === mep_etn_stored_names(), sprintf( 'total %.2f, stored %s', $cart['total'], wp_json_encode( mep_etn_stored_names() ) ) );
		$client = new MEP_ETN_Client();
		$cart   = mep_etn_add( $client, $names, array( array( 'A B', 1 ) ) );
		MEP_ETN_Run::check( '"A B" stays its own ticket type ($30)', 1 === $cart['count'] && abs( $cart['total'] - 30 ) < 0.001 && array( 'A B', 'attendee:A B' ) === mep_etn_stored_names(), sprintf( 'total %.2f, stored %s', $cart['total'], wp_json_encode( mep_etn_stored_names() ) ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $names, array( array( 'Walk+In', 40 ) ) );
		MEP_ETN_Run::check( 'a ticket type with no capacity entered still accepts 40', 1 === $cart['count'] && abs( $cart['total'] - 120 ) < 0.001, sprintf( '%d line(s), total %.2f', $cart['count'], $cart['total'] ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $names, array( array( 'Not+A+Ticket', 1 ) ) );
		MEP_ETN_Run::check( 'a name that is no ticket type is refused', 0 === $cart['count'], sprintf( '%d line(s)', $cart['count'] ) );

		// --- Checkout re-check of carts saved under an encoded name -----------------------

		$res = mep_etn_seeded_checkout( $off, 'Early+Bird', 2, 10 );
		MEP_ETN_Run::check( 'a saved cart with "Early+Bird" x2 of 1 places no order', 0 === $res['order_id'] && array() === mep_etn_attendees( $off['event_id'] ), sprintf( 'HTTP %d, order %s, attendees: %s', $res['code'], $res['order_id'] ?: '-', mep_etn_describe( mep_etn_attendees( $off['event_id'] ) ) ) );
		$res = mep_etn_seeded_checkout( $off, 'Ghost Ticket', 1, 10 );
		MEP_ETN_Run::check( 'a saved cart naming no ticket type places no order', 0 === $res['order_id'] && array() === mep_etn_attendees( $off['event_id'] ), sprintf( 'HTTP %d, order %s', $res['code'], $res['order_id'] ?: '-' ) );
		$res = mep_etn_seeded_checkout( $off, 'Early Bird', 1, 10 );
		MEP_ETN_Run::check( 'control: a saved cart with "Early Bird" x1 of 1 checks out', $res['order_id'] > 0 && array( 'Early Bird' => 1 ) === mep_etn_attendees( $off['event_id'] ), sprintf( 'HTTP %d, order %s, attendees: %s', $res['code'], $res['order_id'] ?: '-', mep_etn_describe( mep_etn_attendees( $off['event_id'] ) ) ) );
		$res = mep_etn_seeded_checkout( $off, 'Early+Bird', 1, 10 );
		MEP_ETN_Run::check( 'once sold out, a saved cart with "Early+Bird" x1 places no order', 0 === $res['order_id'] && array( 'Early Bird' => 1 ) === mep_etn_attendees( $off['event_id'] ), sprintf( 'HTTP %d, order %s, attendees: %s', $res['code'], $res['order_id'] ?: '-', mep_etn_describe( mep_etn_attendees( $off['event_id'] ) ) ) );
		$cart = mep_etn_add( new MEP_ETN_Client(), $off, array( array( 'Early+Bird', 1 ) ) );
		MEP_ETN_Run::check( 'once sold out, "Early+Bird" 1 is refused at add to cart', 0 === $cart['count'], sprintf( '%d line(s)', $cart['count'] ) );

		// --- Native checkout (WooCommerce payment switched off) --------------------------

		update_option( 'payment_setting_sec', array_merge( (array) $mep_etn_payment_opt, array( 'mep_enable_wc_payment' => 'off' ) ) );
		$res = mep_etn_native( $native, array( array( 'ticket_name' => 'Early+Bird', 'ticket_qty' => 2 ) ) );
		MEP_ETN_Run::check( 'native checkout refuses "Early+Bird" 2 of 1', ! $res['success'] && array() === mep_etn_attendees( $native['event_id'] ), $res['message'] . ' attendees: ' . mep_etn_describe( mep_etn_attendees( $native['event_id'] ) ) );
		$res = mep_etn_native( $native, array( array( 'ticket_name' => 'Early Bird', 'ticket_qty' => 1 ), array( 'ticket_name' => 'Early+Bird', 'ticket_qty' => 1 ) ) );
		MEP_ETN_Run::check( 'native checkout adds up two spellings (1 + 1 of 1) and refuses', ! $res['success'] && array() === mep_etn_attendees( $native['event_id'] ), $res['message'] );
		$res = mep_etn_native( $native, array( array( 'ticket_name' => 'Early+Bird', 'ticket_qty' => 1 ) ) );
		MEP_ETN_Run::check( 'native checkout books "Early+Bird" 1 of 1 as Early Bird', $res['success'] && array( 'Early Bird' => 1 ) === mep_etn_attendees( $native['event_id'] ), $res['message'] . ' attendees: ' . mep_etn_describe( mep_etn_attendees( $native['event_id'] ) ) );
		$res = mep_etn_native( $native, array( array( 'ticket_name' => 'Early+Bird', 'ticket_qty' => 1 ) ) );
		MEP_ETN_Run::check( 'native checkout then refuses "Early+Bird" 1 more', ! $res['success'] && array( 'Early Bird' => 1 ) === mep_etn_attendees( $native['event_id'] ), $res['message'] );
		$res = mep_etn_native( $native, array( array( 'ticket_name' => 'Not+A+Ticket', 'ticket_qty' => 1 ) ) );
		MEP_ETN_Run::check( 'native checkout refuses a name that is no ticket type', ! $res['success'], $res['message'] );
	} finally {
		if ( null === $mep_etn_cod_opt ) {
			delete_option( 'woocommerce_cod_settings' );
		} else {
			update_option( 'woocommerce_cod_settings', $mep_etn_cod_opt );
		}
		if ( null === $mep_etn_payment_opt ) {
			delete_option( 'payment_setting_sec' );
		} else {
			update_option( 'payment_setting_sec', $mep_etn_payment_opt );
		}
		mep_etn_cleanup( $mep_etn_fixtures, $mep_etn_since );
	}

	$mep_etn_failed = count( array_filter( MEP_ETN_Run::$results, function ( $pass ) {
		return ! $pass;
	} ) );
	WP_CLI::log( sprintf( '%d checks, %d passed, %d failed.', count( MEP_ETN_Run::$results ), count( MEP_ETN_Run::$results ) - $mep_etn_failed, $mep_etn_failed ) );
	if ( $mep_etn_failed ) {
		WP_CLI::halt( 1 );
	}
