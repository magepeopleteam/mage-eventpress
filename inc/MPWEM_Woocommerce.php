<?php
	/*
* @Author 		engr.sumonazma@gmail.com
* Copyright: 	mage-people.com
*/
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	if ( ! class_exists( 'MPWEM_Woocommerce' ) ) {
		class MPWEM_Woocommerce {
			/**
			 * The single live instance, kept so background jobs can reach the very same
			 * handler the checkout uses instead of constructing a second one - the
			 * constructor registers every hook, so `new MPWEM_Woocommerce()` would
			 * double-register all of them for the rest of the request.
			 *
			 * @var MPWEM_Woocommerce|null
			 */
			private static $instance = null;

			/**
			 * @return MPWEM_Woocommerce|null Null until the plugin has booted.
			 */
			public static function instance() {
				return self::$instance;
			}

			public function __construct() {
				self::$instance = $this;
				add_filter( 'woocommerce_is_purchasable', array( $this, 'make_event_product_purchasable' ), 10, 2 );
				add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 90, 3 );
				// Seat holds follow the cart line: held once it is added, released when it
				// is removed or the cart is emptied, held again when an undo restores it.
				add_action( 'woocommerce_add_to_cart', array( $this, 'hold_cart_seats' ), 10, 6 );
				add_action( 'woocommerce_remove_cart_item', array( $this, 'release_cart_seats' ), 10, 2 );
				add_action( 'woocommerce_cart_item_restored', array( $this, 'restore_cart_seats' ), 10, 2 );
				add_action( 'woocommerce_before_cart_emptied', array( $this, 'release_all_cart_seats' ) );
				add_action( 'woocommerce_before_calculate_totals', array( $this, 'before_calculate_totals' ) );
				add_filter( 'woocommerce_get_item_data', array( $this, 'get_item_data' ), 20, 2 );
				add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'add_to_cart_validation' ), 10, 90 );
				add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_event_booking' ), 11, 2 );
				add_action( 'woocommerce_store_api_validate_add_to_cart', array( $this, 'store_api_validate_add_to_cart' ) );
				add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'add_to_cart_redirect' ) );
				/**********************************************/
				add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );
				add_action( 'woocommerce_after_checkout_validation', array( $this, 'after_checkout_validation' ) );
				add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'checkout_create_order_line_item' ), 10, 4 );
				add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 10, 4 );
				add_action( 'woocommerce_checkout_order_processed', array( $this, 'checkout_order_processed' ), 90 );
				add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'checkout_order_processed' ), 90 );
				add_action( 'woocommerce_payment_complete', array( $this, 'clear_cart_after_payment' ) );
				add_action( 'woocommerce_thankyou', array( $this, 'maybe_redirect_after_order' ), 5 );
				add_action( 'woocommerce_thankyou', array( $this, 'clear_cart_after_payment' ) );
				add_filter( 'woocommerce_checkout_fields', array( $this, 'maybe_toggle_billing_fields' ), 20 );
				add_action( 'woocommerce_paypal_payments_woocommerce_order_created_from_cart', array( $this, 'express_order_created_from_cart' ), 10, 2 );
				add_action( 'woocommerce_order_status_changed', array( $this, 'repair_orphan_event_booking' ), 5, 4 );
				/**********************************************/
				// Old dashboard - Replaced by MPWEM_My_Account_Dashboard
				// add_action( 'woocommerce_account_dashboard', array( $this, 'account_dashboard' ) );
				add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 10, 4 );
				add_filter( 'woocommerce_order_formatted_line_subtotal', array( $this, 'order_line_subtotal_suffix' ), 10, 2 );
				add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'order_item_display_meta_value' ), 10, 3 );
				add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'order_item_display_meta_key' ), 10, 3 );
			}
			/**
			 * Show visitor text stored on older event order lines as text, not markup.
			 *
			 * Before 5.7.18 the Location and attendee lines were saved as the visitor
			 * typed them. sanitize_text_field() keeps a "<" followed by a space, and the
			 * wp_kses_post() WooCommerce runs on display turns "< div ..." into a real
			 * element (order screen, emails, My Account). New orders are saved escaped;
			 * this keeps orders placed before that from rendering markup. The filter gets
			 * the value after kses, so it is rebuilt from the stored one.
			 *
			 * @param string             $display_value Value WooCommerce will print.
			 * @param object|null        $meta          Meta object with the stored value.
			 * @param WC_Order_Item|null $item          Order line.
			 * @return string
			 */
			public function order_item_display_meta_value( $display_value, $meta = null, $item = null ) {
				$raw = is_object( $meta ) && isset( $meta->value ) ? $meta->value : null;
				return self::stored_text_as_text( $display_value, $raw, $item );
			}
			/**
			 * Same as order_item_display_meta_value() for the label: older orders
			 * kept the ticket name as typed in the line's meta key.
			 *
			 * @param string             $display_key Label WooCommerce will print.
			 * @param object|null        $meta        Meta object with the stored key.
			 * @param WC_Order_Item|null $item        Order line.
			 * @return string
			 */
			public function order_item_display_meta_key( $display_key, $meta = null, $item = null ) {
				$raw = is_object( $meta ) && isset( $meta->key ) ? $meta->key : null;
				return self::stored_text_as_text( $display_key, $raw, $item );
			}
			/**
			 * Rebuild an event line's stored meta text with "<" + whitespace shown as text.
			 *
			 * @param string             $display Value WooCommerce built.
			 * @param mixed              $raw     Stored key or value.
			 * @param WC_Order_Item|null $item    Order line.
			 * @return string
			 */
			private static function stored_text_as_text( $display, $raw, $item ) {
				if ( ! is_string( $raw ) || ! preg_match( '/<\s/', $raw ) ) {
					return $display;
				}
				if ( ! $item instanceof WC_Order_Item_Product || ! $item->get_meta( 'event_id', true ) ) {
					return $display;
				}
				return wp_kses_post( preg_replace( '/<(?=\s)/', '&lt;', $raw ) );
			}
			/**
			 * Make event-linked WooCommerce products purchasable.
			 * Hidden products (exclude-from-catalog) fail WooCommerce's default is_purchasable check.
			 * Event products must remain purchasable when adding to cart from the event page.
			 *
			 * @param bool       $is_purchasable Whether the product is purchasable.
			 * @param WC_Product $product       The product object.
			 * @return bool
			 */
			public function make_event_product_purchasable( $is_purchasable, $product ) {
				if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
					return $is_purchasable;
				}
				$linked_event_id = get_post_meta( $product->get_id(), 'link_mep_event', true );
				if ( ! empty( $linked_event_id ) && get_post_type( $linked_event_id ) === 'mep_events' && get_post_status( $linked_event_id ) === 'publish' ) {
					return true;
				}
				return $is_purchasable;
			}
			/**
			 * The occurrence the visitor is booking, from the first posted mep_event_start_date[].
			 *
			 * The booking form normally posts a full 'Y-m-d H:i', but a cached page or a stale
			 * link can still post a date-only or midnight value. Resolve that to the day's
			 * real start time here so the cart, order, e-mails and PDF ticket never print
			 * "12:00 AM" for a 2 PM show.
			 */
			public static function get_posted_event_date( $event_id ) {
				$start_date = isset( $_POST['mep_event_start_date'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['mep_event_start_date'] ) ) : [];
				$start_date = (string) current( $start_date );
				// One spelling for every date, so seat counts and stored attendees agree. A day
				// the event does not offer is refused in get_booking_rejection().
				$canonical = MPWEM_Functions::canonical_booking_date( $event_id, $start_date );
				if ( is_string( $canonical ) && '' !== $canonical ) {
					$start_date = $canonical;
				}
				return MPWEM_Functions::resolve_occurrence_datetime( $event_id, $start_date );
			}
			/**
			 * Build the event venue string on the server from the event's own meta.
			 *
			 * @param int $event_id Event post ID.
			 * @return string
			 */
			public static function get_server_event_location( $event_id ) {
				$event_id = absint( $event_id );
				if ( $event_id <= 0 || 'mep_events' !== get_post_type( $event_id ) ) {
					return '';
				}
				$full_location = MPWEM_Functions::get_location( $event_id );
				if ( ! is_array( $full_location ) ) {
					return '';
				}
				return implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $full_location ) ) ) );
			}
			/**
			 * Validate a submitted everyday time slot label against the event's configured slots.
			 *
			 * @param int    $event_id   Event post ID.
			 * @param string $event_date Selected event date/datetime.
			 * @param string $candidate  Submitted time slot label.
			 * @return string Validated slot label from event configuration, or '' when invalid.
			 */
			public static function validate_event_time_slot( $event_id, $event_date, $candidate ) {
				$event_id  = absint( $event_id );
				$candidate = is_scalar( $candidate ) ? trim( sanitize_text_field( (string) $candidate ) ) : '';
				if ( $event_id <= 0 || '' === $candidate || 'mep_events' !== get_post_type( $event_id ) ) {
					return '';
				}
				if ( 'everyday' !== MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' ) ) {
					return '';
				}
				if ( 'yes' !== MPWEM_Global_Function::get_post_info( $event_id, 'mep_disable_ticket_time', 'no' ) ) {
					return '';
				}
				$ts        = $event_date ? strtotime( (string) $event_date ) : false;
				$date_ymd  = $ts ? date( 'Y-m-d', $ts ) : '';
				$all_slots = array_merge(
					(array) MPWEM_Functions::get_all_times( $event_id, $date_ymd ),
					(array) MPWEM_Functions::get_times( $event_id, [], $date_ymd )
				);
				$norm_candidate = trim( html_entity_decode( $candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				foreach ( $all_slots as $slot ) {
					$label = isset( $slot['start']['label'] ) && is_scalar( $slot['start']['label'] ) ? trim( (string) $slot['start']['label'] ) : '';
					if ( '' === $label ) {
						continue;
					}
					$norm_label = trim( sanitize_text_field( html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
					if ( $candidate === $label || $candidate === sanitize_text_field( $label ) || $norm_candidate === $norm_label ) {
						return $label;
					}
				}
				return '';
			}
			public function add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
				$linked_event_id = MPWEM_Global_Function::get_post_info( $product_id, 'link_mep_event', $product_id );
				$product_id      = mep_product_exists( $linked_event_id ) ? $linked_event_id : $product_id;
				if ( get_post_type( $product_id ) == 'mep_events' ) {
					$recurring      = MPWEM_Global_Function::get_post_info( $product_id, 'mep_enable_recurring', 'no' );
					$start_date     = self::get_posted_event_date( $product_id );
					$location       = self::get_server_event_location( $product_id );
					$recurring_date = $recurring == 'yes' && isset( $_POST['recurring_event_date'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['recurring_event_date'] ) ) : [];
					$time_slot_raw  = isset( $_POST['time_slot_name'] ) ? sanitize_text_field( wp_unslash( $_POST['time_slot_name'] ) ) : '';
					$time_slot_text = '' !== $time_slot_raw ? self::validate_event_time_slot( $product_id, $start_date, $time_slot_raw ) : '';
					$ticket_info    = self::get_cart_ticket_info( $product_id );
					// Refuse before anything below holds seats or stores uploads. This filter is
					// the one step every add-to-cart passes through: WooCommerce 11 skips
					// woocommerce_add_to_cart_validation for direct WC()->cart->add_to_cart()
					// calls (order again, other plugins), and the Store API applies this filter
					// before it validates anything.
					$rejection = self::is_store_api_request() ? self::get_store_api_rejection( $product_id ) : '';
					if ( '' === $rejection ) {
						$rejection = self::get_booking_rejection( $product_id, $ticket_info );
					}
					if ( '' !== $rejection ) {
						throw self::booking_exception( $rejection );
					}
					$ticket_price   = self::get_cart_ticket_price( $ticket_info );
					$ex_infos       = self::get_cart_ex_info( $product_id );
					$ex_price       = self::get_cart_ex_price( $ex_infos );
					$user_info      = self::get_attendee_info( $product_id );
					// event_tp below is priced from $ticket_info only, so every attendee must
					// be paid for by a ticket of its own type there.
					if ( is_array( $user_info ) && count( self::limit_attendees_to_tickets( $user_info, $ticket_info ) ) !== count( $user_info ) ) {
						throw self::booking_exception( __( 'The selected tickets do not match the attendee details. Please choose your tickets again on the event page.', 'mage-eventpress' ) );
					}
					$total_price    = $ticket_price + $ex_price;
					if ( ! empty( $time_slot_text ) ) {
						$cart_item_data['event_everyday_time_slot'] = $time_slot_text;
					}
					$cart_item_data['event_ticket_info']        = $ticket_info;
					$cart_item_data['event_user_info']          = $user_info;
					$cart_item_data['event_tp']                 = $total_price;
					$cart_item_data['line_total']               = $total_price;
					$cart_item_data['line_subtotal']            = $total_price;
					$cart_item_data['event_extra_service']      = $ex_infos;
					$cart_item_data['event_cart_location']      = $location;
					$cart_item_data['event_cart_date']          = $start_date;
					$cart_item_data['event_recurring_date']     = array_unique( $recurring_date );
					$cart_item_data['event_recurring_date_arr'] = $recurring_date;
					$cart_item_data['event_cart_display_date']  = $start_date;
					do_action( 'mep_event_cart_data_reg' );
					$cart_item_data['event_id'] = $product_id;
					// Seats are held in hold_cart_seats(), once WooCommerce has really added
					// the line; WooCommerce can still refuse it after this filter.
					//echo '<pre>';print_r( $cart_item_data );echo '</pre>';die();
					$cart_item_data = apply_filters( 'mep_event_cart_item_data', $cart_item_data, $product_id, $total_price, $user_info, $ticket_info, $ex_infos );
				}
				//echo '<pre>';print_r( $cart_item_data );echo '</pre>';die();
				return $cart_item_data;
			}
			/**
			 * The WooCommerce session the current cart belongs to, '' without one.
			 *
			 * @return string
			 */
			private static function cart_session_key() {
				return ( function_exists( 'WC' ) && WC()->session ) ? (string) WC()->session->get_customer_id() : '';
			}
			/**
			 * Whether a cart line is an event booking with ticket rows to hold.
			 *
			 * @param mixed $cart_item Cart line.
			 * @return bool
			 */
			private static function is_event_cart_item( $cart_item ) {
				return is_array( $cart_item )
					&& ! empty( $cart_item['event_id'] )
					&& 'mep_events' === get_post_type( (int) $cart_item['event_id'] )
					&& ! empty( $cart_item['event_ticket_info'] )
					&& is_array( $cart_item['event_ticket_info'] );
			}
			/**
			 * Hold the seats of a line WooCommerce has just added to the cart.
			 *
			 * Holding them here, rather than in add_cart_item_data(), means a line that
			 * WooCommerce refuses after that filter (not purchasable, out of stock, sold
			 * individually and already in the cart) never leaves seats held. Each hold
			 * records its session and cart item key, so removing the line releases
			 * exactly its own seats.
			 *
			 * @param string $cart_item_key  Cart item key.
			 * @param int    $product_id     Product added.
			 * @param int    $quantity       Quantity.
			 * @param int    $variation_id   Variation.
			 * @param array  $variation      Variation attributes.
			 * @param array  $cart_item_data The line's data, event fields included.
			 */
			public function hold_cart_seats( $cart_item_key, $product_id = 0, $quantity = 1, $variation_id = 0, $variation = array(), $cart_item_data = array() ) {
				if ( ! self::is_event_cart_item( $cart_item_data ) ) {
					return;
				}
				$session_key = self::cart_session_key();
				// Adding the same line again must not double its holds.
				mep_temp_attendee_release_for_cart_item( (string) $cart_item_key, $session_key );
				mep_temp_attendee_create_for_cart_ticket_array( (int) $cart_item_data['event_id'], $cart_item_data['event_ticket_info'], $session_key, (string) $cart_item_key );
			}
			/**
			 * Release a line's seats when the customer removes it from the cart.
			 *
			 * Runs before WooCommerce takes the line out, so it is still readable.
			 *
			 * @param string  $cart_item_key Cart item key.
			 * @param WC_Cart $cart          The cart.
			 */
			public function release_cart_seats( $cart_item_key, $cart ) {
				$cart_item = ( is_object( $cart ) && isset( $cart->cart_contents[ $cart_item_key ] ) ) ? $cart->cart_contents[ $cart_item_key ] : array();
				if ( self::is_event_cart_item( $cart_item ) ) {
					mep_temp_attendee_release_for_cart_item( (string) $cart_item_key, self::cart_session_key(), $cart_item );
				}
			}
			/**
			 * Hold the seats again when an undo puts a removed line back.
			 *
			 * @param string  $cart_item_key Cart item key.
			 * @param WC_Cart $cart          The cart.
			 */
			public function restore_cart_seats( $cart_item_key, $cart ) {
				$cart_item = ( is_object( $cart ) && isset( $cart->cart_contents[ $cart_item_key ] ) ) ? $cart->cart_contents[ $cart_item_key ] : array();
				if ( self::is_event_cart_item( $cart_item ) ) {
					$this->hold_cart_seats( $cart_item_key, 0, 1, 0, array(), $cart_item );
				}
			}
			/**
			 * Release the seats of every event line when the cart is emptied.
			 *
			 * Only this cart's own holds are touched. After checkout the order has
			 * already released them, so this finds nothing left to do.
			 */
			public function release_all_cart_seats() {
				if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
					return;
				}
				$session_key = self::cart_session_key();
				foreach ( WC()->cart->get_cart_contents() as $cart_item_key => $cart_item ) {
					if ( self::is_event_cart_item( $cart_item ) ) {
						mep_temp_attendee_release_for_cart_item( (string) $cart_item_key, $session_key );
					}
				}
			}
			public function before_calculate_totals( $cart_object ) {
				foreach ( $cart_object->cart_contents as $key => $value ) {
					$event_id = is_array($value) && array_key_exists( 'event_id', $value ) ? $value['event_id'] : 0;
					if ( get_post_type( $event_id ) == 'mep_events' ) {
						/*
						 * 'event_tp' is written alongside 'event_id' in add_cart_item_data(),
						 * so the two normally travel together — but a cart item can reach here
						 * with only the id (a cart persisted across an update, an "order again",
						 * or a third-party plugin re-injecting stored item data). Reading it
						 * blind emitted "Undefined array key event_tp" AND, far worse, passed
						 * null into set_price() — which WooCommerce formats to '' and prices the
						 * whole line at zero. Leave WooCommerce's own product price alone when we
						 * have no stored event total to apply; a correct fallback price beats a
						 * free ticket.
						 */
						if ( ! array_key_exists( 'event_tp', $value ) || '' === $value['event_tp'] || null === $value['event_tp'] ) {
							continue;
						}
						$event_total_price = $value['event_tp'];
						$value['data']->set_price( $event_total_price );
						$value['data']->set_regular_price( $event_total_price );
						$value['data']->set_sale_price( $event_total_price );
						$value['data']->set_sold_individually( 'yes' );
						$value['data']->get_price();
					}
				}
			}
			public function get_item_data( $item_data, $cart_item ) {
				ob_start();
				$eid = is_array( $cart_item ) && array_key_exists( 'event_id', $cart_item ) ? $cart_item['event_id'] : 0;
				if ( get_post_type( $eid ) == 'mep_events' ) {
					$general_setting_sec  = MPWEM_Global_Function::get_setting( 'general_setting_sec' );
					$hide_location_status = is_array( $general_setting_sec ) && array_key_exists( 'mep_hide_location_from_order_page', $general_setting_sec ) ? $general_setting_sec['mep_hide_location_from_order_page'] : 'no';
					$hide_date_status     = is_array( $general_setting_sec ) && array_key_exists( 'mep_hide_date_from_order_page', $general_setting_sec ) ? $general_setting_sec['mep_hide_date_from_order_page'] : 'no';
					$user_info            = is_array( $cart_item ) && array_key_exists( 'event_user_info', $cart_item ) ? $cart_item['event_user_info'] : [];
					$ticket_type_arr      = is_array( $cart_item ) && array_key_exists( 'event_ticket_info', $cart_item ) ? $cart_item['event_ticket_info'] : [];
					$event_extra_service  = is_array( $cart_item ) && array_key_exists( 'event_extra_service', $cart_item ) ? $cart_item['event_extra_service'] : [];
					$event_date           = is_array( $cart_item ) && array_key_exists( 'event_cart_date', $cart_item ) ? $cart_item['event_cart_date'] : '';
					$date_format          = MPWEM_Global_Function::check_time_exit_date( $event_date ) ? 'full' : 'date';
					$location             = is_array( $cart_item ) && array_key_exists( 'event_cart_location', $cart_item ) ? $cart_item['event_cart_location'] : '';
					$same_attendee        = is_array( $general_setting_sec ) && array_key_exists( 'mep_enable_same_attendee', $general_setting_sec ) ? $general_setting_sec['mep_enable_same_attendee'] : 'no';
					$form_array           = MPWEM_Layout::get_form_array( $eid );
					?>
                    <div class="mep-cart-details" style="display:block;width:100%;margin:6px 0 0;padding:0;font-size:13px;line-height:1.5;color:#2c2c34;text-align:left;">
						<?php if ( $hide_date_status == 'no' || ( $location && $hide_location_status == 'no' ) ) { ?>
                            <div class="mep-cart-details__section" style="display:block;margin:0 0 12px;padding:12px;background:#f7f7f9;border:1px solid #ececf1;">
								<?php if ( $hide_date_status == 'no' ) { ?>
                                    <strong style="color:#6f6f7a;"><?php esc_html_e( 'Date', 'mage-eventpress' ); ?>:</strong>&nbsp;<?php echo esc_html( MPWEM_Global_Function::date_format( $event_date, $date_format, $eid ) ); ?><br />
								<?php } ?>
								<?php if ( $location && $hide_location_status == 'no' ) { ?>
                                    <strong style="color:#6f6f7a;"><?php esc_html_e( 'Location', 'mage-eventpress' ); ?>:</strong>&nbsp;<?php echo esc_html( $location ); ?><br />
								<?php } ?>
                            </div>
						<?php }
							if ( ( $same_attendee == 'yes' || $same_attendee == 'must' ) && is_array( $user_info ) && sizeof( $user_info ) > 0 && is_array( $form_array ) && sizeof( $form_array ) > 0 ) {
								if ( is_array( $ticket_type_arr ) && sizeof( $ticket_type_arr ) > 0 ) {
									$_event_type_ci = MPWEM_Global_Function::get_post_info( $eid, 'mep_event_type', 'offline' );
									$_mode_map_ci   = [];
									if ( $_event_type_ci === 'hybrid' ) {
										$_types_ci = get_post_meta( $eid, 'mep_event_ticket_type', true );
										if ( is_array( $_types_ci ) ) {
											foreach ( $_types_ci as $_t ) {
												if ( ! empty( $_t['option_name_t'] ) ) {
													$_mode_map_ci[ $_t['option_name_t'] ] = isset( $_t['option_ticket_mode_t'] ) ? $_t['option_ticket_mode_t'] : 'inperson';
												}
											}
										}
									}
									?>
                                    <div class="mep-cart-details__section" style="display:block;margin:0 0 12px;padding:12px;background:#f7f7f9;border:1px solid #ececf1;">
                                        <p style="margin:0 0 10px;padding:0 0 8px;border-bottom:1px solid #e4e4ec;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#5b5b66;"><?php esc_html_e( 'Ticket Information', 'mage-eventpress' ); ?></p>
                                        <table class="mep-cart-details-table" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;">
                                            <tbody>
											<?php
												foreach ( $ticket_type_arr as $ticket ) {
													$_badge = '';
													if ( $_event_type_ci === 'hybrid' ) {
														$_mode  = isset( $_mode_map_ci[ $ticket['ticket_name'] ] ) ? $_mode_map_ci[ $ticket['ticket_name'] ] : 'inperson';
														$_label = $_mode === 'online' ? esc_html__( 'Online Event', 'mage-eventpress' ) : esc_html__( 'In Person', 'mage-eventpress' );
														$_cls   = $_mode === 'online' ? 'mep-ticket-mode-badge--online' : 'mep-ticket-mode-badge--inperson';
														$_badge = ' <span class="mep-ticket-mode-badge ' . $_cls . '" style="display:inline-block;margin-left:6px;padding:2px 7px;border-radius:999px;font-size:10px;font-weight:700;line-height:1.4;vertical-align:middle;">' . $_label . '</span>';
													}
													$line_total  = (float) $ticket['ticket_price'] * (float) $ticket['ticket_qty'];
													$ticket_text = '<tr>'
														. '<td style="padding:8px 0;vertical-align:top;border-bottom:1px solid #ececf1;font-weight:600;color:#1f1f27;">' . esc_html( $ticket['ticket_name'] ) . $_badge . '</td>'
														. '<td style="padding:8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;color:#6f6f7a;font-size:12px;">' . wc_price( (float) $ticket['ticket_price'] ) . MPWEM_Global_Function::order_price_suffix( $eid, $ticket['ticket_price'] ) . ' &times; ' . esc_html( $ticket['ticket_qty'] ) . '</td>'
														. '<td style="padding:8px 0 8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;font-weight:700;color:#1f1f27;">' . wc_price( $line_total ) . '</td>'
														. '</tr>';
													echo apply_filters( 'mpwem_display_ticket_in_cart_list', $ticket_text, $ticket, $eid );
													do_action( 'mep_cart_after_ticket_type', $ticket );
												}
											?>
                                            </tbody>
                                        </table>
                                    </div>
									<?php
								}
								$user = current( $user_info );
								self::show_attendee( $user, $form_array );
							} else {
								if ( is_array( $user_info ) && sizeof( $user_info ) > 0 ) {
									foreach ( $user_info as $user ) {
										self::show_attendee( $user, $form_array, 'no' );
									}
								}
							}
							if ( is_array( $event_extra_service ) && sizeof( $event_extra_service ) > 0 ) {
								?>
                                <div class="mep-cart-details__section" style="display:block;margin:0 0 12px;padding:12px;background:#f7f7f9;border:1px solid #ececf1;">
                                    <p style="margin:0 0 10px;padding:0 0 8px;border-bottom:1px solid #e4e4ec;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#5b5b66;"><?php esc_html_e( 'Extra Service', 'mage-eventpress' ); ?></p>
                                    <table class="mep-cart-details-table" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;">
                                        <tbody>
										<?php foreach ( $event_extra_service as $extra_service ) {
											$ex_total = (float) $extra_service['service_price'] * (float) $extra_service['service_qty'];
											echo '<tr>'
												. '<td style="padding:8px 0;vertical-align:top;border-bottom:1px solid #ececf1;font-weight:600;color:#1f1f27;">' . esc_html( $extra_service['service_name'] ) . '</td>'
												. '<td style="padding:8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;color:#6f6f7a;font-size:12px;">' . wc_price( (float) $extra_service['service_price'] ) . MPWEM_Global_Function::order_price_suffix( $eid, $extra_service['service_price'] ) . ' &times; ' . esc_html( $extra_service['service_qty'] ) . '</td>'
												. '<td style="padding:8px 0 8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;font-weight:700;color:#1f1f27;">' . wc_price( $ex_total ) . '</td>'
												. '</tr>';
										} ?>
                                        </tbody>
                                    </table>
                                </div>
								<?php
							}
						?>
                    </div>
					<?php
					do_action( 'mep_after_cart_item_display_list', $cart_item );
				}
				$item_data[] = array( 'key' => __( 'Details Information', 'mage-eventpress' ), 'value' => ob_get_clean() );
				return $item_data;
			}
			/**
			 * Seat guard for every checkout path.
			 *
			 * woocommerce_check_cart_items fires on the cart page, inside
			 * WC_Checkout::process_checkout() for the classic checkout, and inside the Store
			 * API's CartController::validate_cart(), which converts the notices this raises
			 * into API errors. Hooking it therefore covers block checkout and the express
			 * payment flows too, which woocommerce_after_checkout_validation never sees.
			 */
			public function check_cart_items() {
				self::remove_cancelled_event_items();
				self::remove_unbookable_event_items();
				self::remove_ticketless_event_items();
				self::validate_cart_seat_availability();
			}
			/**
			 * Takes lines for events cancelled after they were added out of the cart.
			 *
			 * The add-to-cart guards refuse a cancelled event, but a visitor may have put
			 * tickets in the cart before the organiser cancelled it. Runs in the same three
			 * places as remove_ticketless_event_items(), so neither the classic nor the
			 * block / express checkout can still place the order.
			 */
			private static function remove_cancelled_event_items() {
				if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
					return;
				}
				foreach ( WC()->cart->get_cart() as $cart_item_key => $values ) {
					$event_id = is_array( $values ) && array_key_exists( 'event_id', $values ) ? (int) $values['event_id'] : 0;
					if ( ! $event_id || get_post_type( $event_id ) !== 'mep_events' || ! MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
						continue;
					}
					WC()->cart->remove_cart_item( $cart_item_key );
					wc_add_notice( sprintf(
					/* translators: %s: event name. */
						__( '%s was removed from your cart because the event has been cancelled.', 'mage-eventpress' ),
						esc_html( get_the_title( $event_id ) )
					), 'error' );
				}
			}
			/**
			 * Takes lines for events that are no longer bookable for this visitor out of the cart.
			 *
			 * An event may have been bookable when the customer added its tickets, but has
			 * since been drafted, made private, given a password, restricted to members,
			 * closed, or its dates changed or removed. Runs on the cart page, in classic
			 * checkout, and in Store API validation (block and express checkout).
			 */
			private static function remove_unbookable_event_items() {
				if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
					return;
				}
				foreach ( WC()->cart->get_cart() as $cart_item_key => $values ) {
					$event_id = is_array( $values ) && array_key_exists( 'event_id', $values ) ? (int) $values['event_id'] : 0;
					if ( ! $event_id || get_post_type( $event_id ) !== 'mep_events' ) {
						continue;
					}
					// Cancelled events are handled by remove_cancelled_event_items() with its own notice.
					if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
						continue;
					}
					$reason = '';
					$title  = get_the_title( $event_id );
					if ( get_post_status( $event_id ) !== 'publish' && ! current_user_can( 'edit_post', $event_id ) ) {
						$reason = sprintf(
							/* translators: %s: event name. */
							__( '%s was removed from your cart because the event is no longer available.', 'mage-eventpress' ),
							esc_html( $title )
						);
					} elseif ( post_password_required( $event_id ) ) {
						$reason = sprintf(
							/* translators: %s: event name. */
							__( '%s was removed from your cart because the event is password-protected.', 'mage-eventpress' ),
							esc_html( $title )
						);
					} elseif ( ! MPWEM_Global_Function::user_can_register_for_event( $event_id ) ) {
						$reason = sprintf(
							/* translators: %s: event name. */
							__( '%s was removed from your cart because this event is available for members only.', 'mage-eventpress' ),
							esc_html( $title )
						);
					} elseif ( ! MPWEM_Global_Function::is_bookable_event( $event_id ) ) {
						$reason = sprintf(
							/* translators: %s: event name. */
							__( '%s was removed from your cart because booking for this event is closed.', 'mage-eventpress' ),
							esc_html( $title )
						);
					} else {
						$dates = MPWEM_Functions::get_dates( $event_id );
						if ( ! is_array( $dates ) || empty( $dates ) ) {
							$reason = sprintf(
								/* translators: %s: event name. */
								__( '%s was removed from your cart because the event has no upcoming dates.', 'mage-eventpress' ),
								esc_html( $title )
							);
						} elseif ( ! self::cart_item_date_is_offered( $event_id, $values ) ) {
							$reason = sprintf(
								/* translators: %s: event name. */
								__( '%s was removed from your cart because the selected date is no longer available.', 'mage-eventpress' ),
								esc_html( $title )
							);
						} elseif ( '' !== ( $closed_ticket = self::get_closed_ticket_name( $event_id, isset( $values['event_ticket_info'] ) ? $values['event_ticket_info'] : array() ) ) ) {
							// The line was priced when it was added; its tickets must still be on
							// sale when the order is placed (an Early Bird kept in the cart past its
							// Sale Ends would otherwise check out at the early price).
							$reason = sprintf(
								/* translators: 1: event name, 2: ticket type name. */
								__( '%1$s was removed from your cart because %2$s tickets are no longer on sale.', 'mage-eventpress' ),
								esc_html( $title ),
								esc_html( $closed_ticket )
							);
						}
					}
					if ( '' !== $reason ) {
						WC()->cart->remove_cart_item( $cart_item_key );
						wc_add_notice( $reason, 'error' );
					}
				}
			}
			/**
			 * Whether the dates stored on a cart item are still offered by the event.
			 *
			 * @param int   $event_id Event post ID.
			 * @param array $values   Cart item values.
			 * @return bool
			 */
			private static function cart_item_date_is_offered( $event_id, $values ) {
				$dates = array();
				if ( ! empty( $values['event_cart_date'] ) ) {
					$dates[] = (string) $values['event_cart_date'];
				}
				if ( ! empty( $values['event_ticket_info'] ) && is_array( $values['event_ticket_info'] ) ) {
					foreach ( $values['event_ticket_info'] as $ticket ) {
						if ( is_array( $ticket ) && ! empty( $ticket['event_date'] ) ) {
							$dates[] = (string) $ticket['event_date'];
						}
					}
				}
				$dates = array_unique( array_filter( $dates ) );
				if ( empty( $dates ) ) {
					return true;
				}
				foreach ( $dates as $date ) {
					if ( null === MPWEM_Functions::canonical_booking_date( $event_id, $date, true ) ) {
						return false;
					}
				}
				return true;
			}
			public function after_checkout_validation( $posted ) {
				self::remove_cancelled_event_items();
				self::remove_unbookable_event_items();
				self::remove_ticketless_event_items();
				self::validate_cart_seat_availability();
			}
			/**
			 * Takes event lines that carry no ticket out of the cart before they can be ordered.
			 *
			 * The add-to-cart guards stop new ones, but a cart saved before those guards
			 * existed can still hold one, and before_calculate_totals() prices it at 0.00.
			 * check_cart_items() runs on the cart page, in the classic checkout and in the
			 * Store API's validate_cart() (block and express checkout), and the error notice
			 * stops the order in each - the same way WooCommerce drops an item that is no
			 * longer available.
			 */
			private static function remove_ticketless_event_items() {
				if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
					return;
				}
				foreach ( WC()->cart->get_cart() as $cart_item_key => $values ) {
					$event_id = is_array( $values ) && array_key_exists( 'event_id', $values ) ? $values['event_id'] : 0;
					if ( ! $event_id || get_post_type( $event_id ) !== 'mep_events' ) {
						continue;
					}
					$ticket_info = array_key_exists( 'event_ticket_info', $values ) ? $values['event_ticket_info'] : array();
					if ( self::has_ticket_selection( $ticket_info ) ) {
						continue;
					}
					WC()->cart->remove_cart_item( $cart_item_key );
					wc_add_notice( sprintf(
					/* translators: %s: event name. */
						__( '%s was removed from your cart because no tickets were selected for it. Please choose your tickets on the event page.', 'mage-eventpress' ),
						esc_html( get_the_title( $event_id ) )
					), 'error' );
				}
			}
			/**
			 * Rejects a cart asking for more tickets than are still available.
			 *
			 * Quantities are summed per event + ticket type + date before anything is
			 * compared, because the same ticket type can appear on more than one cart line.
			 *
			 * Each ticket type is then measured against its OWN option_qty_t capacity. The
			 * previous implementation compared one ticket quantity against
			 * mep_event_total_seat( $event_id, 'total' ), which is the sum of every ticket
			 * type's capacity, so a single type could be sold well past its own limit; and it
			 * ran that comparison after the ticket loop had closed, so only the last ticket
			 * type in the cart was ever checked at all.
			 *
			 * Events running the Global Quantity option keep the event-wide measurement,
			 * including its filters, because that is the constraint the admin configured.
			 *
			 * mep_temp_attendee cart holds are deliberately excluded: they are created when
			 * the item is added to the cart, so they already contain the current visitor's
			 * own quantities and counting them here would reject the order that created them.
			 */
			private static function validate_cart_seat_availability() {
				if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
					return;
				}
				$requested = array();
				foreach ( WC()->cart->get_cart() as $values ) {
					$event_id = is_array( $values ) && array_key_exists( 'event_id', $values ) ? $values['event_id'] : 0;
					if ( ! $event_id || get_post_type( $event_id ) !== 'mep_events' ) {
						continue;
					}
					// Events with a seat plan have their own inventory, handled by that addon.
					$seat_plan = get_post_meta( $event_id, 'mepsp_event_seat_plan_info', true );
					if ( is_array( $seat_plan ) && sizeof( $seat_plan ) > 0 ) {
						continue;
					}
					$ticket_arr = is_array( $values ) && array_key_exists( 'event_ticket_info', $values ) ? $values['event_ticket_info'] : array();
					if ( ! is_array( $ticket_arr ) ) {
						continue;
					}
					foreach ( $ticket_arr as $ticket ) {
						if ( ! is_array( $ticket ) ) {
							continue;
						}
						$ticket_name = array_key_exists( 'ticket_name', $ticket ) ? $ticket['ticket_name'] : '';
						$ticket_qty  = array_key_exists( 'ticket_qty', $ticket ) ? (int) $ticket['ticket_qty'] : 0;
						$event_date  = array_key_exists( 'event_date', $ticket ) ? $ticket['event_date'] : '';
						if ( ! $ticket_name || $ticket_qty < 1 ) {
							continue;
						}
						// Lines spelling one ticket type differently share its seats.
						$ticket_name = MPWEM_Functions::canonical_ticket_name( $event_id, $ticket_name );
						$key         = $event_id . '|' . $ticket_name . '|' . $event_date;
						if ( ! array_key_exists( $key, $requested ) ) {
							$requested[ $key ] = array(
								'event_id'    => $event_id,
								'ticket_name' => $ticket_name,
								'event_date'  => $event_date,
								'qty'         => 0,
							);
						}
						$requested[ $key ]['qty'] += $ticket_qty;
					}
				}
				if ( sizeof( $requested ) === 0 ) {
					return;
				}
				$event_wide = array();
				foreach ( $requested as $line ) {
					if ( self::event_uses_global_quantity( $line['event_id'] ) ) {
						// Global Quantity caps the event as a whole, not each ticket type.
						$key = $line['event_id'] . '|' . $line['event_date'];
						if ( ! array_key_exists( $key, $event_wide ) ) {
							$event_wide[ $key ] = array(
								'event_id'   => $line['event_id'],
								'event_date' => $line['event_date'],
								'qty'        => 0,
							);
						}
						$event_wide[ $key ]['qty'] += $line['qty'];
						continue;
					}
					$seats_left = self::ticket_type_seats_left( $line['event_id'], $line['ticket_name'], $line['event_date'] );
					if ( is_null( $seats_left ) || $line['qty'] <= $seats_left ) {
						continue;
					}
					self::add_seat_notice( $line['ticket_name'], $line['event_id'], $line['event_date'], $seats_left, $line['qty'] );
				}
				foreach ( $event_wide as $line ) {
					$seats_left = self::event_seats_left( $line['event_id'], $line['event_date'] );
					if ( is_null( $seats_left ) || $line['qty'] <= $seats_left ) {
						continue;
					}
					// No ticket type: a Global Quantity event is capped as a whole.
					self::add_seat_notice( '', $line['event_id'], $line['event_date'], $seats_left, $line['qty'] );
				}
			}
			/**
			 * Is this event capped as a whole rather than per ticket type?
			 *
			 * @param int $event_id Event post ID.
			 * @return bool
			 */
			private static function event_uses_global_quantity( $event_id ) {
				return get_post_meta( $event_id, 'enable_global_qty', true ) === 'on';
			}
			/**
			 * Seats a single ticket type still has on a given date.
			 *
			 * The logic lives in MPWEM_Functions so the native checkout, which runs without
			 * WooCommerce, measures seats exactly the same way.
			 *
			 * @param int    $event_id    Event post ID.
			 * @param string $ticket_name Ticket type name as stored on the cart line.
			 * @param string $event_date  Event date on the cart line.
			 * @return int|null See MPWEM_Functions::ticket_type_seats_left().
			 */
			private static function ticket_type_seats_left( $event_id, $ticket_name, $event_date ) {
				return MPWEM_Functions::ticket_type_seats_left( $event_id, $ticket_name, $event_date );
			}
			/**
			 * Seats the whole event still has on a given date, for Global Quantity events.
			 *
			 * @param int    $event_id   Event post ID.
			 * @param string $event_date Event date on the cart line.
			 * @return int|null See MPWEM_Functions::event_seats_left().
			 */
			private static function event_seats_left( $event_id, $event_date ) {
				return MPWEM_Functions::event_seats_left( $event_id, $event_date );
			}
			/**
			 * Adds the "not enough tickets" error once per cart line.
			 *
			 * Both hooks that call the validator can run in the same request on the classic
			 * checkout, so an identical notice is only added the first time.
			 *
			 * @param string $ticket_name Ticket type, or '' when the event is capped as a whole.
			 * @param int    $event_id    Event post ID.
			 * @param string $event_date  Event date on the cart line.
			 * @param int    $seats_left  Seats still available.
			 * @param int    $requested   Seats asked for.
			 */
			private static function add_seat_notice( $ticket_name, $event_id, $event_date, $seats_left, $requested ) {
				$notice = MPWEM_Functions::get_seat_shortage_message( $ticket_name, $event_id, $event_date, $seats_left, $requested );
				if ( function_exists( 'wc_has_notice' ) && wc_has_notice( $notice, 'error' ) ) {
					return;
				}
				wc_add_notice( $notice, 'error' );
			}
			public function add_to_cart_validation( $passed ) {
				$wc_product_id   = isset( $_REQUEST['add-to-cart'] ) ? sanitize_text_field( $_REQUEST['add-to-cart'] ) : '';
				$product_id      = isset( $_REQUEST['add-to-cart'] ) ? sanitize_text_field( $_REQUEST['add-to-cart'] ) : '';
				$linked_event_id = get_post_meta( $product_id, 'link_mep_event', true ) ? get_post_meta( $product_id, 'link_mep_event', true ) : $product_id;
				$product_id      = mep_product_exists( $linked_event_id ) ? $linked_event_id : $product_id;
				$event_id        = $product_id;
				if ( get_post_type( $event_id ) == 'mep_events' ) {
					$not_in_the_cart = apply_filters( 'mep_check_product_into_cart', true, $wc_product_id );
					if ( ! $not_in_the_cart ) {
						// Check if it's a date conflict
						$current_event_date = self::get_posted_event_date( $event_id );
						
						// Check cart for same event with different date
						$has_date_conflict = false;
						if ( isset( WC()->cart ) && ! empty( WC()->cart->get_cart() ) && ! empty( $current_event_date ) ) {
							foreach ( WC()->cart->get_cart() as $cart_item ) {
								$cart_event_id = isset( $cart_item['event_id'] ) ? $cart_item['event_id'] : 0;
								$cart_event_date = isset( $cart_item['event_cart_date'] ) ? $cart_item['event_cart_date'] : '';
								if ( $cart_event_id == $event_id && ! empty( $cart_event_date ) && $current_event_date == $cart_event_date ) {
									$passed = false;
									break;
								}
							}
						}
						
						if (!$passed ) {
							wc_add_notice( __( "This event has already been added to the shopping cart. To change the quantity, please remove it from the cart and add it back again.", 'mage-eventpress' ), 'error' );
							// Event single pages never call wc_print_notices(), so without this
							// redirect the error stays invisible while the page silently reloads.
							if ( ! wp_doing_ajax() && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
								wp_safe_redirect( wc_get_cart_url() );
								exit;
							}
						}

					}
				}
				return $passed;
			}
			/**
			 * Refuses an event booking before WooCommerce builds a cart line for it.
			 *
			 * Resolves the event from the product id WooCommerce passes, not from
			 * $_REQUEST['add-to-cart'], which the Store API and order again never set. Covers
			 * the classic form and AJAX handlers, the Store API and order again;
			 * add_cart_item_data() repeats the check for the direct add_to_cart() calls this
			 * filter no longer sees. Runs just after add_to_cart_validation() so that check
			 * keeps receiving the result it always did.
			 *
			 * @param bool $passed     Validation result so far.
			 * @param int  $product_id Product being added.
			 * @return bool
			 */
			public function validate_event_booking( $passed, $product_id = 0 ) {
				if ( ! $passed ) {
					return $passed;
				}
				$event_id = self::resolve_event_for_product( absint( $product_id ) );
				if ( ! $event_id ) {
					return $passed;
				}
				$payment_opts = get_option( 'payment_setting_sec', array() );
				if ( is_array( $payment_opts ) && isset( $payment_opts['mep_wc_require_login'] ) && 'on' === $payment_opts['mep_wc_require_login'] && ! is_user_logged_in() ) {
					wc_add_notice( __( 'Please log in to purchase event tickets.', 'mage-eventpress' ), 'error' );
					return false;
				}
				$rejection = self::get_booking_rejection( $event_id, self::get_cart_ticket_info( $event_id ) );
				if ( '' === $rejection ) {
					return $passed;
				}
				wc_add_notice( $rejection, 'error' );
				return false;
			}
			/**
			 * Keeps event products out of the Store API cart.
			 *
			 * EventPress books through the event page form, which posts the ticket rows, the
			 * date and the registration answers as form fields. Store API add-item carries
			 * none of those, so an event line added there is a booking nobody made. A site
			 * with its own Store API booking flow can opt back in through the
			 * mep_store_api_allow_event_add_to_cart filter; every ticket check still applies.
			 *
			 * The Store API applies woocommerce_add_cart_item_data before it fires this action,
			 * so add_cart_item_data() normally refuses first, before any seat is held. This
			 * catches a call that check cannot recognise as a Store API request, such as an
			 * internal rest_do_request().
			 *
			 * @param WC_Product $product Product being added.
			 * @return void
			 * @throws Exception For an event product.
			 */
			public function store_api_validate_add_to_cart( $product ) {
				if ( ! is_a( $product, 'WC_Product' ) ) {
					return;
				}
				$event_id  = self::resolve_event_for_product( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
				$rejection = $event_id ? self::get_store_api_rejection( $event_id ) : '';
				if ( '' !== $rejection ) {
					throw self::booking_exception( $rejection );
				}
			}
			/**
			 * Why the Store API may not add this event's product, or '' once a site opts in.
			 *
			 * @param int $event_id Event post ID.
			 * @return string
			 */
			private static function get_store_api_rejection( $event_id ) {
				if ( apply_filters( 'mep_store_api_allow_event_add_to_cart', false, $event_id ) ) {
					return '';
				}
				return __( 'Tickets for this event can only be booked from the event page.', 'mage-eventpress' );
			}
			/**
			 * Whether this request is a Store API call, whichever URL form reached it.
			 *
			 * WC()->is_store_api_request() only matches a /wp-json/ URL, so a site whose REST
			 * API answers on ?rest_route= would slip past it. The matched route covers both.
			 *
			 * @return bool
			 */
			private static function is_store_api_request() {
				if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || ! isset( $GLOBALS['wp'] ) || ! is_object( $GLOBALS['wp'] ) ) {
					return false;
				}
				$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
				return 0 === strpos( ltrim( $route, '/' ), 'wc/store/' );
			}
			/**
			 * An exception both add-to-cart paths report as a refusal.
			 *
			 * WC_Cart::add_to_cart() catches any Exception and shows its message as a notice.
			 * The Store API answers only a RouteException with a proper 4xx - anything else
			 * leaves as a 500 "unknown server error".
			 *
			 * @param string $message Reason shown to the customer.
			 * @return Exception
			 */
			private static function booking_exception( $message ) {
				$route_exception = '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException';
				if ( class_exists( $route_exception ) ) {
					return new $route_exception( 'mep_event_booking_rejected', esc_html( $message ), 400 );
				}
				return new Exception( esc_html( $message ) );
			}
			/**
			 * Why an event booking may not go into the cart, or '' when it may.
			 *
			 * An event line is charged the sum of the tickets on it, so a line without a
			 * ticket is a free booking of nothing. That is what a bare
			 * ?add-to-cart=<helper product>, a Store API add-item or an order again used to
			 * produce - for draft and expired events too. It is the missing ticket that is
			 * refused, never a zero price: a free ticket type chosen on the event page books
			 * as before. An addon with its own booking flow can adjust the verdict through the
			 * mep_event_booking_rejection filter.
			 *
			 * @param int   $event_id    Event post ID.
			 * @param mixed $ticket_info Ticket rows from get_cart_ticket_info().
			 * @return string Reason for the customer, or '' when the booking may proceed.
			 */
			private static function get_booking_rejection( $event_id, $ticket_info ) {
				$rejection = '';
				if ( MPWEM_Global_Function::is_cancelled_event( $event_id ) ) {
					$rejection = __( 'This event has been cancelled and is no longer available for booking.', 'mage-eventpress' );
				} elseif ( ! self::is_event_on_sale( $event_id ) ) {
					$rejection = __( 'Sorry, this event is not available for booking.', 'mage-eventpress' );
				} elseif ( ! MPWEM_Global_Function::user_can_register_for_event( $event_id ) ) {
					$rejection = __( 'This event is available for our members. Please log in to continue.', 'mage-eventpress' );
				} elseif ( ! self::posted_event_date_is_offered( $event_id ) ) {
					$rejection = __( 'Please choose a date offered on the event page.', 'mage-eventpress' );
				} elseif ( self::has_invalid_posted_quantity() ) {
					$rejection = __( 'Ticket and extra service quantities must be whole numbers. Please choose your tickets again on the event page.', 'mage-eventpress' );
				} elseif ( ! self::has_ticket_selection( $ticket_info ) ) {
					$rejection = __( 'Please select at least one ticket on the event page before booking.', 'mage-eventpress' );
				} elseif ( '' !== ( $closed_ticket = self::get_closed_ticket_name( $event_id, $ticket_info ) ) ) {
					$rejection = sprintf(
						/* translators: %s: ticket type name. */
						__( '%s tickets are not on sale at the moment. Please choose your tickets again on the event page.', 'mage-eventpress' ),
						$closed_ticket
					);
				} else {
					$rejection = MPWEM_Functions::get_booking_quantity_rejection( $event_id, $ticket_info, self::get_posted_event_date( $event_id ) );
					if ( '' === $rejection ) {
						$rejection = self::get_extra_service_stock_rejection( $event_id );
					}
				}
				return (string) apply_filters( 'mep_event_booking_rejection', $rejection, $event_id, $ticket_info );
			}
			/**
			 * Whether the posted occurrence is a day the event offers (or no date was posted).
			 *
			 * @param int $event_id Event post ID.
			 * @return bool
			 */
			private static function posted_event_date_is_offered( $event_id ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read during WooCommerce's add to cart.
				$posted = isset( $_POST['mep_event_start_date'] ) ? (array) wp_unslash( $_POST['mep_event_start_date'] ) : array();
				$posted = current( $posted );
				return null !== MPWEM_Functions::canonical_booking_date( $event_id, is_scalar( $posted ) ? sanitize_text_field( (string) $posted ) : '' );
			}
			/**
			 * Whether any posted ticket or extra service quantity is not a whole number.
			 *
			 * A request carrying one is refused as a whole instead of being repaired: the
			 * booking form never sends one, so it is not a booking anyone made on the page.
			 *
			 * @return bool
			 */
			private static function has_invalid_posted_quantity() {
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- read during WooCommerce's add to cart, like every booking field.
				foreach ( array( 'option_qty', 'event_extra_service_qty' ) as $field ) {
					if ( ! isset( $_POST[ $field ] ) ) {
						continue;
					}
					foreach ( (array) wp_unslash( $_POST[ $field ] ) as $value ) {
						if ( null === MPWEM_Functions::parse_quantity( is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value ) ) {
							return true;
						}
					}
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				return false;
			}
			/**
			 * Why the posted extra services cannot be sold, or '' when they can.
			 *
			 * The booking form caps each extra service at its stock in the browser only.
			 * Quantities of the same service are summed before comparing. Services saved
			 * without a quantity are left as they always were.
			 *
			 * @param int $event_id Event post ID.
			 * @return string
			 */
			private static function get_extra_service_stock_rejection( $event_id ) {
				$ex_infos = self::get_cart_ex_info( $event_id );
				if ( ! is_array( $ex_infos ) || empty( $ex_infos ) ) {
					return '';
				}
				$requested = array();
				foreach ( $ex_infos as $ex_info ) {
					$name = isset( $ex_info['service_name'] ) ? (string) $ex_info['service_name'] : '';
					if ( '' !== $name ) {
						$requested[ $name ] = ( isset( $requested[ $name ] ) ? $requested[ $name ] : 0 ) + (int) $ex_info['service_qty'];
					}
				}
				$services   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_events_extra_prices', [] );
				$event_date = self::get_posted_event_date( $event_id );
				foreach ( $requested as $name => $qty ) {
					$service = array();
					foreach ( (array) $services as $row ) {
						if ( is_array( $row ) && isset( $row['option_name'] ) && $row['option_name'] === $name ) {
							$service = $row;
							break;
						}
					}
					if ( empty( $service ) || (int) ( isset( $service['option_qty'] ) ? $service['option_qty'] : 0 ) <= 0 ) {
						continue;
					}
					$available = (int) MPWEM_Functions::get_available_ex_service( $event_id, $name, $event_date, $service );
					if ( $qty > $available ) {
						return sprintf(
						/* translators: 1: extra service name, 2: quantity left, 3: quantity requested. */
							__( 'Sorry, "%1$s" does not have enough left. Only %2$d remaining, but you selected %3$d. Please change the quantity and try again.', 'mage-eventpress' ),
							$name,
							max( 0, $available ),
							$qty
						);
					}
				}
				return '';
			}
			/**
			 * Whether the event can be booked right now.
			 *
			 * Matches what the event page offers: a published event (its editors may still
			 * test-book a draft or private one) in a ticket-selling or RSVP mode, with at
			 * least one date that has not passed its booking cut-off. The dates come from
			 * MPWEM_Functions::get_dates(), the list the booking form is built from, so the
			 * expiry setting, buffer time and recurring rules agree with the page.
			 *
			 * @param int $event_id Event post ID.
			 * @return bool
			 */
			private static function is_event_on_sale( $event_id ) {
				if ( get_post_type( $event_id ) !== 'mep_events' ) {
					return false;
				}
				if ( get_post_status( $event_id ) !== 'publish' && ! current_user_can( 'edit_post', $event_id ) ) {
					return false;
				}
				if ( post_password_required( $event_id ) || ! MPWEM_Global_Function::is_bookable_event( $event_id ) ) {
					return false;
				}
				$dates = MPWEM_Functions::get_dates( $event_id );
				return is_array( $dates ) && sizeof( $dates ) > 0;
			}
			/**
			 * The first chosen ticket type that is outside its sale period, or ''.
			 *
			 * The event page hides the quantity box of a ticket whose Sale Starts is still
			 * ahead or whose Sale Ends has passed, but nothing stopped a request from posting
			 * it: an Early Bird could be booked at the early price after it closed.
			 *
			 * @param int   $event_id    Event post ID.
			 * @param mixed $ticket_info Ticket rows, as get_cart_ticket_info() builds them.
			 * @return string Ticket type name, without markup.
			 */
			private static function get_closed_ticket_name( $event_id, $ticket_info ) {
				if ( ! is_array( $ticket_info ) ) {
					return '';
				}
				foreach ( $ticket_info as $ticket ) {
					if ( ! is_array( $ticket ) || empty( $ticket['ticket_name'] ) || empty( $ticket['ticket_qty'] ) ) {
						continue;
					}
					$ticket_type = MPWEM_Functions::find_ticket_type( $event_id, $ticket['ticket_name'] );
					if ( $ticket_type && 'open' !== MPWEM_Functions::get_ticket_sale_state( $event_id, $ticket_type ) ) {
						return wp_strip_all_tags( html_entity_decode( urldecode( (string) $ticket['ticket_name'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					}
				}
				return '';
			}
			/**
			 * Whether ticket rows hold at least one ticket actually chosen.
			 *
			 * @param mixed $ticket_info Ticket rows, as get_cart_ticket_info() builds them.
			 * @return bool
			 */
			private static function has_ticket_selection( $ticket_info ) {
				if ( ! is_array( $ticket_info ) ) {
					return false;
				}
				foreach ( $ticket_info as $ticket ) {
					if ( is_array( $ticket ) && ! empty( $ticket['ticket_name'] ) && isset( $ticket['ticket_qty'] ) && (int) $ticket['ticket_qty'] > 0 ) {
						return true;
					}
				}
				return false;
			}
			public function add_to_cart_redirect( $wc_get_cart_url ) {
				$payment_opts = get_option( 'payment_setting_sec', array() );
				if ( is_array( $payment_opts ) && isset( $payment_opts['mep_wc_add_to_cart_redirect'] ) ) {
					return 'cart' === $payment_opts['mep_wc_add_to_cart_redirect'] ? wc_get_cart_url() : wc_get_checkout_url();
				}
				$redirect_status = mep_get_option( 'mep_event_direct_checkout', 'general_setting_sec', 'yes' );
				if ( $redirect_status == 'yes' ) {
					$wc_get_cart_url = wc_get_checkout_url();
				}
				return $wc_get_cart_url;
			}
			/**
			 * Redirect to the plugin confirmation page after a WooCommerce event order
			 * when "After Order Confirmation" is set to Plugin Thank You Page and a
			 * confirmation page is configured.
			 *
			 * @param int $order_id WooCommerce order ID.
			 */
			public function maybe_redirect_after_order( $order_id ) {
				if ( wp_doing_ajax() || headers_sent() || ! $order_id ) {
					return;
				}
				$payment_opts = get_option( 'payment_setting_sec', array() );
				if ( ! is_array( $payment_opts ) ) {
					return;
				}
				$redirect_mode = isset( $payment_opts['mep_wc_after_order_redirect'] ) ? $payment_opts['mep_wc_after_order_redirect'] : 'plugin_thankyou';
				if ( 'plugin_thankyou' !== $redirect_mode ) {
					return;
				}
				$confirm_page_id = ! empty( $payment_opts['mep_confirmation_page_id'] ) ? absint( $payment_opts['mep_confirmation_page_id'] ) : 0;
				if ( ! $confirm_page_id || 'publish' !== get_post_status( $confirm_page_id ) || is_page( $confirm_page_id ) ) {
					return;
				}
				$order = wc_get_order( $order_id );
				if ( ! $order instanceof WC_Order ) {
					return;
				}
				// Require a valid order key before redirecting with order details.
				$posted_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
				if ( ! $posted_key || ! hash_equals( $order->get_order_key(), $posted_key ) ) {
					return;
				}
				$has_event = false;
				foreach ( $order->get_items() as $item ) {
					if ( $item->get_meta( 'event_id', true ) ) {
						$has_event = true;
						break;
					}
				}
				if ( ! $has_event ) {
					return;
				}
				$url = add_query_arg(
					array(
						'order_id' => $order->get_id(),
						'key'      => $order->get_order_key(),
					),
					get_permalink( $confirm_page_id )
				);
				wp_safe_redirect( $url );
				exit;
			}
			/**
			 * Hide optional billing address fields on event-only WooCommerce checkouts
			 * when "Show Billing Fields" is explicitly turned off. Email is kept so
			 * tickets and confirmations can still be delivered.
			 *
			 * @param array $fields WooCommerce checkout fields.
			 * @return array
			 */
			public function maybe_toggle_billing_fields( $fields ) {
				$payment_opts = get_option( 'payment_setting_sec', array() );
				if ( ! is_array( $payment_opts ) || ! isset( $payment_opts['mep_wc_show_billing_info'] ) || 'off' !== $payment_opts['mep_wc_show_billing_info'] ) {
					return $fields;
				}
				if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
					return $fields;
				}
				foreach ( WC()->cart->get_cart() as $cart_item ) {
					if ( empty( $cart_item['event_id'] ) ) {
						return $fields;
					}
				}
				if ( isset( $fields['billing'] ) && is_array( $fields['billing'] ) ) {
					foreach ( array_keys( $fields['billing'] ) as $key ) {
						if ( 'billing_email' === $key ) {
							continue;
						}
						unset( $fields['billing'][ $key ] );
					}
				}
				return $fields;
			}
			public function checkout_create_order_line_item( $item, $cart_item_key, $values, $order ) {
				self::add_event_line_item_meta( $item, $values );
			}
			/**
			 * Rebuild the booking on an order that was created outside WooCommerce checkout.
			 *
			 * WooCommerce PayPal Payments' express buttons (the product, cart and express
			 * checkout placements) never run WC_Checkout - they hand-build the order in
			 * Button\Helper\WooCommerceOrderCreator, copying only the product, quantity and
			 * totals onto each line item. So neither woocommerce_checkout_create_order_line_item
			 * nor woocommerce_checkout_order_processed fires: the line item loses event_id,
			 * _event_ticket_info and _event_user_info, no attendee is ever created, and the
			 * order never appears on the event. The payment still succeeds, so the booking
			 * disappears silently.
			 *
			 * PayPal does fire this action once it has built the order, handing over the cart
			 * it used - WC_Cart::get_cart_for_session(), which keeps our custom cart keys - and
			 * it stamps every line item with _bundle_cart_key, the cart item key, so each line
			 * item maps back to the cart item it came from. That pairing is enough to run the
			 * two skipped steps and leave the order identical to a checkout-placed one.
			 *
			 * @param WC_Order $order     Order PayPal has just created.
			 * @param object   $cart_data CartData wrapper around the cart it was built from.
			 * @return void
			 */
			public function express_order_created_from_cart( $order, $cart_data ) {
				if ( ! is_a( $order, 'WC_Order' ) || ! is_object( $cart_data ) || ! method_exists( $cart_data, 'items' ) ) {
					return;
				}
				$cart_items = $cart_data->items();
				if ( ! is_array( $cart_items ) || sizeof( $cart_items ) == 0 ) {
					return;
				}
				$rebuilt = false;
				$claimed = [];
				foreach ( $order->get_items() as $item ) {
					if ( ! is_a( $item, 'WC_Order_Item_Product' ) || $item->get_meta( 'event_id' ) ) {
						continue; // Already carries a booking, nothing to rebuild.
					}
					$cart_key = $item->get_meta( '_bundle_cart_key' );
					if ( ! $cart_key || ! array_key_exists( $cart_key, $cart_items ) ) {
						$cart_key = self::match_cart_item_by_product( $item, $cart_items, $claimed );
					}
					if ( ! $cart_key ) {
						continue;
					}
					$values   = $cart_items[ $cart_key ];
					$event_id = is_array( $values ) && array_key_exists( 'event_id', $values ) ? $values['event_id'] : 0;
					if ( get_post_type( $event_id ) != 'mep_events' ) {
						continue;
					}
					$claimed[ $cart_key ] = true;
					self::add_event_line_item_meta( $item, $values );
					$item->save();
					$rebuilt = true;
				}
				if ( $rebuilt ) {
					$order->save();
					$this->checkout_order_processed( $order->get_id() );
				}
			}
			/**
			 * Fall back to pairing a line item with its cart item on product id.
			 *
			 * Only used when _bundle_cart_key is absent - older and future PayPal releases
			 * are not obliged to set it. Claimed keys are skipped so that two line items for
			 * the same event (the same event booked twice on different dates) cannot both
			 * resolve to the same cart item.
			 *
			 * @param WC_Order_Item_Product $item       Line item being matched.
			 * @param array                 $cart_items Cart items keyed by cart item key.
			 * @param array                 $claimed    Cart item keys already paired off.
			 * @return string Matching cart item key, or '' when there is no unambiguous match.
			 */
			private static function match_cart_item_by_product( $item, $cart_items, $claimed ) {
				foreach ( $cart_items as $key => $values ) {
					if ( array_key_exists( $key, $claimed ) || ! is_array( $values ) ) {
						continue;
					}
					$product_id   = array_key_exists( 'product_id', $values ) ? (int) $values['product_id'] : 0;
					$variation_id = array_key_exists( 'variation_id', $values ) ? (int) $values['variation_id'] : 0;
					if ( $product_id == (int) $item->get_product_id() && $variation_id == (int) $item->get_variation_id() ) {
						return $key;
					}
				}
				return '';
			}
			/**
			 * Last-resort repair for a paid order whose event booking never got attached.
			 *
			 * express_order_created_from_cart() covers PayPal, but any gateway that builds the
			 * order itself instead of running WC_Checkout has the same hole, and a booking lost
			 * that way is invisible: the payment succeeds, the customer gets a normal order
			 * email, and only the event organiser eventually notices the attendee is missing.
			 * This runs on every status change and rebuilds anything still orphaned, so a
			 * booking can never silently disappear again.
			 *
			 * What it can rebuild is limited by what survives on the order. The registration
			 * form answers only ever existed in the cart session, so they are gone for good;
			 * the event, ticket type, quantity, price and date are all recoverable. Leaving
			 * event_user_info empty makes checkout_order_processed() fall back to EventPress's
			 * own billing-details attendee, which is the same thing it does for an event that
			 * collects no registration form. An order note records what happened so staff know
			 * to collect the missing answers.
			 *
			 * Runs before order_status_changed() (priority 10) so that once an order is
			 * repaired the normal status handling sees an ordinary booking.
			 *
			 * @param int      $order_id    Order being transitioned.
			 * @param string   $from_status Previous status.
			 * @param string   $to_status   New status.
			 * @param WC_Order $order       Order object.
			 * @return void
			 */
			public function repair_orphan_event_booking( $order_id, $from_status, $to_status, $order ) {
				$skip_status = apply_filters( 'mep_skip_booking_repair_status', array( 'failed', 'cancelled', 'refunded', 'trash', 'draft', 'checkout-draft' ) );
				if ( in_array( $to_status, $skip_status, true ) ) {
					return;
				}
				if ( ! is_a( $order, 'WC_Order' ) ) {
					$order = wc_get_order( $order_id );
				}
				if ( ! is_a( $order, 'WC_Order' ) || $order->get_meta( '_mep_booking_auto_repaired' ) ) {
					return;
				}
				$repaired = [];
				foreach ( $order->get_items() as $item ) {
					if ( ! is_a( $item, 'WC_Order_Item_Product' ) || $item->get_meta( 'event_id' ) ) {
						continue;
					}
					$event_id = self::resolve_event_for_product( $item->get_product_id() );
					if ( ! $event_id ) {
						continue; // Ordinary product, nothing to do.
					}
					$ticket_info = self::rebuild_ticket_info( $item, $event_id );
					if ( sizeof( $ticket_info ) == 0 ) {
						continue;
					}
					$event_date = array_key_exists( 'event_date', $ticket_info[0] ) ? $ticket_info[0]['event_date'] : '';
					self::add_event_line_item_meta( $item, array(
						'event_id'            => $event_id,
						'event_ticket_info'   => $ticket_info,
						'event_user_info'     => [],
						'event_extra_service' => [],
						'event_extra_option'  => [],
						'event_cart_location' => '',
						'event_cart_date'     => $event_date,
					) );
					$item->save();
					$repaired[] = get_the_title( $event_id );
				}
				if ( sizeof( $repaired ) == 0 ) {
					return;
				}
				$order->update_meta_data( '_mep_booking_auto_repaired', current_time( 'mysql' ) );
				$order->save();
				$order->add_order_note( sprintf(
				/* translators: %s: comma separated list of event names. */
					esc_html__( 'EventPress: this order reached the site without its booking details, so the booking has been rebuilt automatically for %s. The attendee was created from the billing details - the registration form answers were not recoverable and need to be collected from the customer.', 'mage-eventpress' ),
					implode( ', ', $repaired )
				) );
				do_action( 'mep_event_booking_repaired', $order->get_id(), $repaired );
				$this->checkout_order_processed( $order->get_id() );
			}
			/**
			 * Resolve the event a purchased product belongs to.
			 *
			 * @param int $product_id Purchased product id.
			 * @return int Event id, or 0 when the product is not an event product.
			 */
			private static function resolve_event_for_product( $product_id ) {
				if ( ! $product_id ) {
					return 0;
				}
				if ( get_post_type( $product_id ) == 'mep_events' ) {
					return (int) $product_id;
				}
				$event_id = MPWEM_Global_Function::get_post_info( $product_id, 'link_mep_event', 0 );
				return get_post_type( $event_id ) == 'mep_events' ? (int) $event_id : 0;
			}
			/**
			 * Reconstruct the ticket payload for a line item that lost it.
			 *
			 * The ticket type is identified by matching the price actually paid against the
			 * event's ticket types, which is exact whenever the prices differ. When nothing
			 * matches - a since-edited price, or a ticket type that has been removed - the
			 * price paid is kept and the first ticket type lends its name, so the booking is
			 * still recorded rather than dropped.
			 *
			 * @param WC_Order_Item_Product $item     Line item being rebuilt.
			 * @param int                   $event_id Event the item belongs to.
			 * @return array Ticket info payload, shaped as the cart would have built it.
			 */
			private static function rebuild_ticket_info( $item, $event_id ) {
				$qty = (int) $item->get_quantity();
				if ( $qty < 1 ) {
					$qty = 1;
				}
				$unit_price   = round( (float) $item->get_subtotal() / $qty, 2 );
				$ticket_types = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_ticket_type', [] );
				$ticket_name  = '';
				$fallback     = '';
				if ( is_array( $ticket_types ) ) {
					foreach ( $ticket_types as $ticket_type ) {
						if ( ! is_array( $ticket_type ) || ! array_key_exists( 'option_name_t', $ticket_type ) ) {
							continue;
						}
						$name = html_entity_decode( urldecode( $ticket_type['option_name_t'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						if ( ! $name ) {
							continue;
						}
						$fallback = $fallback ? $fallback : $name;
						$price    = array_key_exists( 'option_price_t', $ticket_type ) ? round( (float) $ticket_type['option_price_t'], 2 ) : 0;
						if ( abs( $price - $unit_price ) < 0.01 ) {
							$ticket_name = $name;
							break;
						}
					}
				}
				$ticket_name = $ticket_name ? $ticket_name : $fallback;
				if ( ! $ticket_name ) {
					$ticket_name = $item->get_name();
				}
				$event_date = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_datetime', '' );
				return array(
					array(
						'ticket_name'  => $ticket_name,
						'ticket_price' => $unit_price,
						'ticket_qty'   => $qty,
						'max_qty'      => 0,
						'event_date'   => $event_date,
						'event_id'     => (string) $event_id,
					),
				);
			}
			/**
			 * Attach the event booking details to a WooCommerce order line item.
			 *
			 * Everything a customer sees about a booking in the order emails, the order
			 * screen and the PDF ticket comes from this meta: the visible rows (Date,
			 * each ticket type with its price, every registration-form field, extra
			 * services, Location) plus the hidden `_event_*` payloads the PDF/CSV/attendee
			 * modules read back.
			 *
			 * It used to live inline in checkout_create_order_line_item(), which meant only
			 * a frontend checkout produced it — orders created from the admin "Book an Event"
			 * screen wrote just the hidden payloads, so their emails showed no attendee
			 * details at all. Both paths now share this one builder, so an admin-created
			 * order carries exactly the same information as a customer-placed one.
			 *
			 * @param WC_Order_Item_Product $item   Line item being built (not yet saved).
			 * @param array                 $values Cart-item shaped data for the booking.
			 * @return void
			 */
			public static function add_event_line_item_meta( $item, $values ) {
				$eid           = is_array($values) && array_key_exists( 'event_id', $values ) ? $values['event_id'] : 0; //$values['event_id'];
				$location_text = mep_get_option( 'mep_location_text_x', 'label_setting_sec', esc_html__( 'Location', 'mage-eventpress' ) );
				$date_text     = mep_get_option( 'mep_event_date_text_x', 'label_setting_sec', esc_html__( 'Date', 'mage-eventpress' ) );
				if ( get_post_type( $eid ) == 'mep_events' ) {
					$event_id                = $eid;
					$mep_events_extra_prices = is_array($values) && array_key_exists( 'event_extra_option', $values ) ? $values['event_extra_option'] : [];
					$cart_location           = esc_html( self::get_server_event_location( $eid ) );
					$event_extra_service     = is_array($values) && array_key_exists( 'event_extra_service', $values ) ? $values['event_extra_service'] : [];
					$ticket_type_arr         = is_array($values) && array_key_exists( 'event_ticket_info', $values ) ? $values['event_ticket_info'] : '';
					$event_cart_date_raw     = is_array($values) && array_key_exists( 'event_cart_date', $values ) ? $values['event_cart_date'] : '';
					$cart_date               = ! empty( $event_cart_date_raw ) ? $event_cart_date_raw : '';
					$event_user_info         = is_array($values) && array_key_exists( 'event_user_info', $values ) && is_array( $values['event_user_info'] ) ? $values['event_user_info'] : [];
					$recurring               = get_post_meta( $eid, 'mep_enable_recurring', true ) ? get_post_meta( $eid, 'mep_enable_recurring', true ) : 'no';
					$time_status             = get_post_meta( $eid, 'mep_disable_ticket_time', true ) ? get_post_meta( $eid, 'mep_disable_ticket_time', true ) : 'no';
					if ( $recurring == 'everyday' && $time_status == 'no' ) {
						if ( is_array( $ticket_type_arr ) && sizeof( $ticket_type_arr ) > 0 ) {
							$count = 1;
							foreach ( $ticket_type_arr as $_event_recurring_date ) {
								if($count == 1){
									$event_date_value = is_array($_event_recurring_date) && array_key_exists( 'event_date', $_event_recurring_date ) ? $_event_recurring_date['event_date'] : '';
									if ( ! empty( $event_date_value ) ) {
										$item->add_meta_data( $date_text, get_mep_datetime( $event_date_value, apply_filters( 'mep_cart_date_format', 'date-time-text' )) );
									}
								}
								$count++;
								}
						}
					} elseif ( $recurring == 'yes' ) {
						if ( is_array( $ticket_type_arr ) && sizeof( $ticket_type_arr ) > 0 ) {
							$count = 1;
							foreach ( $ticket_type_arr as $_event_recurring_date ) {
								if($count == 1){
									$event_date_value = is_array($_event_recurring_date) && array_key_exists( 'event_date', $_event_recurring_date ) ? $_event_recurring_date['event_date'] : '';
									if ( ! empty( $event_date_value ) ) {
										$item->add_meta_data( $date_text, get_mep_datetime( $event_date_value, apply_filters( 'mep_cart_date_format', 'date-time-text' ),$event_id ) );
									}
								}
							$count++;
							}
						}
					} else {
						if ( ! empty( $cart_date ) ) {
							$item->add_meta_data( $date_text, get_mep_datetime( $cart_date, apply_filters( 'mep_cart_date_format', 'date-time-text' ), $event_id ) );
						}
					}
					if ( is_array( $ticket_type_arr ) && sizeof( $ticket_type_arr ) > 0 ) {
						mep_cart_order_data_save_ticket_type( $item, $ticket_type_arr, $eid );
					}
					$custom_forms_id = mep_get_user_custom_field_ids( $eid );
					foreach ( $event_user_info as $userinf ) {
						if ( is_array($userinf) && array_key_exists( 'user_name', $userinf ) && ! empty( $userinf['user_name'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Name' ), esc_html( (string) $userinf['user_name'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_email', $userinf ) && ! empty( $userinf['user_email'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Email' ), esc_html( (string) $userinf['user_email'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_phone', $userinf ) && ! empty( $userinf['user_phone'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Phone' ), esc_html( (string) $userinf['user_phone'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_address', $userinf ) && ! empty( $userinf['user_address'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Address' ), esc_html( (string) $userinf['user_address'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_gender', $userinf ) && ! empty( $userinf['user_gender'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Gender' ), esc_html( (string) $userinf['user_gender'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_tshirtsize', $userinf ) && ! empty( $userinf['user_tshirtsize'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'T-Shirt Size' ), esc_html( (string) $userinf['user_tshirtsize'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_company', $userinf ) && ! empty( $userinf['user_company'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Company' ), esc_html( (string) $userinf['user_company'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_designation', $userinf ) && ! empty( $userinf['user_designation'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Designation' ), esc_html( (string) $userinf['user_designation'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_website', $userinf ) && ! empty( $userinf['user_website'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Website' ), esc_html( (string) $userinf['user_website'] ) );
						}
						if ( is_array($userinf) && array_key_exists( 'user_vegetarian', $userinf ) && ! empty( $userinf['user_vegetarian'] ) ) {
							$item->add_meta_data( mep_get_reg_label( $event_id, 'Vegetarian' ), esc_html( (string) $userinf['user_vegetarian'] ) );
						}
						if ( is_array( $custom_forms_id ) && sizeof( $custom_forms_id ) > 0 ) {
							foreach ( $custom_forms_id as $key => $value ) {
								// A form-builder field the attendee left blank (or one added to the
								// form after this booking was configured) has no key in $userinf.
								if ( is_array( $userinf ) && array_key_exists( $value, $userinf ) ) {
									$val = is_scalar( $userinf[ $value ] ) ? (string) $userinf[ $value ] : '';
									$item->add_meta_data( esc_html( (string) $key ), esc_html( $val ) );
								}
							}
						}
					}
					if ( is_array( $event_extra_service ) && sizeof( $event_extra_service ) > 0 ) {
						foreach ( $event_extra_service as $extra_service ) {
							$service_type_name = $extra_service['service_name'] . " - " . wc_price( $extra_service['service_price'] ) . MPWEM_Global_Function::order_price_suffix( $eid, $extra_service['service_price'] ) . ' x ' . $extra_service['service_qty'] . ' = ';
							$service_type_val  = wc_price( (float) $extra_service['service_price'] * (float) $extra_service['service_qty']  );
							$item->add_meta_data( $service_type_name, $service_type_val );
						}
					}
					$item->add_meta_data( $location_text, $cart_location );
					$item->add_meta_data( '_event_ticket_info', $ticket_type_arr );
					$item->add_meta_data( '_event_user_info', $event_user_info );
					$item->add_meta_data( '_event_service_info', $mep_events_extra_prices );
					$item->add_meta_data( 'event_id', $eid );
					// $item->add_meta_data('_product_id', $eid);
					$item->add_meta_data( '_event_extra_service', $event_extra_service );
					do_action( 'mep_event_cart_order_data_add', $values, $item );
				}
			}
			public function order_status_changed( $order_id, $from_status, $to_status, $order ) {
				// Getting an instance of the order object
				$order                = wc_get_order( $order_id );
				$order_meta           = mep_get_order_meta_map( $order_id );
				$email                = isset( $order_meta['_billing_email'][0] ) ? $order_meta['_billing_email'][0] : $order->get_billing_email();
				// Resolved centrally so the runtime agrees with the Email Settings screen.
				$email_send_status    = mep_get_email_sending_order_statuses();
				//  mep_email_sending_order_status
				$order_status = $order->get_status();
				$cn           = 1;
				$event_arr    = [];
				foreach ( $order->get_items() as $item_id => $item_values ) {
					$event_id    = MPWEM_Global_Function::get_order_item_meta( $item_id, 'event_id' );
					$event_arr[] = $event_id;
					if ( get_post_type( $event_id ) == 'mep_events' ) {
						$event_ticket_info_arr = wc_get_order_item_meta( $item_id, '_event_ticket_info', true );


						$org                   = get_the_terms( $event_id, 'mep_org' );
						$term_id               = isset( $org[0]->term_id ) ? $org[0]->term_id : '';
						$org_email             = get_term_meta( $term_id, 'org_email', true ) ? get_term_meta( $term_id, 'org_email', true ) : '';
						$payment_opts    = get_option( 'payment_setting_sec', array() );
						$confirm_setting = ( is_array( $payment_opts ) && isset( $payment_opts['mep_wc_confirm_ticket_status'] ) && is_array( $payment_opts['mep_wc_confirm_ticket_status'] ) && ! empty( $payment_opts['mep_wc_confirm_ticket_status'] ) )
							? array_values( array_filter( array_map( 'sanitize_key', $payment_opts['mep_wc_confirm_ticket_status'] ) ) )
							: array();
						if ( ! empty( $confirm_setting ) && in_array( $order_status, $confirm_setting, true ) && ! in_array( $order_status, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
							change_attandee_order_status( $order_id, 'publish', 'trash', $order_status );
							change_attandee_order_status( $order_id, 'publish', 'publish', $order_status );
							change_extra_service_status( $order_id, 'publish', 'trash', $order_status );
							change_extra_service_status( $order_id, 'publish', 'publish', $order_status );
						}
						if ( $order->has_status( 'processing' ) ) {
							change_attandee_order_status( $order_id, 'publish', 'trash', 'processing' );
							change_attandee_order_status( $order_id, 'publish', 'publish', 'processing' );
							change_extra_service_status( $order_id, 'publish', 'trash', 'processing' );
							change_extra_service_status( $order_id, 'publish', 'publish', 'processing' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
							// Same gate as the completed branch, so every billing switch applies here too.
							if ( mep_should_send_billing_confirmation( 'processing' ) ) {
								mep_event_confirmation_email_sent( $event_id, $email, $order_id, 0, $event_ticket_info_arr );
							}
						}
						if ( $order->has_status( 'pending' ) ) {
							change_attandee_order_status( $order_id, 'publish', 'trash', 'pending' );
							change_attandee_order_status( $order_id, 'publish', 'publish', 'pending' );
							change_extra_service_status( $order_id, 'publish', 'trash', 'pending' );
							change_extra_service_status( $order_id, 'publish', 'publish', 'pending' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
						}
						if ( $order->has_status( 'on-hold' ) ) {
							change_attandee_order_status( $order_id, 'publish', 'trash', 'on-hold' );
							change_attandee_order_status( $order_id, 'publish', 'publish', 'on-hold' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
						}
						if ( $order->has_status( 'completed' ) ) {
							change_attandee_order_status( $order_id, 'publish', 'trash', 'completed' );
							change_attandee_order_status( $order_id, 'publish', 'publish', 'completed' );
							change_extra_service_status( $order_id, 'publish', 'trash', 'completed' );
							change_extra_service_status( $order_id, 'publish', 'publish', 'completed' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
							if ( function_exists( 'mep_should_send_billing_confirmation' ) && mep_should_send_billing_confirmation( 'completed' ) ) {
								mep_event_confirmation_email_sent( $event_id, $email, $order_id, 0, $event_ticket_info_arr );
							}
							if ( in_array( 'completed', $email_send_status, true ) && ! empty( $org_email ) ) {
								mep_event_confirmation_email_sent( $event_id, $org_email, $order_id, 0, $event_ticket_info_arr );
							}
						}
						if ( $order->has_status( 'cancelled' ) ) {
							change_attandee_order_status( $order_id, 'trash', 'publish', 'cancelled' );
							change_extra_service_status( $order_id, 'trash', 'publish', 'cancelled' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
						}
						if ( $order->has_status( 'refunded' ) ) {
							change_attandee_order_status( $order_id, 'trash', 'publish', 'refunded' );
							change_extra_service_status( $order_id, 'trash', 'publish', 'refunded' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
						}
						if ( $order->has_status( 'failed' ) ) {
							change_attandee_order_status( $order_id, 'trash', 'publish', 'failed' );
							change_extra_service_status( $order_id, 'trash', 'publish', 'failed' );
							do_action( 'mep_wc_order_status_change', $order_status, $event_id, $order_id );
						}
						mep_update_event_seat_inventory( $event_id, $event_ticket_info_arr );
						do_action( 'mep_wc_order_status_change_single', $order_status, $event_id, $order_id, $cn, $event_arr );
					} // End of Post Type Check
					$cn ++;
				} // End order item foreach
			} // End Function
			/**
			 * Count how many attendees an order should end up with, per event and event date.
			 *
			 * One order can carry several line items for the same recurring event on different
			 * dates - the customer books 3, 10 and 17 September of the same weekly class in one
			 * go. The duplicate guard below therefore has to be counted per event date: counted
			 * per event, the attendee created for the first date made the guard believe every
			 * later line item had already been handled, so only the first date ever got an
			 * attendee record and only the first date's seat count went down.
			 *
			 * Counting order wide, rather than per line item, also keeps two line items that
			 * share one date (the same date bought as two different ticket types) from
			 * cancelling each other out, while still stopping a second run of this method from
			 * duplicating attendees that already exist.
			 *
			 * @param WC_Order $order Order being processed.
			 * @return array Map of "<event id>|<event date>" => number of attendees expected.
			 */
			private static function count_expected_attendees_per_date( $order ) {
				$expected = array();
				if ( ! $order instanceof WC_Order ) {
					return $expected;
				}
				foreach ( $order->get_items() as $item_id => $item_values ) {
					$event_id = wc_get_order_item_meta( $item_id, 'event_id', true );
					if ( get_post_type( $event_id ) != 'mep_events' ) {
						continue;
					}
					// Only attendees the priced _event_ticket_info pays for are expected:
					// counting _event_user_info as stored let unpaid entries raise the cap.
					$user_info_arr = self::limit_attendees_to_tickets(
						wc_get_order_item_meta( $item_id, '_event_user_info', true ),
						wc_get_order_item_meta( $item_id, '_event_ticket_info', true )
					);
					if ( sizeof( $user_info_arr ) > 0 ) {
						foreach ( $user_info_arr as $_user_info ) {
							$date = is_array( $_user_info ) && array_key_exists( 'user_event_date', $_user_info ) ? $_user_info['user_event_date'] : '';
							$key  = $event_id . '|' . $date;
							$expected[ $key ] = ( array_key_exists( $key, $expected ) ? $expected[ $key ] : 0 ) + 1;
						}
						continue;
					}
					// No registration form on this event, so mep_attendee_create() is called once per
					// ticket from the billing details instead - count the ticket quantities.
					$event_ticket_info_arr = wc_get_order_item_meta( $item_id, '_event_ticket_info', true );
					if ( ! is_array( $event_ticket_info_arr ) ) {
						continue;
					}
					foreach ( $event_ticket_info_arr as $tinfo ) {
						$qty = is_array( $tinfo ) && array_key_exists( 'ticket_qty', $tinfo ) ? (int) $tinfo['ticket_qty'] : 0;
						if ( $qty < 1 ) {
							continue;
						}
						$date = is_array( $tinfo ) && array_key_exists( 'event_date', $tinfo ) ? $tinfo['event_date'] : '';
						$key  = $event_id . '|' . $date;
						$expected[ $key ] = ( array_key_exists( $key, $expected ) ? $expected[ $key ] : 0 ) + $qty;
					}
				}
				return $expected;
			}
			/**
			 * Read one entry out of the map built by count_expected_attendees_per_date().
			 *
			 * @param array  $expected   Map returned by count_expected_attendees_per_date().
			 * @param int    $event_id   Event the line item belongs to.
			 * @param string $event_date Event date on the line item.
			 * @return int Attendees expected for that event date, at least one.
			 */
			private static function expected_attendee_count( $expected, $event_id, $event_date ) {
				$key = $event_id . '|' . $event_date;
				return is_array( $expected ) && array_key_exists( $key, $expected ) ? (int) $expected[ $key ] : 1;
			}
			/**
			 * The attendee entries a booking's priced tickets pay for, in their order.
			 *
			 * The line price comes from the ticket rows alone, so an attendee is kept only
			 * while its ticket type still has a priced ticket left; anything beyond that is
			 * dropped. An entry without a ticket type only uses up the line's total. Fewer
			 * attendees than tickets stays allowed: the coupon add-on's free tickets raise a
			 * row's quantity without adding attendees.
			 *
			 * @param mixed $user_info   Attendee entries (event_user_info / _event_user_info).
			 * @param mixed $ticket_info Ticket rows (event_ticket_info / _event_ticket_info).
			 * @return array Kept entries, keys preserved.
			 */
			private static function limit_attendees_to_tickets( $user_info, $ticket_info ) {
				if ( ! is_array( $user_info ) ) {
					return array();
				}
				$per_type = array();
				$total    = 0;
				foreach ( (array) $ticket_info as $ticket ) {
					$qty = is_array( $ticket ) && isset( $ticket['ticket_qty'] ) ? (int) $ticket['ticket_qty'] : 0;
					if ( $qty < 1 ) {
						continue;
					}
					$type              = self::ticket_type_key( isset( $ticket['ticket_name'] ) ? $ticket['ticket_name'] : '' );
					$per_type[ $type ] = ( isset( $per_type[ $type ] ) ? $per_type[ $type ] : 0 ) + $qty;
					$total            += $qty;
				}
				$kept = array();
				foreach ( $user_info as $key => $attendee ) {
					if ( $total < 1 ) {
						break;
					}
					$type = is_array( $attendee ) && isset( $attendee['user_ticket_type'] ) ? self::ticket_type_key( $attendee['user_ticket_type'] ) : '';
					if ( '' !== $type ) {
						if ( empty( $per_type[ $type ] ) ) {
							continue;
						}
						$per_type[ $type ] --;
					}
					$total --;
					$kept[ $key ] = $attendee;
				}
				return $kept;
			}
			/**
			 * One comparable spelling of a ticket type name on a ticket row or an attendee.
			 *
			 * Ticket rows saved before this version kept the whole posted name, attendees
			 * only the part before "_", and either may be URL- or HTML-encoded.
			 *
			 * @param mixed $name Ticket type name.
			 * @return string
			 */
			private static function ticket_type_key( $name ) {
				$name = explode( '_', is_scalar( $name ) ? (string) $name : '' );
				return html_entity_decode( urldecode( $name[0] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			/**
			 * Normalise whatever a caller passed into a plain numeric order id.
			 *
			 * checkout_order_processed() is reached from four places that do NOT agree on
			 * what they pass:
			 *   - woocommerce_checkout_order_processed          -> int order id
			 *   - woocommerce_store_api_checkout_order_processed -> WC_Order OBJECT
			 *   - repair_orphan_event_booking()/express_order_created_from_cart() -> int
			 *   - a gateway handing over a JSON payload           -> string
			 * The old inline `json_decode( $order_id )` handled only the last two. On
			 * PHP 8 passing the Store API's WC_Order into json_decode() raises
			 * "TypeError: json_decode(): Argument #1 ($json) must be of type string,
			 * WC_Order given" — an uncaught fatal that killed the request before a single
			 * attendee was created. Every block/express checkout order (_created_via =
			 * store-api, which today is all of them on a Blocks checkout) therefore
			 * booked and paid but produced no attendee posts, and since seats sold are
			 * counted from attendee posts the event kept showing full availability and
			 * the attendee report came back empty.
			 *
			 * @param mixed $order_id Order id, WC_Order, JSON string, or decoded payload.
			 * @return int Order id, or 0 when it cannot be resolved.
			 */
			private static function resolve_order_id( $order_id ) {
				if ( is_a( $order_id, 'WC_Order' ) ) {
					return absint( $order_id->get_id() );
				}
				if ( is_numeric( $order_id ) ) {
					return absint( $order_id );
				}
				if ( is_object( $order_id ) ) {
					// Some gateways hand over an already-decoded payload object.
					if ( method_exists( $order_id, 'get_id' ) ) {
						return absint( $order_id->get_id() );
					}
					return isset( $order_id->id ) ? absint( $order_id->id ) : 0;
				}
				if ( is_array( $order_id ) ) {
					return isset( $order_id['id'] ) ? absint( $order_id['id'] ) : 0;
				}
				if ( is_string( $order_id ) && '' !== trim( $order_id ) ) {
					// Preserved from the original implementation: a JSON payload carrying
					// the order id. json_decode() is only ever reached with a string now.
					$decoded = json_decode( $order_id );
					if ( is_object( $decoded ) && isset( $decoded->id ) ) {
						return absint( $decoded->id );
					}
					if ( is_array( $decoded ) && isset( $decoded['id'] ) ) {
						return absint( $decoded['id'] );
					}
				}

				return 0;
			}

			public function checkout_order_processed( $order_id ) {
				$order_id = self::resolve_order_id( $order_id );
				if ( ! $order_id ) {
					return;
				}
				// Getting an instance of the order object
				$order = wc_get_order( $order_id );
				// A deleted or non-order id would otherwise fatal on ->get_status() below,
				// taking the whole checkout request down with it.
				if ( ! is_a( $order, 'WC_Order' ) ) {
					return;
				}
				$order_status = $order->get_status();
				if ( $order_status != 'failed' ) {
					$expected_attendees = self::count_expected_attendees_per_date( $order );
					foreach ( $order->get_items() as $item_id => $item_values ) {
						$event_id = wc_get_order_item_meta( $item_id, 'event_id', true );
						if ( get_post_type( $event_id ) == 'mep_events' ) {
							$user_info_arr         = wc_get_order_item_meta( $item_id, '_event_user_info', true );
							$event_ticket_info_arr = wc_get_order_item_meta( $item_id, '_event_ticket_info', true );
							$_event_extra_service  = wc_get_order_item_meta( $item_id, '_event_extra_service', true );
							// Register only the attendees the order's priced tickets pay for. A cart
							// saved before add_cart_item_data() checked this could still carry more.
							if ( is_array( $user_info_arr ) && sizeof( $user_info_arr ) > 0 ) {
								$user_info_arr = self::limit_attendees_to_tickets( $user_info_arr, $event_ticket_info_arr );
							}
							$item_quantity         = 0;
							mep_attendee_extra_service_create( $order_id, $event_id, $_event_extra_service, $item_id );
							mep_delete_attandee_of_an_order( $order_id, $event_id );
							foreach ( $event_ticket_info_arr as $field ) {
								if ( $field['ticket_qty'] > 0 ) {
									$item_quantity = $item_quantity + $field['ticket_qty'];
								}
							}
							if ( is_array( $user_info_arr ) && sizeof( $user_info_arr ) > 0 ) {
								foreach ( $user_info_arr as $_user_info ) {
									$_event_date              = is_array( $_user_info ) && array_key_exists( 'user_event_date', $_user_info ) ? $_user_info['user_event_date'] : '';
									$check_before_create_date = mep_check_attendee_exist_before_create( $order_id, $event_id, $_event_date );
									$expected_for_this_date   = self::expected_attendee_count( $expected_attendees, $event_id, $_event_date );
									if ( function_exists( 'mep_re_language_load' ) ) {
										mep_attendee_create( 'user_form', $order_id, $event_id, $_user_info, 'yes' );
									} else {
										if ( $check_before_create_date < $expected_for_this_date ) {
											mep_attendee_create( 'user_form', $order_id, $event_id, $_user_info, 'yes' );
										}
									}
								}
							} else {
								foreach ( $event_ticket_info_arr as $tinfo ) {
									$_event_date            = is_array( $tinfo ) && array_key_exists( 'event_date', $tinfo ) ? $tinfo['event_date'] : '';
									$expected_for_this_date = self::expected_attendee_count( $expected_attendees, $event_id, $_event_date );
									for ( $x = 1; $x <= $tinfo['ticket_qty']; $x ++ ) {
										$check_before_create_date = mep_check_attendee_exist_before_create( $order_id, $event_id, $_event_date );
										if ( function_exists( 'mep_re_language_load' ) ) {
											mep_attendee_create( 'billing', $order_id, $event_id, $tinfo, 'yes' );
										} else {
											if ( $check_before_create_date < $expected_for_this_date ) {
												mep_attendee_create( 'billing', $order_id, $event_id, $tinfo, 'yes' );
											}
										}
									}
								}
							}
							// "Clear Cart After Order" is no longer applied here: this runs before
							// WooCommerce takes payment. See clear_cart_after_payment().
						} // end of check post type
					}
					do_action( 'mep_after_event_booking', $order_id, $order->get_status() );
				}
			}
			/**
			 * "Clear Cart After Order" (mep_clear_cart_after_checkout), applied once payment is done.
			 *
			 * This used to run inside checkout_order_processed(), on
			 * woocommerce_checkout_order_processed - which WooCommerce fires BEFORE it takes
			 * payment. WC_Checkout::process_order_payment() then rebuilds the list of available
			 * gateways against the emptied cart: a gateway whose is_available() looks at the
			 * cart total (a minimum amount, as M-Pesa gateways enforce) dropped out, its
			 * process_payment() was never called, and the shopper got WooCommerce's generic
			 * "There was an error processing your order". Gateways that read the cart while
			 * paying (WooPay) failed inside process_payment() instead. Only gateways that ignore
			 * the cart, such as Cash on Delivery, worked. The class_exists() list that guarded the
			 * old call was this same bug, excused one gateway at a time.
			 *
			 * woocommerce_payment_complete fires once the money is in, and woocommerce_thankyou
			 * when the shopper reaches the order-received page. A failed payment keeps the cart,
			 * so the shopper can try again.
			 *
			 * @param int $order_id Order id.
			 */
			public function clear_cart_after_payment( $order_id ) {
				// Webhooks, the REST API, cron and wp-admin have no cart.
				if ( ! function_exists( 'WC' ) || empty( WC()->cart ) || WC()->cart->is_empty() ) {
					return;
				}
				if ( 'enable' !== mep_get_option( 'mep_clear_cart_after_checkout', 'general_setting_sec', 'enable' ) ) {
					return;
				}
				$order = wc_get_order( $order_id );
				if ( ! is_a( $order, 'WC_Order' ) || $order->has_status( 'failed' ) ) {
					return;
				}
				foreach ( $order->get_items() as $item_id => $item_values ) {
					if ( get_post_type( wc_get_order_item_meta( $item_id, 'event_id', true ) ) == 'mep_events' ) {
						WC()->cart->empty_cart();
						return;
					}
				}
			}
			/**
			 * The ticket rows the booking form posted, read once for the price AND the attendees.
			 *
			 * get_cart_ticket_info() used to cast each quantity with (int) while
			 * get_attendee_info() compared the raw string, so a posted 0.9 was left out of the
			 * price but still produced an attendee: an order paid for one cheap ticket could
			 * register expensive ones too. Both now build from these rows, so a row is either
			 * priced and attended, or neither.
			 *
			 * The quantity must be a whole number (MPWEM_Functions::parse_quantity()); a request
			 * carrying anything else is refused by get_booking_rejection(), and the row is
			 * dropped here for callers that skip that check. The ticket name is the part before
			 * any "_", as before, matched to a bookable ticket type after URL and HTML
			 * decoding; the row keeps the configured name, never the posted spelling, so
			 * price, seat count, cart hold and attendee all name the same ticket type. Storing
			 * the posted spelling let "Early+Bird" pass as "Early Bird" while the seat count,
			 * which looks names up exactly, found no ticket type and set no limit.
			 *
			 * @param int $post_id Event post ID.
			 * @return array Posted index => array( 'name' => ticket type, 'qty' => int > 0 ).
			 */
			private static function get_posted_ticket_rows( $post_id ) {
				$rows = [];
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- read during WooCommerce's add to cart, like every booking field.
				$names = isset( $_POST['option_name'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['option_name'] ) ) : [];
				$qty   = isset( $_POST['option_qty'] ) ? (array) wp_unslash( $_POST['option_qty'] ) : [];
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				if ( empty( $names ) ) {
					return $rows;
				}
				foreach ( $names as $key => $name ) {
					$raw_qty     = array_key_exists( $key, $qty ) ? $qty[ $key ] : '';
					$current_qty = MPWEM_Functions::parse_quantity( is_scalar( $raw_qty ) ? sanitize_text_field( (string) $raw_qty ) : $raw_qty );
					$current_qty = is_null( $current_qty ) ? 0 : $current_qty;
					$ticket_name = explode( '_', $name );
					$_name       = MPWEM_Functions::get_bookable_ticket_name( $post_id, $ticket_name[0] );
					if ( '' === $_name ) {
						continue;
					}
					$current_qty = apply_filters( 'mpwem_group_actual_qty', $current_qty, $post_id, $_name );
					$current_qty = apply_filters( 'mpwem_group_qty_actual', $current_qty, $post_id, $_name );
					$current_qty = max( 0, (int) $current_qty );
					if ( $current_qty > 0 ) {
						$rows[ $key ] = array(
							'name' => $_name,
							'qty'  => $current_qty,
						);
					}
				}
				return $rows;
			}
			public static function get_cart_ticket_info( $post_id ) {
				$ticket_info = [];
				$start_date  = self::get_posted_event_date( $post_id );
				$max_qty     = isset( $_POST['max_qty'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['max_qty'] ) ) : [];
				$total_price = 0;
				foreach ( self::get_posted_ticket_rows( $post_id ) as $key => $row ) {
					$ticket_info[ $key ]['ticket_name']  = $row['name'];
					$ticket_info[ $key ]['ticket_price'] = MPWEM_Functions::get_ticket_price_by_name( $row['name'], $post_id );
					$ticket_info[ $key ]['ticket_qty']   = $row['qty'];
					$ticket_info[ $key ]['max_qty']      = array_key_exists( $key, $max_qty ) ? absint( $max_qty[ $key ] ) : 0;
					$ticket_info[ $key ]['event_date']   = $start_date;
					$ticket_info[ $key ]['event_id']     = $post_id;
				}
				return apply_filters( 'mep_cart_ticket_type_data_prepare', $ticket_info, 'ticket_type', $total_price, $post_id );
			}
			public static function get_cart_ticket_price( $ticket_infos ) {
				$price = 0;
				if ( is_array( $ticket_infos ) && sizeof( $ticket_infos ) > 0 ) {
					foreach ( $ticket_infos as $ticket_info ) {
						$qty           = is_array($ticket_info) && array_key_exists( 'ticket_qty', $ticket_info ) ? $ticket_info['ticket_qty'] : 0;
						$current_price = is_array($ticket_info) && array_key_exists( 'ticket_price', $ticket_info ) ? $ticket_info['ticket_price'] : 0;
						$price         = $price + $current_price * $qty;
					}
				}
				return $price;
			}
			public static function get_cart_ex_info( $post_id ) {
				$ticket_info  = [];
				$ticket_types = MPWEM_Global_Function::get_post_info( $post_id, 'mep_events_extra_prices', [] );
				$start_date   = self::get_posted_event_date( $post_id );
				$names        = isset( $_POST['event_extra_service_name'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['event_extra_service_name'] ) ) : [];
				$qty          = isset( $_POST['event_extra_service_qty'] ) ? (array) wp_unslash( $_POST['event_extra_service_qty'] ) : [];
				if ( is_array( $names ) && sizeof( $names ) > 0 ) {
					// Normalized name => name exactly as stored on the event.
					$valid_ex_names = [];
					if ( is_array( $ticket_types ) && sizeof( $ticket_types ) > 0 ) {
						foreach ( $ticket_types as $t_type ) {
							$t_name = is_array($t_type) && array_key_exists( 'option_name', $t_type ) ? $t_type['option_name'] : '';
							$t_key  = MPWEM_Functions::normalize_ex_service_name( $t_name );
							if ( $t_key && ! isset( $valid_ex_names[ $t_key ] ) ) {
								$valid_ex_names[ $t_key ] = $t_name;
							}
						}
					}
					foreach ( $names as $key => $name ) {
						// Whole numbers only: the quantity multiplies the price below.
						$raw_qty     = array_key_exists( $key, $qty ) ? $qty[ $key ] : '';
						$current_qty = MPWEM_Functions::parse_quantity( is_scalar( $raw_qty ) ? sanitize_text_field( (string) $raw_qty ) : $raw_qty );
						$current_qty = is_null( $current_qty ) ? 0 : $current_qty;
						$ex_name = explode( '_', $name )[0];
						$ex_name = MPWEM_Functions::normalize_ex_service_name( $ex_name );
						if ( $name && $current_qty > 0 && isset( $valid_ex_names[ $ex_name ] ) ) {
							// Keep the stored spelling so order meta and the sold-count
							// records match what earlier bookings saved for this service.
							$name = $valid_ex_names[ $ex_name ];
							$ticket_info[ $key ]['service_name']  = $name;
							$ticket_info[ $key ]['service_price'] = MPWEM_Functions::get_ex_price_by_name( $name, $post_id, $ticket_types );
							$ticket_info[ $key ]['service_qty']   = $current_qty;
							$ticket_info[ $key ]['event_date']    = $start_date;
						}
					}
				}
				return $ticket_info;
			}
			public static function get_cart_ex_price( $ticket_infos ) {
				$price = 0;
				if ( is_array( $ticket_infos ) && sizeof( $ticket_infos ) > 0 ) {
					foreach ( $ticket_infos as $ticket_info ) {
						$qty           = is_array($ticket_info) && array_key_exists( 'service_qty', $ticket_info ) ? $ticket_info['service_qty'] : 0;
						$current_price = is_array($ticket_info) && array_key_exists( 'service_price', $ticket_info ) ? $ticket_info['service_price'] : 0;
						$price         = $price + $current_price * $qty;
					}
				}
				return $price;
			}
			public static function get_attendee_info( $post_id ) {
				$attendee_info = [];
				// The same rows get_cart_ticket_info() prices, so every attendee below has a
				// priced ticket and the two lists always hold the same count per ticket type.
				$ticket_rows   = self::get_posted_ticket_rows( $post_id );
				if ( sizeof( $ticket_rows ) > 0 ) {
					$start_date   = self::get_posted_event_date( $post_id );
					$submit_infos = [];
					$form_array   = MPWEM_Layout::get_form_array( $post_id );
					if ( is_array( $form_array ) && sizeof( $form_array ) > 0 ) {
						foreach ( $form_array as $form ) {
							if ( is_array( $form ) && sizeof( $form ) > 0 ) {
								$type = is_array($form) && array_key_exists( 'type', $form ) ? $form['type'] : '';
								$name = is_array($form) && array_key_exists( 'name', $form ) ? $form['name'] : '';
								if ( $type && $name && $type != 'title' ) {
									$submit_infos[ $name ] = isset( $_POST[ $name ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ $name ] ) ) : [];
								}
							}
						}
					}
					$same_attendee = MPWEM_Global_Function::get_settings( 'general_setting_sec', 'mep_enable_same_attendee', 'no' );
					$count         = 0;
					foreach ( $ticket_rows as $ticket_row ) {
						$current_qty = $ticket_row['qty'];
						$_name       = $ticket_row['name'];
						for ( $j = 0; $j < $current_qty; $j ++ ) {
							if ( ( $same_attendee == 'yes' || $same_attendee == 'must' ) && is_array( $attendee_info ) && sizeof( $attendee_info ) > 0 ) {
								$attendee_info[ $count ] = current( $attendee_info );
							} else {
								if ( is_array( $form_array ) && sizeof( $form_array ) > 0 && is_array( $submit_infos ) && sizeof( $submit_infos ) > 0 ) {
									foreach ( $form_array as $form ) {
										if ( is_array( $form ) && sizeof( $form ) > 0 ) {
											$type       = is_array($form) && array_key_exists( 'type', $form ) ? $form['type'] : '';
											$input_name = is_array($form) && array_key_exists( 'name', $form ) ? $form['name'] : '';
											if ( $type && $input_name && $type != 'title' ) {
												if ( $type == 'file' ) {
													$attendee_info[ $count ] = apply_filters( 'mpwem_upload_attendee_file', $attendee_info[ $count ], $input_name, $count );
												} else {
													$data                                    = is_array($submit_infos) && array_key_exists( $input_name, $submit_infos ) ? $submit_infos[ $input_name ] : [];
													// A field the browser never submitted (unchecked checkbox, a field
													// hidden by conditional logic, or one the admin left out on the
													// backend-order screen) has no row for this attendee index.
													$attendee_info[ $count ] [ $input_name ] = is_array( $data ) && array_key_exists( $count, $data ) ? $data[ $count ] : '';
												}
											}
										}
									}
								}
							}
							$attendee_info[ $count ]['user_ticket_type'] = $_name;
							$attendee_info[ $count ]['ticket_name']      = $_name;
							$attendee_info[ $count ]['user_ticket_qty']  = 1;
							$attendee_info[ $count ]['ticket_qty']       = 1;
							$attendee_info[ $count ]['ticket_price']     = MPWEM_Functions::get_ticket_price_by_name( $_name, $post_id );
							$attendee_info[ $count ]['user_event_date']  = $start_date;
							$attendee_info[ $count ]['user_event_id']    = $post_id;
							$count ++;
						}
					}
				}
				return apply_filters( 'mep_cart_user_data_prepare', $attendee_info, $post_id );
			}
			public static function show_attendee( $user, $form_array, $same_attendee = 'yes' ) {
				if ( is_array( $user ) && sizeof( $user ) > 0 ) {
					$post_id = is_array( $user ) && array_key_exists( 'user_event_id', $user ) ? $user['user_event_id'] : '';
					?>
                    <div class="mep-cart-details__section" style="display:block;margin:0 0 12px;padding:12px;background:#f7f7f9;border:1px solid #ececf1;">
						<?php if ( $same_attendee == 'yes' ) { ?>
                            <p style="margin:0 0 10px;padding:0 0 8px;border-bottom:1px solid #e4e4ec;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#5b5b66;"><?php esc_html_e( 'Attendee Information', 'mage-eventpress' ); ?></p>
						<?php } ?>
						<?php
							if ( $same_attendee == 'no' ) {
								$ticket_name  = is_array( $user ) && array_key_exists( 'ticket_name', $user ) ? $user['ticket_name'] : '';
								$ticket_price = is_array( $user ) && array_key_exists( 'ticket_price', $user ) ? $user['ticket_price'] : 0;
								$ticket_qty   = is_array( $user ) && array_key_exists( 'ticket_qty', $user ) ? $user['ticket_qty'] : 1;
								$line_total   = (float) $ticket_price * (float) $ticket_qty;
								$ticket_text  = '<table cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;margin:0 0 10px;"><tr>'
									. '<td style="padding:8px 0;vertical-align:top;border-bottom:1px solid #ececf1;font-weight:600;color:#1f1f27;">' . esc_html( $ticket_name ) . '</td>'
									. '<td style="padding:8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;color:#6f6f7a;font-size:12px;">' . wc_price( (float) $ticket_price ) . MPWEM_Global_Function::order_price_suffix( $post_id, $ticket_price ) . ' &times; ' . esc_html( $ticket_qty ) . '</td>'
									. '<td style="padding:8px 0 8px 8px;vertical-align:top;border-bottom:1px solid #ececf1;text-align:right;white-space:nowrap;font-weight:700;color:#1f1f27;">' . wc_price( $line_total ) . '</td>'
									. '</tr></table>';
								echo apply_filters( 'mpwem_display_ticket_in_cart_list', $ticket_text, $user, $post_id );
								do_action( 'mep_cart_after_ticket_type', $user );
							}
						?>
						<?php
							foreach ( $form_array as $form ) {
								if ( is_array( $form ) && sizeof( $form ) > 0 ) {
									$type = is_array( $form ) && array_key_exists( 'type', $form ) ? $form['type'] : '';
									$name = is_array( $form ) && array_key_exists( 'name', $form ) ? $form['name'] : '';
									if ( $type && $name && $type != 'title' && is_array( $user ) && array_key_exists( $name, $user ) && $user[ $name ] != '' ) {
										$label = is_array( $form ) && array_key_exists( 'label', $form ) ? $form['label'] : '';
										echo '<strong style="color:#6f6f7a;">' . esc_html( $label ) . ':</strong>&nbsp;';
										if ( $type == 'file' ) {
											$upload_dir = wp_upload_dir();
											$file_url   = $upload_dir['baseurl'] . '/mep_attendee_file_list/' . $user[ $name ];
											$file_url   = str_replace( 'http://', 'https://', $file_url );
											echo '<a href="' . esc_url( $file_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $user[ $name ] ) . '</a>';
										} else {
											echo esc_html( $user[ $name ] );
										}
										echo "\n<br />\n";
									}
								}
							}
						?>
                    </div>
					<?php
				}
			}
			public function account_dashboard() {
				ob_start();
				?>
                <div class="mep-user-ticket-list">
                    <table>
                        <tr>
                            <th><?php esc_html_e( 'Name', 'mage-eventpress' ); ?></th>
                            <th><?php esc_html_e( 'Ticket', 'mage-eventpress' ); ?></th>
                            <th><?php esc_html_e( 'Event', 'mage-eventpress' ); ?></th>
							<?php do_action( 'mep_user_order_list_table_head' ); ?>
                        </tr>
						<?php
							$_user_set_status    = mep_get_option( 'seat_reserved_order_status', 'general_setting_sec', array( 'processing', 'completed' ) );
							$_order_status       = ! empty( $_user_set_status ) ? $_user_set_status : array( 'processing', 'completed' );
							$order_status        = array_values( array_filter( (array) $_order_status ) ?: array( 'processing', 'completed' ) );
							$order_status_filter = array(
								'key'     => 'ea_order_status',
								'value'   => $order_status,
								'compare' => 'OR'
							);
							$args_search_qqq     = array(
								'post_type'      => array( 'mep_events_attendees' ),
								'posts_per_page' => - 1,
								'author__in'     => array( get_current_user_id() ),
								'meta_query'     => array(
									$order_status_filter
								)
							);
							$loop                = new WP_Query( $args_search_qqq );
							while ( $loop->have_posts() ) {
								$loop->the_post();
								$event_id     = get_post_meta( get_the_id(), 'ea_event_id', true );
								// Same rule as the emails: in-person tickets of a hybrid event and
								// bookings that fail a member-only restriction get no join details.
								$virtual_info = mep_event_virtual_access_allowed( $event_id, array( get_post_meta( get_the_id(), 'ea_ticket_type', true ) ), array( 'attendee_id' => get_the_id() ) ) ? get_post_meta( $event_id, 'mp_event_virtual_type_des', true ) : '';
								$time         = get_post_meta( $event_id, 'event_expire_datetime', true ) ? strtotime( get_post_meta( $event_id, 'event_expire_datetime', true ) ) : strtotime( get_post_meta( $event_id, 'event_start_datetime', true ) );
								$newformat    = date( 'Y-m-d H:i:s', $time );
								if ( strtotime( current_time( 'Y-m-d H:i:s' ) ) < strtotime( $newformat ) ) {
									?>
                                    <tr>
                                        <td><?php echo get_post_meta( get_the_id(), 'ea_name', true ); ?></td>
                                        <td><?php echo get_post_meta( get_the_id(), 'ea_ticket_type', true ); ?></td>
                                        <td><?php echo get_post_meta( get_the_id(), 'ea_event_name', true );
												if ( $virtual_info ) { ?>
                                                    <button id='mep_vr_view_btn_<?php echo get_the_id(); ?>' class='mep_view_vr_btn'><?php esc_html_e( 'View Virtual Info', 'mage-eventpress' ); ?></button> <?php } ?>

											<?php do_action( 'mep_user_order_list_table_action_col', get_the_id() ); ?>
                                        </td>
										<?php do_action( 'mep_user_order_list_table_row', get_the_id() ); ?>
                                    </tr>
									<?php
									if ( $virtual_info ) {
										?>
                                        <tr id='mep_vr_view_sec_<?php echo get_the_id(); ?>' class='mep_virtual_event_info_sec' style='display:none'>
                                            <td colspan='4'>
                                                <div class='mep-vr-vs-content'>
                                                    <h3><?php esc_html_e( 'Virtual Event Information:', 'mage-eventpress' ); ?></h3>
													<?php echo wp_kses_post( html_entity_decode( $virtual_info ) ); ?>
                                                </div>
                                            </td>
                                        </tr>
										<?php
									}
								}
							}
						?>
                    </table>
                </div>
				<?php
				$content = ob_get_clean();
				echo wp_kses_post( html_entity_decode( $content ) );
			}
			public function cart_item_price( $price, $cart_item, $r ) {
				if ( is_array($cart_item) && array_key_exists( 'event_id', $cart_item ) && get_post_type( $cart_item['event_id'] ) == 'mep_events' ) {
					// Same pairing as before_calculate_totals(): only override the displayed
					// price when the item actually carries an event total. Without the guard
					// this warned on 'event_tp' and printed a fabricated 0.00 that contradicted
					// the line total WooCommerce had already calculated.
					if ( ! array_key_exists( 'event_tp', $cart_item ) || '' === $cart_item['event_tp'] || null === $cart_item['event_tp'] ) {
						return $price;
					}
					$price = wc_price( $cart_item['event_tp'] ) . MPWEM_Global_Function::order_price_suffix( $cart_item['event_id'], $cart_item['event_tp'] );
				}
				return $price;
			}
			/**
			 * Price suffix on the Price column of event lines in order emails,
			 * the thank-you page and My Account > Orders.
			 *
			 * The line's own tax decides, not the event's current settings: with
			 * WooCommerce taxes on, a line that was charged no tax (VAT-exempt
			 * customer, non-taxable event) gets no suffix.
			 */
			public function order_line_subtotal_suffix( $subtotal, $item ) {
				$event_id = is_a( $item, 'WC_Order_Item_Product' ) ? (int) $item->get_meta( 'event_id' ) : 0;
				if ( ! $event_id || 'yes' !== MPWEM_Global_Function::get_settings( 'general_setting_sec', 'mep_price_suffix_in_orders', 'yes' ) ) {
					return $subtotal;
				}
				if ( wc_tax_enabled() && (float) $item->get_subtotal_tax() <= 0 ) {
					return $subtotal;
				}
				return $subtotal . MPWEM_Global_Function::price_suffix( 0, $item->get_subtotal() );
			}
		}
		new MPWEM_Woocommerce();
	}
