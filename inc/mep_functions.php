<?php
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	}

if ( ! function_exists( 'mep_prevent_serialized_input' ) ) {
	function mep_prevent_serialized_input( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		// Block any serialized data
		if ( is_serialized( $value ) || preg_match( '/(^|;)O:\d+:"/m', $value ) ) {
			return '';
		}
		return sanitize_text_field( $value );
	}
}

if ( ! function_exists( 'mep_prevent_serialized_html_input' ) ) {
	/**
	 * Same serialized-payload guard as mep_prevent_serialized_input(), but for
	 * rich-text fields (event timeline / FAQ content) that are allowed to keep
	 * safe HTML, so it sanitizes with wp_kses_post() instead of sanitize_text_field().
	 */
	function mep_prevent_serialized_html_input( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		// Block any serialized data (prevents PHP object injection)
		if ( is_serialized( $value ) || preg_match( '/(^|;)O:\d+:"/m', $value ) ) {
			return '';
		}
		return wp_kses_post( $value );
	}
}

if ( ! function_exists( 'mep_add_show_sku_post_id_in_event_list_dashboard' ) ) {
	function mep_add_show_sku_post_id_in_event_list_dashboard( $actions, $post ) {
		if ( $post->post_type === 'mep_events' ) {
			$custom_meta_value = get_post_meta( $post->ID, '_sku', true ) ? 'SKU: ' . get_post_meta( $post->ID, '_sku', true ) : 'ID: ' . $post->ID;
			if ( ! empty( $custom_meta_value ) ) {
				$custom_action = [
						'custom_meta' => '<span style="color:rgb(117, 111, 111); font-weight: bold;">' . esc_html( $custom_meta_value ) . '</span>'
					];
					$actions       = array_merge( $custom_action, $actions );
				}
			}
			return $actions;
		}
	}
	add_filter( 'post_row_actions', 'mep_add_show_sku_post_id_in_event_list_dashboard', 10, 2 );
	add_filter( 'mep_events_post_type_show_in_rest', 'mep_rest_api_status_check' );
	add_filter( 'mep_event_attendees_type_show_in_rest', 'mep_rest_api_status_check' );
	add_filter( 'mep_speaker_post_type_show_in_rest', 'mep_rest_api_status_check' );
	function mep_rest_api_status_check( $status ) {
		$user_settings_status = mep_get_option( 'mep_rest_api_status', 'general_setting_sec', 'disable' );
		$status               = $user_settings_status == 'enable' ? true : false;
		return $status;
	}
	add_action( 'admin_init', 'mep_flush_rules_event_list_page' );
	function mep_flush_rules_event_list_page() {
		// Only allow logged-in admins
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Check if this is your specific page
		if ( isset( $_GET['post_type'], $_GET['page'], $_GET['_mep_flush_nonce'] )
		     && sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) === 'mep_events'
		     && sanitize_text_field( wp_unslash( $_GET['page'] ) ) === 'mep_event_lists'
		     && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_mep_flush_nonce'] ) ), 'mep_flush_rules_action' )
		) {
			flush_rewrite_rules();
		}
	}
	if ( ! function_exists( 'mep_isValidFilename' ) ) {
		function mep_isValidFilename( $filename ) {
			// Define the allowed pattern: lowercase letters, numbers, hyphens, and must end with .php
			$pattern = '/^[a-z0-9-]+\.php$/';
			// Check if the filename matches the pattern
			return preg_match( $pattern, $filename ) === 1;
		}
	}
	function mep_letters_numbers_spaces_only( $value ) {
		// Set encoding explicitly
		mb_regex_encoding( 'UTF-8' );
		return mb_ereg_replace( '[^[:alnum:][:space:]]+', '', $value );
	}
	if ( ! function_exists( 'mep_temp_attendee_create_for_cart_ticket_array' ) ) {
		/**
		 * Hold the seats of one cart line: one temporary attendee per ticket row.
		 *
		 * @param int    $event_id      Event post ID.
		 * @param array  $ticket_type   Ticket rows (ticket_name, ticket_qty, event_date).
		 * @param string $session_key   Optional WooCommerce session the line belongs to.
		 * @param string $cart_item_key Optional cart item key of the line.
		 */
		function mep_temp_attendee_create_for_cart_ticket_array( $event_id, $ticket_type, $session_key = '', $cart_item_key = '' ) {
			foreach ( $ticket_type as $ticket ) {
				mep_temp_attendee_create_for_cart( $event_id, $ticket['ticket_name'], $ticket['ticket_qty'], $ticket['event_date'], $session_key, $cart_item_key );
			}
		}
	}
	if ( ! function_exists( 'mep_temp_attendee_create_for_cart' ) ) {
		/**
		 * Hold seats for one ticket row of a cart line.
		 *
		 * The session and cart item key, when given, tie the hold to the cart line
		 * that owns it, so removing that line releases exactly its own seats and
		 * never another customer's identical booking.
		 */
		function mep_temp_attendee_create_for_cart( $event_id, $ticket_type, $ticket_qty, $event_date, $session_key = '', $cart_item_key = '' ) {
			$new_post = array(
				'post_title'    => 'Temp User For' . get_the_title( $event_id ) . '_' . $event_date,
				'post_content'  => '',
				'post_category' => array(),  // Usable for custom taxonomies too
				'tags_input'    => array(),
				'post_status'   => 'publish', // Choose: publish, preview, future, draft, etc.
				'post_type'     => 'mep_temp_attendee'  //'post',page' or use a custom post type if you want to
			);
			//SAVE THE POST
			$pid          = wp_insert_post( $new_post );
			$current_time = current_time( 'Y-m-d H:i:s' );
			update_post_meta( $pid, 'event_id', $event_id );
			update_post_meta( $pid, 'ticket_type', $ticket_type );
			update_post_meta( $pid, 'ticket_qty', $ticket_qty );
			update_post_meta( $pid, 'event_date', $event_date );
			update_post_meta( $pid, 'added_time', $current_time );
			if ( '' !== (string) $session_key ) {
				update_post_meta( $pid, 'mep_cart_session', (string) $session_key );
			}
			if ( '' !== (string) $cart_item_key ) {
				update_post_meta( $pid, 'mep_cart_item_key', (string) $cart_item_key );
			}
		}
	}
	if ( ! function_exists( 'mep_temp_attendee_release_for_cart_item' ) ) {
		/**
		 * Release the seats one cart line holds, when that line leaves the cart.
		 *
		 * Holds made by this version carry the session and cart item key, so only that
		 * line's own holds go. A hold made before (no session recorded) is matched by
		 * event, ticket, quantity and date instead, one per ticket row, oldest first;
		 * those all expire within the Cart Hold Time anyway.
		 *
		 * @param string $cart_item_key Cart item key of the line.
		 * @param string $session_key   WooCommerce session the line belongs to.
		 * @param array  $cart_item     The cart line (event_id, event_ticket_info).
		 * @return int Holds released.
		 */
		function mep_temp_attendee_release_for_cart_item( $cart_item_key, $session_key, $cart_item = array() ) {
			$released = 0;
			if ( '' !== (string) $cart_item_key && '' !== (string) $session_key ) {
				$own = get_posts(
					array(
						'post_type'      => 'mep_temp_attendee',
						'post_status'    => 'any',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => array(
							array( 'key' => 'mep_cart_item_key', 'value' => (string) $cart_item_key ),
							array( 'key' => 'mep_cart_session', 'value' => (string) $session_key ),
						),
					)
				);
				foreach ( $own as $hold_id ) {
					if ( wp_delete_post( $hold_id, true ) ) {
						$released++;
					}
				}
				if ( $released > 0 ) {
					return $released;
				}
			}
			$event_id = is_array( $cart_item ) && ! empty( $cart_item['event_id'] ) ? (int) $cart_item['event_id'] : 0;
			$tickets  = is_array( $cart_item ) && ! empty( $cart_item['event_ticket_info'] ) && is_array( $cart_item['event_ticket_info'] ) ? $cart_item['event_ticket_info'] : array();
			foreach ( $tickets as $ticket ) {
				if ( ! $event_id || ! is_array( $ticket ) || empty( $ticket['ticket_name'] ) ) {
					continue;
				}
				$legacy = get_posts(
					array(
						'post_type'      => 'mep_temp_attendee',
						'post_status'    => 'any',
						'posts_per_page' => 1,
						'orderby'        => 'date',
						'order'          => 'ASC',
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_query'     => array(
							array( 'key' => 'event_id', 'value' => $event_id ),
							array( 'key' => 'ticket_type', 'value' => $ticket['ticket_name'] ),
							array( 'key' => 'ticket_qty', 'value' => isset( $ticket['ticket_qty'] ) ? $ticket['ticket_qty'] : '' ),
							array( 'key' => 'event_date', 'value' => isset( $ticket['event_date'] ) ? $ticket['event_date'] : '' ),
							array( 'key' => 'mep_cart_session', 'compare' => 'NOT EXISTS' ),
						),
					)
				);
				if ( $legacy && wp_delete_post( $legacy[0], true ) ) {
					$released++;
				}
			}
			return $released;
		}
	}
	if ( ! function_exists( 'mep_temp_attendee_delete_for_cart' ) ) {
		function mep_temp_attendee_delete_for_cart( $event_id, $ticket_type, $ticket_qty, $event_date ) {
			$args = array(
				'post_type'      => array( 'mep_temp_attendee' ),
				'posts_per_page' => - 1,
				'meta_query'     => array(
					array(
						'key'     => 'event_id',
						'value'   => $event_id,
						'compare' => '='
					),
					array(
						'key'     => 'ticket_type',
						'value'   => $ticket_type,
						'compare' => '='
					),
					array(
						'key'     => 'ticket_qty',
						'value'   => $ticket_qty,
						'compare' => '='
					),
					array(
						'key'     => 'event_date',
						'value'   => $event_date,
						'compare' => '='
					)
				)
			);
			$loop = new WP_Query( $args );
			foreach ( $loop->posts as $ticket ) {
				$post_id = $ticket->ID;
				wp_delete_post( $post_id, true );
			}
		}
	}
	if ( ! function_exists( 'mep_temp_attendee_auto_delete_for_cart' ) ) {
		/**
		 * Release seat holds older than the Cart Hold Time.
		 *
		 * Only the expired holds are removed. This used to also call empty_cart() on
		 * whoever happened to load the page when any hold expired - usually a
		 * different visitor from the one who held the seats - wiping that visitor's
		 * whole cart and their saved cart. The cart line itself stays: the seat check
		 * at checkout (MPWEM_Woocommerce::check_cart_items()) still refuses it if the
		 * seats have been sold in the meantime.
		 *
		 * Only expired holds are fetched, so the check stays cheap on every page view.
		 */
		function mep_temp_attendee_auto_delete_for_cart() {
			$cart_clear_time     = mep_get_option( 'mep_ticket_expire_time_on_cart', 'general_setting_sec', 10 );
			$cart_clear_time_sec = ! empty( $cart_clear_time ) || $cart_clear_time > 0 ? $cart_clear_time * 60 : 600;
			$cutoff              = date( 'Y-m-d H:i:s', strtotime( current_time( 'Y-m-d H:i:s' ) ) - (int) $cart_clear_time_sec );
			$expired             = get_posts(
				array(
					'post_type'      => 'mep_temp_attendee',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'date_query'     => array(
						array(
							'column'    => 'post_date',
							'before'    => $cutoff,
							'inclusive' => false,
						),
					),
				)
			);
			foreach ( $expired as $post_id ) {
				wp_delete_post( $post_id, true );
			}
		}
	}
	if ( ! function_exists( 'mep_temp_event_cart_empty' ) ) {
		function mep_temp_event_cart_empty() {
			$args = array(
				'post_type'      => array( 'mep_temp_attendee' ),
				'posts_per_page' => - 1,
			);
			$loop = new WP_Query( $args );
			if ( $loop->post_count > 0 ) {
				foreach ( $loop->posts as $ticket ) {
					$post_id = $ticket->ID;
					wp_delete_post( $post_id, true );
				}
			}
		}
	}
	add_action( 'init', 'mep_auto_load' );
	function mep_auto_load() {
		if ( ! is_admin() && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			mep_temp_attendee_auto_delete_for_cart();
		}
	}
	if ( ! function_exists( 'mep_event_cart_temp_count' ) ) {
		function mep_event_cart_temp_count() {
			$args = array(
				'post_type'      => array( 'mep_temp_attendee' ),
				'posts_per_page' => - 1
			);
			$loop = new WP_Query( $args );
			$qty  = 0;
			if ( $loop->post_count > 0 ) {
				foreach ( $loop->posts as $ticket ) {
					$post_id = $ticket->ID;
					$_qty    = get_post_meta( $post_id, 'ticket_qty', true ) ? get_post_meta( $post_id, 'ticket_qty', true ) : 0;
					$qty     = $qty + $_qty;
				}
			}
			return $qty;
		}
	}
	if ( ! function_exists( 'mep_temp_attendee_count' ) ) {
		function mep_temp_attendee_count( $event_id, $ticket_type = '', $event_date = '' ) {
			$meta_query = array(
				array(
					'key'     => 'event_id',
					'value'   => $event_id,
					'compare' => '='
				),
				array(
					'key'     => 'event_date',
					'value'   => $event_date,
					'compare' => 'LIKE'
				)
			);

			if ( ! empty( $ticket_type ) ) {
				$meta_query[] = array(
					'key'     => 'ticket_type',
					'value'   => $ticket_type,
					'compare' => '='
				);
			}

			$args = array(
				'post_type'      => array( 'mep_temp_attendee' ),
				'posts_per_page' => - 1,
				'meta_query'     => $meta_query
			);
			$loop = new WP_Query( $args );
			$qty  = 0;
			if ( $loop->post_count > 0 ) {
				foreach ( $loop->posts as $ticket ) {
					$post_id = $ticket->ID;
					$_qty    = get_post_meta( $post_id, 'ticket_qty', true ) ? get_post_meta( $post_id, 'ticket_qty', true ) : 0;
					$qty     = $qty + $_qty;
				}
			}
			return $qty;
		}
	}
	/**
	 * Look a page up by slug, optionally across several post types.
	 *
	 * The post types used to be interpolated into the statement and only $page_slug was
	 * passed to prepare(), which left the SQL depending on esc_sql() rather than on the
	 * placeholder machinery, and gave prepare() a single placeholder to fill. If a caller
	 * ever passed an array of slugs, prepare() saw one placeholder against several
	 * arguments, logged "The query only expected one placeholder, but an array of multiple
	 * placeholders was sent" and returned null - so get_var() ran an empty query and the
	 * lookup silently found nothing. Every value is a placeholder now, and the slug is
	 * forced to a single scalar.
	 *
	 * Guarded with function_exists() as well: the name is generic and was declared
	 * unconditionally here while a second, different implementation further down this
	 * same file was already guarded, so anything else defining it first fatally clashed.
	 *
	 * @param string       $page_slug
	 * @param string       $output
	 * @param string|array $post_type
	 * @return WP_Post|array|null
	 */
	if ( ! function_exists( 'mep_get_page_by_slug' ) ) {
		function mep_get_page_by_slug( $page_slug, $output = OBJECT, $post_type = 'page' ) {
			global $wpdb;
			if ( is_array( $page_slug ) ) {
				$page_slug = reset( $page_slug );
			}
			if ( ! is_scalar( $page_slug ) || '' === (string) $page_slug ) {
				return null;
			}
			$post_types = array_values( array_filter( array_map( 'strval', (array) $post_type ) ) );
			if ( ! $post_types ) {
				$post_types = array( 'page' );
			}
			$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
			$sql          = $wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type IN ( $placeholders )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only
				array_merge( array( (string) $page_slug ), $post_types )
			);
			$page = $wpdb->get_var( $sql );
			if ( $page ) {
				return get_post( $page, $output );
			}
			return null;
		}
	}
	function mep_add_event_into_feed_request( $qv ) {
		if ( isset( $qv['feed'] ) ) {
			// If 'post_type' is already set, make sure it's an array
			if ( isset( $qv['post_type'] ) ) {
				$post_types = (array) $qv['post_type'];
			} else {
				// Default post type for feeds is 'post'
				$post_types = array( 'post' );
			}
			// Add 'mep_events' if not already present
			if ( ! in_array( 'mep_events', $post_types ) ) {
				$post_types[] = 'mep_events';
			}
			$qv['post_type'] = $post_types;
		}
		return $qv;
	}
	add_filter( 'request', 'mep_add_event_into_feed_request' );
	if ( ! function_exists( 'mepfix_sitemap_exclude_post_type' ) ) {
		function mepfix_sitemap_exclude_post_type() {
			return [ 'auto-draft' ];
		}
	}
	if ( ! function_exists( 'mep_get_all_tax_list' ) ) {
		function mep_get_all_tax_list( $current_tax = null ) {
			global $wpdb;
			$table_name = $wpdb->prefix . 'wc_tax_rate_classes';
			$result     = $wpdb->get_results( "SELECT * FROM $table_name" );
			foreach ( $result as $tax ) {
				?>
                <option value="<?php echo esc_attr( $tax->slug ); ?>" <?php if ( $current_tax == $tax->slug ) {
					echo 'Selected';
				} ?>><?php echo esc_html( $tax->name ); ?></option>
				<?php
			}
		}
	}
// Class for Linking with Woocommerce with Event Pricing
	add_action( 'init', 'mep_load_wc_class' );
	if ( ! function_exists( 'mep_load_wc_class' ) ) {
		function mep_load_wc_class() {
			if ( class_exists( 'WC_Product_Data_Store_CPT' ) ) {
				class MEP_Product_Data_Store_CPT extends WC_Product_Data_Store_CPT {
					public function read( &$product ) {
						$product->set_defaults();
						if ( ! $product->get_id() || ! ( $post_object = get_post( $product->get_id() ) ) || ! in_array( $post_object->post_type, array( 'mep_events', 'product' ) ) ) { // change birds with your post type
							throw new Exception( __( 'Invalid product.', 'mage-eventpress' ) );
						}
						$id = $product->get_id();
						$product->set_props( array(
							'name'              => $post_object->post_title,
							'slug'              => $post_object->post_name,
							'date_created'      => 0 < $post_object->post_date_gmt ? wc_string_to_timestamp( $post_object->post_date_gmt ) : null,
							'date_modified'     => 0 < $post_object->post_modified_gmt ? wc_string_to_timestamp( $post_object->post_modified_gmt ) : null,
							'product_id'        => $post_object->ID,
							'sku'               => $post_object->ID,
							'status'            => $post_object->post_status,
							'description'       => $post_object->post_content,
							'short_description' => $post_object->post_excerpt,
							'parent_id'         => $post_object->post_parent,
							'menu_order'        => $post_object->menu_order,
							'reviews_allowed'   => 'open' === $post_object->comment_status,
						) );
						$this->read_attributes( $product );
						$this->read_downloads( $product );
						$this->read_visibility( $product );
						$this->read_product_data( $product );
						$this->read_extra_data( $product );
						$product->set_object_read( true );
					}
					/**
					 * Get the product type based on product ID.
					 *
					 * @param int $product_id
					 *
					 * @return bool|string
					 * @since 3.0.0
					 */
					public function get_product_type( $product_id ) {
						$post_type = get_post_type( $product_id );
						if ( 'product_variation' === $post_type ) {
							return 'variation';
						} elseif ( in_array( $post_type, array( 'mep_events', 'product' ) ) ) { // change birds with your post type
							$terms = get_the_terms( $product_id, 'product_type' );
							return ! empty( $terms ) ? sanitize_title( current( $terms )->name ) : 'simple';
						} else {
							return false;
						}
					}
				}
			}
		}
	}
	if ( ! function_exists( 'mep_get_attendee_info_query' ) ) {
		function mep_get_attendee_info_query( $event_id, $order_id ) {
			$_user_set_status    = mep_get_option( 'seat_reserved_order_status', 'general_setting_sec', array( 'on-hold', 'processing', 'completed' ) );
			$_order_status       = ! empty( $_user_set_status ) ? $_user_set_status : array( 'on-hold', 'processing', 'completed' );
			$order_status        = array_values( array_filter( (array) $_order_status ) ?: array( 'on-hold', 'processing', 'completed' ) );
			$order_status_filter = array(
				'key'     => 'ea_order_status',
				'value'   => $order_status,
				'compare' => 'IN'
			);
			$args                = array(
				'post_type'      => 'mep_events_attendees',
				'posts_per_page' => - 1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'relation' => 'AND',
						array(
							'key'     => 'ea_event_id',
							'value'   => $event_id,
							'compare' => '='
						),
						array(
							'key'     => 'ea_order_id',
							'value'   => $order_id,
							'compare' => '='
						)
					),
					$order_status_filter
				)
			);
			$loop                = new WP_Query( $args );
			return $loop;
		}
	}

	function getEventDateById($target_id, $data) {
		if(is_array($data) && count($data) > 0) {
			foreach ($data as $item) {
				if (isset($item['event_id']) && $item['event_id'] == $target_id) {
					return $item['event_date'];
				}
			}
		}		
		return null; // Return null if the ID doesn't exist in the array
	}

	if ( ! function_exists( 'mep_email_datetime_has_time' ) ) {
		function mep_email_datetime_has_time( $date_time ) {
			if ( empty( $date_time ) ) {
				return false;
			}

			$parsed_date = date_parse( $date_time );
			if ( ! empty( $parsed_date['error_count'] ) ) {
				return false;
			}

			return ! empty( $parsed_date['hour'] ) || ! empty( $parsed_date['minute'] ) || ! empty( $parsed_date['second'] );
		}
	}

	if ( ! function_exists( 'mep_normalize_email_datetime' ) ) {
		function mep_normalize_email_datetime( $date_time, $base_date = '' ) {
			$date_time = is_string( $date_time ) ? trim( wp_strip_all_tags( $date_time ) ) : '';
			$base_date = is_string( $base_date ) ? trim( wp_strip_all_tags( $base_date ) ) : '';

			if ( empty( $date_time ) ) {
				return '';
			}

			$parse_target = $date_time;
			$has_date     = (bool) preg_match( '/\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[\/\.-]\d{1,2}[\/\.-]\d{2,4}/', $date_time );

			if ( ! $has_date && ! empty( $base_date ) ) {
				if ( preg_match( '/(\d{1,2}:\d{2}(?::\d{2})?\s*(?:[APMapm]{2})?)/', $date_time, $time_match ) ) {
					$parse_target = $base_date . ' ' . $time_match[1];
				} else {
					$parse_target = $base_date . ' ' . $date_time;
				}
			}

			try {
				$datetime = new DateTimeImmutable( $parse_target, wp_timezone() );
			} catch ( Exception $exception ) {
				return '';
			}

			return $datetime->format( 'Y-m-d H:i:s' );
		}
	}

	if ( ! function_exists( 'mep_get_email_slot_value' ) ) {
		function mep_get_email_slot_value( $event_id, $order_id, $attendee_id = 0 ) {
			if ( $attendee_id > 0 ) {
				$attendee_slot = get_post_meta( $attendee_id, 'ea_time_slot', true );
				if ( ! empty( $attendee_slot ) ) {
					return $attendee_slot;
				}
			}

			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof WC_Order ) ) {
				return '';
			}

			foreach ( $order->get_items() as $item_id => $item ) {
				$item_event_id = (int) wc_get_order_item_meta( $item_id, 'event_id', true );
				if ( $item_event_id !== (int) $event_id ) {
					continue;
				}

				$time_slot = wc_get_order_item_meta( $item_id, '_time_slot', true );
				if ( ! empty( $time_slot ) ) {
					return $time_slot;
				}
			}

			return '';
		}
	}

	if ( ! function_exists( 'mep_combine_email_date_and_time' ) ) {
		function mep_combine_email_date_and_time( $date_value, $time_value ) {
			$date_value = is_string( $date_value ) ? trim( wp_strip_all_tags( $date_value ) ) : '';
			$time_value = is_string( $time_value ) ? trim( wp_strip_all_tags( $time_value ) ) : '';

			if ( empty( $date_value ) || empty( $time_value ) ) {
				return '';
			}

			try {
				$date_only = ( new DateTimeImmutable( $date_value, wp_timezone() ) )->format( 'Y-m-d' );
			} catch ( Exception $exception ) {
				return '';
			}

			return mep_normalize_email_datetime( $time_value, $date_only );
		}
	}

	if ( ! function_exists( 'mep_get_email_date_only' ) ) {
		function mep_get_email_date_only( $date_value ) {
			$date_value = is_string( $date_value ) ? trim( wp_strip_all_tags( $date_value ) ) : '';

			if ( empty( $date_value ) ) {
				return '';
			}

			try {
				return ( new DateTimeImmutable( $date_value, wp_timezone() ) )->format( 'Y-m-d' );
			} catch ( Exception $exception ) {
				return '';
			}
		}
	}

	if ( ! function_exists( 'mep_get_email_datetime_text' ) ) {
		function mep_get_email_datetime_text( $event_id, $date, $type ) {
			if ( empty( $date ) ) {
				return '';
			}

			$date_format          = mep_get_datetime_format( $event_id, 'date' );
			$time_format_timezone = mep_get_datetime_format( $event_id, 'time_timezone' );
			$wpdatesettings       = $date_format . '  ' . $time_format_timezone;

			try {
				$datetime = new DateTimeImmutable( $date, wp_timezone() );
			} catch ( Exception $exception ) {
				return '';
			}

			$timestamp = $datetime->getTimestamp();

			if ( $timestamp === false || $timestamp < 0 ) {
				return '';
			}

			if ( $type == 'date' || $type == 'date-text' ) {
				return esc_html( wp_date( $date_format, $timestamp, wp_timezone() ) );
			}
			if ( $type == 'date-time' || $type == 'date-time-text' ) {
				return esc_html( wp_date( $wpdatesettings, $timestamp, wp_timezone() ) );
			}
			if ( $type == 'time' ) {
				return esc_html( wp_date( $time_format_timezone, $timestamp, wp_timezone() ) );
			}

			return '';
		}
	}

	if ( ! function_exists( 'mep_get_email_event_datetime' ) ) {
		function mep_get_email_event_datetime( $event_id, $order_id, $attendee_id = 0, $event_ticket_info_arr = array() ) {
			$attendee_date = $attendee_id > 0 ? get_post_meta( $attendee_id, 'ea_event_date', true ) : '';
			if ( $attendee_date && mep_email_datetime_has_time( $attendee_date ) ) {
				return mep_normalize_email_datetime( $attendee_date );
			}

			$resolved_date = getEventDateById( $event_id, $event_ticket_info_arr );

			if ( empty( $resolved_date ) ) {
				$order = wc_get_order( $order_id );
				if ( $order instanceof WC_Order ) {
					foreach ( $order->get_items() as $item_id => $item ) {
						$item_event_id = (int) wc_get_order_item_meta( $item_id, 'event_id', true );
						if ( $item_event_id !== (int) $event_id ) {
							continue;
						}

						$item_ticket_info_arr = wc_get_order_item_meta( $item_id, '_event_ticket_info', true );
						$resolved_date        = getEventDateById( $event_id, $item_ticket_info_arr );

						if ( empty( $resolved_date ) && is_array( $item_ticket_info_arr ) ) {
							foreach ( $item_ticket_info_arr as $ticket_info ) {
								$ticket_date = isset( $ticket_info['event_date'] ) ? $ticket_info['event_date'] : '';
								if ( empty( $ticket_date ) ) {
									continue;
								}

								if ( empty( $attendee_date ) ) {
									$resolved_date = $ticket_date;
									break;
								}

								if ( date( 'Y-m-d', strtotime( $ticket_date ) ) === date( 'Y-m-d', strtotime( $attendee_date ) ) ) {
									$resolved_date = $ticket_date;
									break;
								}

								if ( empty( $resolved_date ) ) {
									$resolved_date = $ticket_date;
								}
							}
						}

						if ( ! empty( $resolved_date ) ) {
							break;
						}
					}
				}
			}

			$event_start_time = get_post_meta( $event_id, 'event_start_time', true );
			$time_slot_value  = mep_get_email_slot_value( $event_id, $order_id, $attendee_id );
			if ( ! empty( $resolved_date ) ) {
				if ( mep_email_datetime_has_time( $resolved_date ) ) {
					return mep_normalize_email_datetime( $resolved_date );
				}

				$resolved_day = mep_get_email_date_only( $resolved_date );

				$slot_datetime = ! empty( $resolved_day ) ? mep_normalize_email_datetime( $time_slot_value, $resolved_day ) : '';
				if ( ! empty( $slot_datetime ) ) {
					return $slot_datetime;
				}

				$combined_datetime = mep_combine_email_date_and_time( $resolved_date, $event_start_time );
				if ( ! empty( $combined_datetime ) ) {
					return $combined_datetime;
				}

				return $resolved_date;
			}

			if ( ! empty( $attendee_date ) ) {
				$attendee_day = mep_get_email_date_only( $attendee_date );

				$slot_datetime = ! empty( $attendee_day ) ? mep_normalize_email_datetime( $time_slot_value, $attendee_day ) : '';
				if ( ! empty( $slot_datetime ) ) {
					return $slot_datetime;
				}

				$combined_datetime = mep_combine_email_date_and_time( $attendee_date, $event_start_time );
				if ( ! empty( $combined_datetime ) ) {
					return $combined_datetime;
				}

				return $attendee_date;
			}

			$event_start_datetime = get_post_meta( $event_id, 'event_start_datetime', true );
			if ( ! empty( $event_start_datetime ) ) {
				return mep_normalize_email_datetime( $event_start_datetime );
			}

			$event_start_date = get_post_meta( $event_id, 'event_start_date', true );
			if ( ! empty( $event_start_date ) && ! empty( $event_start_time ) ) {
				$combined_datetime = mep_combine_email_date_and_time( $event_start_date, $event_start_time );
				if ( ! empty( $combined_datetime ) ) {
					return $combined_datetime;
				}
			}

			return $event_start_date ?: '';
		}
	}


	if ( ! function_exists( 'mep_email_dynamic_contentX' ) ) {
		function mep_email_dynamic_contentX( $email_body, $event_id, $order_id, $__attendee_id = 0, $event_ticket_info_arr = array() ) {
			$event_name   = get_the_title( $event_id );
			$attendee_q   = mep_get_attendee_info_query( $event_id, $order_id );
			$_attendee_id = 0; // Initialize to avoid undefined variable warning
			foreach ( $attendee_q->posts as $_attendee_q ) {
				$_attendee_id = $_attendee_q->ID;
			}
			$attendee_id   = $__attendee_id > 0 ? $__attendee_id : $_attendee_id;
			$attendee_name = get_post_meta( $attendee_id, 'ea_name', true ) ?: '';
			$email         = get_post_meta( $attendee_id, 'ea_email', true ) ?: '';
			$event_date_time = mep_get_email_event_datetime( $event_id, $order_id, $attendee_id, $event_ticket_info_arr );
			$date_time       = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'date-time-text' ) : '';
			$date            = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'date-text' ) : '';
			$time            = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'time' ) : '';


			$ticket_type   = get_post_meta( $attendee_id, 'ea_ticket_type', true ) ?: '';
			$payment_method = get_post_meta( $attendee_id, 'ea_payment_method', true ) ?: '';
			$amount_paid    = '';
			$order          = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				$payment_method = $order->get_payment_method_title();
				$amount_paid    = wc_price( (float) $order->get_total() );
			} else {
				$attendee_amount = get_post_meta( $attendee_id, 'ea_ticket_order_amount', true );
				$amount_paid     = '' !== $attendee_amount ? wc_price( (float) $attendee_amount ) : '';
			}
			$email_body    = str_replace( "{name}", $attendee_name, $email_body );
			$email_body    = str_replace( "{email}", $email, $email_body );
			$email_body    = str_replace( "{event}", $event_name, $email_body );
			$email_body    = str_replace( "{event_date}", $date, $email_body );
			$email_body    = str_replace( "{event_time}", $time, $email_body );
			$email_body    = str_replace( "{event_datetime}", $date_time, $email_body );
			$email_body    = str_replace( "{ticket_type}", $ticket_type, $email_body );
			$email_body    = str_replace( "{order_id}", $order_id, $email_body );
			$email_body    = str_replace( "{payment_method}", $payment_method, $email_body );
			$email_body    = str_replace( "{amount_paid}", $amount_paid, $email_body );
			return $email_body;
		}
	}


	if ( ! function_exists( 'mep_email_dynamic_content' ) ) {
		function mep_email_dynamic_content( $email_body, $event_id, $order_id, $__attendee_id = 0, $event_ticket_info_arr = array() ) {
			
			$event_name = get_the_title( $event_id );
			$order      = wc_get_order( $order_id );
			$final_output = "";

			// ১. যদি অ্যারেতে ডাটা থাকে (লুপ মোড)
			if ( ! empty( $event_ticket_info_arr ) && is_array( $event_ticket_info_arr ) ) {
				
				// বিলিং নেম নেওয়া (যদি অর্ডার অবজেক্ট থাকে)
				// Order-level details (name, email, payment method) are identical for every
				// ticket in this loop, so resolve them once before iterating.
				$billing_name   = '';
				$billing_email  = '';
				$payment_method = '';
				if ( $order instanceof WC_Order ) {
					$billing_name   = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
					$billing_email  = $order->get_billing_email();
					$payment_method = $order->get_payment_method_title();
				}

				foreach ( $event_ticket_info_arr as $ticket ) {
					$temp_body = $email_body;

					// টিকেট অ্যারে থেকে টাইম এবং ডেট আলাদা করা
					$raw_date    = mep_get_email_event_datetime( $event_id, $order_id, 0, array( $ticket ) );
					$t_date      = '';
					$t_date_time = '';
					$t_time      = '';

					if ( ! empty( $raw_date ) ) {
						$t_date      = mep_get_email_datetime_text( $event_id, $raw_date, 'date-text' );
						$t_date_time = mep_get_email_datetime_text( $event_id, $raw_date, 'date-time-text' );
						$t_time      = mep_get_email_datetime_text( $event_id, $raw_date, 'time' );
					}

					// ডাইনামিক ট্যাগ রিপ্লেস
					$temp_body = str_replace( "{name}", $billing_name, $temp_body );
					$temp_body = str_replace( "{email}", $billing_email, $temp_body );
					$temp_body = str_replace( "{event}", $event_name, $temp_body );
					$temp_body = str_replace( "{ticket_type}", ( isset( $ticket['ticket_name'] ) ? $ticket['ticket_name'] : '' ), $temp_body );
					$temp_body = str_replace( "{amount_paid}", ( isset( $ticket['ticket_price'] ) ? wc_price( $ticket['ticket_price'] ) : '' ), $temp_body );
					$temp_body = str_replace( "{event_date}", $t_date, $temp_body );
					$temp_body = str_replace( "{event_time}", $t_time, $temp_body );
					$temp_body = str_replace( "{event_datetime}", $t_date_time, $temp_body );
					$temp_body = str_replace( "{order_id}", $order_id, $temp_body );
					$temp_body = str_replace( "{payment_method}", $payment_method, $temp_body );
					$ticket_names = array( isset( $ticket['ticket_name'] ) ? $ticket['ticket_name'] : '' );
					$booking      = array( 'order_id' => $order_id, 'attendee_id' => $__attendee_id );
					$virtual_tags = array_merge( mep_get_virtual_email_tags( $event_id, $ticket_names, $booking ), mep_get_calendar_email_tags( $event_id, $raw_date, $ticket_names, $booking ) );
					$temp_body    = str_replace( array_keys( $virtual_tags ), array_values( $virtual_tags ), $temp_body );

					$final_output .= $temp_body . "<br><hr><br>";
				}

				return $final_output;

			} else {
				// ২. আগের (Original) লজিক (ফলব্যাক)
				$attendee_q   = mep_get_attendee_info_query( $event_id, $order_id );
				$_attendee_id = 0; 
				foreach ( $attendee_q->posts as $_attendee_q ) {
					$_attendee_id = $_attendee_q->ID;
				}

				$attendee_id   = $__attendee_id > 0 ? $__attendee_id : $_attendee_id;
				$attendee_name = get_post_meta( $attendee_id, 'ea_name', true ) ?: '';
				$email         = get_post_meta( $attendee_id, 'ea_email', true ) ?: '';
				$event_date_time = mep_get_email_event_datetime( $event_id, $order_id, $attendee_id, $event_ticket_info_arr );
				$date_time       = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'date-time-text' ) : '';
				$date            = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'date-text' ) : '';
				$time            = $event_date_time ? mep_get_email_datetime_text( $event_id, $event_date_time, 'time' ) : '';
				
				$ticket_type    = get_post_meta( $attendee_id, 'ea_ticket_type', true ) ?: '';
				$payment_method = '';
				
				if ( $order instanceof WC_Order ) {
					$payment_method = $order->get_payment_method_title();
					$amount_paid    = wc_price( (float) $order->get_total() );
				} else {
					$attendee_amount = get_post_meta( $attendee_id, 'ea_ticket_order_amount', true );
					$amount_paid     = '' !== $attendee_amount ? wc_price( (float) $attendee_amount ) : '';
				}

				$email_body = str_replace( "{name}", $attendee_name, $email_body );
				$email_body = str_replace( "{email}", $email, $email_body );
				$email_body = str_replace( "{event}", $event_name, $email_body );
				$email_body = str_replace( "{event_date}", $date, $email_body );
				$email_body = str_replace( "{event_time}", $time, $email_body );
				$email_body = str_replace( "{event_datetime}", $date_time, $email_body );
				$email_body = str_replace( "{ticket_type}", $ticket_type, $email_body );
				$email_body = str_replace( "{order_id}", $order_id, $email_body );
				$email_body = str_replace( "{payment_method}", $payment_method, $email_body );
				$email_body = str_replace( "{amount_paid}", $amount_paid, $email_body );
				$booking      = array( 'order_id' => $order_id, 'attendee_id' => $attendee_id );
				$virtual_tags = array_merge( mep_get_virtual_email_tags( $event_id, array( $ticket_type ), $booking ), mep_get_calendar_email_tags( $event_id, $event_date_time, array( $ticket_type ), $booking ) );
				$email_body   = str_replace( array_keys( $virtual_tags ), array_values( $virtual_tags ), $email_body );

				return $email_body;
			}
		}
	}

	
	if ( ! function_exists( 'mep_get_event_confirmation_email_body' ) ) {
		/**
		 * The event's own "Use Event-Specific Email Message" body, or '' when it has none.
		 *
		 * Existing events created before the status meta was introduced keep using
		 * their non-empty event body. An explicit off means no event body.
		 *
		 * Callers that need to know whether the event overrides the global body must
		 * use this, not mep_resolve_confirmation_email_body( $event_id, '' ): that one
		 * falls back to the preset template and so is never empty.
		 *
		 * @param int $event_id Event post ID.
		 * @return string
		 */
		function mep_get_event_confirmation_email_body( $event_id ) {
			$event_email_text = get_post_meta( $event_id, 'mep_event_cc_email_text', true );
			$event_email_text = is_string( $event_email_text ) ? $event_email_text : '';
			$has_status       = metadata_exists( 'post', $event_id, 'mep_event_cc_email_status' );
			$status           = $has_status ? get_post_meta( $event_id, 'mep_event_cc_email_status', true ) : '';
			$use_event_body   = $has_status ? 'on' === $status : '' !== trim( $event_email_text );

			return ( $use_event_body && '' !== trim( $event_email_text ) ) ? $event_email_text : '';
		}
	}

	if ( ! function_exists( 'mep_resolve_confirmation_email_body' ) ) {
		/**
		 * Resolve the confirmation body without changing delivery eligibility.
		 *
		 * The event's own body wins (see mep_get_event_confirmation_email_body()),
		 * then the global body, then the preset template.
		 *
		 * @param int    $event_id         Event post ID.
		 * @param string $global_email_text Global confirmation body.
		 * @return string
		 */
		function mep_resolve_confirmation_email_body( $event_id, $global_email_text = '' ) {
			$event_email_text = mep_get_event_confirmation_email_body( $event_id );
			if ( '' !== $event_email_text ) {
				return $event_email_text;
			}

			if ( '' !== trim( (string) $global_email_text ) ) {
				return (string) $global_email_text;
			}

			return class_exists( 'MPWEM_Email_Settings_UI' )
				? MPWEM_Email_Settings_UI::get_preset_template( 'confirmation' )
				: '';
		}
	}

	if ( ! function_exists( 'mep_normalize_order_status_list' ) ) {
		/**
		 * Reduce a stored multicheck value to a plain list of status slugs.
		 *
		 * These settings are declared as multicheck, so a saved value is normally
		 * a slug => slug map. Values written by the addon upgrade routines are
		 * plain strings instead, which a naive is_array() check throws away. Take
		 * both shapes, plus a comma separated string, and return one list.
		 *
		 * @param mixed $value Raw option value.
		 * @return array List of sanitized status keys.
		 */
		function mep_normalize_order_status_list( $value ) {
			if ( is_string( $value ) ) {
				$value = '' === trim( $value ) ? array() : explode( ',', $value );
			}

			if ( ! is_array( $value ) ) {
				return array();
			}

			// Legacy "off" sentinel from older defaults — never a real order status.
			unset( $value['disable_email'] );

			$statuses = array_map( 'sanitize_key', array_values( $value ) );
			$statuses = array_filter( $statuses, function ( $status ) {
				return '' !== $status && 'disable_email' !== $status;
			} );

			return array_values( array_unique( $statuses ) );
		}
	}

	if ( ! function_exists( 'mep_get_saved_email_sending_order_statuses' ) ) {
		/**
		 * Confirmation email trigger statuses exactly as the admin saved them.
		 *
		 * A missing key means the default the screen displays (Completed); a key
		 * saved empty means the admin deliberately unticked every status. The
		 * settings screen must read this rather than mep_get_option(), which
		 * swaps an empty array for its default: the screen then showed Completed
		 * ticked after the admin unticked it, and the next Save posted it back.
		 * Unfiltered, so a filter's runtime value is never saved into the option.
		 *
		 * @return array List of sanitized order status keys.
		 */
		function mep_get_saved_email_sending_order_statuses() {
			$section = get_option( 'email_setting_sec' );
			$section = is_array( $section ) ? $section : array();

			return array_key_exists( 'mep_email_sending_order_status', $section )
				? mep_normalize_order_status_list( $section['mep_email_sending_order_status'] )
				: array( 'completed' );
		}
	}

	if ( ! function_exists( 'mep_get_email_sending_order_statuses' ) ) {
		/**
		 * Order statuses that trigger the event confirmation email.
		 *
		 * The settings screen renders "Completed" ticked whenever the key has
		 * never been saved, while every runtime caller defaulted to a
		 * `disable_email` sentinel. A site that never opened that panel therefore
		 * showed the trigger as on and sent nothing. Both sides now resolve from
		 * mep_get_saved_email_sending_order_statuses().
		 *
		 * @return array List of sanitized order status keys.
		 */
		function mep_get_email_sending_order_statuses() {
			$statuses = apply_filters( 'mep_email_sending_order_statuses', mep_get_saved_email_sending_order_statuses() );

			return is_array( $statuses ) ? array_values( $statuses ) : array();
		}
	}

	if ( ! function_exists( 'mep_get_pdf_email_statuses' ) ) {
		/**
		 * Order statuses that send the PDF ticket email.
		 *
		 * The upgrade routine writes this key as a plain string, while the
		 * settings screen reads it as a multicheck map and discarded anything
		 * that was not already an array — so a migrated site saw every box
		 * unticked while the sender was still bound to the migrated status, and
		 * saving that panel wiped the binding for good. Normalize instead of
		 * discarding. There is no invented default: an unset key means off, which
		 * is what the screen has always shown.
		 *
		 * @return array List of sanitized status keys.
		 */
		function mep_get_pdf_email_statuses() {
			$section = get_option( 'mep_pdf_email_settings' );
			$section = is_array( $section ) ? $section : array();
			$value   = array_key_exists( 'mep_pdf_email_status', $section ) ? $section['mep_pdf_email_status'] : array();

			return mep_normalize_order_status_list( $value );
		}
	}

	if ( ! function_exists( 'mep_get_confirmation_email_subject' ) ) {
		/**
		 * Subject line for the event confirmation email.
		 *
		 * The sender fell back to "Confirmation Email" while the settings screen
		 * advertised "Event Notification", so an admin who never saved a subject
		 * was shown a subject their customers never received. The sender's string
		 * wins because that is what has actually been delivered; the screen now
		 * resolves the same way instead of the default being written twice.
		 *
		 * @return string
		 */
		function mep_get_confirmation_email_subject() {
			$subject = mep_get_option( 'mep_email_subject', 'email_setting_sec', '' );
			$subject = is_string( $subject ) ? trim( $subject ) : '';

			return '' !== $subject ? $subject : __( 'Confirmation Email', 'mage-eventpress' );
		}
	}

	if ( ! function_exists( 'mep_email_sends_on_order_status' ) ) {
		/**
		 * Whether the confirmation email is configured to fire on this status.
		 *
		 * @param string $order_status WooCommerce/native order status.
		 * @return bool
		 */
		function mep_email_sends_on_order_status( $order_status ) {
			return in_array( sanitize_key( $order_status ), mep_get_email_sending_order_statuses(), true );
		}
	}

	if ( ! function_exists( 'mep_should_send_billing_confirmation' ) ) {
		/**
		 * Whether the global confirmation settings allow a billing email now.
		 *
		 * @param string $order_status WooCommerce/native order status.
		 * @return bool
		 */
		function mep_should_send_billing_confirmation( $order_status ) {
			if ( 'enable' !== mep_get_option( 'mep_send_confirmation_to_billing_email', 'email_setting_sec', 'enable' ) ) {
				return false;
			}

			// The PDF Email tab (PRO) has its own "Confirmation to Billing Email"
			// switch for this same email. It was saved but never read, so "No"
			// there changed nothing. Either switch set to off now stops the email.
			// Only while PRO registers that tab, so a value left behind by a
			// deactivated PRO cannot block the email with no control to undo it.
			if ( function_exists( 'mep_pro_pdf_settings_sec' ) && 'no' === mep_get_option( 'mep_send_confirmation_to_billing', 'mep_pdf_email_settings', 'yes' ) ) {
				return false;
			}

			return mep_email_sends_on_order_status( $order_status );
		}
	}

	if ( ! function_exists( 'mep_get_disabled_wc_emails' ) ) {
		/**
		 * WooCommerce email IDs the admin switched off for event-only orders.
		 *
		 * Saved from Email Settings > Confirmation Email > "Disable WooCommerce
		 * Emails for Event Orders". Nothing is disabled until the admin ticks it.
		 *
		 * @return array List of WooCommerce email IDs, e.g. customer_completed_order.
		 */
		function mep_get_disabled_wc_emails() {
			$section = get_option( 'email_setting_sec' );
			$value   = is_array( $section ) && array_key_exists( 'mep_disable_wc_emails', $section ) ? $section['mep_disable_wc_emails'] : array();

			return mep_normalize_order_status_list( $value );
		}
	}

	// Send Confirmation email to customer
	if ( ! function_exists( 'mep_event_confirmation_email_sent' ) ) {
		function mep_event_confirmation_email_sent( $event_id, $sent_email, $order_id, $attendee_id = 0, $event_ticket_info_arr = array() ) {
			// Global Email Settings
			$global_email_text       = mep_get_option( 'mep_confirmation_email_text', 'email_setting_sec', '' );
			$global_email_form_email = mep_get_option( 'mep_email_form_email', 'email_setting_sec', '' );
			$global_email_form_name  = mep_get_option( 'mep_email_form_name', 'email_setting_sec', '' );
			// Site Info
			$admin_email = get_option( 'admin_email' );
			$site_name   = get_option( 'blogname' );
			$form_email  = ! empty( $global_email_form_email ) ? $global_email_form_email : $admin_email;
			$form_name   = ! empty( $global_email_form_name ) ? $global_email_form_name : $site_name;
			$email_sub   = mep_get_confirmation_email_subject();
			$email_body = mep_resolve_confirmation_email_body( $event_id, $global_email_text );
			// A body that places {virtual_details} itself must not get them appended again.
			$places_virtual_details = false !== strpos( (string) $email_body, '{virtual_details}' );
			// Dynamic Content Replace
			$email_body = mep_email_dynamic_content( $email_body, $event_id, $order_id, $attendee_id, $event_ticket_info_arr );
			// Allow filter
			$virtual_append_removed = $places_virtual_details && remove_filter( 'mep_event_confirmation_text', 'mep_virtual_join_info_event_email_text', 10 );
			$email_body             = apply_filters( 'mep_event_confirmation_text', $email_body, $event_id, $order_id, $event_ticket_info_arr, $attendee_id );
			if ( $virtual_append_removed ) {
				add_filter( 'mep_event_confirmation_text', 'mep_virtual_join_info_event_email_text', 10, 5 );
			}
			// ✨ Format email body properly
			$email_body = wpautop( $email_body );        // Add paragraphs
			$email_body = wp_kses_post( $email_body );   // Secure the content
			// Headers
			$headers   = array();
			$headers[] = "From: $form_name <$form_email>";
			$headers[] = 'Content-Type: text/html; charset=UTF-8';

			// Allow suppression (e.g. hybrid in-person tickets where the body would be blank).
			$should_send = apply_filters( 'mep_should_send_confirmation_email', true, $event_id, $order_id, $event_ticket_info_arr );
			if ( ! $should_send ) {
				return;
			}
			// Send Email
			wp_mail( $sent_email, $email_sub, $email_body, $headers );
		}
	}

// Function to get page slug
	if ( ! function_exists( 'mep_get_page_by_slug' ) ) {
		function mep_get_page_by_slug( $slug ) {
			if ( $pages = get_pages() ) {
				foreach ( $pages as $page ) {
					if ( $slug === $page->post_name ) {
						return $page;
					}
				}
			}
			return false;
		}
	}
	if ( ! function_exists( 'mep_city_filter_rewrite_rule' ) ) {
		function mep_city_filter_rewrite_rule() {
			add_rewrite_rule(
				'^event-by-city-name/(.+)/?$',
				'index.php?cityname=$matches[1]&pagename=event-by-city-name',
				'top'
			);
		}
	}
	add_action( 'init', 'mep_city_filter_rewrite_rule' );
	if ( ! function_exists( 'mep_city_filter_query_var' ) ) {
		function mep_city_filter_query_var( $vars ) {
			$vars[] = 'cityname';
			return $vars;
		}
	}
	add_filter( 'query_vars', 'mep_city_filter_query_var' );
	if ( ! function_exists( 'mep_get_event_ticket_price_by_name' ) ) {
		function mep_get_event_ticket_price_by_name( $event, $type ) {
			$ticket_type = get_post_meta( $event, 'mep_event_ticket_type', true );
			if ( is_array( $ticket_type ) && sizeof( $ticket_type ) > 0 ) {
				foreach ( $ticket_type as $key => $val ) {
					if ( $val['option_name_t'] === $type ) {
						return is_array($val) && array_key_exists( 'option_price_t', $val ) ? $val['option_price_t'] : 0;
					}
				}
				return 0;
			}
		}
	}
	if ( ! function_exists( 'mep_csv_safe_cell' ) ) {
		/**
		 * A CSV cell a spreadsheet will not run as a formula.
		 *
		 * Exports carry text visitors typed (enquiries, RSVP answers). A cell starting with
		 * = + - @ or a tab/carriage return gets a leading apostrophe; numbers are kept.
		 *
		 * @param mixed $value Cell value.
		 * @return mixed
		 */
		function mep_csv_safe_cell( $value ) {
			if ( is_string( $value ) && '' !== $value && ! is_numeric( $value ) && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $value;
			}
			return $value;
		}
	}
	if ( ! function_exists( 'mep_safe_maybe_unserialize' ) ) {
		/**
		 * Unserializes a value that may still be serialized, never into an object.
		 *
		 * get_post_meta() already unserializes once. Some event settings were saved by
		 * older versions as serialized strings, so they are unserialized a second time when
		 * read - but a value written through core's Custom Fields box is stored the same
		 * way, and maybe_unserialize() on it would instantiate any class it names.
		 *
		 * @param mixed $value Value read from the database.
		 * @return mixed
		 */
		function mep_safe_maybe_unserialize( $value ) {
			if ( is_string( $value ) && is_serialized( $value ) ) {
				return @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			}
			return $value;
		}
	}
	if ( ! function_exists( 'mep_normalize_event_date_value' ) ) {
		/**
		 * ea_event_date meta must stay space-separated ('Y-m-d H:i' / 'Y-m-d') because sold/
		 * capacity counts (mep_ticket_type_sold() and friends) do an exact-position meta_query
		 * LIKE match against it. Some front-end date/time inputs (native HTML5 datetime-local,
		 * third-party checkout widgets) submit ISO format ('Y-m-d\TH:i') instead, which silently
		 * breaks that match and makes an event look like it has 0 sold. Normalize on the way
		 * into storage so every write site is consistent regardless of what the client sent.
		 */
		function mep_normalize_event_date_value( $date ) {
			$date = trim( (string) $date );
			if ( $date === '' ) {
				return $date;
			}
			return str_replace( 'T', ' ', $date );
		}
	}
	if ( ! function_exists( 'mep_event_date_query_value' ) ) {
		/**
		 * The value to LIKE-match against ea_event_date when counting bookings.
		 *
		 * Bookings store 'Y-m-d H:i' (or 'Y-m-d'), but some callers pass the
		 * event_start_datetime meta, which carries seconds ('Y-m-d H:i:s'). As a
		 * substring that never matches a stored 'Y-m-d H:i', so a full event counted
		 * 0 sold and the event list showed it as available. Only the seconds are
		 * dropped: a date-only value still matches the whole day, and anything that
		 * is not a full date-time is returned as it was.
		 *
		 * @param mixed $date Date as passed by the caller.
		 * @return mixed
		 */
		function mep_event_date_query_value( $date ) {
			if ( ! is_string( $date ) ) {
				return $date;
			}
			$normalized = mep_normalize_event_date_value( $date );
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}):\d{2}$/', $normalized, $match ) ) {
				return $match[1];
			}
			return $date;
		}
	}
	if ( ! function_exists( 'mep_get_ticket_price_by_event' ) ) {
		function mep_get_ticket_price_by_event( $event, $type, $default_price = 0 ) {
			$ticket_type = get_post_meta( $event, 'mep_event_ticket_type', true );
			if ( $ticket_type ) {
				$all_ticket_tyle = get_post_meta( $event, 'mep_event_ticket_type', true );
				foreach ( $all_ticket_tyle as $key => $val ) {
					if ( $val['option_name_t'] === $type ) {
						return is_array($val) && array_key_exists( 'option_price_t', $val ) ? MPWEM_Global_Function::decimal_price( $val['option_price_t'] ) : 0;
					}
				}
			} else {
				return $default_price;
			}
		}
	}
	if ( ! function_exists( 'mep_get_order_meta_map' ) ) {
		/**
		 * Billing/payment meta for an order, in the legacy get_post_meta( $order_id ) shape.
		 *
		 * Several modules (PDF tickets, PDF invoices, the attendee list, CSV export) were
		 * written against get_post_meta( $order_id ), which returns [ key => [ 0 => value ] ].
		 * That only reaches an order while WooCommerce keeps orders in wp_posts. With
		 * High-Performance Order Storage the order lives in wp_wc_orders and the very same
		 * call returns an empty array, blanking every billing line those modules print.
		 *
		 * Rebuilding the identical array shape from the order object keeps all of those call
		 * sites — and their array_key_exists() guards — working under either storage engine.
		 * Native (non-WooCommerce) orders are real posts, so they still fall through to
		 * get_post_meta().
		 *
		 * @param int|string $order_id Order id.
		 * @return array Meta keyed exactly like get_post_meta( $order_id ).
		 */
		function mep_get_order_meta_map( $order_id ) {
			$order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			if ( ! $order instanceof WC_Abstract_Order ) {
				$meta = $order_id ? get_post_meta( $order_id ) : array();
				return is_array( $meta ) ? $meta : array();
			}
			$fields = array(
				'_billing_first_name'   => $order->get_billing_first_name(),
				'_billing_last_name'    => $order->get_billing_last_name(),
				'_billing_company'      => $order->get_billing_company(),
				'_billing_address_1'    => $order->get_billing_address_1(),
				'_billing_address_2'    => $order->get_billing_address_2(),
				'_billing_city'         => $order->get_billing_city(),
				'_billing_state'        => $order->get_billing_state(),
				'_billing_postcode'     => $order->get_billing_postcode(),
				'_billing_country'      => $order->get_billing_country(),
				'_billing_email'        => $order->get_billing_email(),
				'_billing_phone'        => $order->get_billing_phone(),
				'_payment_method'       => $order->get_payment_method(),
				'_payment_method_title' => $order->get_payment_method_title(),
				'_customer_user'        => $order->get_customer_id(),
				'_order_total'          => $order->get_total(),
				'_order_currency'       => $order->get_currency(),
			);
			$order_meta = array();
			foreach ( $fields as $key => $value ) {
				// A field the order does not carry gets no key at all, which is exactly what
				// the array_key_exists() guards at the call sites test before printing a row.
				if ( $value !== '' && $value !== null ) {
					$order_meta[ $key ] = array( (string) $value );
				}
			}
			// Custom meta the order carries as well (billing_vat and friends), serialized the
			// same way get_post_meta() hands back non-scalar values.
			foreach ( $order->get_meta_data() as $meta ) {
				$data = $meta->get_data();
				$key  = isset( $data['key'] ) ? $data['key'] : '';
				if ( $key === '' || isset( $order_meta[ $key ] ) ) {
					continue;
				}
				$order_meta[ $key ] = array( is_scalar( $data['value'] ) ? (string) $data['value'] : maybe_serialize( $data['value'] ) );
			}
			return $order_meta;
		}
	}
	if ( ! function_exists( 'mep_attendee_create_last_error' ) ) {
		/**
		 * Reason the last attendee insert failed, for the caller to report or log.
		 *
		 * mep_attendee_create() returns a bare false when wp_insert_post() refuses the
		 * post, which told nobody anything: at checkout the attendee was lost silently and
		 * the seat was never counted, and the sync screen could only say "please reload and
		 * try again". The WP_Error is kept here so the reason survives the boolean return.
		 *
		 * @param WP_Error|null $error Pass a WP_Error to record one, or nothing to read it.
		 * @return string Empty when the last insert succeeded or nothing has run yet.
		 */
		function mep_attendee_create_last_error( $error = null ) {
			static $last = '';
			if ( ! is_null( $error ) ) {
				$last = is_wp_error( $error ) ? $error->get_error_code() . ': ' . $error->get_error_message() : (string) $error;
			}

			return $last;
		}
	}
	if ( ! function_exists( 'mep_attendee_create' ) ) {
		function mep_attendee_create( $type, $order_id, $event_id, $_user_info = array(), $force_order_status = 'no' ) {
			// Getting an instance of the order object
			$order             = wc_get_order( $order_id );
			// Fixed by Shahnur - attendee creation should skip stale Woo orders and 2026-05-05 12:13 PM (Asia/Dhaka)
			if ( ! $order instanceof WC_Order ) {
				return false;
			}
			$order_status      = $order->get_status();
			$payment_method    = $order->get_payment_method_title();
			$user_id           = $order->get_customer_id();
			$first_name        = $order->get_billing_first_name();
			$last_name         = $order->get_billing_last_name();
			$billing_full_name = mep_prevent_serialized_input( $first_name . ' ' . $last_name );
			if ( $type == 'billing' ) {
				// Billing Information — read via WC_Order getters (not get_post_meta( $order_id )),
				// since High-Performance Order Storage keeps orders in wp_wc_orders, not wp_posts,
				// so get_post_meta() on an HPOS order ID silently returns nothing.
				$company     = sanitize_text_field( $order->get_billing_company() );
				$address_1   = sanitize_text_field( $order->get_billing_address_1() );
				$address_2   = sanitize_text_field( $order->get_billing_address_2() );
				$address     = $address_1 . ' ' . $address_2;
				$gender      = '';
				$designation = '';
				$website     = '';
				$vegetarian  = '';
				$tshirtsize  = '';
				$email       = sanitize_text_field( $order->get_billing_email() );
				$phone       = sanitize_text_field( $order->get_billing_phone() );
				$ticket_type = stripslashes( sanitize_text_field( $_user_info['ticket_name'] ) );
				$event_date  = sanitize_text_field( $_user_info['event_date'] );
				$ticket_qty  = sanitize_text_field( $_user_info['ticket_qty'] );
			} else {
				$_uname      = is_array($_user_info) && array_key_exists( 'user_name', $_user_info ) ? sanitize_text_field( $_user_info['user_name'] ) : "";
				$email       = is_array($_user_info) && array_key_exists( 'user_email', $_user_info ) ? sanitize_text_field( $_user_info['user_email'] ) : "";
				$phone       = is_array($_user_info) && array_key_exists( 'user_phone', $_user_info ) ? sanitize_text_field( $_user_info['user_phone'] ) : "";
				$address     = is_array($_user_info) && array_key_exists( 'user_address', $_user_info ) ? sanitize_text_field( $_user_info['user_address'] ) : "";
				$gender      = is_array($_user_info) && array_key_exists( 'user_gender', $_user_info ) ? sanitize_text_field( $_user_info['user_gender'] ) : "";
				$company     = is_array($_user_info) && array_key_exists( 'user_company', $_user_info ) ? sanitize_text_field( $_user_info['user_company'] ) : "";
				$designation = is_array($_user_info) && array_key_exists( 'user_designation', $_user_info ) ? sanitize_text_field( $_user_info['user_designation'] ) : "";
				$website     = is_array($_user_info) && array_key_exists( 'user_website', $_user_info ) ? sanitize_text_field( $_user_info['user_website'] ) : "";
				$vegetarian  = is_array($_user_info) && array_key_exists( 'user_vegetarian', $_user_info ) ? sanitize_text_field( $_user_info['user_vegetarian'] ) : "";
				$tshirtsize  = is_array($_user_info) && array_key_exists( 'user_tshirtsize', $_user_info ) ? sanitize_text_field( $_user_info['user_tshirtsize'] ) : "";
				$ticket_type = is_array($_user_info) && array_key_exists( 'user_ticket_type', $_user_info ) ? stripslashes( $_user_info['user_ticket_type'] ) : "";
				$ticket_qty  = is_array($_user_info) && array_key_exists( 'user_ticket_qty', $_user_info ) ? sanitize_text_field( $_user_info['user_ticket_qty'] ) : "";
				$event_date  = is_array($_user_info) && array_key_exists( 'user_event_date', $_user_info ) ? sanitize_text_field( $_user_info['user_event_date'] ) : "";
				$event_id    = is_array( $_user_info ) && array_key_exists( 'user_event_id', $_user_info ) && $_user_info['user_event_id'] ? sanitize_text_field( $_user_info['user_event_id'] ) : $event_id;
			}
			// The price the ticket was sold at, from the order. The event's own price is only a
			// fallback: it may have changed by the time an order is synchronized again.
			$price = MPWEM_Functions::get_order_ticket_price( $order, $event_id, $ticket_type, $event_date );
			if ( is_null( $price ) && is_array( $_user_info ) && isset( $_user_info['ticket_price'] ) && is_numeric( $_user_info['ticket_price'] ) ) {
				$price = (float) $_user_info['ticket_price'];
			}
			if ( is_null( $price ) ) {
				$price = mep_get_ticket_price_by_event( $event_id, $ticket_type, 0 );
			}
			$qty                = (int) $ticket_qty;
			$ticket_total_price = MPWEM_Functions::round_price( (float) $price * $qty );
			$uname              = isset( $_uname ) && ! empty( $_uname ) ? $_uname : $billing_full_name;
			$new_post           = array(
				'post_title'    => $uname,
				'post_content'  => '',
				'post_category' => array(),  // Usable for custom taxonomies too
				'tags_input'    => array(),
				'post_status'   => 'publish', // Choose: publish, preview, future, draft, etc.
				'post_type'     => 'mep_events_attendees'  //'post',page' or use a custom post type if you want to
			);
			//SAVE THE POST
			// $wp_error = true so a refused insert explains itself instead of returning 0.
			$pid = wp_insert_post( $new_post, true );
			if ( ! $pid || is_wp_error( $pid ) ) {
				mep_attendee_create_last_error( is_wp_error( $pid ) ? $pid : new WP_Error( 'mep_attendee_not_created', __( 'WordPress did not create the attendee record.', 'mage-eventpress' ) ) );
				// A lost attendee is also a lost seat: sold counts are read from these posts,
				// so a silent failure here is what lets an event carry on overselling.
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error(
						sprintf( 'Attendee not created for order %1$s, event %2$s: %3$s', $order_id, $event_id, mep_attendee_create_last_error() ),
						array( 'source' => 'mage-eventpress' )
					);
				}

				return false;
			}
			mep_attendee_create_last_error( '' );
			$pin = $user_id . $order_id . $event_id . $pid;
			update_post_meta( $pid, 'ea_name', mep_prevent_serialized_input( $uname ) );
			update_post_meta( $pid, 'ea_address_1', mep_prevent_serialized_input( $address ) );
			update_post_meta( $pid, 'ea_email', mep_prevent_serialized_input( $email ) );
			update_post_meta( $pid, 'ea_phone', mep_prevent_serialized_input( $phone ) );
			update_post_meta( $pid, 'ea_gender', mep_prevent_serialized_input( $gender ) );
			update_post_meta( $pid, 'ea_company', mep_prevent_serialized_input( $company ) );
			update_post_meta( $pid, 'ea_desg', mep_prevent_serialized_input( $designation ) );
			update_post_meta( $pid, 'ea_website', mep_prevent_serialized_input( $website ) );
			update_post_meta( $pid, 'ea_vegetarian', mep_prevent_serialized_input( $vegetarian ) );
			update_post_meta( $pid, 'ea_tshirtsize', mep_prevent_serialized_input( $tshirtsize ) );
			update_post_meta( $pid, 'ea_ticket_type', $ticket_type );
			update_post_meta( $pid, 'ea_ticket_qty', $ticket_qty );
			update_post_meta( $pid, 'ea_ticket_price', $price );
			update_post_meta( $pid, 'ea_ticket_order_amount', $ticket_total_price );
			update_post_meta( $pid, 'ea_payment_method', $payment_method );
			update_post_meta( $pid, 'ea_event_name', get_the_title( $event_id ) );
			update_post_meta( $pid, 'ea_event_id', $event_id );
			update_post_meta( $pid, 'ea_order_id', $order_id );
			update_post_meta( $pid, 'ea_user_id', $user_id );
			update_post_meta( $pid, 'mep_checkin', 'No' );
			update_post_meta( $pid, 'ea_ticket_no', $pin );
			update_post_meta( $pid, 'ea_event_date', mep_normalize_event_date_value( $event_date ) );
			if ( $force_order_status == 'yes' ) {
				update_post_meta( $pid, 'ea_order_status', $order_status );
			}
			update_post_meta( $pid, 'ea_flag', 'checkout_processed' );
			// Order-level markers, written through the order object rather than
			// update_post_meta( $order_id, ... ). Once High-Performance Order Storage is on
			// the order lives in wp_wc_orders, so a post-meta write lands on the hidden
			// shop_order_placehold post and can never be read back — which is why the
			// Google Sheets sync, whose wc_get_orders() meta_query filters on
			// order_type_name, silently found no orders to sync on HPOS sites.
			$order->update_meta_data( 'ea_ticket_qty', $ticket_qty );
			$order->update_meta_data( 'ea_ticket_type', $ticket_type );
			$order->update_meta_data( 'ea_event_id', $event_id );
			$order->update_meta_data( 'ea_user_id', $user_id );
			$order->update_meta_data( 'order_type_name', 'mep_events' );
			$order->update_meta_data( 'ea_order_status', $order_status );
			$order->save_meta_data();
			$hooking_data = apply_filters( 'mep_event_attendee_dynamic_data', array(), $pid, $type, $order_id, $event_id, $_user_info );
			if ( is_array( $hooking_data ) && sizeof( $hooking_data ) > 0 ) {
				foreach ( $hooking_data as $_data ) {
					update_post_meta( $pid, $_data['name'], $_data['value'] );
				}
			}
			// Checking if the form builder addon is active and have any custom fields
			$reg_form_id           = mep_fb_get_reg_form_id( $event_id );
			$mep_form_builder_data = get_post_meta( $reg_form_id, 'mep_form_builder_data', true ) ? get_post_meta( $reg_form_id, 'mep_form_builder_data', true ) : [];
			if ( is_array( $mep_form_builder_data ) && sizeof( $mep_form_builder_data ) > 0 ) {
				foreach ( $mep_form_builder_data as $_field ) {
					$field_value = is_array( $_user_info ) && array_key_exists( $_field['mep_fbc_id'], $_user_info ) ? $_user_info[ $_field['mep_fbc_id'] ] : '';
					update_post_meta( $pid, "ea_" . $_field['mep_fbc_id'], $field_value );
					do_action( 'mep_attendee_upload_file_save', $event_id, $_user_info, $_field );
				}
			} // End User Form builder data update loop

			// Callers (the Pro "Sync Attendee Data" tool) need the new id to tell a real insert
			// from a failed one; without it every successful sync was reported as a failure.
			return $pid;
		}
	}
	if ( ! function_exists( 'mep_rsvp_attendee_create' ) ) {
		function mep_rsvp_attendee_create( $event_id, $user_info = array(), $extra_meta = array() ) {
			$uname      = isset( $user_info['user_name'] ) ? sanitize_text_field( $user_info['user_name'] ) : '';
			$email      = isset( $user_info['user_email'] ) ? sanitize_email( $user_info['user_email'] ) : '';
			$phone      = isset( $user_info['user_phone'] ) ? sanitize_text_field( $user_info['user_phone'] ) : '';
			$event_date = isset( $user_info['user_event_date'] ) ? sanitize_text_field( $user_info['user_event_date'] ) : '';
			$ticket_qty = isset( $user_info['user_ticket_qty'] ) ? absint( $user_info['user_ticket_qty'] ) : 1;

			$new_post   = array(
				'post_title'    => $uname,
				'post_content'  => '',
				'post_status'   => 'publish',
				'post_type'     => 'mep_rsvp_responses'
			);

			$pid = wp_insert_post( $new_post );
			if ( ! $pid || is_wp_error( $pid ) ) {
				return false;
			}

			$pin = 'RSVP' . $event_id . $pid . rand( 100, 999 );
			update_post_meta( $pid, 'ea_name', mep_prevent_serialized_input( $uname ) );
			update_post_meta( $pid, 'ea_email', mep_prevent_serialized_input( $email ) );
			update_post_meta( $pid, 'ea_phone', mep_prevent_serialized_input( $phone ) );
			update_post_meta( $pid, 'ea_ticket_qty', $ticket_qty );
			update_post_meta( $pid, 'ea_event_name', get_the_title( $event_id ) );
			update_post_meta( $pid, 'ea_event_id', $event_id );
			update_post_meta( $pid, 'mep_checkin', 'No' );
			update_post_meta( $pid, 'ea_ticket_no', $pin );
			update_post_meta( $pid, 'ea_event_date', mep_normalize_event_date_value( $event_date ) );
			update_post_meta( $pid, 'ea_order_status', 'completed' );
			update_post_meta( $pid, 'ea_flag', 'rsvp_processed' );

			// Populate standard ticket metadata fields for query compatibility
			update_post_meta( $pid, 'ea_ticket_type', 'RSVP' );
			update_post_meta( $pid, 'ea_ticket_price', 0 );
			update_post_meta( $pid, 'ea_ticket_order_amount', 0 );
			update_post_meta( $pid, 'ea_payment_method', 'RSVP' );
			update_post_meta( $pid, 'ea_order_id', 0 );
			update_post_meta( $pid, 'ea_user_id', get_current_user_id() );

			// Optional details fields stored as empty strings to avoid PHP notice/blank field issues
			update_post_meta( $pid, 'ea_address_1', '' );
			update_post_meta( $pid, 'ea_gender', '' );
			update_post_meta( $pid, 'ea_company', '' );
			update_post_meta( $pid, 'ea_desg', '' );
			update_post_meta( $pid, 'ea_website', '' );
			update_post_meta( $pid, 'ea_vegetarian', '' );
			update_post_meta( $pid, 'ea_tshirtsize', '' );

			$reserved_meta = array(
				'ea_name', 'ea_email', 'ea_phone', 'ea_ticket_qty', 'ea_event_name',
				'ea_event_id', 'ea_event_date', 'ea_order_status', 'ea_ticket_no',
				'ea_ticket_type', 'ea_ticket_price', 'ea_ticket_order_amount',
				'ea_payment_method', 'ea_order_id', 'ea_user_id', 'ea_flag',
			);
			foreach ( (array) $extra_meta as $meta_key => $meta_value ) {
				$meta_key = sanitize_key( $meta_key );
				if ( ! $meta_key || in_array( $meta_key, $reserved_meta, true ) ) {
					continue;
				}
				if ( '_mep_rsvp_form_fields' === $meta_key ) {
					$clean_fields = array();
					foreach ( (array) $meta_value as $field ) {
						if ( is_array( $field ) && ! empty( $field['label'] ) ) {
							$clean_fields[] = array(
								'label' => sanitize_text_field( $field['label'] ),
								'value' => sanitize_textarea_field( $field['value'] ?? '' ),
							);
						}
					}
					$meta_value = $clean_fields;
				} elseif ( ! is_scalar( $meta_value ) ) {
					continue;
				} else {
					$meta_value = sanitize_textarea_field( $meta_value );
				}
				update_post_meta( $pid, $meta_key, $meta_value );
			}

			return $pid;
		}
	}
	if ( ! function_exists( 'mep_native_ticket_attendee_create' ) ) {
		/**
		 * Creates a single mep_events_attendees record for native (non-WooCommerce) checkout.
		 *
		 * @param int    $event_id
		 * @param int    $booking_id  Native booking reference (0 is valid).
		 * @param array  $user_info   Keys: user_name, user_email, user_phone, user_event_date
		 * @param array  $ticket_info Keys: ticket_name, ticket_qty, ticket_price
		 * @param string $payment_method  'offline', 'paypal', 'stripe', etc.
		 * @param string $order_status    'completed' or 'pending'
		 * @param array  $extra_meta      Additional `ea_*` meta keys/values (e.g. from form-builder
		 *                                 attendee fields) keyed by meta key, applied after the defaults
		 *                                 so they can override the blank placeholders below.
		 * @return int|false  The new post ID or false on failure.
		 */
		function mep_native_ticket_attendee_create( $event_id, $booking_id, $user_info, $ticket_info, $payment_method = 'offline', $order_status = 'pending', $extra_meta = array() ) {
			$uname       = isset( $user_info['user_name'] ) ? sanitize_text_field( $user_info['user_name'] ) : '';
			$email       = isset( $user_info['user_email'] ) ? sanitize_email( $user_info['user_email'] ) : '';
			$phone       = isset( $user_info['user_phone'] ) ? sanitize_text_field( $user_info['user_phone'] ) : '';
			$event_date  = isset( $user_info['user_event_date'] ) ? sanitize_text_field( $user_info['user_event_date'] ) : '';

			$ticket_name  = isset( $ticket_info['ticket_name'] ) ? sanitize_text_field( $ticket_info['ticket_name'] ) : '';
			$ticket_qty   = isset( $ticket_info['ticket_qty'] ) ? absint( $ticket_info['ticket_qty'] ) : 1;
			$ticket_price = isset( $ticket_info['ticket_price'] ) ? (float) $ticket_info['ticket_price'] : 0.0;
			$ticket_total = $ticket_price * $ticket_qty;

			$new_post = array(
				'post_title'  => $uname ?: $email,
				'post_content' => '',
				'post_status' => 'publish',
				'post_type'   => 'mep_events_attendees',
			);

			$pid = wp_insert_post( $new_post );
			if ( ! $pid || is_wp_error( $pid ) ) {
				return false;
			}

			$pin = 'TKT' . $event_id . $pid . rand( 100, 999 );

			update_post_meta( $pid, 'ea_name', mep_prevent_serialized_input( $uname ) );
			update_post_meta( $pid, 'ea_email', mep_prevent_serialized_input( $email ) );
			update_post_meta( $pid, 'ea_phone', mep_prevent_serialized_input( $phone ) );
			update_post_meta( $pid, 'ea_address_1', '' );
			update_post_meta( $pid, 'ea_gender', '' );
			update_post_meta( $pid, 'ea_company', '' );
			update_post_meta( $pid, 'ea_desg', '' );
			update_post_meta( $pid, 'ea_website', '' );
			update_post_meta( $pid, 'ea_vegetarian', '' );
			update_post_meta( $pid, 'ea_tshirtsize', '' );

			// Apply form-builder attendee fields, overriding the blank defaults above where provided.
			foreach ( $extra_meta as $meta_key => $meta_value ) {
				update_post_meta( $pid, sanitize_key( $meta_key ), mep_prevent_serialized_input( $meta_value ) );
			}

			update_post_meta( $pid, 'ea_ticket_type', $ticket_name );
			update_post_meta( $pid, 'ea_ticket_qty', $ticket_qty );
			update_post_meta( $pid, 'ea_ticket_price', $ticket_price );
			update_post_meta( $pid, 'ea_ticket_order_amount', $ticket_total );
			update_post_meta( $pid, 'ea_payment_method', sanitize_text_field( $payment_method ) );
			update_post_meta( $pid, 'ea_event_name', get_the_title( $event_id ) );
			update_post_meta( $pid, 'ea_event_id', $event_id );
			update_post_meta( $pid, 'ea_event_date', mep_normalize_event_date_value( $event_date ) );
			update_post_meta( $pid, 'ea_order_id', $booking_id );
			update_post_meta( $pid, 'ea_user_id', get_current_user_id() );
			update_post_meta( $pid, 'mep_checkin', 'No' );
			update_post_meta( $pid, 'ea_ticket_no', $pin );
			update_post_meta( $pid, 'ea_order_status', sanitize_text_field( $order_status ) );
			update_post_meta( $pid, 'ea_flag', 'native_checkout' );

			do_action( 'mep_native_attendee_created', $pid, $event_id, $booking_id, $user_info, $ticket_info, $order_status );

			return $pid;
		}
	}
	if ( ! function_exists( 'mep_collect_attendee_form_fields' ) ) {
		/**
		 * Maps posted form-builder attendee fields to `ea_*` meta keys for native checkout.
		 *
		 * Cross-references the event's registration form definition (built-in optional fields
		 * such as address/gender/company plus any custom form-builder fields) so values posted
		 * under their `name` (e.g. `user_address`, a custom field id) are translated to the
		 * `d_name` meta key (e.g. `ea_address_1`) expected by mep_native_ticket_attendee_create().
		 *
		 * @param int   $event_id
		 * @param array $posted_fields Decoded `attendee_fields` payload, keyed by field `name`.
		 * @return array `ea_*` meta key => sanitized value.
		 */
		function mep_collect_attendee_form_fields( $event_id, $posted_fields ) {
			$extra_meta = array();
			if ( ! is_array( $posted_fields ) || empty( $posted_fields ) ) {
				return $extra_meta;
			}

			$form_array = MPWEM_Layout::get_form_array( $event_id );
			foreach ( $form_array as $field ) {
				$name   = is_array( $field ) && array_key_exists( 'name', $field ) ? $field['name'] : '';
				$d_name = is_array( $field ) && array_key_exists( 'd_name', $field ) ? $field['d_name'] : '';
				$type   = is_array( $field ) && array_key_exists( 'type', $field ) ? $field['type'] : '';

				if ( ! $name || ! $d_name || $type === 'file' || $type === 'title' || ! array_key_exists( $name, $posted_fields ) ) {
					continue;
				}

				$value = $posted_fields[ $name ];
				if ( is_array( $value ) ) {
					$value = reset( $value );
				}

				$extra_meta[ $d_name ] = ( $type === 'textarea' ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}

			return $extra_meta;
		}
	}
	if ( ! function_exists( 'mep_find_order_extra_service' ) ) {
		/**
		 * The extra-service record already written for one service on one order line.
		 *
		 * @param int    $order_id     Order id.
		 * @param int    $event_id     Event id.
		 * @param string $service_name Service name.
		 * @param string $event_date   Event date the service was bought for.
		 * @param int    $item_id      Order item id, 0 when the caller does not know it.
		 * @return int Post id, or 0 when nothing is recorded yet.
		 */
		function mep_find_order_extra_service( $order_id, $event_id, $service_name, $event_date, $item_id = 0 ) {
			$meta_query = array(
				'relation' => 'AND',
				array( 'key' => 'ea_extra_service_order', 'value' => $order_id ),
				array( 'key' => 'ea_extra_service_event', 'value' => $event_id ),
				array( 'key' => 'ea_extra_service_name', 'value' => $service_name ),
				array( 'key' => 'ea_extra_service_event_date', 'value' => (string) $event_date ),
			);
			if ( $item_id ) {
				// This line's own record, or one written before the item id was stored.
				$meta_query[] = array(
					'relation' => 'OR',
					array( 'key' => 'ea_extra_service_item_id', 'value' => $item_id ),
					array( 'key' => 'ea_extra_service_item_id', 'compare' => 'NOT EXISTS' ),
				);
			}
			$ids = get_posts( array(
				'post_type'        => 'mep_extra_service',
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_query'       => $meta_query,
			) );
			if ( ! $ids ) {
				return 0;
			}
			if ( $item_id ) {
				foreach ( $ids as $id ) {
					if ( (int) get_post_meta( $id, 'ea_extra_service_item_id', true ) === (int) $item_id ) {
						return (int) $id;
					}
				}
			}
			return (int) $ids[0];
		}
	}
	if ( ! function_exists( 'mep_get_order_extra_services' ) ) {
		/**
		 * The extra-service posts of an order, without duplicate records.
		 *
		 * Before mep_attendee_extra_service_create() became idempotent, every extra
		 * run of checkout processing inserted the order's services again, so older
		 * orders carry copies that were never bought (and PDF totals counted them).
		 * The order lines' _event_extra_service meta is what was actually sold: each
		 * service keeps as many records as there are lines selling it, and surplus
		 * copies are dropped. Orders without that line meta (native or legacy
		 * orders) come back unchanged.
		 *
		 * @param int $order_id Order id.
		 * @return WP_Post[]
		 */
		function mep_get_order_extra_services( $order_id ) {
			$posts = get_posts( array(
				'post_type'      => 'mep_extra_service',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'     => 'ea_extra_service_order',
						'value'   => $order_id,
						'compare' => '=',
					),
				),
			) );
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			if ( ! $posts || ! is_a( $order, 'WC_Order' ) ) {
				return $posts;
			}
			$sold = array();
			foreach ( $order->get_items() as $item_id => $item ) {
				$event_id = wc_get_order_item_meta( $item_id, 'event_id', true );
				$services = wc_get_order_item_meta( $item_id, '_event_extra_service', true );
				if ( ! is_array( $services ) ) {
					continue;
				}
				foreach ( $services as $service ) {
					if ( ! is_array( $service ) || empty( $service['service_name'] ) ) {
						continue;
					}
					$key          = $event_id . '|' . $service['service_name'] . '|' . ( isset( $service['event_date'] ) ? $service['event_date'] : '' );
					$sold[ $key ] = ( isset( $sold[ $key ] ) ? $sold[ $key ] : 0 ) + 1;
				}
			}
			if ( ! $sold ) {
				return $posts;
			}
			$kept = array();
			$seen = array();
			foreach ( $posts as $post ) {
				$key = get_post_meta( $post->ID, 'ea_extra_service_event', true ) . '|' . get_post_meta( $post->ID, 'ea_extra_service_name', true ) . '|' . get_post_meta( $post->ID, 'ea_extra_service_event_date', true );
				if ( ! isset( $sold[ $key ] ) ) {
					$kept[] = $post; // Not traceable to a line (e.g. edited later): leave it alone.
					continue;
				}
				$seen[ $key ] = ( isset( $seen[ $key ] ) ? $seen[ $key ] : 0 ) + 1;
				if ( $seen[ $key ] <= $sold[ $key ] ) {
					$kept[] = $post;
				}
			}
			return $kept;
		}
	}
	if ( ! function_exists( 'mep_attendee_extra_service_create' ) ) {
		/**
		 * Record the extra services bought on one order line.
		 *
		 * This runs every time checkout_order_processed() runs for an order, and that
		 * is more than once: the classic and Store API checkout hooks, the attendee
		 * repair safety net and re-entering gateways all call it. Attendees are
		 * deleted and rebuilt on each pass, but these posts were only ever inserted,
		 * so each extra pass duplicated the order's services on the PDF ticket, the
		 * reports, the exports and the service stock count. A service already
		 * recorded for the same order line is now updated in place instead.
		 *
		 * @param int   $order_id             Order id.
		 * @param int   $event_id             Event id.
		 * @param array $_event_extra_service Services from the line's _event_extra_service meta.
		 * @param int   $item_id              Order item id; 0 when unknown (admin bookings).
		 */
		function mep_attendee_extra_service_create( $order_id, $event_id, $_event_extra_service, $item_id = 0 ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}
			$order_status = $order->get_status();
			$item_id      = absint( $item_id );
			if ( is_array( $_event_extra_service ) && sizeof( $_event_extra_service ) > 0 ) {
				foreach ( $_event_extra_service as $extra_serive ) {
					if ( $extra_serive['service_name'] ) {
						$event_date = isset( $extra_serive['event_date'] ) ? $extra_serive['event_date'] : '';
						$pid        = mep_find_order_extra_service( $order_id, $event_id, $extra_serive['service_name'], $event_date, $item_id );
						if ( ! $pid ) {
							$uname    = 'Extra Service for ' . get_the_title( $event_id ) . ' Order #' . $order_id;
							$new_post = array(
								'post_title'    => $uname,
								'post_content'  => '',
								'post_category' => array(),
								'tags_input'    => array(),
								'post_status'   => 'publish',
								'post_type'     => 'mep_extra_service'
							);
							$pid      = wp_insert_post( $new_post );
						}
						if ( ! $pid || is_wp_error( $pid ) ) {
							continue;
						}
						update_post_meta( $pid, 'ea_extra_service_name', $extra_serive['service_name'] );
						update_post_meta( $pid, 'ea_extra_service_qty', $extra_serive['service_qty'] );
						update_post_meta( $pid, 'ea_extra_service_unit_price', $extra_serive['service_price'] );
						update_post_meta( $pid, 'ea_extra_service_total_price', $extra_serive['service_qty'] * (float) $extra_serive['service_price'] );
						update_post_meta( $pid, 'ea_extra_service_event', $event_id );
						update_post_meta( $pid, 'ea_extra_service_order', $order_id );
						update_post_meta( $pid, 'ea_extra_service_order_status', $order_status );
						update_post_meta( $pid, 'ea_extra_service_event_date', $event_date );
						if ( $item_id ) {
							update_post_meta( $pid, 'ea_extra_service_item_id', $item_id );
						}
					}
				}
			}
		}
	}
	if ( ! function_exists( 'mep_check_attendee_exist_before_create' ) ) {
		function mep_check_attendee_exist_before_create( $order_id, $event_id, $date = '' ) {
			$date_filter              = ! empty( $date ) ? array(
				'key'     => 'ea_event_date',
				'value'   => $date,
				'compare' => 'LIKE'
			) : '';
			$pending_status_filter    = array(
				'key'     => 'ea_order_status',
				'value'   => 'pending',
				'compare' => '='
			);
			$hold_status_filter       = array(
				'key'     => 'ea_order_status',
				'value'   => 'on-hold',
				'compare' => '='
			);
			$processing_status_filter = array(
				'key'     => 'ea_order_status',
				'value'   => 'processing',
				'compare' => '='
			);
			$completed_status_filter  = array(
				'key'     => 'ea_order_status',
				'value'   => 'completed',
				'compare' => '='
			);
			$args                     = array(
				'post_type'      => 'mep_events_attendees',
				'posts_per_page' => - 1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'relation' => 'AND',
						array(
							'key'     => 'ea_event_id',
							'value'   => $event_id,
							'compare' => '='
						),
						array(
							'key'     => 'ea_order_id',
							'value'   => $order_id,
							'compare' => '='
						),
						$date_filter
					),
					array(
						'relation' => 'OR',
						$pending_status_filter,
						$hold_status_filter,
						$processing_status_filter,
						$completed_status_filter
					)
				)
			);
			$loop = new WP_Query( mep_as_count_query_args( $args ) );
			return $loop->post_count;
		}
	}
	if ( ! function_exists( 'mep_diff_two_datetime' ) ) {
		function mep_diff_two_datetime( $d1, $d2 ) {
			$timeFirst  = strtotime( $d1 );
			$timeSecond = strtotime( $d2 );
			return $differenceInSeconds = $timeSecond - $timeFirst;
		}
	}
	if ( ! function_exists( 'mep_delete_attandee_of_an_order' ) ) {
		function mep_delete_attandee_of_an_order( $order_id, $event_id ) {
			$args = array(
				'post_type'      => array( 'mep_events_attendees' ),
				'posts_per_page' => - 1,
				'meta_query'     => array(
					array(
						'key'     => 'ea_order_id',
						'value'   => $order_id,
						'compare' => '='
					),
					array(
						'key'     => 'ea_event_id',
						'value'   => $event_id,
						'compare' => '='
					),
					array(
						'key'     => 'ea_flag',
						'value'   => 'checkout_processed',
						'compare' => '='
					)
				)
			);
			$loop = new WP_Query( $args );
			foreach ( $loop->posts as $ticket ) {
				$post_id   = $ticket->ID;
				$post_date = get_the_date( 'Y-m-d H:i:s', $post_id );
				$time_diff = mep_diff_two_datetime( $post_date, current_time( 'Y-m-d H:i:s' ) );
				if ( $time_diff > 15 ) {
					wp_delete_post( $post_id, true );
				}
			}
		}
	}
	if ( ! function_exists( 'change_attandee_order_status' ) ) {
		function change_attandee_order_status( $order_id, $set_status, $post_status, $qr_status = null ) {
			add_filter( 'wpseo_public_post_statuses', 'mepfix_sitemap_exclude_post_type', 5 );
			$args = array(
				'post_type'      => array( 'mep_events_attendees' ),
				'posts_per_page' => - 1,
				'post_status'    => $post_status,
				'meta_query'     => array(
					array(
						'key'     => 'ea_order_id',
						'value'   => $order_id,
						'compare' => '='
					)
				)
			);
			$loop = new WP_Query( $args );
			$tid  = array();
			foreach ( $loop->posts as $ticket ) {
				$post_id = $ticket->ID;
				update_post_meta( $post_id, 'ea_order_status', $qr_status );
				update_post_meta( $post_id, 'ea_flag', $qr_status );
				$current_post                = get_post( $post_id, 'ARRAY_A' );
				$current_post['post_status'] = $set_status;
				wp_update_post( $current_post );
			}
		}
	}
	if ( ! function_exists( 'change_extra_service_status' ) ) {
		function change_extra_service_status( $order_id, $set_status, $post_status, $qr_status = null ) {
			add_filter( 'wpseo_public_post_statuses', 'mepfix_sitemap_exclude_post_type', 5 );
			$args = array(
				'post_type'      => array( 'mep_extra_service' ),
				'posts_per_page' => - 1,
				'post_status'    => $post_status,
				'meta_query'     => array(
					array(
						'key'     => 'ea_extra_service_order',
						'value'   => $order_id,
						'compare' => '='
					)
				)
			);
			$loop = new WP_Query( $args );
			$tid  = array();
			foreach ( $loop->posts as $ticket ) {
				$post_id = $ticket->ID;
				update_post_meta( $post_id, 'ea_extra_service_order_status', $qr_status );
				$current_post                = get_post( $post_id, 'ARRAY_A' );
				$current_post['post_status'] = $set_status;
				wp_update_post( $current_post );
			}
		}
	}
	if ( ! function_exists( 'mep_change_wc_event_product_status' ) ) {
		function mep_change_wc_event_product_status( $order_id, $set_status, $post_status, $qr_status = null ) {
			add_filter( 'wpseo_public_post_statuses', 'mepfix_sitemap_exclude_post_type', 5 );
			$args = array(
				'post_type'      => array( 'product' ),
				'posts_per_page' => - 1,
				'post_status'    => $post_status,
				'meta_query'     => array(
					array(
						'key'     => 'link_mep_event',
						'value'   => $order_id,
						'compare' => '='
					)
				)
			);
			$loop = new WP_Query( $args );
			$tid  = array();
			foreach ( $loop->posts as $ticket ) {
				$post_id = $ticket->ID;
				if ( ! empty( $qr_status ) ) {
					//update_post_meta($post_id, 'ea_order_status', $qr_status);
				}
				$current_post                = get_post( $post_id, 'ARRAY_A' );
				$current_post['post_status'] = $set_status;
				wp_update_post( $current_post );
			}
		}
	}
	add_action( 'wp_trash_post', 'mep_addendee_trash', 90 );
	if ( ! function_exists( 'mep_addendee_trash' ) ) {
		function mep_addendee_trash( $post_id ) {
			$post_type   = get_post_type( $post_id );
			$post_status = get_post_status( $post_id );
			if ( $post_type == 'shop_order' ) {
				change_attandee_order_status( $post_id, 'trash', 'publish', '' );
				change_extra_service_status( $post_id, 'trash', 'publish', '' );
			}
			if ( $post_type == 'mep_events' ) {
				mep_change_wc_event_product_status( $post_id, 'trash', 'publish', '' );
			}
		}
	}
	add_action( 'untrash_post', 'mep_addendee_untrash', 90 );
	if ( ! function_exists( 'mep_addendee_untrash' ) ) {
		function mep_addendee_untrash( $post_id ) {
			$post_type   = get_post_type( $post_id );
			$post_status = get_post_status( $post_id );
			if ( $post_type == 'shop_order' ) {
				$order        = wc_get_order( $post_id );
				$order_status = $order->get_status();
				change_attandee_order_status( $post_id, 'publish', 'trash', '' );
				change_extra_service_status( $post_id, 'publish', 'trash', '' );
			}
			if ( $post_type == 'mep_events' ) {
				mep_change_wc_event_product_status( $post_id, 'publish', 'trash', '' );
			}
		}
	}
	function mep_update_ticket_type_seat( $event_id, $ticket_type_name, $event_date, $total_quantity, $total_resv_quantity ) {
		$total_sold = (int) mep_ticket_type_sold( $event_id, $ticket_type_name, $event_date );
		// $ticket_type_left       = (int) $total_quantity - ((int) $total_sold + (int) $total_resv_quantity);
		$ticket_type_left      = (int) $total_sold;
		$_date                 = date( 'YmdHi', strtotime( $event_date ) );
		$ticket_type_meta_name = $ticket_type_name . '_' . $_date;
		update_post_meta( $event_id, $ticket_type_meta_name, $ticket_type_left );
		return get_post_meta( $event_id, $ticket_type_meta_name, true );
	}
	function mep_update_event_total_seat( $event_id, $date = '' ) {
		$seat_left = mep_get_count_total_available_seat( $event_id );
		update_post_meta( $event_id, 'mep_total_seat_left', $seat_left );
		if ( ! empty( $date ) ) {
			$_date          = ! empty( $date ) ? date( 'YmdHi', strtotime( $date ) ) : 0;
			$event_name     = $event_id . '_' . $_date;
			$seat_left_date = mep_get_count_total_available_seat( $event_id, $date );
			update_post_meta( $event_id, $event_name, $seat_left_date );
		}
		$date      = ! empty( $date ) ? date( 'YmdHi', strtotime( $date ) ) : 0;
		$meta_name = $date > 0 ? $event_id . '_' . $date : 'mep_total_seat_left';
		return get_post_meta( $event_id, $meta_name, true );
	}
	function mep_get_event_total_seat_left( $event_id, $date = '' ) {
		$date          = ! empty( $date ) ? date( 'YmdHi', strtotime( $date ) ) : 0;
		$meta_name     = $date > 0 ? $event_id . '_' . $date : 'mep_total_seat_left';
		$availabe_seat = ! empty( get_post_meta( $event_id, $meta_name, true ) ) ? get_post_meta( $event_id, $meta_name, true ) : mep_update_event_total_seat( $event_id, $date );
		return $availabe_seat;
	}
	function mep_get_ticket_type_seat_count( $event_id, $name, $date, $total, $reserved ) {
		$_date                 = date( 'YmdHi', strtotime( $date ) );
		$ticket_type_meta_name = $name . '_' . $_date;
		$availabe_seat         = ! empty( get_post_meta( $event_id, $ticket_type_meta_name, true ) ) ? get_post_meta( $event_id, $ticket_type_meta_name, true ) : mep_update_ticket_type_seat( $event_id, $name, $date, $total, $reserved );
		// $availabe_seat          = mep_update_ticket_type_seat($event_id,$name,$date,$total,$reserved);
		// return $availabe_seat;
		$temp_count = mep_temp_attendee_count( $event_id, $name, $date );
		return (int) $availabe_seat + (int) $temp_count;
	}
	if ( ! function_exists( 'mep_get_count_total_available_seat' ) ) {
		function mep_get_count_total_available_seat( $event_id, $date = '' ) {
			$total_seat = mep_event_total_seat( $event_id, 'total' );
			$total_resv = mep_event_total_seat( $event_id, 'resv' );
			$total_sold = mep_ticket_type_sold( $event_id, '', $date );
			// $total_left = $total_seat - ($total_sold + $total_resv);
			$total_left = $total_sold;
			return esc_html( $total_left );
		}
	}
	if ( ! function_exists( 'mep_reset_event_booking' ) ) {
		function mep_reset_event_booking( $event_id ) {
			add_filter( 'wpseo_public_post_statuses', 'mepfix_sitemap_exclude_post_type', 5 );
			$mep_event_ticket_type = get_post_meta( $event_id, 'mep_event_ticket_type', true );
			$date                  = MPWEM_Functions::get_upcoming_date_time( $event_id );
			$args_search_qqq       = array(
				'post_type'      => array( 'mep_events_attendees' ),
				'posts_per_page' => - 1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					array(
						'key'     => 'ea_event_id',
						'value'   => $event_id,
						'compare' => '='
					)
				)
			);
			$loop                  = new WP_Query( $args_search_qqq );
			while ( $loop->have_posts() ) {
				$loop->the_post();
				$post_id                     = get_the_id();
				$status                      = 'trash';
				$current_post                = get_post( $post_id, 'ARRAY_A' );
				$current_post['post_status'] = $status;
				wp_update_post( $current_post );
			}
			if ( $mep_event_ticket_type ) {
				foreach ( $mep_event_ticket_type as $field ) {
					$name = $field['option_name_t'];
					mep_update_ticket_type_seat( $event_id, $name, $date, 0, 0 );
				}
			}
			mep_update_event_total_seat( $event_id, $date );
			return true;
		}
	}
	function mep_update_event_seat_inventory( $event_id, $ticket_array, $type = 'order' ) {
		$seat_left = mep_get_count_total_available_seat( $event_id );
		foreach ( $ticket_array as $ticket ) {
			$name                = $ticket['ticket_name'];
			$date                = date( 'Y-m-d H:i', strtotime( $ticket['event_date'] ) );
			$_date               = date( 'YmdHi', strtotime( $date ) );
			$total_quantity      = (int) mep_get_ticket_type_info_by_name( $name, $event_id );
			$total_resv_quantity = (int) mep_get_ticket_type_info_by_name( $name, $event_id, 'option_rsv_t' );
			$total_sold_type     = (int) mep_ticket_type_sold( $event_id, $name, $date );
			$seat_left_date      = mep_get_count_total_available_seat( $event_id, $date );
			// $ticket_type_left      = (int) $total_quantity - ((int) $total_sold_type + (int) $total_resv_quantity);
			$ticket_type_left      = (int) $total_sold_type;
			$ticket_type_meta_name = $name . '_' . $_date;
			$event_name            = $event_id . '_' . $_date;
			//  Update Total Seat Count
			update_post_meta( $event_id, 'mep_total_seat_left', $seat_left );
			// Update Ticket Type Seat Count
			update_post_meta( $event_id, $ticket_type_meta_name, $ticket_type_left );
			// Update Total Event By Date Seat Count
			update_post_meta( $event_id, $event_name, $seat_left_date );
			// mep_update_ticket_type_seat($event_id,$name,$date,$total_quantity,$total_resv_quantity);
			mep_temp_attendee_delete_for_cart( $event_id, $ticket['ticket_name'], $ticket['ticket_qty'], $ticket['event_date'] );
		}
	}
	function mep_update_ticket_type_stat( $event_id, $ticket_name, $date ) {
		$date                  = date( 'Y-m-d H:i', strtotime( $date ) );
		$_date                 = date( 'YmdHi', strtotime( $date ) );
		$name                  = $ticket_name;
		$total_quantity        = (int) mep_get_ticket_type_info_by_name( $name, $event_id );
		$total_resv_quantity   = (int) mep_get_ticket_type_info_by_name( $name, $event_id, 'option_rsv_t' );
		$total_sold_type       = (int) mep_ticket_type_sold( $event_id, $name, $date );
		$seat_left_date        = mep_get_count_total_available_seat( $event_id, $date );
		$ticket_type_left      = (int) $total_sold_type;
		$ticket_type_meta_name = $name . '_' . $_date;
		$event_name            = $event_id . '_' . $_date;
		update_post_meta( $event_id, $ticket_type_meta_name, $ticket_type_left );
	}
	add_action( 'mep_ticket_type_loop_list_row_start', 'mep_ticket_type_update_stat', 10, 3 );
	function mep_ticket_type_update_stat( $event_id, $date, $ticket_type ) {
		$ea_attendee_sync = get_post_meta( $event_id, 'ea_attendee_sync', true ) ? get_post_meta( $event_id, 'ea_attendee_sync', true ) : 'no';
		if ( $ea_attendee_sync == 'no' ) {
			$ticket_name = is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ? $ticket_type['option_name_t'] : '';
			if ( $ticket_name ) {
				mep_update_ticket_type_stat( $event_id, $ticket_name, $date );
			}
		}
	}
	function mep_get_ticket_type_info_by_name( $name, $event_id, $type = 'option_qty_t' ) {
		$ticket_type_arr = get_post_meta( $event_id, 'mep_event_ticket_type', true ) ? get_post_meta( $event_id, 'mep_event_ticket_type', true ) : [];
		$p               = '';
		foreach ( $ticket_type_arr as $price ) {
			$TicketName = is_array($price) && array_key_exists( 'option_name_t', $price ) ? str_replace( "'", "", $price['option_name_t'] ) : '';
			if ( $TicketName === $name ) {
				$p = is_array($price) && array_key_exists( $type, $price ) ? $price[ $type ] : '';
			}
		}
		return $p;
	}
	add_action( 'restrict_manage_posts', 'mep_filter_post_type_by_taxonomy' );
	if ( ! function_exists( 'mep_filter_post_type_by_taxonomy' ) ) {
		function mep_filter_post_type_by_taxonomy() {
			global $typenow;
			$post_type = 'mep_events'; // change to your post type
			$taxonomy  = 'mep_cat'; // change to your taxonomy
			if ( $typenow == $post_type ) {
				$selected      = isset( $_GET[ $taxonomy ] ) ? mage_array_strip( $_GET[ $taxonomy ] ) : '';
				$info_taxonomy = get_taxonomy( $taxonomy );
				wp_dropdown_categories( array(
					// translators: %s is the taxonomy label.
					'show_option_all' => sprintf( __( 'Show All %s', 'mage-eventpress' ), $info_taxonomy->label ),
					'taxonomy'        => $taxonomy,
					'name'            => $taxonomy,
					'orderby'         => 'name',
					'selected'        => $selected,
					'show_count'      => true,
					'hide_empty'      => true,
				) );
			};
		}
	}
	add_filter( 'parse_query', 'mep_convert_id_to_term_in_query' );
	if ( ! function_exists( 'mep_convert_id_to_term_in_query' ) ) {
		function mep_convert_id_to_term_in_query( $query ) {
			global $pagenow;
			$post_type = 'mep_events'; // change to your post type
			$taxonomy  = 'mep_cat'; // change to your taxonomy
			$q_vars    = &$query->query_vars;
			if ( $pagenow == 'edit.php' && isset( $q_vars['post_type'] ) && $q_vars['post_type'] == $post_type && isset( $q_vars[ $taxonomy ] ) && is_numeric( $q_vars[ $taxonomy ] ) && $q_vars[ $taxonomy ] != 0 ) {
				$term                = get_term_by( 'id', $q_vars[ $taxonomy ], $taxonomy );
				$q_vars[ $taxonomy ] = $term->slug;
			}
		}
	}
	add_filter( 'parse_query', 'mep_attendee_filter_query' );
	if ( ! function_exists( 'mep_attendee_filter_query' ) ) {
		function mep_attendee_filter_query( $query ) {
			global $pagenow;
			$post_type = 'mep_events_attendees';
			$q_vars    = &$query->query_vars;
			if ( $pagenow == 'edit.php' && isset( $_GET['post_type'] ) && mage_array_strip( $_GET['post_type'] ) == $post_type && isset( $_GET['meta_value'] ) && mage_array_strip( $_GET['meta_value'] ) != 0 ) {
				$q_vars['meta_key']   = 'ea_event_id';
				$q_vars['meta_value'] = mage_array_strip( $_GET['meta_value'] );
			} elseif ( $pagenow == 'edit.php' && isset( $_GET['post_type'] ) && mage_array_strip( $_GET['post_type'] ) == $post_type && isset( $_GET['event_id'] ) && mage_array_strip( $_GET['event_id'] ) != 0 && ! isset( $_GET['action'] ) ) {
				$event_date = date( 'Y-m-d', strtotime( mage_array_strip( $_GET['ea_event_date'] ) ) );
				$meta_query = array(
					[
						'key'     => 'ea_event_id',
						'value'   => mage_array_strip( $_GET['event_id'] ),
						'compare' => '='
					],
					[
						'key'     => 'ea_event_date',
						'value'   => $event_date,
						'compare' => 'LIKE'
					],
					[
						'key'     => 'ea_order_status',
						'value'   => 'completed',
						'compare' => '='
					]
				);
				$query->set( 'meta_query', $meta_query );
			}
		}
	}
	if ( ! function_exists( 'mep_template_file_path' ) ) {
		function mep_template_file_path( $file_name ) {
			$template_path = get_stylesheet_directory() . '/mage-event/';
			$default_path  = plugin_dir_path( __DIR__ ) . 'templates/';
			$thedir        = is_dir( $template_path ) ? $template_path : $default_path;
			$themedir      = $thedir . $file_name;
			$the_file_path = locate_template( array( 'mage-event/' . $file_name ) ) ? $themedir : $default_path . $file_name;
			return $the_file_path;
		}
	}
	if ( ! function_exists( 'mep_calender_date' ) ) {
		function mep_calender_date( $datetime ) {
			$time      = strtotime( $datetime );
			$newdate   = date_i18n( 'Ymd', $time );
			$newtime   = date( 'Hi', $time );
			$newformat = $newdate . "T" . $newtime . "00";
			return $newformat;
		}
	}
	if ( ! function_exists( 'mep_event_template_name' ) ) {
		function mep_event_template_name() {
			$template_name = 'index.php';
			$template_path = get_stylesheet_directory() . '/mage-event/themes/';
			$default_path  = plugin_dir_path( __DIR__ ) . 'templates/themes/';
			$template      = locate_template( array( $template_path . $template_name ) );
			if ( ! $template ) :
				$template = $default_path . $template_name;
			endif;
			if ( is_dir( $template_path ) ) {
				$thedir = glob( $template_path . "*" );
			} else {
				$thedir = glob( $default_path . "*" );
			}
			$theme = array();
			
			foreach ( $thedir as $filename ) {
				
				if ( is_file( $filename ) ) {
					$file  = basename( $filename );
					$naame = str_replace( "?>", "", strip_tags( file_get_contents( $filename, false, null, 25, 15 ) ) );
				}
				$theme[ $file ] = $naame;
			}
			
			return $theme;
		}
	}
	if ( ! function_exists( 'mep_field_generator' ) ) {
		function mep_field_generator( $type, $option ) {
			$FormFieldsGenerator = new FormFieldsGenerator();
			if ( $type === 'text' ) {
				return $FormFieldsGenerator->field_text( $option );
			} elseif ( $type === 'text_multi' ) {
				return $FormFieldsGenerator->field_text_multi( $option );
			} elseif ( $type === 'textarea' ) {
				return $FormFieldsGenerator->field_textarea( $option );
			} elseif ( $type === 'checkbox' ) {
				return $FormFieldsGenerator->field_checkbox( $option );
			} elseif ( $type === 'checkbox_multi' ) {
				return $FormFieldsGenerator->field_checkbox_multi( $option );
			} elseif ( $type === 'radio' ) {
				return $FormFieldsGenerator->field_radio( $option );
			} elseif ( $type === 'select' ) {
				return $FormFieldsGenerator->field_select( $option );
			} elseif ( $type === 'range' ) {
				return $FormFieldsGenerator->field_range( $option );
			} elseif ( $type === 'range_input' ) {
				return $FormFieldsGenerator->field_range_input( $option );
			} elseif ( $type === 'switch' ) {
				return $FormFieldsGenerator->field_switch( $option );
			} elseif ( $type === 'switch_multi' ) {
				return $FormFieldsGenerator->field_switch_multi( $option );
			} elseif ( $type === 'switch_img' ) {
				return $FormFieldsGenerator->field_switch_img( $option );
			} elseif ( $type === 'time_format' ) {
				return $FormFieldsGenerator->field_time_format( $option );
			} elseif ( $type === 'date_format' ) {
				return $FormFieldsGenerator->field_date_format( $option );
			} elseif ( $type === 'datepicker' ) {
				return $FormFieldsGenerator->field_datepicker( $option );
			} elseif ( $type === 'color_sets' ) {
				return $FormFieldsGenerator->field_color_sets( $option );
			} elseif ( $type === 'colorpicker' ) {
				return $FormFieldsGenerator->field_colorpicker( $option );
			} elseif ( $type === 'colorpicker_multi' ) {
				return $FormFieldsGenerator->field_colorpicker_multi( $option );
			} elseif ( $type === 'link_color' ) {
				return $FormFieldsGenerator->field_link_color( $option );
			} elseif ( $type === 'icon' ) {
				return $FormFieldsGenerator->field_icon( $option );
			} elseif ( $type === 'icon_multi' ) {
				return $FormFieldsGenerator->field_icon_multi( $option );
			} elseif ( $type === 'dimensions' ) {
				return $FormFieldsGenerator->field_dimensions( $option );
			} elseif ( $type === 'wp_editor' ) {
				return $FormFieldsGenerator->field_wp_editor( $option );
			} elseif ( $type === 'select2' ) {
				return $FormFieldsGenerator->field_select2( $option );
			} elseif ( $type === 'faq' ) {
				return $FormFieldsGenerator->field_faq( $option );
			} elseif ( $type === 'grid' ) {
				return $FormFieldsGenerator->field_grid( $option );
			} elseif ( $type === 'color_palette' ) {
				return $FormFieldsGenerator->field_color_palette( $option );
			} elseif ( $type === 'color_palette_multi' ) {
				return $FormFieldsGenerator->field_color_palette_multi( $option );
			} elseif ( $type === 'media' ) {
				return $FormFieldsGenerator->field_media( $option );
			} elseif ( $type === 'media_multi' ) {
				return $FormFieldsGenerator->field_media_multi( $option );
			} elseif ( $type === 'repeatable' ) {
				return $FormFieldsGenerator->field_repeatable( $option );
			} elseif ( $type === 'user' ) {
				return $FormFieldsGenerator->field_user( $option );
			} elseif ( $type === 'margin' ) {
				return $FormFieldsGenerator->field_margin( $option );
			} elseif ( $type === 'padding' ) {
				return $FormFieldsGenerator->field_padding( $option );
			} elseif ( $type === 'border' ) {
				return $FormFieldsGenerator->field_border( $option );
			} elseif ( $type === 'switcher' ) {
				return $FormFieldsGenerator->field_switcher( $option );
			} elseif ( $type === 'password' ) {
				return $FormFieldsGenerator->field_password( $option );
			} elseif ( $type === 'post_objects' ) {
				return $FormFieldsGenerator->field_post_objects( $option );
			} elseif ( $type === 'google_map' ) {
				return $FormFieldsGenerator->field_google_map( $option );
			} elseif ( $type === 'image_link' ) {
				return $FormFieldsGenerator->field_image_link( $option );
			} else {
				return '';
			}
		}
	}
	if ( ! function_exists( 'mep_esc_html' ) ) {
		function mep_esc_html( $string ) {
			$allow_attr = array(
				'input'    => array(
					'br'                 => [],
					'type'               => [],
					'class'              => [],
					'id'                 => [],
					'name'               => [],
					'value'              => [],
					'size'               => [],
					'placeholder'        => [],
					'min'                => [],
					'max'                => [],
					'checked'            => [],
					'required'           => [],
					'disabled'           => [],
					'readonly'           => [],
					'step'               => [],
					'data-default-color' => [],
				),
				'p'        => [
					'class' => []
				],
				'img'      => [
					'class' => [],
					'id'    => [],
					'src'   => [],
					'alt'   => [],
				],
				'fieldset' => [
					'class' => []
				],
				'label'    => [
					'for'   => [],
					'class' => []
				],
				'select'   => [
					'class' => [],
					'name'  => [],
					'id'    => [],
				],
				'option'   => [
					'class'    => [],
					'value'    => [],
					'id'       => [],
					'selected' => [],
				],
				'textarea' => [
					'class' => [],
					'rows'  => [],
					'id'    => [],
					'cols'  => [],
					'name'  => [],
				],
				'h2'       => [ 'class' => [], 'id' => [], ],
				'a'        => [ 'class' => [], 'id' => [], 'href' => [], ],
				'div'      => [ 'class' => [], 'id' => [], 'data' => [], 'style' => [] ],
				'span'     => [
					'class' => [],
					'id'    => [],
					'data'  => [],
					'style' => [],
				],
				'i'        => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'table'    => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'tr'       => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'td'       => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'thead'    => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'tbody'    => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'th'       => [
					'class' => [],
					'id'    => [],
					'data'  => [],
				],
				'svg'      => [
					'class'   => [],
					'id'      => [],
					'width'   => [],
					'height'  => [],
					'viewBox' => [],
					'xmlns'   => [],
				],
				'g'        => [
					'fill' => [],
				],
				'path'     => [
					'd'    => [],
					'fill' => [],
					'style'=> [],
				],
				'h3'       => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h4'       => [ 'class' => [], 'id' => [], 'style' => [] ],
				'button'   => [
					'type'  => [],
					'class' => [],
					'id'    => [],
					'style' => [],
					'data-gateway' => [],
					'data-field'   => [],
					'disabled'     => [],
				],
				'br'       => array(),
				'em'       => array(),
				'strong'   => array(),
			);
			return wp_kses( $string, $allow_attr );
		}
	}
	if ( ! function_exists( 'mep_event_list_price' ) ) {
		function mep_event_list_price( $pid, $type = 'price' ) {
			$mep_event_ticket_type = get_post_meta( $pid, 'mep_event_ticket_type', true ) ? get_post_meta( $pid, 'mep_event_ticket_type', true ) : [];
			$price_arr             = [];
			if ( is_array( $mep_event_ticket_type ) && sizeof( $mep_event_ticket_type ) > 0 ) {
				foreach ( $mep_event_ticket_type as $ticket ) {
					$price_arr[] = is_array($ticket) && array_key_exists( 'option_price_t', $ticket ) ? $ticket['option_price_t'] : null;
				}
			}
			return $type == 'price' && is_array( $price_arr ) && sizeof( $price_arr ) > 0 ? wc_price( mep_get_price_including_tax( $pid, min( $price_arr ) ) ) : count( $price_arr );
		}
	}
	if ( ! function_exists( 'mep_template_file_validate' ) ) {
		function mep_template_file_validate( $file_name ) {
			$template_path = get_stylesheet_directory() . '/mage-event/';
			$default_path  = plugin_dir_path( __DIR__ ) . 'templates/';
			// Check theme directory first
			$_themedir = $template_path . "themes/" . $file_name;
			if ( file_exists( $_themedir ) ) {
				return $file_name;
			}
			// Fallback to plugin directory
			$_plugindir = $default_path . "themes/" . $file_name;
			if ( file_exists( $_plugindir ) ) {
				return $file_name;
			}
			// Default fallback
			return 'default-theme.php';
		}
	}
	if ( ! function_exists( 'mep_event_list_number_price' ) ) {
		function mep_event_list_number_price( $pid, $type = 'price' ) {
			global $post;
			$cur                   = get_woocommerce_currency_symbol();
			$mep_event_ticket_type = get_post_meta( $pid, 'mep_event_ticket_type', true ) ? get_post_meta( $pid, 'mep_event_ticket_type', true ) : [];
			$n_price               = get_post_meta( $pid, '_price', true );
			$price_arr             = [];
			if ( is_array( $mep_event_ticket_type ) && sizeof( $mep_event_ticket_type ) > 0 ) {
				foreach ( $mep_event_ticket_type as $ticket ) {
					$price_arr[] = is_array($ticket) && array_key_exists( 'option_price_t', $ticket ) ? $ticket['option_price_t'] : null;
				}
			}
			return $type == 'price' && is_array( $price_arr ) && sizeof( $price_arr ) > 0 ? min( $price_arr ) : count( $price_arr );
		}
	}
	if ( ! function_exists( 'mep_get_label' ) ) {
		function mep_get_label( $pid, $label_id, $default_text ) {
			return mep_get_option( $label_id, 'label_setting_sec', $default_text );
		}
	}
	add_filter( 'manage_edit-mep_events_sortable_columns', 'mep_set_column_soartable' );
	if ( ! function_exists( 'mep_set_column_soartable' ) ) {
		function mep_set_column_soartable( $columns ) {
			$columns['mep_event_date'] = 'event_start_datetime';
			//To make a column 'un-sortable' remove it from the array
			//unset($columns['mep_event_date']);
			return $columns;
		}
	}
	if ( ! function_exists( 'mep_remove_date_filter_dropdown' ) ) {
		function mep_remove_date_filter_dropdown( $months ) {
			global $typenow; // use this to restrict it to a particular post type
			if ( $typenow == 'mep_events' ) {
				return array(); // return an empty array
			}
			return $months; // otherwise return the original for other post types
		}
	}
	add_filter( 'months_dropdown_results', 'mep_remove_date_filter_dropdown' );
	add_action( 'pre_get_posts', 'mep_filter_event_list_by_date' );
	if ( ! function_exists( 'mep_filter_event_list_by_date' ) ) {
		function mep_filter_event_list_by_date( $query ) {
			if ( ! is_admin() ) {
				return;
			}
			$orderby = $query->get( 'orderby' );
			if ( 'event_start_datetime' == $orderby ) {
				$query->set( 'meta_key', 'event_start_datetime' );
				$query->set( 'orderby', 'meta_value' );
			}
		}
	}
	if ( ! function_exists( 'mep_get_only_time' ) ) {
		function mep_get_only_time( $datetime ) {
			$user_set_format = mep_get_option( 'mep_event_time_format', 'general_setting_sec', 'wtss' );
			$time_format     = get_option( 'time_format' );
			if ( $user_set_format == 12 ) {
				echo esc_html( date( 'h:i A', strtotime( $datetime ) ) );
			}
			if ( $user_set_format == 24 ) {
				echo esc_html( date( 'H:i', strtotime( $datetime ) ) );
			}
			if ( $user_set_format == 'wtss' ) {
				echo esc_html( date( $time_format, strtotime( $datetime ) ) );
			}
		}
	}
	if ( ! function_exists( 'mep_get_event_city' ) ) {
		function mep_get_event_city( $event_id ) {
			$location_sts = get_post_meta( $event_id, 'mep_org_address', true ) ? get_post_meta( $event_id, 'mep_org_address', true ) : '';
			// ob_start();
			if ( $location_sts ) {
				$org_arr  = get_the_terms( $event_id, 'mep_org' );
				$org_id   = $org_arr[0]->term_id;
				$location = get_term_meta( $org_id, 'org_location', true ) ? esc_html( get_term_meta( $org_id, 'org_location', true ) ) : '';
				$street   = get_term_meta( $org_id, 'org_street', true ) ? esc_html( get_term_meta( $org_id, 'org_street', true ) ) : '';
				$city     = get_term_meta( $org_id, 'org_city', true ) ? esc_html( get_term_meta( $org_id, 'org_city', true ) ) : '';
				$state    = get_term_meta( $org_id, 'org_state', true ) ? esc_html( get_term_meta( $org_id, 'org_state', true ) ) : '';
				$zip      = get_term_meta( $org_id, 'org_postcode', true ) ? esc_html( get_term_meta( $org_id, 'org_postcode', true ) ) : '';
				$country  = get_term_meta( $org_id, 'org_country', true ) ? esc_html( get_term_meta( $org_id, 'org_country', true ) ) : '';
			} else {
				$location = get_post_meta( $event_id, 'mep_location_venue', true ) ? esc_html( get_post_meta( $event_id, 'mep_location_venue', true ) ) : '';
				$street   = get_post_meta( $event_id, 'mep_street', true ) ? esc_html( get_post_meta( $event_id, 'mep_street', true ) ) : '';
				$city     = get_post_meta( $event_id, 'mep_city', true ) ? esc_html( get_post_meta( $event_id, 'mep_city', true ) ) : '';
				$state    = get_post_meta( $event_id, 'mep_state', true ) ? esc_html( get_post_meta( $event_id, 'mep_state', true ) ) : '';
				$zip      = get_post_meta( $event_id, 'mep_postcode', true ) ? esc_html( get_post_meta( $event_id, 'mep_postcode', true ) ) : '';
				$country  = get_post_meta( $event_id, 'mep_country', true ) ? esc_html( get_post_meta( $event_id, 'mep_country', true ) ) : '';
			}
			$location_arr = [ $location, $city ];
			$content      = implode( ', ', array_filter( $location_arr ) );
			$address_arr  = array(
				'location' => $location,
				'street'   => $street,
				'state'    => $state,
				'zip'      => $zip,
				'city'     => $city,
				'country'  => $country
			);
			echo esc_html( apply_filters( 'mage_event_location_in_list_view', $content, $event_id, $address_arr ) );
		}
	}
	if ( ! function_exists( 'mep_get_total_available_seat' ) ) {
		function mep_get_total_available_seat( $event_id, $event_meta ) {
			$availabele_check = mep_get_option( 'mep_speed_up_list_page', 'general_setting_sec', 'no' );
			if ( $availabele_check == 'no' ) {
				$total_seat_left = get_post_meta( $event_id, 'mep_total_seat_left', true ) ? get_post_meta( $event_id, 'mep_total_seat_left', true ) : mep_count_total_available_seat( $event_id );
			} else {
				$total_seat_left = get_post_meta( $event_id, 'mep_total_seat_left', true ) ? get_post_meta( $event_id, 'mep_total_seat_left', true ) : 1;
			}
			return esc_html( $total_seat_left );
		}
	}
	if ( ! function_exists( 'mep_count_total_available_seat' ) ) {
		function mep_count_total_available_seat( $event_id ) {
			$total_seat = mep_event_total_seat( $event_id, 'total' );
			$total_resv = mep_event_total_seat( $event_id, 'resv' );
			$total_sold = mep_ticket_sold( $event_id );
			$total_left = $total_seat - ( $total_sold + $total_resv );
			return esc_html( $total_left );
		}
	}
	if ( ! function_exists( 'mep_get_event_total_available_seat' ) ) {
		function mep_get_event_total_available_seat( $event_id, $date ) {
			$total_seat = mep_event_total_seat( $event_id, 'total' );
			$total_resv = mep_event_total_seat( $event_id, 'resv' );
			$total_sold = mep_ticket_type_sold( $event_id, '', $date );
			$total_left = $total_seat - ( $total_sold + $total_resv );
			return esc_html( $total_left );
		}
	}
	if ( ! function_exists( 'mep_event_org_location_item' ) ) {
		function mep_event_org_location_item( $event_id, $item_name ) {
			$org_arr = get_the_terms( $event_id, 'mep_org' );
			if ( $org_arr ) {
				$org_id = $org_arr[0]->term_id;
				return get_term_meta( $org_id, $item_name, true );
			}
		}
	}
	if ( ! function_exists( 'mep_get_event_locaion_item' ) ) {
		function mep_get_event_locaion_item( $event_id, $item_name ) {
			if ( $event_id ) {
				$location_sts = get_post_meta( $event_id, 'mep_org_address', true );
				if ( $item_name == 'mep_location_venue' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id      = $org_arr[0]->term_id;
							$venue_value = get_term_meta( $org_id, 'org_location', true );
							// Check if it looks like coordinates (lat,lng format)
							if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', $venue_value ) ) {
								// For coordinates, use sanitize_text_field to preserve the comma
								return sanitize_text_field( $venue_value );
							} else {
								// For regular location names, use esc_html
								return esc_html( $venue_value );
							}
						}
					} else {
						$venue_value = get_post_meta( $event_id, 'mep_location_venue', true );
						// Check if it looks like coordinates (lat,lng format)
						if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', $venue_value ) ) {
							// For coordinates, use sanitize_text_field to preserve the comma
							return sanitize_text_field( $venue_value );
						} else {
							// For regular location names, use esc_html
							return esc_html( $venue_value );
						}
					}
					return null;
				}
				if ( $item_name == 'mep_street' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id = $org_arr[0]->term_id;
							return esc_html( get_term_meta( $org_id, 'org_street', true ) );
						}
					} else {
						return esc_html( get_post_meta( $event_id, 'mep_street', true ) );
					}
				}
				if ( $item_name == 'mep_city' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id = $org_arr[0]->term_id;
							return esc_html( get_term_meta( $org_id, 'org_city', true ) );
						}
					} else {
						return esc_html( get_post_meta( $event_id, 'mep_city', true ) );
					}
				}
				if ( $item_name == 'mep_state' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id = $org_arr[0]->term_id;
							return esc_html( get_term_meta( $org_id, 'org_state', true ) );
						}
					} else {
						return esc_html( get_post_meta( $event_id, 'mep_state', true ) );
					}
				}
				if ( $item_name == 'mep_postcode' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id = $org_arr[0]->term_id;
							return esc_html( get_term_meta( $org_id, 'org_postcode', true ) );
						}
					} else {
						return esc_html( get_post_meta( $event_id, 'mep_postcode', true ) );
					}
				}
				if ( $item_name == 'mep_country' ) {
					if ( $location_sts ) {
						$org_arr = get_the_terms( $event_id, 'mep_org' );
						if ( is_array( $org_arr ) && sizeof( $org_arr ) > 0 ) {
							$org_id = $org_arr[0]->term_id;
							return esc_html( get_term_meta( $org_id, 'org_country', true ) );
						}
					} else {
						return esc_html( get_post_meta( $event_id, 'mep_country', true ) );
					}
				}
			}
		}
	}
	if ( ! function_exists( 'mep_as_count_query_args' ) ) {
		/**
		 * Turn a WP_Query argument set into a count-only query.
		 *
		 * Several places in this plugin build a full WP_Query — usually with
		 * `posts_per_page => -1` — and then read nothing but `post_count`. That
		 * hydrates every matching post object and primes its meta and terms just
		 * to arrive at a number. On an event with thousands of attendees, and
		 * called once per ticket type per event date, it is the single most
		 * expensive thing the plugin does.
		 *
		 * Passing the arguments through here keeps the query — every meta_query
		 * clause, every filter hook that extends it — and only stops the result
		 * from being hydrated.
		 *
		 * @param array $args WP_Query arguments.
		 * @return array
		 */
		function mep_as_count_query_args( $args ) {
			$args = is_array( $args ) ? $args : array();

			$args['fields']                 = 'ids';
			$args['no_found_rows']          = true;
			$args['update_post_meta_cache'] = false;
			$args['update_post_term_cache'] = false;
			$args['ignore_sticky_posts']    = true;
			$args['cache_results']          = false;

			return $args;
		}
	}
	if ( ! function_exists( 'mep_ticket_type_sold' ) ) {
		function mep_ticket_type_sold( $event_id, $type = '', $date = '' ) {
			$type             = ! empty( $type ) ? $type : '';
			$_user_set_status = mep_get_option( 'seat_reserved_order_status', 'general_setting_sec', array( 'on-hold', 'processing', 'completed' ) );
			$_order_status    = ! empty( $_user_set_status ) ? $_user_set_status : array( 'on-hold', 'processing', 'completed' );
			$order_status     = array_values( array_filter( (array) $_order_status ) ?: array( 'on-hold', 'processing', 'completed' ) );
			if ( count( $order_status ) > 1 ) { // check if more then one tag
				$order_status_filter['relation'] = 'OR';
				foreach ( $order_status as $tag ) { // create a LIKE-comparison for every single tag
					$order_status_filter[] = array( 'key' => 'ea_order_status', 'value' => $tag, 'compare' => '=' );
				}
			} else { // if only one tag then proceed with simple query
				$order_status_filter[] = array( 'key' => 'ea_order_status', 'value' => $order_status[0], 'compare' => '=' );
			}
			$type_filter = ! empty( $type ) ? array(
				'key'     => 'ea_ticket_type',
				'value'   => $type,
				'compare' => '='
			) : '';
			$date_filter = ! empty( $date ) ? array(
				'key'     => 'ea_event_date',
				'value'   => mep_event_date_query_value( $date ),
				'compare' => 'LIKE'
			) : '';
			$args        = array(
				'post_type'      => 'mep_events_attendees',
				'posts_per_page' => - 1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'relation' => 'AND',
						array(
							'key'     => 'ea_event_id',
							'value'   => $event_id,
							'compare' => '='
						),
						$type_filter,
						apply_filters( 'mep_sold_meta_query_and_attribute', $date_filter )
					),
					$order_status_filter
				)
			);
			$loop = new WP_Query( mep_as_count_query_args( $args ) );
			return $loop->post_count;
		}
	}
	if ( ! function_exists( 'mep_extra_service_sold' ) ) {
		function mep_extra_service_sold( $event_id, $type, $date ) {
			// Sold records carry the name in whichever spelling the booking saved:
			// HTML-encoded ("St&uuml;ck") or decoded ("Stück"). Count both.
			$type    = ! empty( $type ) ? (string) $type : '';
			$decoded = html_entity_decode( $type, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$type    = array_values( array_unique( array( $type, $decoded, htmlentities( $decoded, ENT_QUOTES | ENT_HTML401, 'UTF-8', false ) ) ) );
			$args  = array(
				'post_type'      => 'mep_extra_service',
				'posts_per_page' => - 1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'relation' => 'AND',
						array(
							'key'     => 'ea_extra_service_event',
							'value'   => $event_id,
							'compare' => '='
						),
						array(
							'key'     => 'ea_extra_service_name',
							'value'   => $type,
							'compare' => 'IN'
						),
						array(
							'key'     => 'ea_extra_service_event_date',
							'value'   => $date,
							'compare' => 'LIKE'
						)
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'ea_extra_service_order_status',
							'value'   => 'processing',
							'compare' => '='
						),
						array(
							'key'     => 'ea_extra_service_order_status',
							'value'   => 'completed',
							'compare' => '='
						)
					)
				)
			);
			$loop  = new WP_Query( $args );
			$count = 0;
			foreach ( $loop->posts as $sold_service ) {
				$pid   = $sold_service->ID;
				$count = $count + get_post_meta( $pid, 'ea_extra_service_qty', true );
			}
			return $count;
		}
	}
	if ( ! function_exists( 'mep_ticket_sold' ) ) {
		function mep_ticket_sold( $event_id ) {
			$event_start_date = date( 'Y-m-d', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			// $get_ticket_type_list = get_post_meta($event_id,'mep_event_ticket_type',true) ? get_post_meta($event_id,'mep_event_ticket_type',true) : array();
			$get_ticket_type_list = metadata_exists( 'post', $event_id, 'mep_event_ticket_type' ) ? get_post_meta( $event_id, 'mep_event_ticket_type', true ) : array();
			$recurring            = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
			$sold                 = 0;
			if ( is_array( $get_ticket_type_list ) && sizeof( $get_ticket_type_list ) > 0 ) {
				foreach ( $get_ticket_type_list as $ticket_type ) {
					if ( is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ) {
						$sold = $sold + mep_ticket_type_sold( $event_id, mep_remove_apostopie( $ticket_type['option_name_t'] ), $event_start_date );
					}
				}
			}
			if ( $recurring == 'yes' ) {
				//   $mep_event_more_date = get_post_meta($event_id,'mep_event_more_date',true);
				$mep_event_more_date = metadata_exists( 'post', $event_id, 'mep_event_more_date' ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : array();
				if ( is_array( $mep_event_more_date ) && sizeof( $mep_event_more_date ) > 0 ) {
					foreach ( $mep_event_more_date as $md ) {
						if ( is_array( $get_ticket_type_list ) && sizeof( $get_ticket_type_list ) > 0 ) {
							foreach ( $get_ticket_type_list as $ticket_type ) {
								if ( is_array($ticket_type) && array_key_exists( 'option_name_t', $ticket_type ) ) {
									$sold = $sold + mep_ticket_type_sold( $event_id, mep_remove_apostopie( $ticket_type['option_name_t'] ), $md['event_more_start_date'] );
								}
							}
						}
					}
				}
			}
			return $sold;
		}
	}
	if ( ! function_exists( 'mep_event_total_seat' ) ) {
		function mep_event_total_seat( $event_id, $type ) {
			$mep_event_ticket_type = get_post_meta( $event_id, 'mep_event_ticket_type', true );
			// print_r($mep_event_ticket_type);
			$total = 0;
			if ( is_array( $mep_event_ticket_type ) && sizeof( $mep_event_ticket_type ) > 0 ) {
				foreach ( $mep_event_ticket_type as $field ) {
					if ( $type == 'total' ) {
						// An unlimited ticket type counts as MPWEM_Functions::UNLIMITED_TICKET_QTY.
						$total_name = MPWEM_Functions::get_ticket_capacity( $field );
					} elseif ( $type == 'resv' ) {
						$total_name = is_array($field) && array_key_exists( 'option_rsv_t', $field ) ? (int) $field['option_rsv_t'] : 0;
					}
					$total = $total_name + $total;
				}
			}
			return $total;
		}
	}
	if ( ! function_exists( 'get_mep_datetime' ) ) {
		function get_mep_datetime( $date, $type,$event_id='' ) {
			// Return empty string if date is empty or invalid
			if ( empty( $date ) ) {
				return '';
			}
			
			$event_id             = $event_id ?  $event_id: get_the_id();
			$date_format          = mep_get_datetime_format( $event_id, 'date' );
			$time_format_timezone = mep_get_datetime_format( $event_id, 'time_timezone' );
			$wpdatesettings       = $date_format . '  ' . $time_format_timezone;
			$datetime 			  = new DateTime( $date, wp_timezone() );
			$timestamp            = $datetime->getTimestamp();
			
			// If strtotime fails, return empty string instead of showing 1970
			if ( $timestamp === false || $timestamp < 0 ) {
				return '';
			}
			
			if ( $type == 'date' ) {
				return esc_html( wp_date( $date_format, $timestamp ) );
			}
			if ( $type == 'date-time' ) {
				return esc_html( wp_date( $wpdatesettings, $timestamp ) );
			}
			if ( $type == 'date-text' ) {
				return esc_html( wp_date( $date_format, $timestamp ) );
			}
			if ( $type == 'date-time-text' ) {
				return esc_html( wp_date( $wpdatesettings, $timestamp, wp_timezone() ) );
			}
			if ( $type == 'time' ) {
				return esc_html( wp_date( $time_format_timezone, $timestamp, wp_timezone() ) );
			}
			if ( $type == 'Hour' ) {
				return esc_html( wp_date( 'H', $timestamp, wp_timezone() ) );
			}
			if ( $type == 'hour' ) {
				return esc_html( wp_date( 'h', $timestamp, wp_timezone() ) );
			}
			if ( $type == 'minute' ) {
				return esc_html( wp_date( 'i', $timestamp, wp_timezone() ) );
			}
			if ( $type == 'second' ) {
				return esc_html( wp_date( 's', $timestamp, wp_timezone() ) );
			}
			if ( $type == 'day' ) {
				return esc_html( wp_date( 'd', $timestamp ) );
			}
			if ( $type == 'Dday' ) {
				return esc_html( wp_date( 'D', $timestamp ) );
			}
			if ( $type == 'month' ) {
				return esc_html( wp_date( 'm', $timestamp ) );
			}
			if ( $type == 'month-name' ) {
				return esc_html( wp_date( 'M', $timestamp ) );
			}
			if ( $type == 'year' ) {
				return esc_html( wp_date( 'y', $timestamp ) );
			}
			if ( $type == 'year-full' ) {
				return esc_html( wp_date( 'Y', $timestamp ) );
			}
			if ( $type == 'timezone' ) {
				return esc_html( wp_date( 'T', $timestamp ) );
			}
			return '';
		}
	}
	if ( ! function_exists( 'mep_get_location' ) ) {
		function mep_get_location( $event_id, $type ) {
			$location_sts = get_post_meta( $event_id, 'mep_org_address', true ) ? get_post_meta( $event_id, 'mep_org_address', true ) : '';
			if ( $location_sts ) {
				$org_arr  = get_the_terms( $event_id, 'mep_org' ) ? get_the_terms( $event_id, 'mep_org' ) : [];
				$org_id   = (is_array( $org_arr ) && sizeof( $org_arr ) > 0) ? $org_arr[0]->term_id : '';
				$location = ! empty( $org_id ) && get_term_meta( $org_id, 'org_location', true ) ? get_term_meta( $org_id, 'org_location', true ) : '';
				$street   = ! empty( $org_id ) && get_term_meta( $org_id, 'org_street', true ) ? get_term_meta( $org_id, 'org_street', true ) : '';
				$city     = ! empty( $org_id ) && get_term_meta( $org_id, 'org_city', true ) ? get_term_meta( $org_id, 'org_city', true ) : '';
				$state    = ! empty( $org_id ) && get_term_meta( $org_id, 'org_state', true ) ? get_term_meta( $org_id, 'org_state', true ) : '';
				$zip      = ! empty( $org_id ) && get_term_meta( $org_id, 'org_postcode', true ) ? get_term_meta( $org_id, 'org_postcode', true ) : '';
				$country  = ! empty( $org_id ) && get_term_meta( $org_id, 'org_country', true ) ? get_term_meta( $org_id, 'org_country', true ) : '';
			} else {
				$location = get_post_meta( $event_id, 'mep_location_venue', true ) ? get_post_meta( $event_id, 'mep_location_venue', true ) : '';
				$street   = get_post_meta( $event_id, 'mep_street', true ) ? get_post_meta( $event_id, 'mep_street', true ) : '';
				$city     = get_post_meta( $event_id, 'mep_city', true ) ? get_post_meta( $event_id, 'mep_city', true ) : '';
				$state    = get_post_meta( $event_id, 'mep_state', true ) ? get_post_meta( $event_id, 'mep_state', true ) : '';
				$zip      = get_post_meta( $event_id, 'mep_postcode', true ) ? get_post_meta( $event_id, 'mep_postcode', true ) : '';
				$country  = get_post_meta( $event_id, 'mep_country', true ) ? get_post_meta( $event_id, 'mep_country', true ) : '';
			}
			$location_arr = [ $location, $street, $city, $state, $zip, $country ];
			if ( $type == 'full' ) {
				echo esc_html( implode( ', ', array_filter( $location_arr ) ) );
			}
			if ( $type == 'location' ) {
				echo esc_html( $location );
			}
			if ( $type == 'street' ) {
				echo esc_html( $street );
			}
			if ( $type == 'state' ) {
				echo esc_html( $state );
			}
			if ( $type == 'city' ) {
				echo esc_html( $city );
			}
			if ( $type == 'zip' ) {
				echo esc_html( $zip );
			}
			if ( $type == 'country' ) {
				echo esc_html( $country );
			}
		}
	}
	add_action( 'admin_head', 'mep_hide_date_from_order_page' );
	if ( ! function_exists( 'mep_hide_date_from_order_page' ) ) {
		function mep_hide_date_from_order_page() {
			$product_id = [];
			$hide_wc    = mep_get_option( 'mep_show_hidden_wc_product', 'general_setting_sec', 'no' );
			$args       = array(
				'post_type'      => 'mep_events',
				'posts_per_page' => - 1
			);
			$qr         = new WP_Query( $args );
			foreach ( $qr->posts as $result ) {
				$post_id      = $result->ID;
				$product_id[] = get_post_meta( $post_id, 'link_wc_product', true ) ? '.woocommerce-admin-page .post-' . get_post_meta( $post_id, 'link_wc_product', true ) . '.type-product' : '';
			}
			$product_id = array_filter( $product_id );
			$parr       = implode( ', ', $product_id );
			if ( $hide_wc == 'no' ) {
				echo '<style> ' . esc_html( $parr ) . '{display:none!important}' . ' </style>';
			}
		}
	}
	if ( ! function_exists( 'mep_set_email_content_type' ) ) {
		function mep_set_email_content_type() {
			return "text/html";
		}
	}
	add_filter( 'wp_mail_content_type', 'mep_set_email_content_type' );
	// if ( ! function_exists( 'mage_array_strip' ) ) {
	// 	function mage_array_strip( $array_or_string ) {
	// 		if ( is_string( $array_or_string ) ) {
	// 			// Check if this looks like coordinates (lat,lng format)
	// 			if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', trim( $array_or_string ) ) ) {
	// 				// For coordinates, only use sanitize_text_field to preserve the comma
	// 				$array_or_string = sanitize_text_field( $array_or_string );
	// 			} else {
	// 				// For regular strings, use the original processing
	// 				$array_or_string = sanitize_text_field( htmlentities( nl2br( $array_or_string ) ) );
	// 			}
	// 		} elseif ( is_array( $array_or_string ) ) {
	// 			foreach ( $array_or_string as $key => &$value ) {
	// 				if ( is_array( $value ) ) {
	// 					$value = mage_array_strip( $value );
	// 				} else {
	// 					// Check if this looks like coordinates (lat,lng format)
	// 					if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', trim( $value ) ) ) {
	// 						// For coordinates, only use sanitize_text_field to preserve the comma
	// 						$value = sanitize_text_field( $value );
	// 					} else {
	// 						// For regular values, use the original processing
	// 						$value = sanitize_text_field( htmlentities( nl2br( $value ) ) );
	// 					}
	// 				}
	// 			}
	// 		}
	// 		return $array_or_string;
	// 	}
	// }

	if ( ! function_exists( 'mage_array_strip' ) ) {
		function mage_array_strip( $data ) {
			// Null safety for PHP 8+
			if ( is_null( $data ) ) {
				return '';
			}
			// If string
			if ( is_string( $data ) ) {
				$data = trim( $data );
				// Coordinate format check (lat,lng)
				if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', $data ) ) {
					return sanitize_text_field( $data );
				}
				// Regular string
				return sanitize_text_field( $data );
			}
			// If array → recursive sanitize
			if ( is_array( $data ) ) {
				foreach ( $data as $key => $value ) {
					$data[ $key ] = mage_array_strip( $value );
				}
				return $data;
			}
			// For other scalar types (int, float, bool)
			if ( is_scalar( $data ) ) {
				return $data;
			}
			return '';
		}
	}

	if ( ! function_exists( 'mep_letters_numbers_spaces_only' ) ) {
		function mep_letters_numbers_spaces_only( $string ) {
			// Check if this looks like coordinates (lat,lng format)
			if ( preg_match( '/^-?\d+\.?\d*\s*,\s*-?\d+\.?\d*$/', trim( $string ) ) ) {
				// For coordinates, preserve comma, decimal point, and minus sign
				return preg_replace( '/[^a-zA-Z0-9\s,.\-]/', '', $string );
			} else {
				// For regular strings, remove all special characters
				return preg_replace( '/[^a-zA-Z0-9\s]/', '', $string );
			}
		}
	}
	add_action( 'wp_ajax_load_event_end_date_normal', 'load_event_end_date_normal' );
	function load_event_end_date_normal() {



		// CSRF protection
		check_ajax_referer( 'mep_admin_nonce', 'nonce' );
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$end_date=strtotime( $end_date )<strtotime($start_date)?$start_date:$end_date;

		$date_format  = MPWEM_Global_Function::date_picker_format();
		$now          = date_i18n( $date_format, strtotime( current_time( 'Y-m-d' ) ) );
		$hidden_end_date  = $end_date ? date( 'Y-m-d', strtotime( $end_date ) ) : '';
		$visible_end_date = $end_date ? date_i18n( $date_format, strtotime( $end_date ) ) : '';
		$min_end_base = $start_date ? $start_date : current_time( 'Y-m-d' );
		$start_year  = date( 'Y', strtotime( $min_end_base ) );
		$start_month = ( date( 'n', strtotime( $min_end_base ) ) - 1 );
		$start_day   = date( 'j', strtotime( $min_end_base ) );
		?>
        <label>
            <input type="hidden" name="event_end_date_normal" value="<?php echo esc_attr( $hidden_end_date ); ?>"/>
            <input type="text" value="<?php echo esc_attr( $visible_end_date ); ?>" class="formControl" id="event_end_date_normal" placeholder="<?php echo esc_attr( $now ); ?>"/>
            <span class="fas fa-times remove_icon mpwem_date_reset" title="<?php esc_attr_e( 'Remove Image', 'mage-eventpress' ); ?>"></span>
        </label>
        <script>
            jQuery(document).ready(function () {
                jQuery("#event_end_date_normal").datepicker({
                    dateFormat: mpwem_date_format,
                    minDate: new Date(<?php echo esc_attr( $start_year ); ?>, <?php echo esc_attr( $start_month ); ?>, <?php echo esc_attr( $start_day ); ?>),
                    autoSize: true,
                    changeMonth: true,
                    changeYear: true,
                    onSelect: function (dateString, data) {
                        let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                        jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
                    }
                });
            });
        </script><?php
die();
	}

	add_action( 'wp_ajax_load_event_start_date', 'load_event_start_date' );
	function load_event_start_date() {



		// CSRF protection
		check_ajax_referer( 'mep_admin_nonce', 'nonce' );
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$end_date=strtotime( $end_date )<strtotime($start_date)?$start_date:$end_date;

		$date_format  = MPWEM_Global_Function::date_picker_format();
		$now          = date_i18n( $date_format, strtotime( current_time( 'Y-m-d' ) ) );
		$hidden_end_date  = $end_date ? date( 'Y-m-d', strtotime( $end_date ) ) : '';
		$visible_end_date = $end_date ? date_i18n( $date_format, strtotime( $end_date ) ) : '';
		$min_end_base = $start_date ? $start_date : current_time( 'Y-m-d' );
		$start_year  = date( 'Y', strtotime( $min_end_base ) );
		$start_month = ( date( 'n', strtotime( $min_end_base ) ) - 1 );
		$start_day   = date( 'j', strtotime( $min_end_base ) );
		?>
        <label>
            <input required type="hidden" name="event_end_date" value="<?php echo esc_attr( $hidden_end_date ); ?>"/>
            <input type="text" value="<?php echo esc_attr( $visible_end_date ); ?>" class="formControl" id="event_end_date" placeholder="<?php echo esc_attr( $now ); ?>"/>
            <span class="fas fa-times remove_icon mpwem_date_reset" title="<?php esc_attr_e( 'Remove Image', 'mage-eventpress' ); ?>"></span>
        </label>
        <script>
            jQuery(document).ready(function () {
                jQuery("#event_end_date").datepicker({
                    dateFormat: mpwem_date_format,
                    minDate: new Date(<?php echo esc_attr( $start_year ); ?>, <?php echo esc_attr( $start_month ); ?>, <?php echo esc_attr( $start_day ); ?>),
                    autoSize: true,
                    changeMonth: true,
                    changeYear: true,
                    onSelect: function (dateString, data) {
                        let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                        jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
                    }
                });
            });
        </script><?php
die();
	}
    add_action( 'wp_ajax_load_event_start_date_everyday', 'load_event_start_date_everyday' );
	function load_event_start_date_everyday() {



		// CSRF protection
		check_ajax_referer( 'mep_admin_nonce', 'nonce' );
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$end_date=strtotime( $end_date )<strtotime($start_date)?$start_date:$end_date;

		$date_format  = MPWEM_Global_Function::date_picker_format();
		$now          = date_i18n( $date_format, strtotime( current_time( 'Y-m-d' ) ) );
		$hidden_end_date  = $end_date ? date( 'Y-m-d', strtotime( $end_date ) ) : '';
		$visible_end_date = $end_date ? date_i18n( $date_format, strtotime( $end_date ) ) : '';
		$min_end_base = $start_date ? $start_date : current_time( 'Y-m-d' );
		$start_year  = date( 'Y', strtotime( $min_end_base ) );
		$start_month = ( date( 'n', strtotime( $min_end_base ) ) - 1 );
		$start_day   = date( 'j', strtotime( $min_end_base ) );
		?>
        <label>
            <input type="hidden" name="event_end_date_everyday" value="<?php echo esc_attr( $hidden_end_date ); ?>"/>
            <input type="text" value="<?php echo esc_attr( $visible_end_date ); ?>" class="formControl" id="event_end_date_everyday" placeholder="<?php echo esc_attr( $now ); ?>"/>
            <span class="fas fa-times remove_icon mpwem_date_reset" title="<?php esc_attr_e( 'Remove Image', 'mage-eventpress' ); ?>"></span>
        </label>
        <script>
            jQuery(document).ready(function () {
                jQuery("#event_end_date_everyday").datepicker({
                    dateFormat: mpwem_date_format,
                    minDate: new Date(<?php echo esc_attr( $start_year ); ?>, <?php echo esc_attr( $start_month ); ?>, <?php echo esc_attr( $start_day ); ?>),
                    autoSize: true,
                    changeMonth: true,
                    changeYear: true,
                    onSelect: function (dateString, data) {
                        let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                        jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
                    }
                });
            });
        </script><?php
die();
	}
    add_action( 'wp_ajax_load_event_more_start_date_normal', 'load_event_more_start_date_normal' );
	function load_event_more_start_date_normal() {



		// CSRF protection
		check_ajax_referer( 'mep_admin_nonce', 'nonce' );
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$end_date=strtotime( $end_date )<strtotime($start_date)?$start_date:$end_date;

		$date_format  = MPWEM_Global_Function::date_picker_format();
		$now          = date_i18n( $date_format, strtotime( current_time( 'Y-m-d' ) ) );
		$hidden_end_date  = $end_date ? date( 'Y-m-d', strtotime( $end_date ) ) : '';
		$visible_end_date = $end_date ? date_i18n( $date_format, strtotime( $end_date ) ) : '';
		$min_end_base = $start_date ? $start_date : current_time( 'Y-m-d' );
		$start_year  = date( 'Y', strtotime( $min_end_base ) );
		$start_month = ( date( 'n', strtotime( $min_end_base ) ) - 1 );
		$start_day   = date( 'j', strtotime( $min_end_base ) );
		$id='event_more_end_date_normal_'.rand();
		?>
        <label>
            <input type="hidden" name="event_more_end_date_normal[]" value="<?php echo esc_attr( $hidden_end_date ); ?>"/>
            <input type="text" value="<?php echo esc_attr( $visible_end_date ); ?>" class="formControl" id="<?php echo esc_attr($id); ?>"  placeholder="<?php echo esc_attr( $now ); ?>"/>
            <span class="fas fa-times remove_icon mpwem_date_reset" title="<?php esc_attr_e( 'Remove Image', 'mage-eventpress' ); ?>"></span>
        </label>
        <script>
            jQuery(document).ready(function () {
                jQuery("#<?php echo esc_attr($id); ?>").datepicker({
                    dateFormat: mpwem_date_format,
                    minDate: new Date(<?php echo esc_attr( $start_year ); ?>, <?php echo esc_attr( $start_month ); ?>, <?php echo esc_attr( $start_day ); ?>),
                    autoSize: true,
                    changeMonth: true,
                    changeYear: true,
                    onSelect: function (dateString, data) {
                        let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                        jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
                    }
                });
            });
        </script>
        <?php
die();
	}
    add_action( 'wp_ajax_load_event_more_start_date', 'load_event_more_start_date' );
	function load_event_more_start_date() {



		// CSRF protection
		check_ajax_referer( 'mep_admin_nonce', 'nonce' );
		$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$end_date=strtotime( $end_date )<strtotime($start_date)?$start_date:$end_date;

		$date_format  = MPWEM_Global_Function::date_picker_format();
		$now          = date_i18n( $date_format, strtotime( current_time( 'Y-m-d' ) ) );
		$hidden_end_date  = $end_date ? date( 'Y-m-d', strtotime( $end_date ) ) : '';
		$visible_end_date = $end_date ? date_i18n( $date_format, strtotime( $end_date ) ) : '';
		$min_end_base = $start_date ? $start_date : current_time( 'Y-m-d' );
		$start_year  = date( 'Y', strtotime( $min_end_base ) );
		$start_month = ( date( 'n', strtotime( $min_end_base ) ) - 1 );
		$start_day   = date( 'j', strtotime( $min_end_base ) );
		$id='event_more_end_date_'.rand();
		?>
        <label>
            <input type="hidden" name="event_more_end_date[]" value="<?php echo esc_attr( $hidden_end_date ); ?>"/>
            <input type="text" value="<?php echo esc_attr( $visible_end_date ); ?>" class="formControl" id="<?php echo esc_attr($id); ?>"  placeholder="<?php echo esc_attr( $now ); ?>"/>
            <span class="fas fa-times remove_icon mpwem_date_reset" title="<?php esc_attr_e( 'Remove Image', 'mage-eventpress' ); ?>"></span>
        </label>
        <script>
            jQuery(document).ready(function () {
                jQuery("#<?php echo esc_attr($id); ?>").datepicker({
                    dateFormat: mpwem_date_format,
                    minDate: new Date(<?php echo esc_attr( $start_year ); ?>, <?php echo esc_attr( $start_month ); ?>, <?php echo esc_attr( $start_day ); ?>),
                    autoSize: true,
                    changeMonth: true,
                    changeYear: true,
                    onSelect: function (dateString, data) {
                        let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                        jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
                    }
                });
            });
        </script>
        <?php
die();
	}
	/**
	 * The Giant SEO Plugin Yoast PRO doing some weird thing and that is its auto create a 301 redirect url when delete a post its causing our event some issue Thats why i disable those part for our event post type with the below filter hoook which is provide by Yoast.
	 */
	add_filter( 'wpseo_premium_post_redirect_slug_change', '__return_true' );
	add_filter( 'wpseo_premium_term_redirect_slug_change', '__return_true' );
	add_filter( 'wpseo_enable_notification_term_slug_change', '__return_false' );
	function mep_string_sanitize( $s ) {
		$str = str_replace( array( '\'', '"' ), '', $s );
		return $str;
	}
	/**
	 * We added event id with every order for using in the attendee & seat inventory calculation, but this info was showing in the thank you page, so i decided to hide this, and here is the fucntion which will hide the event id from the thank you page.
	 */
	add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'mep_hide_event_order_meta_in_emails' );
	if ( ! function_exists( 'mep_hide_event_order_meta_in_emails' ) ) {
		function mep_hide_event_order_meta_in_emails( $meta ) {
			if ( ! is_admin() ) {
				$criteria = array( 'key' => 'event_id' );
				$meta     = wp_list_filter( $meta, $criteria, 'NOT' );
			}
			return $meta;
		}
	}
	add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'mep_hide_event_order_data_from_thankyou_and_email', 10, 1 );
	if ( ! function_exists( 'mep_hide_event_order_data_from_thankyou_and_email' ) ) {
		function mep_hide_event_order_data_from_thankyou_and_email( $formatted_meta ) {
			$hide_location_status = mep_get_option( 'mep_hide_location_from_order_page', 'general_setting_sec', 'no' );
			$hide_date_status     = mep_get_option( 'mep_hide_date_from_order_page', 'general_setting_sec', 'no' );
			$location_text        = mep_get_option( 'mep_location_text', 'label_setting_sec', esc_html__( 'Location', 'mage-eventpress' ) );
			$date_text            = mep_get_option( 'mep_event_date_text', 'label_setting_sec', esc_html__( 'Date', 'mage-eventpress' ) );
			$hide_location        = $hide_location_status == 'yes' ? array( $location_text ) : array();
			$hide_date            = $hide_date_status == 'yes' ? array( $date_text ) : array();
			$default              = array( 'event_id' );
			$default              = array_merge( $default, $hide_date );
			$hide_them            = array_merge( $default, $hide_location );
			$temp_metas           = [];
			foreach ( $formatted_meta as $key => $meta ) {
				if ( isset( $meta->key ) && ! in_array( $meta->key, $hide_them ) ) {
					$temp_metas[ $key ] = $meta;
				}
			}
			return $temp_metas;
		}
	}
	if ( ! function_exists( 'mep_get_ticket_type_price_by_name' ) ) {
		function mep_get_ticket_type_price_by_name( $name, $event_id ) {
			$ticket_type_arr = get_post_meta( $event_id, 'mep_event_ticket_type', true ) ? get_post_meta( $event_id, 'mep_event_ticket_type', true ) : [];
			$p               = '';
			// Decode and normalize the input name to handle special characters
			$normalized_name = trim( html_entity_decode( urldecode( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$normalized_name = str_replace( "'", "", $normalized_name );
			foreach ( $ticket_type_arr as $price ) {
				$TicketName = str_replace( "'", "", $price['option_name_t'] );
				// Use normalized comparison to handle encoding differences
				$TicketName_normalized = trim( html_entity_decode( urldecode( $TicketName ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( $TicketName_normalized === $normalized_name || $TicketName === $normalized_name ) {
					$p = is_array($price) && array_key_exists( 'option_price_t', $price ) ? esc_html( $price['option_price_t'] ) : 0;
					break; // Found match, exit loop
				}
			}
			return $p;
		}
	}
	if ( ! function_exists( 'mep_get_ticket_type_price_arr' ) ) {
		function mep_get_ticket_type_price_arr( $ticket_type, $event_id ) {
			$price = [];
			foreach ( $ticket_type as $ticket ) {
				$price[] = mep_get_ticket_type_price_by_name( stripslashes( $ticket ), $event_id );
			}
			return $price;
		}
	}
	if ( ! function_exists( 'mep_cart_ticket_type' ) ) {
		/**
		 * Cart ticket data for the event being added, in the shape older addons expect.
		 *
		 * Deprecated: use MPWEM_Woocommerce::get_cart_ticket_info() and
		 * ::get_cart_ticket_price().
		 *
		 * This function was dropped in the seat-plan rewrite (2025-11), which moved the
		 * work into those two methods. Addon builds released before that still call it
		 * from woocommerce_add_to_cart_validation — the seat plan addon below 2.3.x
		 * calls it twice — and an undefined function on that filter is a fatal error
		 * that blocks every add to cart on the site, with only a white screen to show
		 * for it. Kept as a thin wrapper over the current pipeline so the old callers
		 * and the free plugin agree on the tickets, including anything the
		 * mep_cart_ticket_type_data_prepare filter adds to them (that is how the seat
		 * addon puts seat_name on each ticket, which is exactly what it reads back).
		 *
		 * @param string $type        'ticket_type' ( default ), 'ticket_price' or 'validation_data'.
		 * @param float  $total_price Running total the ticket prices are added to.
		 * @param int    $product_id  Event id.
		 * @return array|float Ticket rows, the new total, or the validation rows.
		 */
		function mep_cart_ticket_type( $type = 'ticket_type', $total_price = 0, $product_id = 0 ) {
			$ticket_info = class_exists( 'MPWEM_Woocommerce' ) ? MPWEM_Woocommerce::get_cart_ticket_info( $product_id ) : array();
			$ticket_info = is_array( $ticket_info ) ? $ticket_info : array();
			if ( 'ticket_price' === $type ) {
				$price = class_exists( 'MPWEM_Woocommerce' ) ? MPWEM_Woocommerce::get_cart_ticket_price( $ticket_info ) : 0;

				return (float) $total_price + (float) $price;
			}
			if ( 'validation_data' === $type ) {
				$validate = array();
				foreach ( array_values( $ticket_info ) as $index => $info ) {
					$validate[ $index ]['validation_ticket_qty'] = is_array( $info ) && array_key_exists( 'ticket_qty', $info ) ? (int) $info['ticket_qty'] : 0;
					$validate[ $index ]['event_id']              = $product_id;
				}

				return $validate;
			}

			return $ticket_info;
		}
	}
	if ( ! function_exists( 'mep_get_user_custom_field_ids' ) ) {
		function mep_get_user_custom_field_ids( $event_id ) {
			$reg_form_id           = mep_fb_get_reg_form_id( $event_id );
			$mep_form_builder_data = get_post_meta( $reg_form_id, 'mep_form_builder_data', true ) ? get_post_meta( $reg_form_id, 'mep_form_builder_data', true ) : [];
			$form_id               = [];
			// print_r($mep_form_builder_data); mep_fbc_label
			if ( is_array( $mep_form_builder_data ) && sizeof( $mep_form_builder_data ) > 0 ) {
				foreach ( $mep_form_builder_data as $_field ) {
					$form_id[ $_field['mep_fbc_label'] ] = $_field['mep_fbc_id'];
				}
			}
			return $form_id;
		}
	}
	if ( ! function_exists( 'mep_get_reg_label' ) ) {
		function mep_get_reg_label( $_event_id, $name = '' ) {
			$custom_forms_id = mep_get_user_custom_field_ids( $_event_id );
			$event_id        = mep_fb_get_reg_form_id( $_event_id );
			if ( $name == 'Name' ) {
				return get_post_meta( $event_id, 'mep_name_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_name_label', true ) ) : esc_html__( 'Name', 'mage-eventpress' );
			} elseif ( $name == 'Email' ) {
				return get_post_meta( $event_id, 'mep_email_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_email_label', true ) ) : esc_html__( 'Email', 'mage-eventpress' );
			} elseif ( $name == 'Phone' ) {
				return get_post_meta( $event_id, 'mep_phone_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_phone_label', true ) ) : esc_html__( 'Phone', 'mage-eventpress' );
			} elseif ( $name == 'Address' ) {
				return get_post_meta( $event_id, 'mep_address_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_address_label', true ) ) : esc_html__( 'Address', 'mage-eventpress' );
			} elseif ( $name == 'T-Shirt Size' ) {
				return get_post_meta( $event_id, 'mep_tshirt_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_tshirt_label', true ) ) : esc_html__( 'T-Shirt Size', 'mage-eventpress' );
			} elseif ( $name == 'Gender' ) {
				return get_post_meta( $event_id, 'mep_gender_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_gender_label', true ) ) : esc_html__( 'Gender', 'mage-eventpress' );
			} elseif ( $name == 'Company' ) {
				return get_post_meta( $event_id, 'mep_company_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_company_label', true ) ) : esc_html__( 'Company', 'mage-eventpress' );
			} elseif ( $name == 'Designation' ) {
				return get_post_meta( $event_id, 'mep_desg_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_desg_label', true ) ) : esc_html__( 'Designation', 'mage-eventpress' );
			} elseif ( $name == 'Website' ) {
				return get_post_meta( $event_id, 'mep_website_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_website_label', true ) ) : esc_html__( 'Website', 'mage-eventpress' );
			} elseif ( $name == 'Vegetarian' ) {
				return get_post_meta( $event_id, 'mep_veg_label', true ) ? esc_attr( get_post_meta( $event_id, 'mep_veg_label', true ) ) : esc_html__( 'Vegetarian', 'mage-eventpress' );
			} else {
				return null;
			}
		}
	}
	if ( ! function_exists( 'mep_cart_order_data_save_ticket_type' ) ) {
		function mep_cart_order_data_save_ticket_type( $item, $ticket_type_arr, $eid ) {
			foreach ( $ticket_type_arr as $ticket ) {
				$ticket_type_name = $ticket['ticket_name'] . "   " . wc_price( mep_get_price_including_tax( $eid, (float) $ticket['ticket_price'] ) ) . MPWEM_Global_Function::order_price_suffix( $eid, $ticket['ticket_price'] ) . ' x ' . $ticket['ticket_qty'] . '  =  ';
				$ticket_type_val  = wc_price( mep_get_price_including_tax( $eid, (float) $ticket['ticket_price'] * (float) $ticket['ticket_qty'] ) );
				$ticket_name_meta = apply_filters( 'mep_event_order_meta_ticket_name_filter', $ticket_type_name, $ticket, $eid );
				$item->add_meta_data( $ticket_name_meta, $ticket_type_val );
				do_action( 'mep_event_cart_order_data_add_ef', $item, $eid, $ticket['ticket_name'] );
			}
		}
	}
	if ( ! function_exists( 'mep_remove_apostopie' ) ) {
		function mep_remove_apostopie( $string ) {
			$str = str_replace( "'", '', $string );
			return $str;
		}
	}
	if ( ! function_exists( 'mep_product_exists' ) ) {
		function mep_product_exists( $id ) {
			return is_string( get_post_status( $id ) );
		}
	}
	if ( ! function_exists( 'mep_get_event_dates_arr' ) ) {
		function mep_get_event_dates_arr( $event_id ) {
			$now                   = current_time( 'Y-m-d H:i:s' );
			$event_start_datetime  = get_post_meta( $event_id, 'event_start_datetime', true );
			$event_expire_datetime = get_post_meta( $event_id, 'event_end_datetime', true );
			$event_more_dates      = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : [];
			$date_arr              = array(
				array(
					'start' => $event_start_datetime,
					'end'   => $event_expire_datetime
				)
			);
			$m_date_arr            = [];
			if ( is_array( $event_more_dates ) && sizeof( $event_more_dates ) > 0 ) {
				$i = 0;
				foreach ( $event_more_dates as $mdate ) {
					// if(strtotime($now) < strtotime($mdate['event_more_start_date'].' '.$mdate['event_more_start_time'])){
					$mstart                    = $mdate['event_more_start_date'] . ' ' . $mdate['event_more_start_time'];
					$mend                      = $mdate['event_more_end_date'] . ' ' . $mdate['event_more_end_time'];
					$m_date_arr[ $i ]['start'] = $mstart;
					$m_date_arr[ $i ]['end']   = $mend;
					// }
					$i ++;
				}
			}
			// Add special dates to the event dates array
			$special_dates = get_post_meta( $event_id, 'mep_special_date_info', true ) ? get_post_meta( $event_id, 'mep_special_date_info', true ) : [];
			$s_date_arr    = [];
			if ( is_array( $special_dates ) && sizeof( $special_dates ) > 0 ) {
				$j = 0;
				foreach ( $special_dates as $sdate ) {
					if ( isset( $sdate['start_date'] ) && ! empty( $sdate['start_date'] ) ) {
						$start_date = $sdate['start_date'];
						$end_date   = isset( $sdate['end_date'] ) ? $sdate['end_date'] : $start_date;
						// Get time slots for this special date
						$time_slots = isset( $sdate['time'] ) && is_array( $sdate['time'] ) ? $sdate['time'] : [];
						if ( ! empty( $time_slots ) ) {
							// If there are time slots, create entry for each time slot
							foreach ( $time_slots as $slot ) {
								if ( isset( $slot['mep_ticket_time'] ) && ! empty( $slot['mep_ticket_time'] ) ) {
									$start_time = $slot['mep_ticket_time'];
									// Add 1 hour as approximate duration if no end time specified
									$end_time                  = date( 'H:i', strtotime( $start_time . ' +1 hour' ) );
									$sstart                    = $start_date . ' ' . $start_time;
									$send                      = $end_date . ' ' . $end_time;
									$s_date_arr[ $j ]['start'] = $sstart;
									$s_date_arr[ $j ]['end']   = $send;
									$j ++;
								}
							}
						} else {
							// If no time slots, add the date with default times
							$sstart                    = $start_date . ' 00:00:00';
							$send                      = $end_date . ' 23:59:59';
							$s_date_arr[ $j ]['start'] = $sstart;
							$s_date_arr[ $j ]['end']   = $send;
							$j ++;
						}
					}
				}
			}
			$event_dates = array_merge( $date_arr, $m_date_arr, $s_date_arr );
			return apply_filters( 'mep_event_dates_in_calender_free', $event_dates, $event_id );
		}
	}
	add_action( 'rest_api_init', 'mep_event_cunstom_fields_to_rest_init' );
	if ( ! function_exists( 'mep_event_cunstom_fields_to_rest_init' ) ) {
		function mep_event_cunstom_fields_to_rest_init() {
			register_rest_field( 'mep_events', 'event_informations', array(
				'get_callback' => 'mep_get_events_custom_meta_for_api',
				'schema'       => null,
			) );
		}
	}
	if ( ! function_exists( 'mep_get_events_custom_meta_for_api' ) ) {
		function mep_get_events_custom_meta_for_api( $object ) {
			$post_id                          = $object['id'];
			$post_meta                        = get_post_meta( $post_id );
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				$post_meta = mep_rest_public_event_meta( $post_meta, $post_id );
			}
			$post_image                       = get_post_thumbnail_id( $post_id );
			$image_src                        = wp_get_attachment_image_src( $post_image, 'full' );
			$post_meta["event_feature_image"] = is_array( $image_src ) ? $image_src[0] : '';
			return $post_meta;
		}
	}
	if ( ! function_exists( 'mep_rest_public_event_meta' ) ) {
		/**
		 * Event meta for the REST "event_informations" field as seen by visitors who
		 * cannot edit the event: only what the public event page itself shows.
		 *
		 * An allowlist, because the field used to return every stored value to anyone,
		 * including virtual-event join details meant for buyers, the organizer's enquiry
		 * email and the text of customer emails, and any key added later would have
		 * joined them. A site whose integration reads another key can add it through the
		 * mep_rest_public_event_meta_keys filter.
		 *
		 * @param array $meta     get_post_meta() of the event.
		 * @param int   $event_id Event id.
		 * @return array
		 */
		function mep_rest_public_event_meta( $meta, $event_id ) {
			// Core REST blanks a protected post's content; this field follows it.
			if ( post_password_required( $event_id ) ) {
				return array();
			}
			$public = array(
				'event_start_date', 'event_start_time', 'event_start_datetime',
				'event_end_date', 'event_end_time', 'event_end_datetime',
				'event_expire_datetime', 'event_upcoming_datetime',
				'mep_enable_recurring', 'mep_event_more_date', 'mep_event_no_date',
				'mep_show_end_datetime', 'mep_time_zone_display',
				'mep_location_venue', 'location_name', 'mep_org_address', 'mep_street',
				'mep_city', 'mep_state', 'mep_postcode', 'mep_country',
				'latitude', 'longitude', 'mep_sgm',
				'mep_event_type', 'mep_reg_status', 'mep_available_seat',
				'mep_event_cancelled', 'mep_event_cancel_message',
				'mep_announcement_title', 'mep_announcement_text',
				'mep_event_faq', 'mep_faq_description', 'mep_event_day',
				'mep_event_speakers_list', 'mep_speaker_title',
				'mep_gallery_images', 'mep_list_thumbnail',
				'mep_rt_event_status', 'mep_rt_event_attandence_mode',
			);
			// The event page keeps the ticket panel from visitors outside a member-only
			// event's roles, so its prices stay out of this field for them too.
			if ( MPWEM_Global_Function::user_can_register_for_event( $event_id ) ) {
				$public[] = 'mep_event_ticket_type';
				$public[] = 'mep_events_extra_prices';
			}
			$public = (array) apply_filters( 'mep_rest_public_event_meta_keys', $public, $event_id );
			return array_intersect_key( (array) $meta, array_flip( $public ) );
		}
	}
	if ( ! function_exists( 'mep_user_can_view_attendee_page' ) ) {
		/**
		 * Who may open an attendee's ticket detail page (the page QR codes link to):
		 * the buyer, an administrator or the QR check-in role. Same rule as
		 * templates/single-mep_events_attendees.php.
		 *
		 * @param int $attendee_id Attendee post id.
		 * @return bool
		 */
		function mep_user_can_view_attendee_page( $attendee_id ) {
			if ( ! is_user_logged_in() ) {
				return false;
			}
			$user    = wp_get_current_user();
			$owner   = (string) get_post_meta( $attendee_id, 'ea_user_id', true );
			$qr_role = mep_get_option( 'mep_qr_user_role', 'qr_general_attendee_sec', 'administrator' );
			return ( '' !== $owner && (int) $owner === (int) $user->ID )
				|| in_array( 'administrator', (array) $user->roles, true )
				|| in_array( $qr_role, (array) $user->roles, true );
		}
	}
	add_filter( 'redirect_canonical', 'mep_attendee_page_canonical_redirect', 10, 2 );
	if ( ! function_exists( 'mep_attendee_page_canonical_redirect' ) ) {
		/**
		 * WordPress redirects /?p=ID to the pretty permalink, whose slug is the
		 * attendee's name, before the page's own access check runs. Anyone counting
		 * ids could read attendee names from those redirects, so the canonical
		 * redirect only happens for people allowed to see the page.
		 */
		function mep_attendee_page_canonical_redirect( $redirect_url, $requested_url ) {
			if ( $redirect_url && is_singular( 'mep_events_attendees' ) && ! mep_user_can_view_attendee_page( get_queried_object_id() ) ) {
				return false;
			}
			return $redirect_url;
		}
	}
	add_filter( 'register_post_type_args', 'mep_attendee_post_type_args', 10, 2 );
	if ( ! function_exists( 'mep_attendee_post_type_args' ) ) {
		/**
		 * Attendees are personal data, whichever add-on registers their post type
		 * (PRO, or the standalone Form Builder add-on, which registered it with
		 * 'public' => true). A public post type is listed by WordPress and SEO-plugin
		 * sitemaps, and attendee slugs are attendee names. The type is never public;
		 * the admin screens (show_ui) and the ticket page that QR codes link to
		 * (publicly_queryable, access-checked by its template) keep the value
		 * 'public' used to give them.
		 *
		 * @param array  $args      Post type arguments.
		 * @param string $post_type Post type key.
		 * @return array
		 */
		function mep_attendee_post_type_args( $args, $post_type ) {
			if ( 'mep_events_attendees' !== $post_type || ! is_array( $args ) ) {
				return $args;
			}
			$was_public = ! empty( $args['public'] );
			foreach ( array( 'show_ui', 'publicly_queryable' ) as $key ) {
				if ( ! isset( $args[ $key ] ) ) {
					$args[ $key ] = $was_public;
				}
			}
			$args['public']              = false;
			$args['show_in_nav_menus']   = false;
			$args['exclude_from_search'] = true;
			return $args;
		}
	}
	add_action( 'pre_get_posts', 'mep_attendee_block_public_queries' );
	if ( ! function_exists( 'mep_attendee_block_public_queries' ) ) {
		/**
		 * The only front-end view of an attendee is its ticket page, whose template
		 * checks who is asking. Because the type is publicly queryable, the main
		 * query also served attendee lists (?post_type=mep_events_attendees, with
		 * paging and search), RSS feeds and embeds (/embed/, ?embed=true by id) to
		 * anyone, and none of those go through that template. They list attendee
		 * names, so they find nothing and answer 404.
		 *
		 * @param WP_Query $query Query being prepared.
		 */
		function mep_attendee_block_public_queries( $query ) {
			if ( is_admin() || ! $query->is_main_query() ) {
				return;
			}
			if ( ! in_array( 'mep_events_attendees', (array) $query->get( 'post_type' ), true ) ) {
				return;
			}
			if ( $query->is_singular() && ! $query->is_embed() && ! $query->is_feed() && ! $query->is_trackback() ) {
				return;
			}
			// 'p' wins over post__in in WP_Query, so clear it too (?p=ID&embed=true).
			$query->set( 'p', 0 );
			$query->set( 'post__in', array( 0 ) );
			$query->set( 'mep_attendee_blocked', 1 );
		}
	}
	add_filter( 'pre_handle_404', 'mep_attendee_blocked_query_404', 10, 2 );
	if ( ! function_exists( 'mep_attendee_blocked_query_404' ) ) {
		/**
		 * Lists, searches and feeds that find nothing still answer 200; a refused
		 * attendee query answers 404.
		 *
		 * @param bool     $preempt  Whether another callback already handled the 404.
		 * @param WP_Query $wp_query Main query.
		 * @return bool
		 */
		function mep_attendee_blocked_query_404( $preempt, $wp_query ) {
			if ( $preempt || ! $wp_query instanceof WP_Query || ! $wp_query->get( 'mep_attendee_blocked' ) ) {
				return $preempt;
			}
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return true;
		}
	}
	add_filter( 'wp_insert_post_data', 'mep_attendee_neutral_slug', 10, 3 );
	if ( ! function_exists( 'mep_attendee_neutral_slug' ) ) {
		/**
		 * Attendee posts are titled with the attendee's name, so WordPress made the
		 * name the URL slug, and that URL is printed in every ticket's QR code. A new
		 * attendee gets a random slug instead. Slugs already stored are kept, so QR
		 * codes on tickets already sent keep working; a slug a caller passes is kept.
		 *
		 * @param array $data                Sanitized post data about to be saved.
		 * @param array $postarr             Sanitized post array (with the stored post merged in on updates).
		 * @param array|null $unsanitized_postarr Post array as passed by the caller (not passed before WP 5.4.1).
		 * @return array
		 */
		function mep_attendee_neutral_slug( $data, $postarr, $unsanitized_postarr = null ) {
			if ( ! isset( $data['post_type'] ) || 'mep_events_attendees' !== $data['post_type'] ) {
				return $data;
			}
			if ( ! is_array( $unsanitized_postarr ) ) {
				$unsanitized_postarr = (array) $postarr;
			}
			// WordPress gives drafts no slug until they are published; do the same.
			if ( in_array( $data['post_status'], array( 'draft', 'pending', 'auto-draft' ), true ) ) {
				return $data;
			}
			if ( isset( $unsanitized_postarr['post_name'] ) && '' !== (string) $unsanitized_postarr['post_name'] ) {
				return $data;
			}
			$post_id           = ! empty( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
			$slug              = sanitize_title( 'ticket-' . strtolower( wp_generate_password( 12, false, false ) ) );
			$data['post_name'] = wp_unique_post_slug( $slug, $post_id, $data['post_status'], 'mep_events_attendees', 0 );
			return $data;
		}
	}
	if ( ! function_exists( 'mep_elementor_get_tax_term' ) ) {
		function mep_elementor_get_tax_term( $tax ) {
			$terms = get_terms( array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
			) );
			$list  = array( '0' => __( 'Show All', 'mage-eventpress' ) );
			foreach ( $terms as $_term ) {
				$list[ $_term->term_id ] = $_term->name;
			}
			return $list;
		}
	}
	if ( ! function_exists( 'mep_get_price_excluding_tax' ) ) {
		function mep_get_price_excluding_tax( $event, $price, $args = array() ) {
			$args     = wp_parse_args(
				$args,
				array(
					'qty'   => '',
					'price' => '',
				)
			);
			$_product = get_post_meta( $event, 'link_wc_product', true ) ? get_post_meta( $event, 'link_wc_product', true ) : $event;
			$qty      = '' !== $args['qty'] ? max( 0.0, (float) $args['qty'] ) : 1;
			$product  = wc_get_product( $_product );
			if ( '' === $price ) {
				return '';
			} elseif ( empty( $qty ) ) {
				return 0.0;
			}
			$line_price = MPWEM_Global_Function::decimal_price( $price ) * (float) $qty;
			if ( $product && is_object( $product ) && method_exists( $product, 'is_taxable' ) ) {
				if ( $product->is_taxable() && wc_prices_include_tax() ) {
					$tax_rates      = WC_Tax::get_rates( $product->get_tax_class() );
					$base_tax_rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
					$remove_taxes   = apply_filters( 'woocommerce_adjust_non_base_location_prices', true ) ? WC_Tax::calc_tax( $line_price, $base_tax_rates, true ) : WC_Tax::calc_tax( $line_price, $tax_rates, true );
					$return_price   = $line_price - array_sum( $remove_taxes ); // Unrounded since we're dealing with tax inclusive prices. Matches logic in cart-totals class. @see adjust_non_base_location_price.
				} else {
					$return_price = $line_price;
				}
			}
			return apply_filters( 'woocommerce_get_price_excluding_tax', $return_price, $qty, $product );
		}
	}
	function mep_filter_post_name( $data, $postarr, $unsanitized_postarr ) {
		$post_id   = $postarr['ID'];
		$post_type = get_post_type( $post_id );
		if ( $post_type === 'mep_events' ) {
			$data['post_title'] = wp_kses_post( $data['post_title'] );
		}
		return $data;
	}
	add_filter( 'wp_insert_post_data', 'mep_filter_post_name', 10, 3 );
	if ( ! function_exists( 'mep_get_price_including_tax' ) ) {
		function mep_get_price_including_tax( $event, $price, $args = array() ) {
			$args     = wp_parse_args(
				$args,
				array(
					'qty'   => '',
					'price' => '',
				)
			);
			$_product = get_post_meta( $event, 'link_wc_product', true ) ? get_post_meta( $event, 'link_wc_product', true ) : $event;
			// $price = '' !== $args['price'] ? max( 0.0, (float) $args['price'] ) : $product->get_price();
			$qty            = '' !== $args['qty'] ? max( 0.0, (float) $args['qty'] ) : 1;
			$product        = wc_get_product( $_product );
			$tax_with_price = get_option( 'woocommerce_tax_display_shop' );
			if ( '' === $price ) {
				return '';
			} elseif ( empty( $qty ) ) {
				return 0.0;
			}
			$line_price   = MPWEM_Global_Function::decimal_price( $price ) * (float) $qty;
			$return_price = $line_price;
			if ( $product && is_object( $product ) && method_exists( $product, 'is_taxable' ) ) {
				if ( $product->is_taxable() ) {
					if ( ! wc_prices_include_tax() ) {
						$tax_rates = WC_Tax::get_rates( $product->get_tax_class() );
						$taxes     = WC_Tax::calc_tax( $line_price, $tax_rates, false );
						// print_r($tax_rates);
						if ( 'yes' === get_option( 'woocommerce_tax_round_at_subtotal' ) ) {
							$taxes_total = array_sum( $taxes );
						} else {
							$taxes_total = array_sum( array_map( 'wc_round_tax_total', $taxes ) );
						}
						$return_price = $tax_with_price == 'excl' ? round( $line_price, wc_get_price_decimals() ) : round( $line_price + $taxes_total, wc_get_price_decimals() );
					} else {
						$tax_rates      = WC_Tax::get_rates( $product->get_tax_class() );
						$base_tax_rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
						/**
						 * If the customer is excempt from VAT, remove the taxes here.
						 * Either remove the base or the user taxes depending on woocommerce_adjust_non_base_location_prices setting.
						 */
						if ( ! empty( WC()->customer ) && WC()->customer->get_is_vat_exempt() ) { // @codingStandardsIgnoreLine.
							$remove_taxes = apply_filters( 'woocommerce_adjust_non_base_location_prices', true ) ? WC_Tax::calc_tax( $line_price, $base_tax_rates, true ) : WC_Tax::calc_tax( $line_price, $tax_rates, true );
							if ( 'yes' === get_option( 'woocommerce_tax_round_at_subtotal' ) ) {
								$remove_taxes_total = array_sum( $remove_taxes );
							} else {
								$remove_taxes_total = array_sum( array_map( 'wc_round_tax_total', $remove_taxes ) );
							}
							// $return_price = round( $line_price, wc_get_price_decimals() );
							$return_price = round( $line_price - $remove_taxes_total, wc_get_price_decimals() );
							/**
							 * The woocommerce_adjust_non_base_location_prices filter can stop base taxes being taken off when dealing with out of base locations.
							 * e.g. If a product costs 10 including tax, all users will pay 10 regardless of location and taxes.
							 * This feature is experimental @since 2.4.7 and may change in the future. Use at your risk.
							 */
						} else {
							$base_taxes   = WC_Tax::calc_tax( $line_price, $base_tax_rates, true );
							$modded_taxes = WC_Tax::calc_tax( $line_price - array_sum( $base_taxes ), $tax_rates, false );
							if ( 'yes' === get_option( 'woocommerce_tax_round_at_subtotal' ) ) {
								$base_taxes_total   = array_sum( $base_taxes );
								$modded_taxes_total = array_sum( $modded_taxes );
							} else {
								$base_taxes_total   = array_sum( array_map( 'wc_round_tax_total', $base_taxes ) );
								$modded_taxes_total = array_sum( array_map( 'wc_round_tax_total', $modded_taxes ) );
							}
							$return_price = $tax_with_price == 'excl' ? round( $line_price - $base_taxes_total, wc_get_price_decimals() ) : round( $line_price - $base_taxes_total + $modded_taxes_total, wc_get_price_decimals() );
						}
					}
				}
			}
			// return 0;
			return apply_filters( 'woocommerce_get_price_including_tax', $return_price, $qty, $product );
		}
	}
	if ( ! function_exists( 'mep_get_list_thumbnail' ) ) {
		function mep_get_list_thumbnail( $event_id ) {
			$thumbnail_id = get_post_meta( $event_id, 'mep_list_thumbnail', true ) ? get_post_meta( $event_id, 'mep_list_thumbnail', true ) : 0;
			if ( $thumbnail_id > 0 ) {
				$thumbnail = wp_get_attachment_image_src( $thumbnail_id, 'full' );
				?>
                <img src="<?php echo esc_url( $thumbnail[0] ); ?>" class="attachment-full size-full wp-post-image" alt="<?php echo get_the_title( $event_id ); ?>"/>
				<?php
			} else {
				echo get_the_post_thumbnail( $event_id, 'full' );
			}
		}
	}
	// For hybrid events, suppress the confirmation email when every purchased ticket
	// is In Person (Physical) — those buyers only need the PDF ticket, not a blank email.
	add_filter( 'mep_should_send_confirmation_email', 'mep_hybrid_suppress_inperson_email', 10, 4 );
	if ( ! function_exists( 'mep_hybrid_suppress_inperson_email' ) ) {
		function mep_hybrid_suppress_inperson_email( $should_send, $event_id, $order_id, $event_ticket_info_arr ) {
			if ( ! $should_send ) {
				return false; // Already suppressed upstream.
			}

			$event_type = get_post_meta( $event_id, 'mep_event_type', true ) ?: 'offline';
			if ( $event_type !== 'hybrid' ) {
				return $should_send; // Non-hybrid — no change.
			}

			// Build mode map: plain ticket name → mode.
			$ticket_types = get_post_meta( $event_id, 'mep_event_ticket_type', true );
			$mode_map     = [];
			if ( is_array( $ticket_types ) ) {
				foreach ( $ticket_types as $t ) {
					if ( ! empty( $t['option_name_t'] ) ) {
						$mode_map[ $t['option_name_t'] ] = isset( $t['option_ticket_mode_t'] ) ? $t['option_ticket_mode_t'] : 'inperson';
					}
				}
			}

			// If any ticket in this purchase has mode 'online', send the email
			// (virtual content will be appended by mep_virtual_join_info_event_email_text).
			if ( is_array( $event_ticket_info_arr ) ) {
				foreach ( $event_ticket_info_arr as $ticket ) {
					$name = isset( $ticket['ticket_name'] ) ? (string) $ticket['ticket_name'] : '';
					if ( $name && isset( $mode_map[ $name ] ) && $mode_map[ $name ] === 'online' ) {
						return $should_send; // Has at least one online ticket — send email.
					}
				}
			}

			// All tickets are In Person for a hybrid event — suppress the email.
			return false;
		}
	}

	if ( ! function_exists( 'mep_event_virtual_access_allowed' ) ) {
		/**
		 * Whether a booking may receive the event's virtual access details.
		 *
		 * Online events always qualify and in-person events never do. A hybrid event
		 * qualifies only when one of the booked tickets is an Online ticket, the same
		 * rule the confirmation email uses to append the details. When the tickets are
		 * unknown (previews, test sends) a hybrid event qualifies.
		 *
		 * A member-only event additionally requires the booking to pass
		 * mep_virtual_booking_meets_member_rule().
		 *
		 * @param int        $event_id     Event post ID.
		 * @param array      $ticket_names Booked ticket names (option_name_t values).
		 * @param array|null $booking      array( 'order_id' => int, 'attendee_id' => int ), or null when unknown.
		 * @return bool
		 */
		function mep_event_virtual_access_allowed( $event_id, $ticket_names = array(), $booking = null ) {
			$event_type = get_post_meta( $event_id, 'mep_event_type', true ) ?: 'offline';
			if ( 'online' !== $event_type && 'hybrid' !== $event_type ) {
				return false;
			}
			if ( ! mep_virtual_booking_meets_member_rule( $event_id, $booking ) ) {
				return false;
			}
			if ( 'online' === $event_type ) {
				return true;
			}
			$ticket_names = array_filter( array_map( 'strval', (array) $ticket_names ), 'strlen' );
			if ( empty( $ticket_names ) ) {
				return true;
			}
			$ticket_types = get_post_meta( $event_id, 'mep_event_ticket_type', true );
			if ( is_array( $ticket_types ) ) {
				foreach ( $ticket_types as $t ) {
					if ( ! empty( $t['option_name_t'] ) && in_array( (string) $t['option_name_t'], $ticket_names, true ) && isset( $t['option_ticket_mode_t'] ) && 'online' === $t['option_ticket_mode_t'] ) {
						return true;
					}
				}
			}

			return false;
		}
	}

	if ( ! function_exists( 'mep_virtual_booking_meets_member_rule' ) ) {
		/**
		 * Whether a booking may receive a member-only event's virtual access details.
		 *
		 * Booking is gated by MPWEM_Global_Function::user_can_register_for_event(), but
		 * the join details are sent later (confirmation, PDF and reminder emails, My
		 * Account), so each delivery re-checks the user who made the booking: the
		 * attendee's ea_user_id, else the order customer. An order staff created in the
		 * WooCommerce admin qualifies, as staff booked it on purpose. With no booking
		 * context (previews, test sends) only a user who can edit the event qualifies.
		 *
		 * @param int        $event_id Event post ID.
		 * @param array|null $booking  array( 'order_id' => int, 'attendee_id' => int ), or null when unknown.
		 * @return bool
		 */
		function mep_virtual_booking_meets_member_rule( $event_id, $booking = null ) {
			$member_type = get_post_meta( $event_id, 'mep_member_only_event', true );
			if ( ! $member_type || 'for_all' === $member_type ) {
				return true;
			}
			$booking     = is_array( $booking ) ? $booking : array();
			$order_id    = isset( $booking['order_id'] ) ? absint( $booking['order_id'] ) : 0;
			$attendee_id = isset( $booking['attendee_id'] ) ? absint( $booking['attendee_id'] ) : 0;
			// Only an attendee record of this event says who booked it.
			if ( $attendee_id && ( ! in_array( get_post_type( $attendee_id ), array( 'mep_events_attendees', 'mep_rsvp_responses' ), true ) || (int) get_post_meta( $attendee_id, 'ea_event_id', true ) !== (int) $event_id ) ) {
				$attendee_id = 0;
			}
			if ( $attendee_id && ! $order_id ) {
				$order_id = absint( get_post_meta( $attendee_id, 'ea_order_id', true ) );
			} elseif ( ! $attendee_id && $order_id ) {
				// Native checkout bookings are not WooCommerce orders; their attendee knows the user.
				$found       = get_posts( array(
					'post_type'      => array( 'mep_events_attendees', 'mep_rsvp_responses' ),
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array(
						array( 'key' => 'ea_order_id', 'value' => $order_id ),
						array( 'key' => 'ea_event_id', 'value' => $event_id ),
					),
				) );
				$attendee_id = $found ? (int) $found[0] : 0;
			}
			$order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			if ( $order instanceof WC_Order && 'admin' === $order->get_created_via() ) {
				$allowed = true;
			} elseif ( $attendee_id ) {
				$allowed = MPWEM_Global_Function::user_can_register_for_event( $event_id, (int) get_post_meta( $attendee_id, 'ea_user_id', true ) );
			} elseif ( $order instanceof WC_Order ) {
				$allowed = MPWEM_Global_Function::user_can_register_for_event( $event_id, (int) $order->get_customer_id() );
			} else {
				$allowed = current_user_can( 'edit_post', $event_id );
			}

			return (bool) apply_filters( 'mep_virtual_booking_meets_member_rule', $allowed, $event_id, $booking );
		}
	}

	if ( ! function_exists( 'mep_get_virtual_email_tags' ) ) {
		/**
		 * Values for the {virtual_link} and {virtual_details} email placeholders.
		 *
		 * {virtual_link} is the bare join URL from the "Virtual event link" field, so it
		 * can be used as plain text or inside href="". {virtual_details} is the rich
		 * "Virtual event details" content. Both are empty when the booking may not
		 * receive them (see mep_event_virtual_access_allowed()).
		 *
		 * @param int        $event_id     Event post ID.
		 * @param array      $ticket_names Booked ticket names, when known.
		 * @param array|null $booking      array( 'order_id' => int, 'attendee_id' => int ), when known.
		 * @return array Placeholder => value.
		 */
		function mep_get_virtual_email_tags( $event_id, $ticket_names = array(), $booking = null ) {
			$tags = array(
				'{virtual_link}'    => '',
				'{virtual_details}' => '',
			);
			if ( $event_id > 0 && mep_event_virtual_access_allowed( $event_id, $ticket_names, $booking ) ) {
				$tags['{virtual_link}']    = esc_url( (string) get_post_meta( $event_id, 'mep_event_virtual_link', true ) );
				$tags['{virtual_details}'] = wp_kses_post( html_entity_decode( (string) get_post_meta( $event_id, 'mp_event_virtual_type_des', true ) ) );
			}

			return apply_filters( 'mep_virtual_email_tags', $tags, $event_id, $ticket_names, $booking );
		}
	}

	if ( ! function_exists( 'mep_calendar_occurrence_start' ) ) {
		/**
		 * Booked occurrence start as 'Y-m-d H:i' (site time), or '' when unusable.
		 * A date without a time gets the event's start time instead of midnight.
		 */
		function mep_calendar_occurrence_start( $event_id, $start ) {
			$start = trim( (string) $start );
			if ( '' === $start ) {
				return '';
			}
			if ( false === strpos( $start, ':' ) ) {
				$start = trim( $start . ' ' . get_post_meta( $event_id, 'event_start_time', true ) );
			}
			$start_ts = strtotime( $start );

			return $start_ts ? date( 'Y-m-d H:i', $start_ts ) : '';
		}
	}

	if ( ! function_exists( 'mep_get_event_occurrence_end' ) ) {
		/**
		 * End of the occurrence starting at $start ('Y-m-d H:i', site time).
		 *
		 * The main date row and each extra date row keep their own end. A repeated
		 * (everyday) event stores the last day of the series as its end date, so its
		 * occurrences - and anything else unmatched - keep the first row's length of
		 * day instead. Falls back to one hour.
		 */
		function mep_get_event_occurrence_end( $event_id, $start ) {
			$start_ts = strtotime( (string) $start );
			if ( ! $start_ts ) {
				return '';
			}
			$rows = array(
				array(
					get_post_meta( $event_id, 'event_start_date', true ),
					get_post_meta( $event_id, 'event_start_time', true ),
					get_post_meta( $event_id, 'event_end_date', true ),
					get_post_meta( $event_id, 'event_end_time', true ),
				),
			);
			$more = get_post_meta( $event_id, 'mep_event_more_date', true );
			foreach ( is_array( $more ) ? $more : array() as $row ) {
				if ( is_array( $row ) ) {
					$rows[] = array(
						isset( $row['event_more_start_date'] ) ? $row['event_more_start_date'] : '',
						isset( $row['event_more_start_time'] ) ? $row['event_more_start_time'] : '',
						isset( $row['event_more_end_date'] ) ? $row['event_more_end_date'] : '',
						isset( $row['event_more_end_time'] ) ? $row['event_more_end_time'] : '',
					);
				}
			}
			if ( 'everyday' !== get_post_meta( $event_id, 'mep_enable_recurring', true ) ) {
				foreach ( $rows as $row ) {
					$row_start = strtotime( trim( $row[0] . ' ' . $row[1] ) );
					$row_end   = strtotime( trim( $row[2] . ' ' . $row[3] ) );
					if ( $row_start && $row_end > $row_start && date( 'Y-m-d H:i', $row_start ) === date( 'Y-m-d H:i', $start_ts ) ) {
						return date( 'Y-m-d H:i', $row_end );
					}
				}
			}
			$length = 0;
			if ( $rows[0][1] && $rows[0][3] ) {
				$length = strtotime( '2000-01-01 ' . $rows[0][3] ) - strtotime( '2000-01-01 ' . $rows[0][1] );
				if ( $length < 0 ) {
					$length += DAY_IN_SECONDS; // Runs past midnight.
				}
			}

			return date( 'Y-m-d H:i', $start_ts + ( $length > 0 ? $length : HOUR_IN_SECONDS ) );
		}
	}

	if ( ! function_exists( 'mep_get_calendar_event_data' ) ) {
		/**
		 * Calendar entry for one occurrence: title, site-time and UTC start/end,
		 * location and description lines.
		 *
		 * @param int    $event_id     Event post ID.
		 * @param string $start        Occurrence start (any strtotime() format).
		 * @param bool   $with_virtual Include the join link; only for bookings allowed to see it.
		 * @return array Empty when the event or the start is unusable.
		 */
		function mep_get_calendar_event_data( $event_id, $start, $with_virtual = false ) {
			$event = get_post( $event_id );
			$start = $event ? mep_calendar_occurrence_start( $event_id, $start ) : '';
			if ( ! $event || 'mep_events' !== $event->post_type || '' === $start ) {
				return array();
			}
			$end        = mep_get_event_occurrence_end( $event_id, $start );
			$event_type = get_post_meta( $event_id, 'mep_event_type', true ) ?: 'offline';
			$link       = $with_virtual ? esc_url_raw( (string) get_post_meta( $event_id, 'mep_event_virtual_link', true ) ) : '';
			$location   = '';
			if ( 'online' !== $event_type && class_exists( 'MPWEM_Functions' ) ) {
				$location = implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', (array) MPWEM_Functions::get_location( $event_id ) ) ) ) );
			}
			if ( '' === $location && $link ) {
				$location = $link;
			}
			$lines = array_filter( array(
				wp_trim_words( wp_strip_all_tags( strip_shortcodes( $event->post_content ) ), 40 ),
				get_permalink( $event ),
				$link ? sprintf( /* translators: %s: join URL */ __( 'Join online: %s', 'mage-eventpress' ), $link ) : '',
			) );

			return apply_filters( 'mep_calendar_event_data', array(
				'title'       => html_entity_decode( get_the_title( $event ), ENT_QUOTES, 'UTF-8' ),
				'start'       => $start,
				'end'         => $end,
				'start_utc'   => get_gmt_from_date( $start . ':00', 'Ymd\THis\Z' ),
				'end_utc'     => get_gmt_from_date( $end . ':00', 'Ymd\THis\Z' ),
				'location'    => $location,
				'description' => array_values( $lines ),
				'url'         => get_permalink( $event ),
			), $event_id, $start, $with_virtual );
		}
	}

	if ( ! function_exists( 'mep_event_ics_signature' ) ) {
		/** Signs an .ics link so it cannot be pointed at another event, date or access level. */
		function mep_event_ics_signature( $event_id, $start, $with_virtual ) {
			return substr( hash_hmac( 'sha256', 'mep_ics|' . (int) $event_id . '|' . $start . '|' . ( $with_virtual ? 1 : 0 ), wp_salt( 'auth' ) ), 0, 20 );
		}
	}

	if ( ! function_exists( 'mep_get_event_ics_url' ) ) {
		/**
		 * Signed download URL of an .ics file for one occurrence, served by this site
		 * (Apple Calendar, Outlook and any other calendar app). Works with plain and
		 * pretty permalinks.
		 *
		 * @param int    $event_id     Event post ID.
		 * @param string $start        Occurrence start.
		 * @param bool   $with_virtual Include the join link; only for bookings allowed to see it.
		 * @param bool   $all_sessions One file with every session of a multi-date Single Event
		 *                             (see MPWEM_Functions::get_calendar_occurrences()).
		 */
		function mep_get_event_ics_url( $event_id, $start, $with_virtual = false, $all_sessions = false ) {
			$start = mep_calendar_occurrence_start( $event_id, $start );
			if ( (int) $event_id <= 0 || '' === $start ) {
				return '';
			}
			$args = array(
				'mep_ics' => (int) $event_id,
				'start'   => date( 'YmdHi', strtotime( $start ) ),
			);
			if ( $with_virtual ) {
				$args['v'] = 1;
			}
			if ( $all_sessions ) {
				$args['all'] = 1;
			}
			// The all-sessions flag is signed too; links signed before it existed stay valid.
			$args['key'] = mep_event_ics_signature( $args['mep_ics'], $args['start'] . ( $all_sessions ? '|all' : '' ), $with_virtual );

			return add_query_arg( $args, home_url( '/' ) );
		}
	}

	if ( ! function_exists( 'mep_get_event_calendar_links' ) ) {
		/**
		 * Google, Yahoo and Outlook.com "add event" URLs for one occurrence, with the
		 * times in UTC so the entry lands at the right hour in any calendar time zone.
		 * Each of these services adds a single event per link.
		 *
		 * @param int    $event_id     Event post ID.
		 * @param string $start        Occurrence start.
		 * @param bool   $with_virtual Include the join link; only for bookings allowed to see it.
		 * @return array{google?: string, yahoo?: string, outlook?: string} Empty when the event or start is unusable.
		 */
		function mep_get_event_calendar_links( $event_id, $start, $with_virtual = false ) {
			$data = mep_get_calendar_event_data( $event_id, $start, $with_virtual );
			if ( empty( $data ) ) {
				return array();
			}
			// esc_url() strips encoded line breaks, so the lines are joined by spaces.
			$details = implode( ' ', $data['description'] );
			$iso     = static function ( $date_time ) {
				return get_gmt_from_date( $date_time . ':00', 'Y-m-d\TH:i:s\Z' );
			};

			return array(
				'google'  => 'https://calendar.google.com/calendar/render?' . http_build_query( array(
					'action'   => 'TEMPLATE',
					'text'     => $data['title'],
					'dates'    => $data['start_utc'] . '/' . $data['end_utc'],
					'details'  => $details,
					'location' => $data['location'],
				), '', '&', PHP_QUERY_RFC3986 ),
				'yahoo'   => 'https://calendar.yahoo.com/?' . http_build_query( array(
					'v'      => '60',
					'view'   => 'd',
					'type'   => '20',
					'title'  => $data['title'],
					'st'     => $data['start_utc'],
					'et'     => $data['end_utc'],
					'desc'   => $details,
					'in_loc' => $data['location'],
				), '', '&', PHP_QUERY_RFC3986 ),
				'outlook' => 'https://outlook.live.com/owa/?' . http_build_query( array(
					'path'     => '/calendar/action/compose',
					'rru'      => 'addevent',
					'startdt'  => $iso( $data['start'] ),
					'enddt'    => $iso( $data['end'] ),
					'subject'  => $data['title'],
					'body'     => $details,
					'location' => $data['location'],
				), '', '&', PHP_QUERY_RFC3986 ),
			);
		}
	}

	if ( ! function_exists( 'mep_get_event_google_subscribe_url' ) ) {
		/**
		 * One-click Google Calendar link for every session of a multi-date Single Event.
		 *
		 * Google's "add event" link holds one event, and its repeat option gives every date
		 * the first session's length. Subscribing to the all-sessions .ics instead adds a
		 * small calendar, named after the event, with each session at its own time.
		 * Google refreshes subscribed calendars on its own schedule.
		 *
		 * @param int    $event_id Event post ID.
		 * @param string $start    First session start (signs the feed link).
		 * @return string '' when the event or start is unusable.
		 */
		function mep_get_event_google_subscribe_url( $event_id, $start ) {
			$feed = mep_get_event_ics_url( $event_id, $start, false, true );
			if ( '' === $feed ) {
				return '';
			}
			$feed = preg_replace( '#^https?://#i', 'webcal://', add_query_arg( 'feed', 1, $feed ) );

			return 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $feed );
		}
	}

	if ( ! function_exists( 'mep_get_event_google_calendar_url' ) ) {
		/** Google Calendar "add event" URL for one occurrence, with the times in UTC. */
		function mep_get_event_google_calendar_url( $event_id, $start, $with_virtual = false ) {
			$links = mep_get_event_calendar_links( $event_id, $start, $with_virtual );

			return isset( $links['google'] ) ? $links['google'] : '';
		}
	}

	if ( ! function_exists( 'mep_get_calendar_email_tags' ) ) {
		/**
		 * Values for the {calendar_ics_url} and {google_calendar_url} email placeholders,
		 * for the booked occurrence. The join link is included only for bookings that
		 * may see it (see mep_event_virtual_access_allowed()).
		 *
		 * @param int    $event_id     Event post ID.
		 * @param string $start        Booked occurrence start.
		 * @param array  $ticket_names Booked ticket names, when known.
		 * @param array|null $booking  array( 'order_id' => int, 'attendee_id' => int ), when known.
		 * @return array Placeholder => value.
		 */
		function mep_get_calendar_email_tags( $event_id, $start, $ticket_names = array(), $booking = null ) {
			$tags = array(
				'{calendar_ics_url}'    => '',
				'{google_calendar_url}' => '',
			);
			if ( $event_id > 0 && '' !== trim( (string) $start ) ) {
				$with_virtual                  = mep_event_virtual_access_allowed( $event_id, $ticket_names, $booking ) && '' !== (string) get_post_meta( $event_id, 'mep_event_virtual_link', true );
				$tags['{calendar_ics_url}']    = esc_url( mep_get_event_ics_url( $event_id, $start, $with_virtual ) );
				$tags['{google_calendar_url}'] = esc_url( mep_get_event_google_calendar_url( $event_id, $start, $with_virtual ) );
			}

			return apply_filters( 'mep_calendar_email_tags', $tags, $event_id, $start, $ticket_names, $booking );
		}
	}

	if ( ! function_exists( 'mep_ics_text' ) ) {
		/** RFC 5545 TEXT value: plain text with \ ; , and line breaks escaped. */
		function mep_ics_text( $text ) {
			$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );

			return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );
		}
	}

	if ( ! function_exists( 'mep_ics_line' ) ) {
		/** One content line folded at 75 octets without splitting a UTF-8 character. */
		function mep_ics_line( $line ) {
			$out   = '';
			$limit = 75;
			while ( strlen( $line ) > $limit ) {
				$chunk = function_exists( 'mb_strcut' ) ? mb_strcut( $line, 0, $limit, 'UTF-8' ) : substr( $line, 0, $limit );
				$out  .= $chunk . "\r\n ";
				$line  = substr( $line, strlen( $chunk ) );
				$limit = 74; // The leading space of a continuation line counts.
			}

			return $out . $line . "\r\n";
		}
	}

	if ( ! function_exists( 'mep_get_event_ics_content' ) ) {
		/**
		 * iCalendar file with one VEVENT per occurrence start.
		 *
		 * @param int      $event_id      Event post ID.
		 * @param string[] $starts        Occurrence starts.
		 * @param bool     $with_virtual  Include the join link; only for bookings allowed to see it.
		 * @param string   $calendar_name Name for a subscribed calendar (Google "all dates" link);
		 *                                '' for a plain download.
		 * @return string '' when none of the starts is usable.
		 */
		function mep_get_event_ics_content( $event_id, $starts, $with_virtual = false, $calendar_name = '' ) {
			$entries = array();
			foreach ( (array) $starts as $session_start ) {
				$data = mep_get_calendar_event_data( $event_id, $session_start, $with_virtual );
				if ( ! empty( $data ) ) {
					$entries[] = $data;
				}
			}
			if ( empty( $entries ) ) {
				return '';
			}
			$host  = wp_parse_url( home_url(), PHP_URL_HOST );
			$stamp = gmdate( 'Ymd\THis\Z' );
			$ics   = mep_ics_line( 'BEGIN:VCALENDAR' )
				. mep_ics_line( 'VERSION:2.0' )
				. mep_ics_line( 'PRODID:-//' . mep_ics_text( get_bloginfo( 'name' ) ) . '//Event Booking Manager//EN' )
				. mep_ics_line( 'CALSCALE:GREGORIAN' )
				. mep_ics_line( 'METHOD:PUBLISH' );
			if ( '' !== $calendar_name ) {
				// Subscribed calendars show this name instead of the feed URL.
				$ics .= mep_ics_line( 'X-WR-CALNAME:' . mep_ics_text( $calendar_name ) )
					. mep_ics_line( 'REFRESH-INTERVAL;VALUE=DURATION:PT12H' )
					. mep_ics_line( 'X-PUBLISHED-TTL:PT12H' );
			}
			foreach ( $entries as $data ) {
				// Same UID as the one-session link for that start, so importing both updates rather than duplicates.
				$ics .= mep_ics_line( 'BEGIN:VEVENT' )
					. mep_ics_line( 'UID:mep-' . (int) $event_id . '-' . date( 'YmdHi', strtotime( $data['start'] ) ) . '@' . $host )
					. mep_ics_line( 'DTSTAMP:' . $stamp )
					. mep_ics_line( 'DTSTART:' . $data['start_utc'] )
					. mep_ics_line( 'DTEND:' . $data['end_utc'] )
					. mep_ics_line( 'SUMMARY:' . mep_ics_text( $data['title'] ) )
					. mep_ics_line( 'DESCRIPTION:' . mep_ics_text( implode( "\n\n", $data['description'] ) ) )
					. ( '' !== $data['location'] ? mep_ics_line( 'LOCATION:' . mep_ics_text( $data['location'] ) ) : '' )
					. mep_ics_line( 'URL:' . esc_url_raw( $data['url'] ) )
					. mep_ics_line( 'END:VEVENT' );
			}

			return $ics . mep_ics_line( 'END:VCALENDAR' );
		}
	}

	add_action( 'template_redirect', 'mep_maybe_serve_event_ics', 1 );
	if ( ! function_exists( 'mep_maybe_serve_event_ics' ) ) {
		/** Serves the .ics file behind mep_get_event_ics_url(). */
		function mep_maybe_serve_event_ics() {
			if ( ! isset( $_GET['mep_ics'], $_GET['start'], $_GET['key'] ) ) {
				return;
			}
			$event_id     = absint( $_GET['mep_ics'] );
			$start        = preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_GET['start'] ) );
			$with_virtual = ! empty( $_GET['v'] );
			$all_sessions = ! empty( $_GET['all'] );
			$key          = (string) wp_unslash( $_GET['key'] );
			$start_dt     = 12 === strlen( $start ) ? DateTime::createFromFormat( 'YmdHi', $start ) : false;
			if ( ! $start_dt || ! hash_equals( mep_event_ics_signature( $event_id, $start . ( $all_sessions ? '|all' : '' ), $with_virtual ), $key ) ) {
				wp_die( esc_html__( 'This calendar link is not valid.', 'mage-eventpress' ), '', array( 'response' => 403 ) );
			}
			// The signature proves the link came from one of this site's emails, so a
			// private event still works; a deleted one does not.
			$event  = get_post( $event_id );
			$usable = $event && ! in_array( $event->post_status, array( 'trash', 'auto-draft' ), true );
			$starts = array( $start_dt->format( 'Y-m-d H:i' ) );
			if ( $usable && $all_sessions && class_exists( 'MPWEM_Functions' ) ) {
				// Every session of a multi-date Single Event, read now so later edits are honoured.
				$sessions = wp_list_pluck( MPWEM_Functions::get_calendar_occurrences( $event_id ), 'start' );
				if ( count( $sessions ) > 1 ) {
					$starts = $sessions;
				}
			}
			// feed=1 (Google "all dates" subscription) only names the calendar, so it is not signed.
			$calendar_name = $usable && $all_sessions && ! empty( $_GET['feed'] ) ? html_entity_decode( get_the_title( $event ), ENT_QUOTES, 'UTF-8' ) : '';
			$ics           = $usable ? mep_get_event_ics_content( $event_id, $starts, $with_virtual, $calendar_name ) : '';
			if ( '' === $ics ) {
				wp_die( esc_html__( 'This event is no longer available.', 'mage-eventpress' ), '', array( 'response' => 404 ) );
			}
			$filename = sanitize_file_name( ( $event->post_name ? $event->post_name : 'event' ) . '-' . $start_dt->format( 'Y-m-d' ) . '.ics' );
			nocache_headers();
			header( 'Content-Type: text/calendar; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar body, escaped per RFC 5545 above.
			exit;
		}
	}

	add_filter( 'mep_event_confirmation_text', 'mep_virtual_join_info_event_email_text', 10, 5 );
	if ( ! function_exists( 'mep_virtual_join_info_event_email_text' ) ) {
		function mep_virtual_join_info_event_email_text( $content, $event_id, $order_id, $event_ticket_info_arr = [], $attendee_id = 0 ) {
			$event_type    = get_post_meta( $event_id, 'mep_event_type', true ) ?: 'offline';
			$email_content = get_post_meta( $event_id, 'mp_event_virtual_type_des', true ) ?: '';

			// A member-only event's details go only to a booking made by an allowed member.
			if ( ! mep_virtual_booking_meets_member_rule( $event_id, array( 'order_id' => $order_id, 'attendee_id' => $attendee_id ) ) ) {
				return html_entity_decode( $content );
			}

			// Fully online event: always include virtual details.
			if ( $event_type === 'online' ) {
				return html_entity_decode( $content . '<br/>' . html_entity_decode( $email_content ) );
			}

			// Hybrid event: include virtual details only when a purchased
			// ticket has option_ticket_mode_t = 'online'.
			if ( $event_type === 'hybrid' && ! empty( $event_ticket_info_arr ) && '' !== $email_content ) {
				// Build map: plain ticket name (option_name_t) → ticket mode.
				// ticket_name in _event_ticket_info equals the plain option_name_t value.
				$ticket_types = get_post_meta( $event_id, 'mep_event_ticket_type', true );
				$mode_map     = [];
				if ( is_array( $ticket_types ) ) {
					foreach ( $ticket_types as $t ) {
						if ( ! empty( $t['option_name_t'] ) ) {
							$mode_map[ $t['option_name_t'] ] = isset( $t['option_ticket_mode_t'] ) ? $t['option_ticket_mode_t'] : 'inperson';
						}
					}
				}

				$include_virtual = false;
				foreach ( $event_ticket_info_arr as $ticket ) {
					$name = isset( $ticket['ticket_name'] ) ? (string) $ticket['ticket_name'] : '';
					if ( '' === $name ) {
						continue;
					}
					if ( isset( $mode_map[ $name ] ) && $mode_map[ $name ] === 'online' ) {
						$include_virtual = true;
						break;
					}
				}

				if ( $include_virtual ) {
					$virtual_block = '<br/><hr style="margin:16px 0;border:none;border-top:1px solid #e2e8f0;">'
						. '<strong>' . esc_html__( 'Online Event Access Details', 'mage-eventpress' ) . '</strong><br/>'
						. html_entity_decode( $email_content );
					$content = $content . $virtual_block;
				}
			}

			return html_entity_decode( $content );
		}
	}
	if ( ! function_exists( 'mep_fb_get_reg_form_id' ) ) {
		function mep_fb_get_reg_form_id( $event_id ) {
			$global_reg_form   = get_post_meta( $event_id, 'mep_event_reg_form_id', true ) ? get_post_meta( $event_id, 'mep_event_reg_form_id', true ) : 'custom_form';
			$event_reg_form_id = $global_reg_form == 'custom_form' ? $event_id : $global_reg_form;
			return $event_reg_form_id;
		}
	}
	add_action( 'init', 'mep_show_product_cat_in_event' );
	if ( ! function_exists( 'mep_show_product_cat_in_event' ) ) {
		function mep_show_product_cat_in_event() {
			$pro_cat_status = mep_get_option( 'mep_show_product_cat_in_event', 'single_event_setting_sec', 'no' );
			if ( $pro_cat_status == 'yes' ) {
				register_taxonomy_for_object_type( 'product_cat', 'mep_events' );
			} else {
				return null;
			}
		}
	}
	// Attaching product_cat to mep_events lets events be assigned WooCommerce
	// product categories, but WordPress also auto-adds a "Categories" item to the
	// Events admin menu. Drop just that menu item — the taxonomy/metabox stays.
	add_action( 'admin_menu', 'mep_remove_product_cat_event_submenu', 999 );
	if ( ! function_exists( 'mep_remove_product_cat_event_submenu' ) ) {
		function mep_remove_product_cat_event_submenu() {
			global $submenu;
			$cpt    = class_exists( 'MPWEM_Functions' ) ? MPWEM_Functions::get_cpt() : 'mep_events';
			$parent = 'edit.php?post_type=' . $cpt;
			if ( empty( $submenu[ $parent ] ) ) {
				return;
			}
			foreach ( $submenu[ $parent ] as $key => $item ) {
				// $item[2] is the submenu slug; match the product_cat taxonomy page
				// regardless of & vs &amp; encoding in the slug.
				if ( isset( $item[2] ) && false !== strpos( $item[2], 'taxonomy=product_cat' ) ) {
					unset( $submenu[ $parent ][ $key ] );
				}
			}
		}
	}
	add_filter( 'wp_unique_post_slug_is_bad_hierarchical_slug', 'mep_event_prevent_slug_conflict', 10, 4 );
	add_filter( 'wp_unique_post_slug_is_bad_flat_slug', 'mep_event_prevent_slug_conflict', 10, 3 );
	if ( ! function_exists( 'mep_event_prevent_slug_conflict' ) ) {
		function mep_event_prevent_slug_conflict( $is_bad_slug, $slug, $post_type, $post_parent_id = 0 ) {
			$event_slug = sanitize_title( mep_get_option( 'mep_event_slug', 'general_setting_sec', 'events' ) );
			$event_slug = $event_slug ? $event_slug : 'events';
			$reserved_top_level_slugs = apply_filters( 'mep_event_prevent_slug_conflict_arr', array_filter( array_unique( array( $event_slug ) ) ) );
			if ( 0 === $post_parent_id && in_array( $slug, $reserved_top_level_slugs, true ) ) {
				$is_bad_slug = true;
			}
			return $is_bad_slug;
		}
	}
	if ( ! function_exists( 'mep_default_sidebar_reg' ) ) {
		function mep_default_sidebar_reg() {
			$check_sidebar_status = mep_get_option( 'mep_show_event_sidebar', 'general_setting_sec', 'disable' );
			if ( $check_sidebar_status == 'enable' ) {
				register_sidebar( array(
					'name'          => __( 'Event Manager For Woocommerce Sidebar', 'mage-eventpress' ),
					'id'            => 'mep_default_sidebar',
					'description'   => __( 'This is the Default sidebar of the Event manager for Woocommerce  template.', 'mage-eventpress' ),
					'before_widget' => '<div id="%1$s" class="mep_sidebar mep_widget_sec widget %2$s">',
					'after_widget'  => '</div>',
					'before_title'  => '<h3 class="widgettitle">',
					'after_title'   => '</h3>',
				) );
			}
		}
	}
	add_action( 'widgets_init', 'mep_default_sidebar_reg' );
	add_filter( 'mep_ticket_current_time', 'mep_add_expire_min_in_current_date', 10, 3 );
	if ( ! function_exists( 'mep_add_expire_min_in_current_date' ) ) {
		function mep_add_expire_min_in_current_date( $current_date, $event_date, $event_id ) {
			$minutes_to_add = (int) mep_get_option( 'mep_ticket_expire_time', 'general_setting_sec', 0 );
			$time           = new DateTime( $current_date );
			$time->add( new DateInterval( 'PT' . $minutes_to_add . 'M' ) );
			$current_date = $time->format( 'Y-m-d H:i' );
			return $current_date;
		}
	}
	if ( ! function_exists( 'mep_enable_big_selects_for_queries' ) ) {
		function mep_enable_big_selects_for_queries() {
			global $wpdb;
			$wpdb->query( 'SET SQL_BIG_SELECTS=1' );
		}
	}
	add_action( 'init', 'mep_enable_big_selects_for_queries' );
	if ( ! function_exists( 'mep_get_event_upcoming_date' ) ) {
		function mep_get_event_upcoming_date( $event_id ) {
			$upcoming_date = get_post_meta( $event_id, 'event_start_datetime', true ) ? get_post_meta( $event_id, 'event_start_datetime', true ) : '';
			return apply_filters( 'mep_event_upcoming_date', $upcoming_date, $event_id );
		}
	}
	if ( ! function_exists( 'mep_license_error_code' ) ) {
		function mep_license_error_code( $license_data, $item_name = 'this Plugin' ) {
			switch ( $license_data->error ) {
				case 'expired':
					$message = sprintf(
					// translators: %1$s is the license expiration date.
						__( 'Your license key expired on %1$s.', 'mage-eventpress' ),
						date_i18n( get_option( 'date_format' ), strtotime( $license_data->expires, current_time( 'timestamp' ) ) )
					);
					break;
				case 'revoked':
					$message = __( 'Your license key has been disabled.', 'mage-eventpress' );
					break;
				case 'missing':
					$message = __( 'Invalid license.', 'mage-eventpress' );
					break;
				case 'invalid':
				case 'site_inactive':
					$message = __( 'Your license is not active for this URL.', 'mage-eventpress' );
					break;
				case 'item_name_mismatch':
					$message = sprintf(
					// translators: %1$s is the item name.
						__( 'This appears to be an invalid license key for %1$s.', 'mage-eventpress' ),
						$item_name
					);
					break;
				case 'no_activations_left':
					$message = __( 'Your license key has reached its activation limit.', 'mage-eventpress' );
					break;
				default:
					$message = __( 'An error occurred, please try again.', 'mage-eventpress' );
					break;
			}
			return $message;
		}
	}
	if ( ! function_exists( 'mep_license_expire_date' ) ) {
		function mep_license_expire_date( $date ) {
			if ( empty( $date ) || $date == 'lifetime' ) {
				echo esc_html( $date );
			} else {
				if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( date( 'Y-m-d H:i', strtotime( $date ) ) ) ) {
					echo get_mep_datetime( $date, 'date-time-text' );
				} else {
					esc_html_e( 'Expired', 'mage-eventpress' );
				}
			}
		}
	}
	/***************************
	 * Functions Dev by @Ariful
	 **************************/
	if ( ! function_exists( 'mep_elementor_get_events' ) ) {
		function mep_elementor_get_events( $default ) {
			$args      = array(
				'post_type'      => 'mep_events',
				'posts_per_page' => - 1, // Fetch all posts
			);
			$list      = array( '0' => $default );
			$the_query = new WP_Query( $args );
			if ( $the_query->have_posts() ) {
				while ( $the_query->have_posts() ) {
					$the_query->the_post();
					$list[ get_the_ID() ] = get_the_title();
				}
			}
			wp_reset_postdata();
			return $list;
		}
	}
	if ( ! function_exists( 'mep_get_list_thumbnail_src' ) ) {
		function mep_get_list_thumbnail_src( $event_id, $size = 'full' ) {
			$thumbnail_id = get_post_meta( $event_id, 'mep_list_thumbnail', true ) ? get_post_meta( $event_id, 'mep_list_thumbnail', true ) : 0;
			if ( $thumbnail_id > 0 ) {
				$thumbnail = wp_get_attachment_image_src( $thumbnail_id, $size );
				echo esc_attr( is_array( $thumbnail ) && sizeof( $thumbnail ) > 0 ? $thumbnail[0] : '' );
			} else {
				$thumbnail = wp_get_attachment_image_src( get_post_thumbnail_id( $event_id ), $size );
				echo esc_attr( is_array( $thumbnail ) && sizeof( $thumbnail ) > 0 ? $thumbnail[0] : '' );
			}
		}
	}
	add_filter( 'mep_check_product_into_cart', 'mep_disable_add_to_cart_if_product_is_in_cart', 10, 2 );
	if ( ! function_exists( 'mep_disable_add_to_cart_if_product_is_in_cart' ) ) {
		function mep_disable_add_to_cart_if_product_is_in_cart( $is_purchasable, $product ) {
			// Loop through cart items checking if the product is already in cart
			if ( isset( WC()->cart ) && ! is_admin() && ! empty( WC()->cart->get_cart() ) ) {
				// Get the current event date being added
				$current_event_date = isset( $_POST['mep_event_start_date'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['mep_event_start_date'] ) ) : [];
				$current_event_date = ! empty( $current_event_date ) ? current( $current_event_date ) : '';
				
				foreach ( WC()->cart->get_cart() as $cart_item ) {
					if ( $cart_item['data']->get_id() == $product ) {
						return false;
					}
					
					// Check if event date is not equal to cart date for same product
					$cart_event_date = isset( $cart_item['event_cart_date'] ) ? $cart_item['event_cart_date'] : '';
					$cart_event_id = isset( $cart_item['event_id'] ) ? $cart_item['event_id'] : 0;
					
					// If same event but different date, also prevent adding
					if ( $cart_event_id == $product && ! empty( $current_event_date ) && ! empty( $cart_event_date ) && $current_event_date != $cart_event_date ) {
						return false;
					}
				}
			}
			return $is_purchasable;
		}
	}
	if ( ! function_exists( 'mep_get_default_lang_event_id' ) ) {
		function mep_get_default_lang_event_id( $event_id ) {
			global $sitepress;
			$multi_lang_plugin = mep_get_option( 'mep_multi_lang_plugin', 'general_setting_sec', 'none' );
			if ( $multi_lang_plugin == 'polylang' ) {
				// Get PolyLang ID
				$defaultLanguage = function_exists( 'pll_default_language' ) ? pll_default_language() : get_locale();
				$translations    = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $event_id ) : [];
				$event_id        = (is_array( $translations ) && sizeof( $translations ) > 0) ? $translations[ $defaultLanguage ] : $event_id;
			} elseif ( $multi_lang_plugin == 'wpml' ) {
				// WPML
				$default_language = function_exists( 'wpml_loaded' ) ? $sitepress->get_default_language() : get_locale(); // will return 'en'
				$event_id         = apply_filters( 'wpml_object_id', $event_id, 'mep_events', true, $default_language );
			}
			return $event_id;
		}
	}
	/*******************************************************************
	 * Function: Update Value Position from Old Settings to New Settings
	 * Developer: Ariful
	 *********************************************************************/
	function mep_change_global_option_section( $option_name, $old_sec_name, $new_sec_name, $default = null ) {
		if ( ! empty( $option_name ) && ! empty( $old_sec_name ) && ! empty( $new_sec_name ) ) {
			$chk_new_value = mep_get_option( $option_name, $new_sec_name );
			$chk_old_value = mep_get_option( $option_name, $old_sec_name );
			$new_sec_array = is_array( get_option( $new_sec_name ) ) ? maybe_unserialize( get_option( $new_sec_name ) ) : array();
			if ( isset( $chk_new_value ) && ! empty( $chk_new_value ) ) {
				return $chk_new_value;
			} else {
				if ( isset( $chk_old_value ) && ! empty( $chk_old_value ) ) {
					$created_array = array( $option_name => $chk_old_value );
					$merged_data   = array_merge( $new_sec_array, $created_array );
					update_option( $new_sec_name, $merged_data );
				}
			}
			if ( isset( $new_sec_array[ $option_name ] ) ) {
				return $new_sec_array[ $option_name ];
			} else {
				return $default;
			}
		}
	}
	if ( ! function_exists( 'mep_woo_install_check' ) ) {
		function mep_woo_install_check() {
			include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
			$plugin_dir = ABSPATH . 'wp-content/plugins/woocommerce';
			if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
				return 'Yes';
			} elseif ( is_dir( $plugin_dir ) ) {
				return 'Installed But Not Active';
			} else {
				return 'No';
			}
		}
	}
	function mep_check_plugin_installed( $path ) {
		if ( is_plugin_active( $path ) ) {
			return true;
		} else {
			return false;
		}
	}
	function mep_get_datetime_format( $event_id = 0, $type = 'date' ) {
		$custom_format                     = get_post_meta( $event_id, 'mep_enable_custom_dt_format', true ) ? get_post_meta( $event_id, 'mep_enable_custom_dt_format', true ) : 'off';
		$date_format                       = get_option( 'date_format' );
		$time_format                       = get_option( 'time_format' );
		$current_date_format               = mep_get_option( 'mep_global_date_format', 'datetime_setting_sec', $date_format );
		$current_time_format               = mep_get_option( 'mep_global_time_format', 'datetime_setting_sec', $time_format );
		$current_global_custom_date_format = mep_get_option( 'mep_global_custom_date_format', 'datetime_setting_sec', $date_format );
		$current_global_custom_time_format = mep_get_option( 'mep_global_custom_time_format', 'datetime_setting_sec', $time_format );
		$current_global_timezone_display   = mep_get_option( 'mep_global_timezone_display', 'datetime_setting_sec', 'no' );
		$saved_date_format                 = $custom_format == 'on' && get_post_meta( $event_id, 'mep_event_date_format', true ) ? get_post_meta( $event_id, 'mep_event_date_format', true ) : $current_date_format;
		$saved_custom_date_format          = $custom_format == 'on' && get_post_meta( $event_id, 'mep_event_custom_date_format', true ) ? get_post_meta( $event_id, 'mep_event_custom_date_format', true ) : $current_global_custom_date_format;
		$saved_time_format                 = $custom_format == 'on' && get_post_meta( $event_id, 'mep_event_time_format', true ) ? get_post_meta( $event_id, 'mep_event_time_format', true ) : $current_time_format;
		$saved_custom_time_format          = $custom_format == 'on' && get_post_meta( $event_id, 'mep_custom_event_time_format', true ) ? get_post_meta( $event_id, 'mep_custom_event_time_format', true ) : $current_global_custom_time_format;
		$saved_time_zone_display           = $custom_format == 'on' && get_post_meta( $event_id, 'mep_time_zone_display', true ) ? get_post_meta( $event_id, 'mep_time_zone_display', true ) : $current_global_timezone_display;
		$date_format                       = $saved_date_format == 'custom' ? $saved_custom_date_format : $saved_date_format;
		$time_format                       = $saved_time_format == 'custom' ? $saved_custom_time_format : $saved_time_format;
		$timezone                          = $saved_time_zone_display == 'yes' ? ' T' : '';
		if ( $type == 'date' ) {
			return $date_format;
		} elseif ( $type == 'date_timezone' ) {
			return $date_format . $timezone;
		} elseif ( $type == 'time' ) {
			return $time_format;
		} elseif ( $type == 'time_timezone' ) {
			return $time_format . $timezone;
		} else {
			return $date_format;
		}
	}
	add_filter( 'mep_event_loop_list_available_seat', 'mep_speed_up_list_page', 5, 2 );
	if ( ! function_exists( 'mep_speed_up_list_page' ) ) {
		function mep_speed_up_list_page( $available, $event_id ) {
			$availabele_check = mep_get_option( 'mep_speed_up_list_page', 'general_setting_sec', 'no' );
			$available        = $availabele_check == 'yes' ? 1 : $available;
			return 1;
		}
	}
	add_action( 'admin_menu', 'mep_remove_cpt_list_page' );
	function mep_remove_cpt_list_page() {
		$user_choose_list_style = mep_get_option( 'mep_event_list_page_style', 'general_setting_sec', 'new' );
		if ( $user_choose_list_style == 'new' ) {
			remove_submenu_page( 'edit.php?post_type=mep_events', 'edit.php?post_type=mep_events' );
		} else {
			remove_submenu_page( 'edit.php?post_type=mep_events', 'mep_event_lists' );
		}
	}
	add_action( 'admin_menu', 'mep_move_event_list_to_top', 999 );
	function mep_move_event_list_to_top() {
		global $submenu;
		$parent_slug = 'edit.php?post_type=mep_events';
		if ( isset( $submenu[ $parent_slug ] ) ) {
			foreach ( $submenu[ $parent_slug ] as $key => $item ) {
				if ( $item[2] === 'mep_event_lists' ) {
					$event_list_item = $item;
					unset( $submenu[ $parent_slug ][ $key ] );
					array_unshift( $submenu[ $parent_slug ], $event_list_item );
					break;
				}
			}
		}
	}
	if ( ! function_exists( 'mep_ev_location_ticket' ) ) {
		function mep_ev_location_ticket( $event_id, $event_meta = '' ) {
			$location_info = MPWEM_Functions::get_location( $event_id );
			ob_start();
			echo esc_html( implode( ', ', array_filter( $location_info ) ) );
			$content = ob_get_clean();
			echo apply_filters( 'mage_event_location_in_ticket', $content, $event_id, $event_meta, $location_info );
		}
	}
	function mep_re_get_repeted_event_period_date_arr( $start, $end, $interval ) {
		$interval  = $interval ? $interval : 1;
		$_interval = "P" . $interval . "D";
		$period    = new DatePeriod(
			new DateTime( $start ),
			new DateInterval( $_interval ),
			new DateTime( $end )
		);
		return $period;
	}
	function mep_re_date_range( $first, $last, $period, $output_format = 'Y-m-d' ) {
		$step    = ! empty( $period ) ? "+$period day" : '+1 day';
		$dates   = array();
		$current = strtotime( $first );
		$last    = strtotime( $last );
		while ( $current <= $last ) {
			$dates[] = date( $output_format, $current );
			$current = strtotime( $step, $current );
		}
		return $dates;
	}
	function get_mep_re_recurring_date( $event_id, $event_multi_date, $mep_show_upcoming_event, $select_dateLabel = '' ) {
		$select_dateLabel = $select_dateLabel ?: mep_get_option( 'mep_event_rec_select_event_date_text', 'label_setting_sec', __( 'Select Event Date:', 'mage-eventpress' ) );
		ob_start();
		$mep_show_upcoming_event = get_post_meta( $event_id, 'mep_show_upcoming_event', true ) && ! is_admin() ? get_post_meta( $event_id, 'mep_show_upcoming_event', true ) : 'no';
		?>
        <div class="mep_everyday_date_secs">
            <div class="mep-date-time-select-area ">
                <h3 class='mep_re_datelist_label'>
					<?php echo mep_esc_html( $select_dateLabel ); ?>
                </h3>
                <div>
					<?php
						$cn = 1;
						if ( $mep_show_upcoming_event == 'yes' ) {
							foreach ( $event_multi_date as $event_date ) {
								$start_date = date( 'Y-m-d H:i', strtotime( $event_date['event_more_start_date'] . ' ' . $event_date['event_more_start_time'] ) );
								$end_date   = date( 'Y-m-d H:i', strtotime( $event_date['event_more_end_date'] . ' ' . $event_date['event_more_end_time'] ) );
								if ( strtotime( current_time( 'Y-m-d H:i:s' ) ) < strtotime( date( 'Y-m-d H:i:s', strtotime( $start_date ) ) ) ) {
									if ( $mep_show_upcoming_event == 'yes' ) {
										$cnt = 1;
									} else {
										$cnt = $cn;
									}
									if ( $cn == $cnt ) {
										?>
                                        <input type='hidden' name="recurring_date" id="mep_recurring_date" value="<?php echo esc_attr( $start_date ); ?>"/>
                                        <span class='mep-re-single-date' style='font-size:18px;font-weight: bold;'><?php echo mep_esc_html( get_mep_datetime( $start_date, 'date-time' ) ); ?></span>
										<?php
									}
									$cn ++;
								}
							}
						} else {
							$cn = 1;
							echo mep_esc_html( '<select name="recurring_date" id="mep_recurring_date">' );
							if ( is_admin() ) {
								echo mep_esc_html( '<option value="">All Attendees</option>' );
							}
							foreach ( $event_multi_date as $event_date ) {
								$start_date = date( 'Y-m-d H:i', strtotime( $event_date['event_more_start_date'] . ' ' . $event_date['event_more_start_time'] ) );
								$end_date   = date( 'Y-m-d H:i', strtotime( $event_date['event_more_end_date'] . ' ' . $event_date['event_more_end_time'] ) );
								if ( is_admin() ) {
									if ( $mep_show_upcoming_event == 'yes' ) {
										$cnt = 1;
									} else {
										$cnt = $cn;
									}
									if ( $cn == $cnt ) {
										?>
                                        <option value="<?php echo mep_esc_html( $start_date ); ?>" <?php if ( isset( $_GET['date'] ) && ! empty( $_GET['date'] ) ) {
											echo strtotime( $start_date ) == sanitize_text_field( $_GET['date'] ) ? 'selected' : "";
										} ?>><?php echo mep_esc_html( get_mep_datetime( $start_date, 'date-time' ) ); ?></option>
										<?php
									}
								} elseif ( strtotime( current_time( 'Y-m-d H:i:s' ) ) < strtotime( date( 'Y-m-d H:i:s', strtotime( $event_date['event_more_start_date'] . ' ' . $event_date['event_more_start_time'] ) ) ) ) {
									if ( $mep_show_upcoming_event == 'yes' ) {
										$cnt = 1;
									} else {
										$cnt = $cn;
									}
									if ( $cn == $cnt ) {
										?>
                                        <option value="<?php echo esc_attr( $start_date ); ?>" <?php if ( isset( $_GET['date'] ) && ! empty( $_GET['date'] ) ) {
											echo mep_esc_html( strtotime( $start_date ) ) == sanitize_text_field( $_GET['date'] ) ? 'selected' : "";
										} ?>><?php echo mep_esc_html( get_mep_datetime( $start_date, apply_filters( 'mep_recurring_particular_list_date_format', 'date-time' ) ) ); ?></option>
										<?php
									}
								}
								$cn ++;
							}
							echo '</select>';
						}
					?>
                </div>
            </div>
        </div>
		<?php
		return ob_get_clean();
	}
	function mep_get_event_date( $global_on_days_arr ) {
		global $post;
		$event_id         = is_object( $post ) ? $post->ID : get_the_id();
		$time_status      = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$event_start_time = date( 'H:i:s', strtotime( get_post_meta( $event_id, 'event_start_datetime', true ) ) );
		$event_time       = $time_status == 'no' ? ' ' . $event_start_time : '';
		$now              = $time_status == 'no' ? current_time( 'Y-m-d H:i:s' ) : current_time( 'Y-m-d' );
		$dt               = [];
		foreach ( $global_on_days_arr as $dates ) {
			if ( strtotime( $now ) <= strtotime( $dates . $event_time ) ) {
				$dt[] = $dates;
			}
		}
		return $dt;
	}
	add_filter( 'mep_event_upcoming_date', 'mep_re_event_upcoming_date', 10, 2 );
	function mep_re_event_upcoming_date( $date, $event_id ) {
// print_r(mep_re_event_upcoming_date_filter($date, $event_id));
		$arr = mep_re_event_upcoming_date_filter( $date, $event_id ) ? mep_re_event_upcoming_date_filter( $date, $event_id ) : get_post_meta( $event_id, 'event_start_datetime', true );
		return $arr;
	}
	add_filter( 'mep_event_upcoming_date_filter', 'mep_re_event_upcoming_date_filter', 10, 2 );
	function mep_re_event_upcoming_date_filter( $date, $event_id ) {
		$recurring               = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		$hide_only_end_time_list = mep_get_option( 'mep_event_hide_end_time_list', 'general_setting_sec', 'no' );
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr      = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr      = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$every_day               = is_array( $event_date_display_list ) && sizeof( $event_date_display_list ) > 0 ? $event_date_display_list[0] : '';
			$every_day               = date( 'Y-m-d', strtotime( $every_day ) );
			if ( $time_status == 'no' ) {
				$start_date = $every_day;
				$start_time = get_post_meta( $event_id, 'event_start_time', true );
				$date       = $every_day . ' ' . $start_time;
			} elseif ( $time_status == 'yes' ) {
				$calender_day = strtolower( date( 'D', strtotime( $every_day ) ) );
				$day_name     = 'mep_ticket_times_' . $calender_day;
				$time         = get_post_meta( $event_id, $day_name, true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, $day_name, true ) ) : mep_safe_maybe_unserialize( $global_time_slots );
				$time_list    = [];
				foreach ( $time as $_time ) {
					$time_list[] = $_time['mep_ticket_time'];
				}
				if ( is_array( $time_list ) && sizeof( $time_list ) > 0 ) {
					$date = date( 'Y-m-d H:i:s', strtotime( $every_day . ' ' . $time_list[0] ) );
				}
			}
		} elseif ( $recurring == 'yes' ) {
			$event_start_datetime = get_post_meta( $event_id, 'event_start_datetime', true ) ? get_post_meta( $event_id, 'event_start_datetime', true ) : '';
			$event_end_datetime   = get_post_meta( $event_id, 'event_end_datetime', true ) ? get_post_meta( $event_id, 'event_end_datetime', true ) : '';
			$event_multidate      = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : '';
			$event_std[]          = array(
				'event_std' => $event_start_datetime,
				'event_etd' => $event_end_datetime
			);
			$a                    = 1;
			if ( is_array( $event_multidate ) && sizeof( $event_multidate ) > 0 ) {
				foreach ( $event_multidate as $event_mdt ) {
					$event_std[ $a ]['event_std'] = $event_mdt['event_more_start_date'] . ' ' . $event_mdt['event_more_start_time'];
					$event_std[ $a ]['event_etd'] = $event_mdt['event_more_end_date'] . ' ' . $event_mdt['event_more_end_time'];
					$a ++;
				}
				$cn = 0;
				foreach ( $event_std as $_event_std ) {
					$std        = $_event_std['event_std'];
					$start_date = date( 'Y-m-d H:i:s', strtotime( $_event_std['event_std'] ) );
					$end_date   = date( 'Y-m-d', strtotime( $_event_std['event_etd'] ) );
					if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $std ) && $cn == 0 ) {
						$date = $start_date;
						$cn ++;
					}
				}
			}
		}
		return $date;
	}
	add_filter( 'mep_event_list_only_day_number', 'mep_re_event_list_only_day_number', 90, 2 );
	function mep_re_event_list_only_day_number( $day, $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr      = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr      = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$day                     = is_array( $event_date_display_list ) && sizeof( $event_date_display_list ) > 0 ? get_mep_datetime( $event_date_display_list[0], 'day' ) : '';
		}
		// return $day;
		return get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'day' );
	}
	add_filter( 'mep_event_list_only_month_name', 'mep_re_event_list_only_month_name', 10, 2 );
	function mep_re_event_list_only_month_name( $month, $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr      = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr      = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$month                   = is_array( $event_date_display_list ) && sizeof( $event_date_display_list ) > 0 ? get_mep_datetime( $event_date_display_list[0], 'month' ) : '';
		}
		return get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'month-name' );
	}
	add_filter( 'mep_event_date_more_date_array_event_list', 'mep_re_event_date_more_date_array_event_list', 10, 2 );
	function mep_re_event_date_more_date_array_event_list( $more_date, $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr      = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr      = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$moreDate                = $event_date_display_list;
			$more_date               = [];
			foreach ( $moreDate as $_moreDate ) {
				$more_date[]['event_more_start_date'] = $_moreDate;
				$more_date[]['event_more_start_time'] = '12:00 PM';
				$more_date[]['event_more_end_date']   = '';
				$more_date[]['event_more_end_time']   = '';
			}
		}
		return $more_date;
	}
	add_filter( 'mep_event_date_more_date_array', 'mep_re_event_date_more_date_array', 10, 2 );
	function mep_re_event_date_more_date_array( $more_date, $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr      = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr      = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$more_date               = $event_date_display_list;
		}
		return $more_date;
	}
	function mep_re_get_the_upcomming_date_arr( $event_id ) {
		$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
		$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : [];
		$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ) : '';
		$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
		$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
		$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
		$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
		$global_on_days_arr = [];
		$off_dates          = [];
		foreach ( $period as $key => $value ) {
			$global_on_days_arr[] = $value->format( 'Y-m-d' );
		}
		$global_on_days_arr = mep_re_date_range( $event_start_date, $event_end_date, $interval );
		$global_on_days_arr = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
		// code by user
		$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
		// print_r($special_dates);
		if ( is_array( $special_dates ) ) {
			$now = strtotime( current_time( 'Y-m-d' ) );
			foreach ( $special_dates as $special_date ) {
				if ( empty( $special_date['start_date'] ) || $now > strtotime( $special_date['start_date'] ) ) {
					continue;
				}
				// Not today
				if ( $now < strtotime( $special_date['start_date'] ) ) {
					$global_on_days_arr[] = date( 'Y-m-d', strtotime( $special_date['start_date'] ) );
					continue;
				}
				// Today, check time
				if ( isset( $special_date['time'] ) && is_array( $special_date['time'] ) ) {
					foreach ( $special_date['time'] as $sd_time ) {
						if ( empty( $sd_time['mep_ticket_time'] ) ) {
							continue;
						}
						$time_str       = $special_date['start_date'] . ' ' . $sd_time['mep_ticket_time'] . ' ' . wp_timezone_string();
						$event_php_time = strtotime( $time_str );
						if ( time() < $event_php_time ) {
							$global_on_days_arr[] = date( 'Y-m-d', strtotime( $special_date['start_date'] ) );
						}
					}
				}
			}
		}
		sort( $global_on_days_arr );
		$event_date_display_list = mep_get_event_date( $global_on_days_arr );
		if ( is_array( $global_off_dates ) && sizeof( $global_off_dates ) > 0 ) {
			foreach ( $global_off_dates as $key => $value ) {
				$off_dates[] = $value['mep_ticket_off_date'];
			}
		}
		$priority = get_post_meta( $event_id, 'mep_ticket_off_priority', true );
		if ( ! $priority ) {
			$priority = 'offdate';
		}
		if ( is_array( $global_off_dates ) && sizeof( $global_off_dates ) > 0 ) {
			foreach ( $global_off_dates as $key => $value ) {
				$off_dates[] = $value['mep_ticket_off_date'];
			}
		}
		if ( $priority === 'offday' ) {
			// Remove off days first
			$filtered = [];
			foreach ( $event_date_display_list as $every_day ) {
				$event_day = strtolower( date( 'D', strtotime( $every_day ) ) );
				if ( ! in_array( $event_day, $global_off_days ) ) {
					$filtered[] = $every_day;
				}
			}
			// Then remove off dates
			$filtered            = array_diff( $filtered, $off_dates );
			$the_recurring_dates = array_values( $filtered );
		} else {
			// Default: Remove off dates first
			$filtered = array_diff( $event_date_display_list, $off_dates );
			$final    = [];
			foreach ( $filtered as $every_day ) {
				$event_day = strtolower( date( 'D', strtotime( $every_day ) ) );
				if ( ! in_array( $event_day, $global_off_days ) ) {
					$final[] = $every_day;
				}
			}
			$the_recurring_dates = array_values( $final );
		}
		$block_offdays  = get_post_meta( $event_id, 'mep_ticket_block_offdays__', true );
		$block_offdates = get_post_meta( $event_id, 'mep_ticket_block_offdates__', true );
		$filtered       = $event_date_display_list;
		if ( $block_offdates === 'yes' && is_array( $off_dates ) && count( $off_dates ) > 0 ) {
			$filtered = array_diff( $filtered, $off_dates );
		}
		if ( $block_offdays === 'yes' && is_array( $global_off_days ) && count( $global_off_days ) > 0 ) {
			$final = [];
			foreach ( $filtered as $every_day ) {
				$event_day = strtolower( date( 'D', strtotime( $every_day ) ) );
				if ( ! in_array( $event_day, $global_off_days ) ) {
					$final[] = $every_day;
				}
			}
			$filtered = $final;
		}
		$the_recurring_dates = array_values( $filtered );
		return $the_recurring_dates;
	}
	function mep_re_get_everyday_event_date_sec( $event_id ) {
		$time_status       = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
		$global_off_days   = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
		$global_off_dates  = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
		$raw_start         = get_post_meta( $event_id, 'event_start_date', true );
		$raw_end           = get_post_meta( $event_id, 'event_end_date', true );
		$event_start_ts    = $raw_start ? strtotime( $raw_start ) : false;
		$event_end_ts      = $raw_end ? strtotime( $raw_end ) : false;
		$event_start_date  = $event_start_ts ? date( 'Y-m-d H:i:s', $event_start_ts ) : '';
		$event_end_date    = $event_end_ts ? date( 'Y-m-d H:i:s', $event_end_ts ) : $event_start_date;
		$interval          = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
		$global_on_days_arr = [];
		if ( $event_start_date && $event_end_date ) {
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			foreach ( $period as $key => $value ) {
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = $event_start_date == $event_end_date ? array( date( 'Y-m-d', strtotime( $event_start_date ) ) ) : $global_on_days_arr;
		}
		$event_date_display = mep_re_get_the_upcomming_date_arr( $event_id );
		$datepicker_format  = mep_get_option( 'mep_datepicker_format', 'general_setting_sec', 'yy-mm-dd' );
		$date_format        = mep_rec_get_datepicker_php_format( $datepicker_format );

		// Resolve a safe default date (avoid 1970-01-01 from empty/invalid strtotime).
		$default_raw_date = '';
		if ( is_array( $event_date_display ) && ! empty( $event_date_display[0] ) ) {
			$default_raw_date = $event_date_display[0];
		} elseif ( is_array( $global_on_days_arr ) && ! empty( $global_on_days_arr ) ) {
			$default_raw_date = end( $global_on_days_arr );
			reset( $global_on_days_arr );
		} elseif ( $raw_start ) {
			$default_raw_date = $raw_start;
		} else {
			$default_raw_date = current_time( 'Y-m-d' );
		}
		$default_ts = strtotime( $default_raw_date );
		if ( ! $default_ts || $default_ts < 0 ) {
			$default_ts = strtotime( current_time( 'Y-m-d' ) );
		}
		$default_datepicker_value = date( $date_format, $default_ts );
		$default_ymd              = date( 'Y-m-d', $default_ts );

		if ( is_array( $global_on_days_arr ) && sizeof( $global_on_days_arr ) > 0 ) {
			$date_parameter = null;
			$parameter_ts   = 0;
			if ( isset( $_GET['date'] ) && $_GET['date'] !== '' ) {
				$get_date = sanitize_text_field( wp_unslash( $_GET['date'] ) );
				$get_ts   = is_numeric( $get_date ) ? (int) $get_date : strtotime( $get_date );
				if ( $get_ts && $get_ts > 0 ) {
					$date_parameter = date( $date_format, $get_ts );
					$parameter_ts   = $get_ts;
				}
			}
			$display_date_value = $date_parameter ? $date_parameter : $default_datepicker_value;
			$display_ymd        = $parameter_ts ? date( 'Y-m-d', $parameter_ts ) : $default_ymd;
			ob_start();
			?>
            <div class='mep_everyday_date_secs'>
                <div class="mep-date-time-select-area ">
                    <h3 class='mep_re_datelist_label'>
						<?php echo mep_get_option( 'mep_event_rec_select_event_date_text', 'label_setting_sec', __( 'Select Event Date:', 'mage-eventpress' ) ); ?>
                    </h3>
                    <div class="mep-date-time">
						<?php if ( is_array( $global_on_days_arr ) && sizeof( $global_on_days_arr ) == 1 ) { ?>
                            <span style='font-size: 20px;'><?php if ( $time_status == 'yes' ) {
									echo mep_esc_html( $date_parameter )
									     ?? get_mep_datetime( $global_on_days_arr[0], 'date-text' );
								} else {
									echo $date_parameter ?? get_mep_datetime( $global_on_days_arr[0], 'date-time-text' );
								} ?></span>
                            <input <?php if ( ! is_admin() ) {
								echo 'readonly';
							} ?> type="hidden" name='mep_everyday_dates' id='mep_everyday_datepicker' value="<?php echo esc_attr( $date_parameter ?? $global_on_days_arr[0] ); ?>">
						<?php } else { ?>
                            <span class='mep_recurring_datepicker_section'>
                    <span class='mep-datepicker-input-box'>
                        <input <?php if ( ! is_admin() ) {
	                        echo 'readonly';
                        } ?> type="text" name='mep_everyday_dates' id='mep_everyday_datepicker' value="<?php echo esc_attr( $display_date_value ); ?>">
                    </span>
                    </span>
						<?php } ?>
                        <!-- time -->
                        <div>
                        <span id="mep_everyday_event_time_list">
                            <?php
	                            if ( $time_status == 'yes' ) {
		                            ?>
                                    <input type="hidden" name='time_slot_name' id='time_slot_name' value=''>
		                            <?php
		                            mep_re_default_load_ticket_time_list( $event_id, $display_ymd );
	                            }
                            ?>
                        </span>
                        </div>
                    </div>
                </div>
            </div>
			<?php
			if ( is_admin() ) {
				require_once( dirname( __DIR__ ) . "/inc/recurring/js/datepicker_calculation.php" );
			}
			require_once( dirname( __DIR__ ) . "/inc/recurring/js/ajax_everyday_datepicker.php" );
		} else {
			?>
            <div>
                <h5 style='text-align:center;color:red;font-size:20px'>
					<?php _e( 'Please Set Correct Event Start & Expire date', 'mage-eventpress' ); ?>
                </h5>
            </div>
			<?php
		}
		echo ob_get_clean();
	}
	function mep_rec_get_datepicker_php_format( $fotmat ) {
		$php_format = str_replace(
			array( "yy-mm-dd", "yy/mm/dd", "yy-dd-mm", "yy/dd/mm", "dd-mm-yy", "dd/mm/yy", "mm-dd-yy", "mm/dd/yy", "d M , yy", "D d M , yy", "M d , yy", "D M d , yy","dd.mm.yy" ),
			array( "Y-m-d", "Y/m/d", "Y-d-m", "Y/d/m", "d-m-Y", "d/m/Y", "m-d-Y", "m/d/Y", "j M , Y", "D j M , Y", "M  j, Y", "D M  j, Y","d.m.Y" ),
			$fotmat
		);
		return $php_format;
	}
	function mep_re_default_load_ticket_time_list( $event_id, $event_date ) {
		$selected_day         = strtolower( date( 'D', strtotime( $event_date ) ) );
		$day_time_slot_name   = 'mep_ticket_times_' . $selected_day;
		$time_status          = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots    = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_times_global', true ) ) : [];
		$day_time_slots       = get_post_meta( $event_id, $day_time_slot_name, true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, $day_time_slot_name, true ) ) : [];
		$event_off_days       = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
		$global_off_dates     = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ) : [];
		$global_off_dates_arr = [];
		if ( is_array( $global_off_dates ) && sizeof( $global_off_dates ) > 0 ) {
			foreach ( $global_off_dates as $off_dates ) {
				$global_off_dates_arr[] = $off_dates['mep_ticket_off_date'];
			}
		}
		if ( ( is_array( $event_off_days ) && sizeof( $event_off_days ) > 0 && in_array( $selected_day, $event_off_days ) ) || in_array( $event_date, $global_off_dates_arr ) ) {
			echo mep_get_option( 'mep_event_rec_day_off_text', 'label_setting_sec', __( 'Day Off', 'mage-eventpress' ) );
		} else {
			?>
            <select name="ea_event_date" id="mep_everyday_ticket_time">
				<?php apply_filters( 'mep_everyday_time_list_item', mep_get_everyday_time_list( $event_id, $event_date ), $event_id ); ?>
            </select>
			<?php
			if ( $time_status == 'yes' ) {
				require_once( dirname( __DIR__ ) . "/inc/recurring/js/onload_timelist.php" );
			}
		}
	}
	add_action( 'mep_event_cart_order_data_add', 'mep_re_add_cart_order_data', 10, 2 );
	function mep_re_add_cart_order_data( $values, $item ) {
		$event_id  = is_array( $values ) && array_key_exists( 'event_id', $values ) ? absint( $values['event_id'] ) : 0;
		$cart_date = is_array( $values ) && array_key_exists( 'event_cart_date', $values ) ? (string) $values['event_cart_date'] : '';
		$raw_slot  = is_array( $values ) && array_key_exists( 'event_everyday_time_slot', $values ) ? (string) $values['event_everyday_time_slot'] : '';
		$time_slot = '' !== $raw_slot && $event_id > 0 && class_exists( 'MPWEM_Woocommerce' ) && method_exists( 'MPWEM_Woocommerce', 'validate_event_time_slot' )
			? MPWEM_Woocommerce::validate_event_time_slot( $event_id, $cart_date, $raw_slot )
			: '';
		if ( '' !== $time_slot ) {
			$escaped_slot = esc_html( $time_slot );
			$item->add_meta_data( mep_get_option( 'mep_event_rec_time_slot_text', 'label_setting_sec', __( 'Time Slot:', 'mage-eventpress' ) ), $escaped_slot );
			$item->add_meta_data( '_time_slot', $escaped_slot );
		}
	}
	add_filter( 'mep_event_attendee_dynamic_data', 'mep_re_event_attendee_data_save', 15, 6 );
	function mep_re_event_attendee_data_save( $the_array, $pid, $type, $order_id, $event_id, $_user_info ) {
		$order = wc_get_order( $order_id );
		foreach ( $order->get_items() as $item_id => $item_values ) {
			$item_id = $item_id;
		}
		$time_slot = wc_get_order_item_meta( $item_id, '_time_slot', true ) ? wc_get_order_item_meta( $item_id, '_time_slot', true ) : '';
		if ( $time_slot ) {
			$the_array[] = array(
				'name'  => 'ea_time_slot',
				'value' => $time_slot
			);
		}
		return $the_array;
	}
	add_action( 'mep_pdf_event_multidate', 'mep_re_show_data_in_pdf', 10, 4 );
	function mep_re_show_data_in_pdf( $ticket_id, $event_id = '', $order_id = '', $ticket_type = '' ) {
		$time_slot = get_post_meta( $ticket_id, 'ea_time_slot', true ) ? get_post_meta( $ticket_id, 'ea_time_slot', true ) : '';
		if ( $time_slot ) {
			?>
            <li><strong><?php echo mep_get_option( 'mep_event_rec_time_slot_text', 'label_setting_sec', __( 'Time Slot:', 'mage-eventpress' ) ); ?></strong> <?php echo mep_esc_html( $time_slot ); ?></li>
			<?php
		}
	}
	function mep_get_everyday_time_list( $event_id, $event_date ) {
		// echo $event_id;
		$hidden_date = $event_date ? date( 'Y-m-d', strtotime( $event_date ) ) : '';
		$all_dates   = MPWEM_Functions::get_dates( $event_id );
		$all_times   = MPWEM_Functions::get_times( $event_id, $all_dates, $hidden_date );
		if ( is_array( $all_times ) && sizeof( $all_times ) ) {
			foreach ( $all_times as $times ) { ?>
                <option value="<?php echo esc_attr( $hidden_date . ' ' . $times['start']['time'] ); ?>"><?php echo esc_html( $times['start']['label'] ); ?></option>
			<?php }
		}
	}
	add_action( 'mep_before_attendee_list_btn', 'mep_rq_show_everyday_datepicker' );
	function mep_rq_show_everyday_datepicker( $event_id ) {
		$time_status       = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
		$global_off_days   = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
		$global_off_dates  = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
		$input_name        = $time_status == 'yes' ? 'mep_everyday_dates' : 'ea_event_date';
		ob_start();
		?>
        <div class='mep_everyday_date_secs'>
            <div class="mep-date-time-select-area ">
                <div>
                    <input type="text" name='<?php echo esc_attr( $input_name ); ?>' id='mep_everyday_datepicker_<?php echo esc_attr( $event_id ); ?>' value="<?php echo current_time( 'Y-m-d' ); ?>">
                </div>
                <div>
                    <span id="mep_everyday_event_time_list_<?php echo esc_attr( $event_id ); ?>"></span>
                </div>
            </div>
        </div>
		<?php
		require( dirname( __DIR__ ) . "/inc/recurring/js/before_attendee_list_btn.php" );
		echo ob_get_clean();
	}
	add_action( 'mep_before_csv_export_btn', 'mep_rq_show_everyday_datepicker_csv_btn' );
	function mep_rq_show_everyday_datepicker_csv_btn( $event_id ) {
		$time_status       = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
		$global_off_days   = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
		$global_off_dates  = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
		$input_name        = $time_status == 'yes' ? 'mep_everyday_dates' : 'ea_event_date';
		ob_start();
		?>
        <div class='mep_everyday_date_secs'>
            <div class="mep-date-time-select-area ">
                <div>
                    <i class="far fa-calendar-alt icon"></i>
                    <input type="text" name='<?php echo esc_attr( $input_name ); ?>' id='mep_everyday_datepicker_csv_<?php echo esc_attr( $event_id ); ?>' value="<?php echo current_time( 'Y-m-d' ); ?>">
                </div>
                <div>
                    <span id="mep_everyday_event_time_list_csv_<?php echo mep_esc_html( $event_id ); ?>"></span>
                </div>
            </div>
        </div>
		<?php
		require( dirname( __DIR__ ) . "/inc/recurring/js/before_csv_export_btn.php" );
		echo ob_get_clean();
	}
	add_action( 'wp_ajax_mep_fb_ajax_attendee_filter_date', 'mep_fb_ajax_attendee_filter_date' );
	function mep_fb_ajax_attendee_filter_date() {
		// Staff screens only (attendee list, reports); not for shop customers.
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$event_id  = isset( $_REQUEST['event_id'] ) ? absint( $_REQUEST['event_id'] ) : 0;
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			mep_re_get_everyday_event_date_sec( $event_id );
		} elseif ( $recurring == 'yes' ) {
			$event_more_date[0]['event_more_start_date'] = date( 'Y-m-d', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_more_date[0]['event_more_start_time'] = date( 'H:i', strtotime( get_post_meta( $event_id, 'event_start_time', true ) ) );
			$event_more_date[0]['event_more_end_date']   = date( 'Y-m-d', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$event_more_date[0]['event_more_end_time']   = date( 'H:i', strtotime( get_post_meta( $event_id, 'event_end_time', true ) ) );
			$event_more_dates                            = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : array();
			$event_multi_date                            = array_merge( $event_more_date, $event_more_dates );
			// $mep_available_seat = is_array($event_meta) && array_key_exists( 'mep_available_seat', $event_meta ) ? $event_meta['mep_available_seat'][0] : 'on';
			$count = 1;
			echo get_mep_re_recurring_date( $event_id, $event_multi_date, 'no' );
		} else {
			?>
            <input type="hidden" id='mep_everyday_ticket_time' value='0'>
			<?php
		}
		die();
	}
	add_action( 'mep_fb_attendee_list_script', 'mep_re_attendee_list_filter_script' );
	function mep_re_attendee_list_filter_script() {
		?>
        jQuery('#mep_event_id').on('change', function() {
        var event_id = jQuery(this).val();
        jQuery.ajax({
        type: 'POST',
        // url: mep_ajax.mep_ajaxurl,
        url: ajaxurl,
        data: {
        "action": "mep_fb_ajax_attendee_filter_date",
        "event_id": event_id
        },
        beforeSend: function() {
        jQuery('#event_attendee_filter_btn').hide();
        jQuery('#filter_attitional_btn').html('...');
        },
        success: function(data) {
        jQuery('#event_attendee_filter_btn').show();
        jQuery('#filter_attitional_btn').html(data);
        }
        });
        return false;
        });
		<?php
	}
	add_filter( 'mepca_event_time_list', 'mep_re_event_time_list', 10, 4 );
	function mep_re_event_time_list( $current_time, $date_arr, $event_id, $date ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$time_status       = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			if ( $time_status == 'no' ) {
				return get_mep_datetime( get_post_meta( $event_id, 'event_start_time', true ), 'time' ) . '-' . get_mep_datetime( get_post_meta( $event_id, 'event_end_time', true ), 'time' );
			} else {
				$calender_day   = strtolower( date( 'D', strtotime( $date ) ) );
				$day_name       = 'mep_ticket_times_' . $calender_day;
				$this_day_times = get_post_meta( $event_id, $day_name, true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, $day_name, true ) ) : mep_safe_maybe_unserialize( $global_time_slots );
				$times          = [];
				if ( is_array( $this_day_times ) && sizeof( $this_day_times ) > 0 ) {
					foreach ( $this_day_times as $_time ) {
						$times[] = $_time['mep_ticket_time_name'] . ' (' . get_mep_datetime( $_time['mep_ticket_time'], 'time' ) . ')';
					}
				}
				return implode( ', ', $times );
			}
		} else {
			return $current_time;
		}
	}
	add_filter( 'mep_event_dates_in_calender_free', 'mep_re_modify_calerder_free_dates', 15, 2 );
	function mep_re_modify_calerder_free_dates( $date_arr, $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$event_start_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_datetime', true ) ) );
			$event_end_date       = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_datetime', true ) ) );
			$event_off_days       = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : [];
			$global_off_dates     = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ) : [];
			$global_off_dates_arr = [];
			if ( is_array( $global_off_dates ) && sizeof( $global_off_dates ) > 0 ) {
				foreach ( $global_off_dates as $off_dates ) {
					$global_off_dates_arr[] = date( 'Y-m-d', strtotime( $off_dates['mep_ticket_off_date'] ) );
				}
			}
			$global_off_days_arr = [];
			if ( is_array( $event_off_days ) && sizeof( $event_off_days ) > 0 ) {
				foreach ( $event_off_days as $off_days ) {
					if ( $off_days == 'sat' ) {
						$off_days = 'sat';
					}
					if ( $off_days == 'tue' ) {
						$off_days = 'tue';
					}
					if ( $off_days == 'wed' ) {
						$off_days = 'wed';
					}
					if ( $off_days == 'thu' ) {
						$off_days = 'thu';
					}
					$global_off_days_arr[] = ucwords( $off_days );
				}
			}
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$the_d = date( 'D', strtotime( $value->format( 'Y-m-d' ) ) );
				if ( ! in_array( $the_d, $global_off_days_arr ) ) {
					$global_on_days_arr[] = date( 'Y-m-d H:i:s', strtotime( $value->format( 'Y-m-d H:i:s' ) ) );
				}
			}
			$fdate      = array_diff( $global_on_days_arr, $global_off_dates_arr );
			$m_date_arr = [];
			if ( is_array( $fdate ) && sizeof( $fdate ) > 0 ) {
				$i = 0;
				foreach ( $fdate as $mdate ) {
					$mstart                    = $mdate;
					$mend                      = $mdate;
					$m_date_arr[ $i ]['start'] = $mstart;
					$m_date_arr[ $i ]['end']   = $mend;
					$i ++;
				}
			}
			return $m_date_arr;
		} else {
			return $date_arr;
		}
	}
	add_filter( 'display_post_states', 'mep_re_event_state_text', 10, 2 );
	function mep_re_event_state_text( $post_states, $post ) {
		$eid       = $post->ID;
		$recurring = get_post_meta( $eid, 'mep_enable_recurring', true ) ? get_post_meta( $eid, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$event_state = __( 'Recurring Event (Repeated)', 'mage-eventpress' );
		} elseif ( $recurring == 'yes' ) {
			$event_state = __( 'Recurring Event (Selected Dates)', 'mage-eventpress' );
		} else {
			$event_state = '';
		}
		$post_states[] = $event_state;
		$post_states   = array_filter( $post_states );
		return $post_states;
	}
// from main file
	add_filter( 'mep_event_total_seat_count', 'mep_update_total_seat_count', 10, 2 );
	function mep_update_total_seat_count( $total, $event_id ) {
		$status = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'normal';
		if ( $status == 'yes' || $status == 'everyday' ) {
			return 100;
		} else {
			return $total;
		}
	}
	function mep_event_pagination( $total_page ) {
		if ( get_query_var( 'paged' ) ) {
			$paged = get_query_var( 'paged' );
		} elseif ( get_query_var( 'page' ) ) {
			$paged = get_query_var( 'page' );
		} else {
			$paged = 1;
		}
		?>
        <div class="row">
            <div class="col-md-12">
				<?php
					$pargs = array(
						"current" => $paged,
						"total"   => $total_page
					);
				?>
                <div class='pagination-sec'><?php echo paginate_links( $pargs ); ?></div>
            </div>
        </div>
		<?php
	}
	/******************** Remove below function after 2025**********************/
	if ( ! function_exists( 'mep_merge_saved_array' ) ) {
		function mep_merge_saved_array( $arr1, $arr2 ) {
			$output = [];
			for ( $i = 0; $i < count( $arr1 ); $i ++ ) {
				$output[ $i ] = array_merge( $arr1[ $i ], $arr2[ $i ] );
			}
			return $output;
		}
	}
	if ( ! function_exists( 'mep_save_attendee_info_into_cart' ) ) {
		function mep_save_attendee_info_into_cart( $product_id ) {
			$user                  = array();
			$mep_user_name         = isset( $_POST['user_name'] ) ? mage_array_strip( $_POST['user_name'] ) : [];
			$mep_user_email        = isset( $_POST['user_email'] ) ? mage_array_strip( $_POST['user_email'] ) : [];
			$mep_user_phone        = isset( $_POST['user_phone'] ) ? mage_array_strip( $_POST['user_phone'] ) : [];
			$mep_user_address      = isset( $_POST['user_address'] ) ? mage_array_strip( $_POST['user_address'] ) : [];
			$mep_user_gender       = isset( $_POST['user_gender'] ) ? mage_array_strip( $_POST['user_gender'] ) : [];
			$mep_user_tshirtsize   = isset( $_POST['tshirtsize'] ) ? mage_array_strip( $_POST['tshirtsize'] ) : [];
			$mep_user_company      = isset( $_POST['user_company'] ) ? mage_array_strip( $_POST['user_company'] ) : [];
			$mep_user_desg         = isset( $_POST['user_designation'] ) ? mage_array_strip( $_POST['user_designation'] ) : [];
			$mep_user_website      = isset( $_POST['user_website'] ) ? mage_array_strip( $_POST['user_website'] ) : [];
			$mep_user_vegetarian   = isset( $_POST['vegetarian'] ) ? mage_array_strip( $_POST['vegetarian'] ) : [];
			$mep_event_start_date  = isset( $_POST['mep_event_start_date'] ) ? mage_array_strip( $_POST['mep_event_start_date'] ) : array();
			$names                 = isset( $_POST['option_name'] ) ? mage_array_strip( $_POST['option_name'] ) : array();
			$qty                   = isset( $_POST['option_qty'] ) ? mage_array_strip( $_POST['option_qty'] ) : array();
			$reg_form_id           = mep_fb_get_reg_form_id( $product_id );
			$mep_form_builder_data = get_post_meta( $reg_form_id, 'mep_form_builder_data', true );
			$iu                    = 0;
			//if ( isset( $_POST['user_name'] ) || isset( $_POST['user_email'] ) || isset( $_POST['user_phone'] ) || isset( $_POST['gender'] ) || isset( $_POST['tshirtsize'] ) || isset( $_POST['user_company'] ) || isset( $_POST['user_designation'] ) || isset( $_POST['user_website'] ) || isset( $_POST['vegetarian'] ) ) {
			if ( is_array( $names ) && sizeof( $names ) > 0 ) {
				$same_attendee     = MPWEM_Global_Function::get_settings( 'general_setting_sec', 'mep_enable_same_attendee', 'no' );
				$current_template  = MPWEM_Global_Function::get_post_info( $product_id, 'mep_event_template' );
				$global_template   = mep_get_option( 'mep_global_single_template', 'single_event_setting_sec', 'default-theme.php' );
				$_current_template = $current_template ?: $global_template;
				foreach ( $names as $key => $name ) {
					// Whole numbers only, as in MPWEM_Woocommerce::get_attendee_info().
					$posted_qty  = MPWEM_Functions::parse_quantity( isset( $qty[ $key ] ) && is_scalar( $qty[ $key ] ) ? (string) $qty[ $key ] : '' );
					$posted_qty  = is_null( $posted_qty ) ? 0 : $posted_qty;
					$current_qty = apply_filters( 'mpwem_group_actual_qty', $posted_qty, $product_id, $name );
					$current_qty = apply_filters( 'mpwem_group_qty_actual', $current_qty, $product_id, $name );
					if ( $current_qty > 0 && $name ) {
						for ( $j = 0; $j < $posted_qty; $j ++ ) {
							if ( ( $same_attendee == 'yes' || $same_attendee == 'must' ) && $iu > 0 && $_current_template == 'smart.php' ) {
								$user[ $iu ]                     = current( $user );
								$user[ $iu ]['user_ticket_type'] = strip_tags( $name );
								if ( isset( $qty[ $key ] ) ) :
									$user[ $iu ]['user_ticket_qty'] = stripslashes( $qty[ $key ] );
								endif;
							} else {
								if ( isset( $mep_user_name[ $iu ] ) ):
									$user[ $iu ]['user_name'] = stripslashes( strip_tags( $mep_user_name[ $iu ] ) );
								endif;
								if ( isset( $mep_user_email[ $iu ] ) ) :
									$user[ $iu ]['user_email'] = stripslashes( strip_tags( $mep_user_email[ $iu ] ) );
								endif;
								if ( isset( $mep_user_phone[ $iu ] ) ) :
									$user[ $iu ]['user_phone'] = stripslashes( strip_tags( $mep_user_phone[ $iu ] ) );
								endif;
								if ( isset( $mep_user_address[ $iu ] ) ) :
									$user[ $iu ]['user_address'] = stripslashes( strip_tags( $mep_user_address[ $iu ] ) );
								endif;
								if ( isset( $mep_user_gender[ $iu ] ) ) :
									$user[ $iu ]['user_gender'] = stripslashes( strip_tags( $mep_user_gender[ $iu ] ) );
								endif;
								if ( isset( $mep_user_tshirtsize[ $iu ] ) ) :
									$user[ $iu ]['user_tshirtsize'] = stripslashes( strip_tags( $mep_user_tshirtsize[ $iu ] ) );
								endif;
								if ( isset( $mep_user_company[ $iu ] ) ) :
									$user[ $iu ]['user_company'] = stripslashes( strip_tags( $mep_user_company[ $iu ] ) );
								endif;
								if ( isset( $mep_user_desg[ $iu ] ) ) :
									$user[ $iu ]['user_designation'] = stripslashes( strip_tags( $mep_user_desg[ $iu ] ) );
								endif;
								if ( isset( $mep_user_website[ $iu ] ) ) :
									$user[ $iu ]['user_website'] = stripslashes( strip_tags( $mep_user_website[ $iu ] ) );
								endif;
								if ( isset( $mep_user_vegetarian[ $iu ] ) ) :
									$user[ $iu ]['user_vegetarian'] = stripslashes( strip_tags( $mep_user_vegetarian[ $iu ] ) );
								endif;
								$user[ $iu ]['user_ticket_type'] = strip_tags( $name );
								$user[ $iu ]['user_event_date']  = stripslashes( strip_tags( current( $mep_event_start_date ) ) );
								if ( $product_id ) :
									$user[ $iu ]['user_event_id'] = $product_id;
								endif;
								if ( isset( $qty[ $key ] ) ) :
									$user[ $iu ]['user_ticket_qty'] = stripslashes( $qty[ $key ] );
								endif;
								if ( $mep_form_builder_data ) {
									foreach ( $mep_form_builder_data as $_field ) {
										$user[ $iu ][ $_field['mep_fbc_id'] ] = isset( $_POST[ $_field['mep_fbc_id'] ][ $iu ] ) ? stripslashes( mage_array_strip( $_POST[ $_field['mep_fbc_id'] ][ $iu ] ) ) : "";
										$user                                 = apply_filters( 'mep_attendee_upload_file', $user, $iu, $_field );
									}
								}
							}
							$iu ++;
						}
					}
				}
			}
			//}
			return apply_filters( 'mep_cart_user_data_prepare', $user, $product_id );
		}
	}
	if ( ! function_exists( 'mep_cart_display_user_list' ) ) {
		function mep_cart_display_user_list( $user_info, $event_id ) {
			$custom_forms_id = mep_get_user_custom_field_ids( $event_id );
			$form_id         = mep_fb_get_reg_form_id( $event_id );
			ob_start();
			$recurring   = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
			$time_status = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			foreach ( $user_info as $userinf ) {
				// array_key_exists(
				?>
                <ul class='mep_cart_user_inforation_details'>
					<?php if ( is_array($userinf) && array_key_exists( 'user_name', $userinf ) && ! empty( $userinf['user_name'] ) ) { ?>
                        <li class='mep_cart_user_name'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Name' ) ) . ": ";
								echo esc_attr( $userinf['user_name'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_email', $userinf ) && ! empty( $userinf['user_email'] ) ) { ?>
                        <li class='mep_cart_user_email'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Email' ) ) . ": ";
								echo esc_attr( $userinf['user_email'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_phone', $userinf ) && ! empty( $userinf['user_phone'] ) ) { ?>
                        <li class='mep_cart_user_phone'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Phone' ) ) . ": ";
								echo esc_attr( $userinf['user_phone'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_address', $userinf ) && ! empty( $userinf['user_address'] ) ) { ?>
                        <li class='mep_cart_user_address'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Address' ) ) . ": ";
								echo esc_attr( $userinf['user_address'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_gender', $userinf ) && ! empty( $userinf['user_gender'] ) ) { ?>
                        <li class='mep_cart_user_gender'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Gender' ) ) . ": ";
								echo esc_attr( $userinf['user_gender'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_tshirtsize', $userinf ) && ! empty( $userinf['user_tshirtsize'] ) ) { ?>
                        <li class='mep_cart_user_tshirt'><?php echo esc_attr( mep_get_reg_label( $form_id, 'T-Shirt Size' ) ) . ": ";
								echo esc_attr( $userinf['user_tshirtsize'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_company', $userinf ) && ! empty( $userinf['user_company'] ) ) { ?>
                        <li class='mep_cart_user_company'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Company' ) ) . ": ";
								echo esc_attr( $userinf['user_company'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_designation', $userinf ) && ! empty( $userinf['user_designation'] ) ) { ?>
                        <li class='mep_cart_user_designation'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Designation' ) ) . ": ";
								echo esc_attr( $userinf['user_designation'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_website', $userinf ) && ! empty( $userinf['user_website'] ) ) { ?>
                        <li class='mep_cart_user_website'><?php echo esc_attr( mep_get_reg_label( $event_id, 'Website' ) ) . ": ";
								echo esc_attr( $userinf['user_website'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_vegetarian', $userinf ) && ! empty( $userinf['user_vegetarian'] ) ) { ?>
                        <li class='mep_cart_user_vegitarian'>
							<?php
								$vegetarian = strtolower( $userinf['user_vegetarian'] ) == 'yes' ? esc_html__( 'Yes', 'mage-eventpress' ) : esc_html__( 'No', 'mage-eventpress' );
								echo esc_attr( mep_get_reg_label( $event_id, 'Vegetarian' ) ) . ": ";
								echo esc_html( $vegetarian );
							?>
                        </li> <?php } ?>
					<?php if ( is_array( $custom_forms_id ) && sizeof( $custom_forms_id ) > 0 ) {
						foreach ( $custom_forms_id as $key => $value ) {
							?>
                            <li><?php
									echo esc_html( $key );
									echo ": " . esc_attr( $userinf[ $value ] );
								?>
                            </li>
							<?php
						}
					} ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_ticket_type', $userinf ) && $userinf['user_ticket_type'] ) { ?>
                        <li class='mep_cart_user_ticket_type'><?php esc_html_e( 'Ticket Type', 'mage-eventpress' );
								echo ": " . esc_attr( $userinf['user_ticket_type'] ); ?></li> <?php } ?>
					<?php if ( is_array($userinf) && array_key_exists( 'user_event_date', $userinf ) && $userinf['user_event_date'] ) { ?>
						<?php if ( $recurring == 'everyday' && $time_status == 'no' ) { ?>
                            <li class='mep_cart_user_date'><?php
									esc_html_e( ' Date', 'mage-eventpress' );
									echo ": "; ?><?php echo esc_attr( get_mep_datetime( $userinf['user_event_date'], 'date-text' ) ); ?></li>
						<?php } else { ?>
                            <li class='mep_cart_user_date'><?php
									esc_html_e( ' Date', 'mage-eventpress' );
									echo ": "; ?><?php echo esc_attr( get_mep_datetime( $userinf['user_event_date'], 'date-time-text' ) ); ?></li>
						<?php } ?>
					<?php } ?>
                </ul>
				<?php
			}
			return apply_filters( 'mep_display_user_info_in_cart_list', ob_get_clean(), $user_info );
		}
	}
	if ( ! function_exists( 'mep_cart_display_ticket_type_list' ) ) {
		function mep_cart_display_ticket_type_list( $ticket_type_arr, $eid ) {
			ob_start();
			foreach ( $ticket_type_arr as $ticket ) {
				echo '<li>' . esc_attr( $ticket['ticket_name'] ) . " - " . wc_price( (float) $ticket['ticket_price'] ) . ' x ' . esc_attr( $ticket['ticket_qty'] ) . ' = ' . wc_price( (float) $ticket['ticket_price'] * (float) $ticket['ticket_qty'] ) . '</li>';
			}
			return apply_filters( 'mep_display_ticket_in_cart_list', ob_get_clean(), $ticket_type_arr, $eid );
		}
	}
	if ( ! function_exists( 'mep_get_tshirts_sizes' ) ) {
		function mep_get_tshirts_sizes( $event_id ) {
			$event_meta = get_post_custom( $event_id );
			$tee_sizes  = $event_meta['mep_reg_tshirtsize_list'][0];
			$tszrray    = explode( ',', $tee_sizes );
			$ts         = "";
			foreach ( $tszrray as $value ) {
				$ts .= "<option value='$value'>$value</option>";
			}
			return $ts;
		}
	}
	if ( ! function_exists( 'mep_get_event_expire_date' ) ) {
		function mep_get_event_expire_date( $event_id ) {
			$event_expire_on_old   = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
			$event_expire_on       = $event_expire_on_old == 'event_end_datetime' ? 'event_expire_datetime' : $event_expire_on_old;
			$event_start_datetime  = get_post_meta( $event_id, 'event_start_datetime', true );
			$event_expire_datetime = get_post_meta( $event_id, 'event_expire_datetime', true );
			$expire_date           = $event_expire_on == 'event_expire_datetime' ? $event_expire_datetime : $event_start_datetime;
			return $expire_date;
		}
	}
	if ( ! function_exists( 'mep_contains_serialized_object' ) ) {
		function mep_contains_serialized_object( $value ) {
			return is_string( $value ) && preg_match( '/^O:\d+:"[^"]+":\d+:{/', $value );
		}
	}
	if ( ! function_exists( 'mep_get_orginal_ticket_name' ) ) {
		function mep_get_orginal_ticket_name( $names ) {
			$name = [];
			foreach ( $names as $_names ) {
				// Decode HTML entities and URL encoding to handle special characters properly
				$decoded_name = html_entity_decode( urldecode( $_names ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				// Only split by underscore if it's a compound key (e.g., "name_123"), otherwise use the full name
				// Check if the name contains an underscore followed by digits (likely an index suffix)
				if ( preg_match( '/^(.+)_\d+$/', $decoded_name, $matches ) ) {
					$name[] = $matches[1];
				} else {
					$name[] = $decoded_name;
				}
			}
			return $name;
		}
	}
	add_action( 'mep_event_location_street', 'mep_event_location_street' );
	add_action( 'mep_event_location_city', 'mep_event_location_city' );
	add_action( 'mep_event_location_state', 'mep_event_location_state' );
	add_action( 'mep_event_location_postcode', 'mep_event_location_postcode' );
	add_action( 'mep_event_location_country', 'mep_event_location_country' );
	function mep_event_location_street( $event_id ) {
		$location = MPWEM_Functions::get_location( $event_id, 'street' );
		if ( $location ) {
			?><span><?php echo esc_html( $location ); ?></span><?php
		}
	}
	function mep_event_location_city( $event_id ) {
		$location = MPWEM_Functions::get_location( $event_id, 'city' );
		if ( $location ) {
			?><span><?php echo esc_html( $location ); ?></span><?php
		}
	}
	function mep_event_location_state( $event_id ) {
		$location = MPWEM_Functions::get_location( $event_id, 'state' );
		if ( $location ) {
			?><span><?php echo esc_html( $location ); ?></span><?php
		}
	}
	function mep_event_location_postcode( $event_id ) {
		$location = MPWEM_Functions::get_location( $event_id, 'zip' );
		if ( $location ) {
			?><span><?php echo esc_html( $location ); ?></span><?php
		}
	}
	function mep_event_location_country( $event_id ) {
		$location = MPWEM_Functions::get_location( $event_id, 'country' );
		if ( $location ) {
			?><span><?php echo esc_html( $location ); ?></span><?php
		}
	}
	function mep_html_chr( $string ) {
		$find    = [ '&', '#038;' ];
		$replace = [ 'and', '' ];
		return html_entity_decode( str_replace( $find, $replace, $string ) );
		// return str_replace("&","pink",'Test & Time Event');
	}
	add_action( 'mep_event_single_page_after_header', 'mep_update_event_upcoming_date' );
	if ( ! function_exists( 'mep_update_event_upcoming_date' ) ) {
		function mep_update_event_upcoming_date( $event_id ) {
			$event_id              = ! empty( $event_id ) ? $event_id : get_the_id();
			$current_upcoming_date = get_post_meta( $event_id, 'event_upcoming_datetime', true ) ? get_post_meta( $event_id, 'event_upcoming_datetime', true ) : 0;
			$event_upcoming_date   = mep_get_event_upcoming_date( $event_id );
			if ( $current_upcoming_date == 0 || $current_upcoming_date != $event_upcoming_date ) {
				update_post_meta( $event_id, 'event_upcoming_datetime', $event_upcoming_date );
			} else {
				return null;
			}
		}
	}
	// Getting event exprie date & time
	if ( ! function_exists( 'mep_get_event_status' ) ) {
		function mep_get_event_status( $startdatetime ) {
			$current   = current_time( 'Y-m-d H:i:s' );
			$newformat = date( 'Y-m-d H:i:s', strtotime( $startdatetime ) );
			$datetime1 = new DateTime( $newformat );
			$datetime2 = new DateTime( $current );
			$interval  = date_diff( $datetime2, $datetime1 );
			if ( current_time( 'Y-m-d H:i:s' ) > $newformat ) {
				return __( "<span class=err>Expired</span>", "mage-eventpress" );
			} else {
				$days    = $interval->days;
				$hours   = $interval->h;
				$minutes = $interval->i;
				if ( $days > 0 ) {
					$dd = $days . __( " days ", "mage-eventpress" );
				} else {
					$dd = "";
				}
				if ( $hours > 0 ) {
					$hh = $hours . __( " hours ", "mage-eventpress" );
				} else {
					$hh = "";
				}
				if ( $minutes > 0 ) {
					$mm = $minutes . __( " minutes ", "mage-eventpress" );
				} else {
					$mm = "";
				}
				return "<span class='active'>" . esc_html( $dd ) . " " . esc_html( $hh ) . " " . esc_html( $mm ) . "</span>";
			}
		}
	}
	add_action( 'mep_event_list_upcoming_date_li', 'mep_re_event_list_upcoming_date_li' );
	function mep_re_event_list_upcoming_date_li( $event_id ) {
		$recurring               = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		$show_end_date           = get_post_meta( $event_id, 'mep_show_end_datetime', true ) ? get_post_meta( $event_id, 'mep_show_end_datetime', true ) : 'yes';
		$end_date_display_status = apply_filters( 'mep_event_datetime_status', $show_end_date, $event_id );
		$hide_only_end_time_list = mep_get_option( 'mep_event_hide_end_time_list', 'general_setting_sec', 'no' );
		// $hide_only_end_time_list = 'yes';
		if ( $recurring == 'everyday' ) {
			$time_status        = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
			$global_time_slots  = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
			$global_off_days    = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : '';
			$global_off_dates   = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
			$event_start_date   = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
			$event_end_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				//  print_r($value);
				$global_on_days_arr[] = $value->format( 'Y-m-d' );
			}
			$global_on_days_arr = mep_re_date_range( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
			// $event_date_display_list = mep_get_event_date($global_on_days_arr);
			$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
			$every_day               = is_array( $event_date_display_list ) && sizeof( $event_date_display_list ) > 0 ? $event_date_display_list[0] : '';
			?>
            <li class="mep_list_event_date">
                <div class="evl-ico"><i class="far fa-calendar-alt"></i></div>
                <div class="evl-cc">
                    <h5>
						<?php echo is_array( $event_date_display_list ) && sizeof( $event_date_display_list ) > 0 ? get_mep_datetime( $event_date_display_list[0], 'date-text' ) : ''; ?>
                    </h5>
					<?php do_action( 'mep_event_list_loop_footer', $event_id ); ?>
                </div>
            </li>
			<?php
		} elseif ( $recurring == 'yes' ) {
			$event_start_datetime = get_post_meta( $event_id, 'event_start_datetime', true ) ? get_post_meta( $event_id, 'event_start_datetime', true ) : '';
			$event_end_datetime   = get_post_meta( $event_id, 'event_end_datetime', true ) ? get_post_meta( $event_id, 'event_end_datetime', true ) : '';
			$event_multidate      = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : '';
			//  $event_multidate        = is_array($event_meta) && array_key_exists( 'mep_event_more_date', $event_meta ) ? maybe_unserialize($event_meta['mep_event_more_date'][0]) : array();
			// print_r($event_multidate);
			$event_std[] = array(
				'event_std' => $event_start_datetime,
				'event_etd' => $event_end_datetime
			);
			$a           = 1;
			if ( is_array( $event_multidate ) && sizeof( $event_multidate ) > 0 ) {
				foreach ( $event_multidate as $event_mdt ) {
					$event_std[ $a ]['event_std'] = $event_mdt['event_more_start_date'] . ' ' . $event_mdt['event_more_start_time'];
					$event_std[ $a ]['event_etd'] = $event_mdt['event_more_end_date'] . ' ' . $event_mdt['event_more_end_time'];
					$a ++;
				}
			}
			$cn = 0;
			foreach ( $event_std as $_event_std ) {
				$std        = sanitize_text_field( $_event_std['event_std'] );
				$start_date = date( 'Y-m-d', strtotime( $_event_std['event_std'] ) );
				$end_date   = date( 'Y-m-d', strtotime( $_event_std['event_etd'] ) );
				if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $std ) && $cn == 0 ) {
					?>
                    <li class="mep_list_event_date">
                        <div class="evl-ico"><i class="far fa-calendar-alt"></i></div>
                        <div class="evl-cc">
                            <h5>
								<?php echo get_mep_datetime( $std, 'date-text' ); ?>
                            </h5>
                            <h5><?php echo get_mep_datetime( $_event_std['event_std'], 'time' );
									if ( $hide_only_end_time_list == 'no' && $end_date_display_status == 'yes' ) { ?> - <?php if ( $start_date == $end_date ) {
										echo get_mep_datetime( $_event_std['event_etd'], 'time' );
									} else {
										echo get_mep_datetime( $_event_std['event_etd'], 'date-time-text' );
									}
									} ?></h5>
                        </div>
                    </li>
					<?php
					$cn ++;
				}
			}
		}
	}
	add_action( 'mep_event_list_date_li', 'mep_event_list_upcoming_date_li', 10, 2 );
	if ( ! function_exists( 'mep_event_list_upcoming_date_li' ) ) {
		function mep_event_list_upcoming_date_li( $event_id, $type = 'grid' ) {
			$event_date_icon         = mep_get_option( 'mep_event_date_icon', 'icon_setting_sec', 'far fa-calendar-alt' );
			$hide_only_end_time_list = mep_get_option( 'mep_event_hide_end_time_list', 'event_list_setting_sec', 'no' );
			$event_start_datetime    = get_post_meta( $event_id, 'event_start_datetime', true );
			$event_end_datetime      = get_post_meta( $event_id, 'event_end_datetime', true );
			$event_multidate         = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : [];
			$event_std[]             = array(
				'event_std' => $event_start_datetime,
				'event_etd' => $event_end_datetime
			);
			$a                       = 1;
			if ( is_array( $event_multidate ) && sizeof( $event_multidate ) > 0 ) {
				foreach ( $event_multidate as $event_mdt ) {
					$event_std[ $a ]['event_std'] = $event_mdt['event_more_start_date'] . ' ' . $event_mdt['event_more_start_time'];
					$event_std[ $a ]['event_etd'] = $event_mdt['event_more_end_date'] . ' ' . $event_mdt['event_more_end_time'];
					$a ++;
				}
			}
			$cn = 0;
			foreach ( $event_std as $_event_std ) {
				// print_r($_event_std);
				$std        = $_event_std['event_std'];
				$start_date = date( 'Y-m-d', strtotime( $_event_std['event_std'] ) );
				$end_date   = date( 'Y-m-d', strtotime( $_event_std['event_etd'] ) );
				if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $std ) && $cn == 0 ) {
					if ( $type == 'grid' ) {
						?>
                        <li class="mep_list_event_date">
                            <div class="evl-ico"><i class="<?php echo $event_date_icon; ?>"></i></div>
                            <div class="evl-cc">
                                <p>
									<?php echo get_mep_datetime( $std, 'date-text' ); ?>
                                </p>
                                <p><?php echo get_mep_datetime( $_event_std['event_std'], 'time' );
										if ( $hide_only_end_time_list == 'no' ) { ?> - <?php if ( $start_date == $end_date ) {
											echo get_mep_datetime( $_event_std['event_etd'], 'time' );
										} else {
											echo get_mep_datetime( $_event_std['event_etd'], 'date-time-text' );
										}
										} ?></p>
                            </div>
                        </li>
						<?php
					} elseif ( $type == 'minimal' ) {
						?>
                        <span class='mep_minimal_list_date'>
                            <i class="<?php echo $event_date_icon; ?>"></i>
                            <?php echo get_mep_datetime( $std, 'date-text' ) . ' ';
	                            echo get_mep_datetime( $_event_std['event_std'], 'time' );
	                            if ( $hide_only_end_time_list == 'no' ) { ?> - <?php if ( $start_date == $end_date ) {
		                            echo get_mep_datetime( $_event_std['event_etd'], 'time' );
	                            } else {
		                            echo get_mep_datetime( $_event_std['event_etd'], 'date-time-text' );
	                            }
	                            } ?></span>
						<?php
					}
					$cn ++;
				}
			}
		}
	}
	/**
	 * The below function will add the event more date list into the event list shortcode, Bu default it will be hide with a Show Date button, after click on that button it will the full list.
	 */
	add_action( 'mep_event_list_loop_footer', 'mep_event_recurring_date_list_in_event_list_loop' );
	if ( ! function_exists( 'mep_event_recurring_date_list_in_event_list_loop' ) ) {
		function mep_event_recurring_date_list_in_event_list_loop( $event_id ) {
			$_more_dates    = get_post_meta( $event_id, 'mep_event_more_date', true );
			$more_date      = apply_filters( 'mep_event_date_more_date_array_event_list', $_more_dates, $event_id );
			$show_multidate = mep_get_option( 'mep_date_list_in_event_listing', 'event_list_setting_sec', 'yes' );
			if ( is_array( $more_date ) && sizeof( $more_date ) > 0 ) {
				?>
				<?php if ( $show_multidate == 'yes' ) { ?>
                    <span class='mep_more_date_btn mp_event_visible_event_time'
                          data-event-id="<?php echo esc_attr( $event_id ); ?>"
                          data-active-text="<?php echo esc_attr( mep_get_option( 'mep_event_view_more_date_btn_text', 'label_setting_sec', esc_html__( 'View More Dates', 'mage-eventpress' ) ) ); ?>"
                          data-hide-text="<?php echo esc_attr( mep_get_option( 'mep_event_hide_date_list_btn_text', 'label_setting_sec', __( 'Hide Date Lists', 'mage-eventpress' ) ) ); ?>">
						<?php echo mep_get_option( 'mep_event_view_more_date_btn_text', 'label_setting_sec', __( 'View More Dates', 'mage-eventpress' ) ); ?>
					</span>
				<?php } ?>
				<?php
			}
		}
	}
	add_action( 'wp_ajax_mep_event_list_date_schedule', 'mep_event_list_date_schedule' );
	add_action( 'wp_ajax_nopriv_mep_event_list_date_schedule', 'mep_event_list_date_schedule' );
	if ( ! function_exists( 'mep_event_list_date_schedule' ) ) {
		function mep_event_list_date_schedule() {
			$event_id       = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
			if ( ! mep_is_viewable_event( $event_id ) ) {
				die();
			}
			$recurring      = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
			$_more_dates    = get_post_meta( $event_id, 'mep_event_more_date', true );
			$more_date      = apply_filters( 'mep_event_date_more_date_array_event_list', $_more_dates, $event_id );
			$start_datetime = get_post_meta( $event_id, 'event_start_datetime', true );
			$start_date     = get_post_meta( $event_id, 'event_start_date', true );
			$end_date       = get_post_meta( $event_id, 'event_end_date', true );
			$end_datetime   = get_post_meta( $event_id, 'event_end_datetime', true );
			if ( is_array( $more_date ) && sizeof( $more_date ) > 0 ) {
				?>
                <ul class='mp_event_more_date_list'>
					<?php
						if ( $recurring == 'everyday' ) {
							do_action( 'mep_event_everyday_date_list_display', $event_id );
						} else {
							foreach ( $more_date as $_more_date ) {
								if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $_more_date['event_more_start_date'] . ' ' . $_more_date['event_more_start_time'] ) ) {
									?>
                                    <li>
                                        <a href="<?php echo get_the_permalink( $event_id ) . esc_attr( '?date=' . strtotime( $_more_date['event_more_start_date'] . ' ' . $_more_date['event_more_start_time'] ) ); ?>">
											<span class='mep-more-date'>
												<i class="far fa-calendar-alt"></i>
												<?php echo get_mep_datetime( $_more_date['event_more_start_date'] . ' ' . $_more_date['event_more_start_time'], 'date-text' ); ?>
											</span>
                                            <span class='mep-more-time'>
												<i class="fa fa-clock-o"></i>
												<?php echo get_mep_datetime( $_more_date['event_more_start_date'] . ' ' . $_more_date['event_more_start_time'], 'time' ); ?> - <?php if ( $_more_date['event_more_start_date'] != $_more_date['event_more_end_date'] ) {
													echo get_mep_datetime( $_more_date['event_more_end_date'] . ' ' . $_more_date['event_more_end_time'], 'date-text' ) . ' - ';
												}
													echo get_mep_datetime( $_more_date['event_more_end_date'] . ' ' . $_more_date['event_more_end_time'], 'time' );
												?>
											</span>
                                        </a>
                                    </li>
									<?php
								}
							}
						}
					?>
                </ul>
				<?php
			}
			die();
		}
	}
	add_action( 'mep_event_everyday_date_list_display', 'mep_re_event_everyday_date_list_display' );
	function mep_re_event_everyday_date_list_display( $event_id, $type = 'display' ) {
		$time_status             = get_post_meta( $event_id, 'mep_disable_ticket_time', true ) ? get_post_meta( $event_id, 'mep_disable_ticket_time', true ) : 'no';
		$global_time_slots       = get_post_meta( $event_id, 'mep_ticket_times_global', true ) ? get_post_meta( $event_id, 'mep_ticket_times_global', true ) : [];
		$global_off_days         = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : [];
		$global_off_dates        = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? get_post_meta( $event_id, 'mep_ticket_off_dates', true ) : '';
		$event_start_date        = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_date', true ) ) );
		$event_end_date          = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_date', true ) ) );
		$interval                = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
		$period                  = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
		$global_on_days_arr      = [];
		$show_end_date           = get_post_meta( $event_id, 'mep_show_end_datetime', true ) ? get_post_meta( $event_id, 'mep_show_end_datetime', true ) : 'yes';
		$end_date_display_status = apply_filters( 'mep_event_datetime_status', $show_end_date, $event_id );
		$the_recurring_dates     = [];
		foreach ( $period as $key => $value ) {
			//  print_r($value);
			$global_on_days_arr[] = $value->format( 'Y-m-d' );
		}
		$global_on_days_arr = mep_re_date_range( $event_start_date, $event_end_date, $interval );
		$global_on_days_arr = $event_start_date == $event_end_date ? array( $event_start_date ) : $global_on_days_arr;
		// code by user
		$special_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_special_date_info', [] );
		// print_r($special_dates);
		if ( is_array( $special_dates ) ) {
			$now = strtotime( current_time( 'Y-m-d' ) );
			foreach ( $special_dates as $special_date ) {
				if ( empty( $special_date['start_date'] ) || $now > strtotime( $special_date['start_date'] ) ) {
					continue;
				}
				// Not today
				if ( $now < strtotime( $special_date['start_date'] ) ) {
					$global_on_days_arr[] = date( 'Y-m-d', strtotime( $special_date['start_date'] ) );
					continue;
				}
				// Today, check time
				if ( isset( $special_date['time'] ) && is_array( $special_date['time'] ) ) {
					foreach ( $special_date['time'] as $sd_time ) {
						if ( empty( $sd_time['mep_ticket_time'] ) ) {
							continue;
						}
						$time_str       = $special_date['start_date'] . ' ' . $sd_time['mep_ticket_time'] . ' ' . wp_timezone_string();
						$event_php_time = strtotime( $time_str );
						if ( time() < $event_php_time ) {
							$global_on_days_arr[] = date( 'Y-m-d', strtotime( $special_date['start_date'] ) );
						}
					}
				}
			}
		}
		sort( $global_on_days_arr );
		$event_date_display_list = mep_re_get_the_upcomming_date_arr( $event_id );
		foreach ( $event_date_display_list as $every_day ) {
			$event_day = strtolower( date( 'D', strtotime( $every_day ) ) );
			if ( ! in_array( $event_day, $global_off_days ) ) {
				$the_recurring_dates[] = $every_day;
				if ( $type == 'display' ) {
					if ( $time_status == 'no' ) {
						$start_date      = $every_day;
						$end_date        = $every_day;
						$start_time      = get_post_meta( $event_id, 'event_start_time', true ) ? get_post_meta( $event_id, 'event_start_time', true ) : '';
						$end_time        = get_post_meta( $event_id, 'event_end_time', true ) ? get_post_meta( $event_id, 'event_end_time', true ) : '';
						$start_datetime  = $every_day . ' ' . $start_time;
						$end_datetime    = $every_day . ' ' . $end_time;
						$theme           = get_post_meta( $event_id, 'mep_event_template', true );
						$event_date_icon = mep_get_option( 'mep_event_date_icon', 'icon_setting_sec', 'far fa-calendar-alt' ); ?>
						<?php if ( $start_date != $end_date ) : ?>
                            <li>
								<?php do_action( 'mep_single_before_event_date_list_item', $event_id, $start_datetime ); ?>
                                <div class="mep-more-date">
                                    <p class='mep_date_scdl_start_datetime'>
										<?php echo esc_html( get_mep_datetime( $start_datetime, 'date-text' ) ); ?>
										<?php echo esc_html( '-' . get_mep_datetime( $start_datetime, 'time' ) ); ?>
                                    </p>
                                    <p>
										<?php echo esc_html( get_mep_datetime( $end_datetime, 'date-text' ) ); ?>
										<?php if ( $end_date_display_status == 'yes' ) { ?>
											<?php echo esc_html( '-' . get_mep_datetime( $end_datetime, 'time' ) ); ?>
										<?php } ?>
                                    </p>
                                </div>
								<?php do_action( 'mep_single_after_event_date_list_item', $event_id, $start_datetime ); ?>
                            </li>
						<?php else: ?>
                            <li>
								<?php do_action( 'mep_single_before_event_date_list_item', $event_id, $start_datetime ); ?>
                                <div class="mep-more-date">
                                    <p class='mep_date_scdl_start_datetime'>
										<?php echo esc_html( get_mep_datetime( $start_datetime, 'date-text' ) ); ?>
                                    </p>
                                    <p>
										<?php echo esc_html( get_mep_datetime( $start_datetime, 'time' ) ); ?>
										<?php if ( $end_date_display_status == 'yes' ) { ?>
											<?php echo esc_html( '-' . get_mep_datetime( $end_datetime, 'time' ) ); ?>
										<?php } ?>
                                    </p>
                                </div>
								<?php do_action( 'mep_single_after_event_date_list_item', $event_id, $start_datetime ); ?>
                            </li>
						<?php endif;
					} elseif ( $time_status == 'yes' ) {
						?>
                        <li>
                            <a href="<?php echo get_the_permalink( $event_id ) . esc_attr( '?date=' . strtotime( $every_day ) ); ?>">
                                <span class="mep-more-date"><?php echo get_mep_datetime( $every_day, 'date-text' ); ?></span>
                                <span class='mep-more-time'>
                            <?php
	                            $calender_day = strtolower( date( 'D', strtotime( $every_day ) ) );
	                            $day_name     = 'mep_ticket_times_' . $calender_day;
	                            $time         = get_post_meta( $event_id, $day_name, true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, $day_name, true ) ) : mep_safe_maybe_unserialize( $global_time_slots );
	                            $time_list    = [];
	                            foreach ( $time as $_time ) { ?>
                                    <span class="time"><?php echo $_time['mep_ticket_time_name'] . '( ' . get_mep_datetime( $_time['mep_ticket_time'], 'time' ) . ')'; ?></span>
	                            <?php } ?>
                        </span>
                            </a>
                        </li>
						<?php
					}
				}
			}
		}
		if ( $type == 'array' ) {
			return $the_recurring_dates;
		}
	}
	add_action( 'mep_single_before_event_date_list_item', 'mep_re_add_link_to_date_list_item', 10, 2 );
	function mep_re_add_link_to_date_list_item( $event_id, $start_datetime ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' || $recurring == 'yes' ) {
			$event_url = add_query_arg( [ 'action' => 'mpwem_date_' . $event_id, 'date' => strtotime( $start_datetime ), '_wpnonce' => wp_create_nonce( 'mpwem_date_' . $event_id ) ], get_the_permalink( $event_id ) );
			?>
            <a href="<?php echo esc_url( $event_url ); ?>">
			<?php
		}
	}
	add_action( 'mep_single_after_event_date_list_item', 'mep_re_add_link_to_date_list_item_after', 10, 2 );
	function mep_re_add_link_to_date_list_item_after( $event_id, $start_datetime ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' || $recurring == 'yes' ) {
			?>
            </a>
			<?php
		}
	}
	add_action( 'mep_event_tags_name', 'old_event_tags_name' );
	function old_event_tags_name() {
		global $post;
		ob_start();
		$tags  = get_the_terms( get_the_id(), 'mep_tag' );
		$names = [];
		if ( is_array( $tags ) && sizeof( $tags ) > 0 && ! is_wp_error( $tags ) ) {
			foreach ( $tags as $key => $value ) {
				$names[] = $value->name;
			}
		}
		echo esc_html( implode( ', ', $names ) );
		$content = ob_get_clean();
		echo apply_filters( 'mage_event_single_tags_name', $content, $post->ID );
	}
	add_action( 'mep_event_list_only_date_show', 'mep_event_list_only_date_show_html' );
	function mep_event_list_only_date_show_html( $event_id ) {
		$recurring = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
		if ( $recurring == 'everyday' ) {
			$now                  = current_time( 'Y-m-d H:i:s' );
			$event_start_date     = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_start_datetime', true ) ) );
			$event_end_date       = date( 'Y-m-d H:i:s', strtotime( get_post_meta( $event_id, 'event_end_datetime', true ) ) );
			$event_off_days       = get_post_meta( $event_id, 'mep_ticket_offdays', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_offdays', true ) ) : [];
			$global_off_dates     = get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ? mep_safe_maybe_unserialize( get_post_meta( $event_id, 'mep_ticket_off_dates', true ) ) : [];
			$global_off_dates_arr = [];
			if ( sizeof( $global_off_dates ) > 0 ) {
				foreach ( $global_off_dates as $off_dates ) {
					$global_off_dates_arr[] = date( 'Y-m-d', strtotime( $off_dates['mep_ticket_off_date'] ) );
				}
			}
			$global_off_days_arr = [];
			if ( sizeof( $event_off_days ) > 0 ) {
				foreach ( $event_off_days as $off_days ) {
					if ( $off_days == 'sat' ) {
						$off_days = 'sat';
					}
					if ( $off_days == 'tue' ) {
						$off_days = 'tue';
					}
					if ( $off_days == 'wed' ) {
						$off_days = 'wed';
					}
					if ( $off_days == 'thu' ) {
						$off_days = 'thu';
					}
					$global_off_days_arr[] = ucwords( $off_days );
				}
			}
			$interval           = get_post_meta( $event_id, 'mep_repeated_periods', true ) ? get_post_meta( $event_id, 'mep_repeated_periods', true ) : 1;
			$period             = mep_re_get_repeted_event_period_date_arr( $event_start_date, $event_end_date, $interval );
			$global_on_days_arr = [];
			foreach ( $period as $key => $value ) {
				$the_d = date( 'D', strtotime( $value->format( 'Y-m-d' ) ) );
				if ( ! in_array( $the_d, $global_off_days_arr ) ) {
					$global_on_days_arr[] = date( 'Y-m-d H:i:s', strtotime( $value->format( 'Y-m-d H:i:s' ) ) );
				}
			}
			$fdate      = array_diff( $global_on_days_arr, $global_off_dates_arr );
			$m_date_arr = [];
			if ( sizeof( $fdate ) > 0 ) {
				$i = 0;
				foreach ( $fdate as $mdate ) {
					if ( strtotime( $now ) < strtotime( $mdate ) ) {
						$mstart                    = $mdate;
						$mend                      = $mdate;
						$m_date_arr[ $i ]['start'] = $mstart;
						$m_date_arr[ $i ]['end']   = $mend;
					}
					$i ++;
				}
			}
			$day   = get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'day' );
			$month = get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'month' );
		} else {
			$day   = get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'day' );
			$month = get_mep_datetime( get_post_meta( $event_id, 'event_upcoming_datetime', true ), 'month' );
		}
		?>
        <div class="mep-ev-start-date">
            <div class="mep-day"><?php echo mep_esc_html( $day ); ?></div>
            <div class="mep-month"><?php echo mep_esc_html( $month ); ?></div>
        </div>
		<?php
	}
	add_action( 'mep_event_map', 'mep_event_map_location', 10, 3 );
	function mep_event_map_location( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/map.php' ); }
	add_action( 'mep_add_to_cart', 'old_mep_add_to_cart', 10, 3 );
	function old_mep_add_to_cart( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/registration.php' ); }
	add_action( 'mep_event_social_share', 'old_mep_event_social_share', 10, 3 );
	function old_mep_event_social_share( $event_id, $event_infos = [] ): void { require MPWEM_Functions::template_path( 'layout/social.php' ); }
	add_action( 'mep_event_location_ticket', 'old_mep__list_location', 10, 3 );
	add_action( 'mep_event_location', 'old_mep__list_location', 10, 3 );
	add_action( 'mep_event_address_list_sidebar', 'old_mep__list_location', 10, 3 );
	function old_mep__list_location( $event_id, $event_infos = [], $type = '' ): void { require MPWEM_Functions::template_path( 'layout/location.php' ); }
	add_action( 'mep_event_date', 'old_mep_event_date' );
	function old_mep_event_date( $event_id ) {
		$start_datetime          = get_post_meta( get_the_id(), 'event_start_datetime', true );
		$start_date              = get_post_meta( get_the_id(), 'event_start_date', true );
		$end_datetime            = get_post_meta( get_the_id(), 'event_end_datetime', true );
		$end_date                = get_post_meta( get_the_id(), 'event_end_date', true );
		$more_date               = get_post_meta( get_the_id(), 'mep_event_more_date', true ) ? mep_safe_maybe_unserialize( get_post_meta( get_the_id(), 'mep_event_more_date', true ) ) : [];
		$recurring               = get_post_meta( get_the_id(), 'mep_enable_recurring', true ) ? get_post_meta( get_the_id(), 'mep_enable_recurring', true ) : 'no';
		$mep_show_upcoming_event = get_post_meta( get_the_id(), 'mep_show_upcoming_event', true ) ? get_post_meta( get_the_id(), 'mep_show_upcoming_event', true ) : 'no';
		$cn                      = 1;
		if ( $recurring == 'yes' ) {
			if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $start_datetime ) ) {
				?>
                <p><?php echo get_mep_datetime( $start_datetime, 'date-text' ) . ' ' . get_mep_datetime( $start_datetime, 'time' ); ?> - <?php if ( $start_date != $end_date ) {
						echo get_mep_datetime( $end_datetime, 'date-text' ) . ' - ';
					}
						echo get_mep_datetime( $end_datetime, 'time' ); ?></p>,
				<?php
			}
			foreach ( $more_date as $_more_date ) {
				if ( strtotime( current_time( 'Y-m-d H:i' ) ) < strtotime( $_more_date['event_more_start_date'] . ' ' . $_more_date['event_more_start_time'] ) ) {
					if ( $mep_show_upcoming_event == 'yes' ) {
						$cnt = 1;
					} else {
						$cnt = $cn;
					}
					if ( $cn == $cnt ) {
						?>
                        <p><?php echo get_mep_datetime( $_more_date['event_more_start_date'], 'date-text' ) . ' ' . get_mep_datetime( $_more_date['event_more_start_time'], 'time' ); ?> - <?php if ( $_more_date['event_more_start_date'] != $_more_date['event_more_end_date'] ) {
								echo get_mep_datetime( $_more_date['event_more_end_date'], 'date-text' ) . ' - ';
							}
								echo get_mep_datetime( $_more_date['event_more_end_time'], 'time' ); ?></p>
						<?php
						$cn ++;
					}
				}
			}
		} elseif ( is_array( $more_date ) && sizeof( $more_date ) > 0 ) {
			?>
            <p><?php echo get_mep_datetime( $start_datetime, 'date-text' ) . ' ' . get_mep_datetime( $start_datetime, 'time' ); ?> - <?php if ( $start_date != $end_date ) {
					echo get_mep_datetime( $end_datetime, 'date-text' ) . ' - ';
				}
					echo get_mep_datetime( $end_datetime, 'time' ); ?></p>
			<?php foreach ( $more_date as $_more_date ) {
				?>
                <p><?php echo get_mep_datetime( $_more_date['event_more_start_date'], 'date-text' ) . ' ' . get_mep_datetime( $_more_date['event_more_start_time'], 'time' ); ?> - <?php if ( $_more_date['event_more_start_date'] != $_more_date['event_more_end_date'] ) {
						echo get_mep_datetime( $_more_date['event_more_end_date'], 'date-text' ) . ' - ';
					}
						echo get_mep_datetime( $_more_date['event_more_end_time'], 'time' ); ?></p>
				<?php
			}
		} else {
			?>
            <p><?php echo get_mep_datetime( $start_datetime, 'date-text' ) . ' ' . get_mep_datetime( $start_datetime, 'time' ); ?> - <?php if ( $start_date != $end_date ) {
					echo get_mep_datetime( $end_datetime, 'date-text' ) . ' - ';
				}
					echo get_mep_datetime( $end_datetime, 'time' ); ?></p>
			<?php
		}
	}
	define( 'MEP_URL', plugin_dir_url( __DIR__ ) );
	define( 'MEP_PATH', plugin_dir_path( __DIR__ ) );
	/******************** Remove upper function after 2025********************** event_start_datetime*/
	add_action( 'mpwem_expired_event_notice_after', 'mpwem_expired_event_notice_after' );
	function mpwem_expired_event_notice_after( $event_id ) {
		// An undated event has no start/end datetime by design. Without this guard the
		// empty datetimes compare as long past and every undated event would advertise
		// itself as "Expired".
		if ( MPWEM_Global_Function::is_undated_event( $event_id ) ) {
			return;
		}
		$start_datetime     = get_post_meta( $event_id, 'event_start_datetime', true );
		$end_date           = get_post_meta( $event_id, 'event_expire_datetime', true );
		$total_sold         = MPWEM_Functions::get_total_sold( $event_id );
		$event_expire_on    = mep_get_option( 'mep_event_expire_on_datetimes', 'general_setting_sec', 'event_start_datetime' );
		
		$expired_datetime   = ( $event_expire_on == 'event_start_datetime' ) ? $start_datetime : $end_date;
		$buffer_minutes     = (int) MPWEM_Global_Function::get_post_info( $event_id, 'mep_buffer_time', 0 );
		
		// Convert times to timestamps for comparison
		$current_timestamp  = current_time( 'timestamp' );
		$expired_timestamp  = strtotime( $expired_datetime );
		
		// Subtract buffer (assuming buffer is in minutes, convert to seconds)
		$registration_close_timestamp = $expired_timestamp - ( $buffer_minutes * 60 );

		// Determine the status
		$is_expired           = ( $current_timestamp > $expired_timestamp );
		$is_registration_over = ( $current_timestamp > $registration_close_timestamp );

		// If neither has happened yet, we don't need to show a notice
		if ( ! $is_registration_over && ! $is_expired ) {
			return;
		}

		$formatted = MPWEM_Global_Function::date_format( $expired_datetime, 'full', $event_id );
		?>
		<div class="mpwem-expired-card<?php echo $is_expired ? ' is-expired' : ' is-closed'; ?>" role="status" aria-live="polite">
			<div class="mpwem-expired-card__inner">
				<span class="mpwem-expired-card__icon" aria-hidden="true">
					<?php if ( $is_expired ) : ?>
						<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
							<rect x="3" y="4" width="18" height="18" rx="2"></rect>
							<path d="M16 2v4M8 2v4M3 10h18"></path>
							<path d="M10 14l4 4M14 14l-4 4"></path>
						</svg>
					<?php else : ?>
						<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
							<rect x="5" y="11" width="14" height="10" rx="2"></rect>
							<path d="M8 11V7a4 4 0 0 1 8 0v4"></path>
						</svg>
					<?php endif; ?>
				</span>
				<div class="mpwem-expired-card__body">
					<span class="mpwem-expired-status">
						<?php echo $is_expired ? esc_html__( 'Expired', 'mage-eventpress' ) : esc_html__( 'Closed', 'mage-eventpress' ); ?>
					</span>
					<div class="mpwem-expired-title">
						<?php if ( $is_expired ) : ?>
							<?php esc_html_e( 'This event has ended', 'mage-eventpress' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Registration is closed', 'mage-eventpress' ); ?>
						<?php endif; ?>
					</div>
					<div class="mpwem-expired-date">
						<?php if ( $is_expired ) : ?>
							<?php esc_html_e( 'Ended on', 'mage-eventpress' ); ?>
							<span class="mpwem-date-highlight"><?php echo esc_html( $formatted ); ?></span>
						<?php else : ?>
							<?php esc_html_e( 'Ticket sales are no longer available for this event.', 'mage-eventpress' ); ?>
						<?php endif; ?>
					</div>
					<div class="mpwem-total-sold-badge">
						<?php esc_html_e( 'Tickets sold', 'mage-eventpress' ); ?>
						<strong><?php echo esc_html( $total_sold ); ?></strong>
					</div>
				</div>
			</div>
		</div>
		<?php
	}


    add_action('wp_enqueue_scripts', 'mep_custom_add_to_cart_script');
    function mep_custom_add_to_cart_script() {

        if (is_product()) {
            wp_add_inline_script('wc-add-to-cart', '
            jQuery(document).ready(function($) {
                $(".mpwem_add_to_cart").on("click", function(e) {
                    e.preventDefault();
                    
                    var product_id = $(this).val();
                    var is_duplicate = false;
                    
                    // Check if product already in cart
                    $.ajax({
                        url: mpwem_ajax_url,
                        type: "POST",
                        data: {
                            action: "check_duplicate_product",
                            product_id: product_id
                        },
                        async: false,
                        success: function(response) {
                            if(response.duplicate) {
                                is_duplicate = true;
                                alert("This product is already in your cart!");
                            }
                        }
                    });
                    
                    if(!is_duplicate) {
                        $(this).closest("form").off("submit").submit();
                    }
                });
            });
        ');
        }
    }


    add_action('wp_ajax_check_duplicate_product', 'mep_check_duplicate_product_callback');
    add_action('wp_ajax_nopriv_check_duplicate_product', 'mep_check_duplicate_product_callback');
    function mep_check_duplicate_product_callback() {

        $product_id = intval($_POST['product_id']);
        $is_duplicate = false;

        foreach(WC()->cart->get_cart() as $item) {
            if($item['product_id'] == $product_id) {
                $is_duplicate = true;
                break;
            }
        }

        wp_send_json(array('duplicate' => $is_duplicate));
    }

    add_action('before_delete_post', 'mep_delete_linked_wc_product');

    function mep_delete_linked_wc_product($post_id) {

        // avoid autosave / revision
        if (wp_is_post_revision($post_id)) {
            return;
        }

        // check your custom post type
        if (get_post_type($post_id) !== 'mep_events') {
            return;
        }

        // get linked product id
        $product_id = get_post_meta($post_id, 'link_wc_product', true);

        if ($product_id) {
            wp_delete_post($product_id, true); // true = force delete
        }
    }
    add_action( 'wp_ajax_mep_gat_event_list_all', 'mep_gat_event_list_all' );
    add_action( 'wp_ajax_nopriv_mep_gat_event_list_all', 'mep_gat_event_list_all');
    function mep_gat_event_list_all() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
            wp_send_json_error( 'Invalid nonce!' ); // Prevent unauthorized access
            wp_die();
        }
        $unq_id              = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $style              = isset( $_POST['style'] ) ? sanitize_text_field( wp_unslash( $_POST['style'] ) ) : '';
        $column              = isset( $_POST['column'] ) ? sanitize_text_field( wp_unslash( $_POST['column'] ) ) : '';
        $cat              = isset( $_POST['cat'] ) ? sanitize_text_field( wp_unslash( $_POST['cat'] ) ) : '';
        $org              = isset( $_POST['org'] ) ? sanitize_text_field( wp_unslash( $_POST['org'] ) ) : '';
        $tag              = isset( $_POST['tag'] ) ? sanitize_text_field( wp_unslash( $_POST['tag'] ) ) : '';
        $city              = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
        $country              = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
        $status              = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
        $year              = isset( $_POST['year'] ) ? sanitize_text_field( wp_unslash( $_POST['year'] ) ) : '';
        $sort              = isset( $_POST['sort'] ) ? sanitize_text_field( wp_unslash( $_POST['sort'] ) ) : '';
        $show              = isset( $_POST['show'] ) ? sanitize_text_field( wp_unslash( $_POST['show'] ) ) : '';
        $pagination              = isset( $_POST['pagination'] ) ? sanitize_text_field( wp_unslash( $_POST['pagination'] ) ) : '';
        $pagination_style              = isset( $_POST['pagination_style'] ) ? sanitize_text_field( wp_unslash( $_POST['pagination_style'] ) ) : '';
        $loop       = MPWEM_Query::event_list_query( $show,$status,$sort);
        $total_item = $loop->found_posts;
        while ( $loop->have_posts() ) {
            $loop->the_post();
            $event_id = get_the_id();
            if ( $style == 'grid' && (int) $column > 0 && $pagination != 'carousal' ) {
                $columnNumber = 'column_style';
                $width        = 100 / (int) $column;
            } elseif ( $pagination == 'carousal' && $style == 'grid' ) {
                $columnNumber = 'grid';
                $width        = 100;
            } else {
                $columnNumber = 'one_column';
                $width        = 100;
            }
            //echo $event_id;
            do_action( 'mep_event_list_shortcode', $event_id, $columnNumber, $style, $width, $unq_id );
        }
        wp_reset_postdata();
        die();
    }
    add_action( 'wp_ajax_mep_gat_event_calender', 'gat_event_calender' );
    add_action( 'wp_ajax_nopriv_mep_gat_event_calender', 'gat_event_calender');
    function gat_event_calender() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
            wp_send_json_error( 'Invalid nonce!' ); // Prevent unauthorized access
            wp_die();
        }

		// Every value here comes from an unauthenticated request. It used to be
		// concatenated into a "[mep-event-calendar ...]" string for do_shortcode(),
		// and esc_attr() leaves [ and ] alone, so a value like `x] [any_shortcode]`
		// closed the tag early and ran any shortcode on the site. The values now go
		// to the calendar callback as an array and are never parsed as shortcode
		// markup. Organizers are also matched by name, so the free-text values only
		// lose the shortcode delimiters; status and year are allow-listed.
		$text = static function ( $key, $default ) {
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
			return str_replace( array( '[', ']' ), '', $value );
		};

		$cat     = $text( 'cat', '0' );
		$org     = $text( 'org', '0' );
		$tag     = $text( 'tag', '0' );
		$city    = $text( 'city', '' );
		$country = $text( 'country', '' );
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'upcoming';
		$status  = in_array( $status, array( 'upcoming', 'all', 'expired' ), true ) ? $status : 'upcoming';
		$year    = isset( $_POST['year'] ) ? sanitize_text_field( wp_unslash( $_POST['year'] ) ) : '';
		$year    = preg_match( '/^\d{4}$/', $year ) ? $year : '';

		$shortcode_atts = array(
			'cat'     => $cat,
			'org'     => $org,
			'tag'     => $tag,
			'city'    => $city,
			'country' => $country,
			'status'  => $status,
			// Fixed by Shahnur — 2026-04-22 11:27 AM (Asia/Dhaka)
			'split_multi_day' => 'yes',
		);

		if ( ! empty( $year ) ) {
			$shortcode_atts['year'] = $year;
		}

		// Empty and '0' values were left out of the old shortcode string so the
		// calendar's own defaults applied; keep that.
		$atts = array();
		foreach ( $shortcode_atts as $key => $value ) {
			if ( $value !== '' && $value !== '0' ) {
				$atts[ $key ] = $value;
			}
		}

		global $shortcode_tags;
		$callback = isset( $shortcode_tags['mep-event-calendar'] ) ? $shortcode_tags['mep-event-calendar'] : null;
		if ( is_callable( $callback ) ) {
			echo call_user_func( $callback, $atts, '', 'mep-event-calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- calendar markup, escaped by its renderer.
		}
        die();
    }

	if ( ! function_exists( 'mep_is_viewable_event' ) ) {
		/**
		 * Whether the current visitor may see this event's details.
		 *
		 * The public AJAX endpoints take an event id from the request; without this
		 * they answered for drafts, private events and posts of any other type.
		 * Editors previewing an unpublished event still get an answer. A password
		 * protected event answers only once the visitor has entered its password.
		 *
		 * @param mixed $event_id Event post id.
		 * @return bool
		 */
		function mep_is_viewable_event( $event_id ) {
			$event_id = absint( $event_id );
			if ( ! $event_id || 'mep_events' !== get_post_type( $event_id ) ) {
				return false;
			}
			if ( post_password_required( $event_id ) ) {
				return false;
			}
			if ( 'publish' === get_post_status( $event_id ) ) {
				return true;
			}
			return current_user_can( 'read_post', $event_id );
		}
	}

	if ( ! function_exists( 'mep_filter_public_related_events' ) ) {
		/**
		 * Related events an event page may show to anyone.
		 *
		 * The related list is stored as chosen in the editor, and a chosen event can
		 * later be drafted, made private, trashed or given a password.
		 *
		 * @param mixed $event_ids Related event ids.
		 * @return array
		 */
		function mep_filter_public_related_events( $event_ids ) {
			return array_filter( (array) $event_ids, static function ( $event_id ) {
				$event_id = absint( $event_id );
				if (
					! $event_id
					|| 'mep_events' !== get_post_type( $event_id )
					|| 'publish' !== get_post_status( $event_id )
					|| post_password_required( $event_id )
				) {
					return false;
				}
				if ( apply_filters( 'mep_hide_expired_related_events', true, $event_id ) ) {
					$no_date = get_post_meta( $event_id, 'mep_event_no_date', true );
					if ( 'yes' !== $no_date && class_exists( 'MPWEM_Functions' ) ) {
						$upcoming_dates = MPWEM_Functions::get_dates( $event_id );
						if ( empty( $upcoming_dates ) ) {
							return false;
						}
					}
				}
				return true;
			} );
		}
	}

    add_action( 'wp_ajax_mep_change_date_status','mep_change_date_status' );
    add_action( 'wp_ajax_nopriv_mep_change_date_status', 'mep_change_date_status');
function mep_change_date_status() {
    // The script on the event page always sends this nonce. On failure the date
    // line is simply left empty rather than filled with an error payload.
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
        die();
    }
    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! mep_is_viewable_event( $post_id ) ) {
        die();
    }
    $event_infos              =  MPWEM_Functions::get_all_info( $post_id );
    $_single_event_setting_sec = get_option('single_event_setting_sec');
    $icon_setting_sec = get_option('icon_setting_sec');
    $single_event_setting_sec = is_array($_single_event_setting_sec) && !empty($_single_event_setting_sec) ? $_single_event_setting_sec : [];
    $hide_date_details        = is_array($single_event_setting_sec) && array_key_exists( 'mep_event_hide_date_from_details', $single_event_setting_sec ) ? $single_event_setting_sec['mep_event_hide_date_from_details'] : 'no';
    $upcoming_date            = isset( $_POST['dates'] ) ? sanitize_text_field( wp_unslash( $_POST['dates'] ) ) : '';

    if ( $hide_date_details == 'no' && $upcoming_date ) {

        $icon_setting_sec = empty($icon_setting_sec) && ! is_array( $icon_setting_sec ) ? [] : $icon_setting_sec;
        $mep_event_date_icon = is_array($icon_setting_sec) && array_key_exists( 'mep_event_date_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_date_icon'] : 'far fa-calendar-alt';
        echo mep_get_email_datetime_text( $post_id, $upcoming_date, 'date-text' );
    }
    die();
}

    add_action( 'wp_ajax_mep_change_time_status','mep_change_time_status' );
    add_action( 'wp_ajax_nopriv_mep_change_time_status', 'mep_change_time_status');
    function mep_change_time_status() {
        // Same rules as mep_change_date_status(); the page script sends this nonce too.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mpwem_nonce' ) ) {
            die();
        }
        $event_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( $event_id > 0 && mep_is_viewable_event( $event_id ) ) {
            $event_infos = MPWEM_Functions::get_all_info($event_id);
            $all_dates = MPWEM_Functions::get_dates($event_id);
            $upcoming_date = is_array($event_infos) && array_key_exists( 'upcoming_date', $event_infos ) ? $event_infos['upcoming_date'] : '';
            $all_times = MPWEM_Functions::get_times($event_id, $all_dates, $upcoming_date);
            $_single_event_setting_sec = get_option('single_event_setting_sec');
            $icon_setting_sec = get_option('icon_setting_sec');
            $single_event_setting_sec = is_array($_single_event_setting_sec) && !empty($_single_event_setting_sec) ? $_single_event_setting_sec : [];
            $hide_time_details = is_array($single_event_setting_sec) && array_key_exists( 'mep_event_hide_time_from_details', $single_event_setting_sec ) ? $single_event_setting_sec['mep_event_hide_time_from_details'] : 'no';
            if ($hide_time_details == 'no' && $upcoming_date && MPWEM_Global_Function::check_time_exit_date($upcoming_date)) {

                $icon_setting_sec = empty($icon_setting_sec) && !is_array($icon_setting_sec) ? [] : $icon_setting_sec;
                $mep_event_time_icon = is_array($icon_setting_sec) && array_key_exists( 'mep_event_time_icon', $icon_setting_sec ) ? $icon_setting_sec['mep_event_time_icon'] : 'fas fa-clock';
                $date_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                if ($date_type == 'no' || $date_type == 'yes') {
                    $first_date = is_array($all_dates) && !empty($all_dates) ? current($all_dates) : [];
                    $start_time = is_array($first_date) && array_key_exists('time', $first_date) ? $first_date['time'] : '';
                } else {
                    $date = current($all_dates);
                    $all_times = MPWEM_Functions::get_times($event_id, $all_dates, $date);
                    if (is_array($all_times) && sizeof($all_times) > 0) {
                        $time = current($all_times);
                        $time_info = is_array($time) && array_key_exists( 'start', $time ) ? $time['start'] : [];
                        if (is_array($time_info) && sizeof($time_info) > 0) {
                            $time = is_array($time_info) && array_key_exists( 'time', $time_info ) ? $time_info['time'] : '';
                            if ($time) {
                                $start_time = $date . ' ' . $time;
                            }
                        }
                    }
                }
                $url_date = MPWEM_Functions::get_requested_date();
                $all_dates   = MPWEM_Functions::get_dates( $event_id );
                $all_times   = MPWEM_Functions::get_times( $event_id, $all_dates, $url_date );
                $upcoming_date                           =isset( $_POST['dates'] ) ? sanitize_text_field( wp_unslash( $_POST['dates'] ) ) : '';
                // strtotime() first: get_mep_datetime() builds a DateTime without a
                // try/catch, and date_parse() above accepts strings DateTime rejects.
                if (MPWEM_Global_Function::check_time_exit_date($upcoming_date) && false !== strtotime($upcoming_date)) {
                    echo get_mep_datetime($upcoming_date, 'time');
                }
            }
        }
        die();
    }

    add_action( 'admin_init', 'mep_gq_update' );
    function mep_gq_update() {
        if ( get_option( 'mpwem_gq_update' ) != 'completed' ) {
            $gq_type = MPWEM_Global_Function::get_settings( 'mep_gq_settings', 'mep_gq_type' );
            if ( $gq_type ) {
                $query = MPWEM_Query::query_post_type( MPWEM_Functions::get_cpt() );
                foreach ( $query->posts as $result ) {
                    $post_id = $result->ID;
                    if ( $gq_type == 'global' ) {
                        update_post_meta( $post_id, 'mep_gq_type', $gq_type );
                    } else {
                        update_post_meta( $post_id, 'mep_gq_type', 'date_wise' );
                    }
                }
            }
            $args = array(
                'post_type'      => 'mep_events',
                'posts_per_page' => - 1
            );
            $qr   = new WP_Query( $args );
            foreach ( $qr->posts as $result ) {
                $post_id   = $result->ID;
                $seat_left = mep_count_total_available_seat( $post_id );
                update_post_meta( $post_id, 'mep_total_seat_left', $seat_left );
            }
            update_option( 'mpwem_gq_update', 'completed' );
        }
    }
    if ( ! class_exists( 'MPWEMAGQ_Functions' ) ) {
        class MPWEMAGQ_Functions {
            public function __construct() {

                add_filter( 'filter_mpwem_gq_ticket', [ $this, 'gq_ticket' ], 99, 3 );
                add_filter( 'filter_mpwem_gq_ex_service', [ $this, 'gq_ex_service' ], 99, 3 );
                add_filter( 'mpwem_event_total_seat_counts', [ $this, 'event_total_seat' ], 99, 3 );
                add_filter( 'mpwem_event_total_ex_counts', [ $this, 'event_total_ex' ], 99, 3 );
                add_filter( 'mpwem_event_total_resv_seat_count', [ $this, 'event_total_resv_seat' ], 99, 3 );
                add_filter( 'mpwem_event_total_resv_ex_count', [ $this, 'event_total_resv_ex' ], 99, 3 );
                add_filter( 'mep_event_total_seat_count_checkout', [ $this, 'event_total_seat_checkout' ], 99, 3 );
                add_filter( 'mpwem_gq_qty_statistics', [ $this, 'gq_qty_statistics' ], 99, 3 );
                add_action( 'mpwem_gq_statistics', [ $this, 'gq_statistics' ], 10, 3 );
                add_action( 'mepgq_max_qty_hook', [ $this, 'max_qty_hook_func' ], 10, 3 );
                add_action( 'mepgq_max_ex_qty_hook', [ $this, 'max_ex_qty_hook_func' ], 10, 3 );
            }
            public function gq_ticket( $total_seat, $available, $event_id ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $total_seat = $available;
                }
                return $total_seat;
            }
            public function gq_ex_service( $total_seat, $available, $event_id ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'ex_enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $total_seat = $available;
                }
                return $total_seat;
            }
            public function event_total_seat( $total_seat, $event_id, $date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' ) {
                        $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_total_seat', $total_seat );
                    } else {
                        if ( $recurring == 'yes' && $date ) {
                            $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                            $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                            $start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
                            if ( strtotime( $date ) == strtotime( $start_date_time ) ) {
                                $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'event_date_gq', $total_seat );
                            } else {
                                $more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
                                if ( sizeof( $more_dates ) > 0 ) {
                                    foreach ( $more_dates as $more_date ) {
                                        $more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
                                        $more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
                                        $more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
                                        if ( strtotime( $date ) == strtotime( $more_start_date_time ) ) {
                                            $total_seat = is_array($more_date) && array_key_exists( 'event_date_gq_md', $more_date ) ? $more_date['event_date_gq_md'] : $total_seat;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return $total_seat;
            }
            public function event_total_ex( $total_seat, $event_id, $date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'ex_enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'ex_mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' ) {
                        $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'ex_mep_gq_total_seat', $total_seat );
                    } else {
                        if ( $recurring == 'yes' && $date ) {
                            $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                            $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                            $start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
                            if ( strtotime( $date ) == strtotime( $start_date_time ) ) {
                                $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'ex_event_date_gq', $total_seat );
                            } else {
                                $more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
                                if ( sizeof( $more_dates ) > 0 ) {
                                    foreach ( $more_dates as $more_date ) {
                                        $more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
                                        $more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
                                        $more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
                                        if ( strtotime( $date ) == strtotime( $more_start_date_time ) ) {
                                            $total_seat = is_array($more_date) && array_key_exists( 'ex_event_date_gq_md', $more_date ) ? $more_date['ex_event_date_gq_md'] : $total_seat;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return $total_seat;
            }
            public function event_total_resv_seat( $total_seat, $event_id, $date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' ) {
                        $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_total_resv_seat', $total_seat );
                    } else {
                        if ( $recurring == 'yes' && $date ) {
                            $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                            $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                            $start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
                            if ( strtotime( $date ) == strtotime( $start_date_time ) ) {
                                $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'event_date_gq_rev', $total_seat );
                            } else {
                                $more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
                                if ( sizeof( $more_dates ) > 0 ) {
                                    foreach ( $more_dates as $more_date ) {
                                        $more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
                                        $more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
                                        $more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
                                        if ( strtotime( $date ) == strtotime( $more_start_date_time ) ) {
                                            $total_seat = is_array($more_date) && array_key_exists( 'event_date_gq_md_rev', $more_date ) ? $more_date['event_date_gq_md_rev'] : $total_seat;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return $total_seat;
            }
            public function event_total_resv_ex( $total_seat, $event_id, $date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'ex_enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'ex_mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' ) {
                        $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'ex_mep_gq_total_resv_seat', $total_seat );
                    } else {
                        if ( $recurring == 'yes' && $date ) {
                            $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                            $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                            $start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
                            if ( strtotime( $date ) == strtotime( $start_date_time ) ) {
                                $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'ex_event_date_gq_rev', $total_seat );
                            } else {
                                $more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
                                if ( sizeof( $more_dates ) > 0 ) {
                                    foreach ( $more_dates as $more_date ) {
                                        $more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
                                        $more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
                                        $more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
                                        if ( strtotime( $date ) == strtotime( $more_start_date_time ) ) {
                                            $total_seat = is_array($more_date) && array_key_exists( 'ex_event_date_gq_md_rev', $more_date ) ? $more_date['ex_event_date_gq_md_rev'] : $total_seat;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return $total_seat;
            }
            public function event_total_seat_checkout( $total_seat, $event_id, $event_date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' ) {
                        $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_total_seat', $total_seat );
                    } else {
                        if ( $recurring == 'yes' && $event_date ) {
                            $start_date      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_date' );
                            $start_time      = MPWEM_Global_Function::get_post_info( $event_id, 'event_start_time' );
                            $start_date_time = $start_time ? $start_date . ' ' . $start_time : $start_date;
                            if ( strtotime( $event_date ) == strtotime( $start_date_time ) ) {
                                $total_seat = MPWEM_Global_Function::get_post_info( $event_id, 'event_date_gq', $total_seat );
                            } else {
                                $more_dates = MPWEM_Global_Function::get_post_info( $event_id, 'mep_event_more_date', [] );
                                if ( sizeof( $more_dates ) > 0 ) {
                                    foreach ( $more_dates as $more_date ) {
                                        $more_start_date      = is_array($more_date) && array_key_exists( 'event_more_start_date', $more_date ) ? $more_date['event_more_start_date'] : '';
                                        $more_start_time      = is_array($more_date) && array_key_exists( 'event_more_start_time', $more_date ) ? $more_date['event_more_start_time'] : '';
                                        $more_start_date_time = $more_start_time ? $more_start_date . ' ' . $more_start_time : $more_start_date;
                                        if ( strtotime( $event_date ) == strtotime( $more_start_date_time ) ) {
                                            $total_seat = is_array($more_date) && array_key_exists( 'event_date_gq_md', $more_date ) ? $more_date['event_date_gq_md'] : $total_seat;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                return $total_seat;
            }
            public function gq_qty_statistics( $ticket_qty, $event_id ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    return null;
                }
                return $ticket_qty;
            }
            public function gq_statistics( $event_id, $date ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $total   = MPWEM_Functions::get_total_ticket( $event_id, $date );
                    $reserve = MPWEM_Functions::get_reserve_ticket( $event_id, $date );
                    $sold    = MPWEM_Functions::get_total_sold( $event_id, $date )
                    ?>
                    <tr>
                        <th><?php esc_html_e( '🌐 Global Quantity (All Ticket Types)', 'mage-eventpress' ); ?></th>
                        <th><?php echo esc_html( $total ); ?></th>
                        <th><?php echo esc_html( $reserve ); ?></th>
                        <th><?php echo esc_html( $sold ); ?></th>
                        <th><?php echo esc_html( $total - $reserve - $sold ); ?></th>
                    </tr>
                    <?php
                }
            }
            public function max_qty_hook_func( $event_id, $available = 0, $date = '' ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' || ( $recurring == 'yes' && $date ) ) {
                        ?>
                        <input type="hidden" name="mepgq_max_qty" value="<?php echo esc_attr($available); ?>"/>
                        <?php
                    }
                }
            }
            public function max_ex_qty_hook_func( $event_id, $available = 0, $date = '' ) {
                $event_global_qty_status = MPWEM_Global_Function::get_post_info( $event_id, 'ex_enable_global_qty', 'off' );
                if ( $event_global_qty_status == 'on' ) {
                    $mep_gq_type = MPWEM_Global_Function::get_post_info( $event_id, 'ex_mep_gq_type', 'global' );
                    $recurring   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_recurring', 'no' );
                    if ( $mep_gq_type == 'global' || ( $recurring == 'yes' && $date ) ) {
                        ?>
                        <input type="hidden" name="mepgq_max_ex_qty" value="<?php echo $available; ?>"/>
                        <?php
                    }
                }
            }
        }
        new MPWEMAGQ_Functions();
    }
    if ( ! function_exists( 'mep_gq_ticket_total_sold' ) ) {
        function mep_gq_ticket_total_sold( $event_id, $date = '' ) {
            $date = mep_event_date_query_value( $date );
            if ( $date ) {
                $args = array(
                    'post_type'      => 'mep_events_attendees',
                    'posts_per_page' => - 1,
                    'meta_query'     => array(
                        'relation' => 'AND',
                        array(
                            'relation' => 'AND',
                            array(
                                'key'     => 'ea_event_id',
                                'value'   => $event_id,
                                'compare' => '='
                            ),
                            array(
                                'key'     => 'ea_event_date',
                                'value'   => $date,
                                'compare' => 'LIKE'
                            )
                        ),
                        array(
                            'relation' => 'OR',
                            array(
                                'key'     => 'ea_order_status',
                                'value'   => 'processing',
                                'compare' => '='
                            ),
                            array(
                                'key'     => 'ea_order_status',
                                'value'   => 'completed',
                                'compare' => '='
                            )
                        )
                    )
                );
            } else {
                $args = array(
                    'post_type'      => 'mep_events_attendees',
                    'posts_per_page' => - 1,
                    'meta_query'     => array(
                        'relation' => 'AND',
                        array(
                            'relation' => 'AND',
                            array(
                                'key'     => 'ea_event_id',
                                'value'   => $event_id,
                                'compare' => '='
                            )
                        ),
                        array(
                            'relation' => 'OR',
                            array(
                                'key'     => 'ea_order_status',
                                'value'   => 'processing',
                                'compare' => '='
                            ),
                            array(
                                'key'     => 'ea_order_status',
                                'value'   => 'completed',
                                'compare' => '='
                            )
                        )
                    )
                );
            }
            $loop = new WP_Query( mep_as_count_query_args( $args ) );
            return $loop->post_count;
        }
    }
    add_filter( 'mep_event_total_seat_counts', 'mep_gq_modifiy_event_total_seat', 99, 2 );
    add_filter( 'mep_event_total_seat_count', 'mep_gq_modifiy_event_total_seat', 99, 2 );
    function mep_gq_modifiy_event_total_seat( $total_seat, $event_id ) {
        $global_qty_status       = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
        $event_global_qty_status = get_post_meta( $event_id, 'enable_global_qty', true ) ? get_post_meta( $event_id, 'enable_global_qty', true ) : 'off';
        $recurring               = get_post_meta( $event_id, 'mep_enable_recurring', true ) ? get_post_meta( $event_id, 'mep_enable_recurring', true ) : 'no';
        // mep_gq_type is 'global' ("Full Event Base") or 'date_wise' ("Particular Date Wise") -
        // never 'yes'/'no' - so comparing against 'yes' here always evaluated false, making this
        // Single Event override permanently dead regardless of the admin's Global Quantity setting.
        if ( $recurring == 'no' && $global_qty_status == 'global' && $event_global_qty_status == 'on' ) {
            $total_seat = get_post_meta( $event_id, 'mep_gq_total_seat', true ) ? get_post_meta( $event_id, 'mep_gq_total_seat', true ) : $total_seat;
        }
        return $total_seat;
    }
    function mep_gq_get_event_dates_arr( $event_id ) {
        $event_start_datetime  = get_post_meta( $event_id, 'event_start_datetime', true ) ? date( 'Y-m-d H:i', strtotime( get_post_meta( $event_id, 'event_start_datetime', true ) ) ) : '';
        $event_expire_datetime = get_post_meta( $event_id, 'event_end_datetime', true );
        $event_gq_default      = get_post_meta( $event_id, 'event_date_gq', true );
        $event_more_dates      = get_post_meta( $event_id, 'mep_event_more_date', true ) ? get_post_meta( $event_id, 'mep_event_more_date', true ) : [];
        $date_arr              = array(
            array(
                'start' => $event_start_datetime,
                'end'   => $event_expire_datetime,
                'gq'    => $event_gq_default
            )
        );
        $m_date_arr            = [];
        if ( sizeof( $event_more_dates ) > 0 ) {
            $i = 0;
            foreach ( $event_more_dates as $mdate ) {
                $mstart                    = date( 'Y-m-d H:i', strtotime( $mdate['event_more_start_date'] . ' ' . $mdate['event_more_start_time'] ) );
                $mend                      = $mdate['event_more_end_date'] . ' ' . $mdate['event_more_end_time'];
                $m_date_arr[ $i ]['start'] = $mstart;
                $m_date_arr[ $i ]['end']   = $mend;
                $m_date_arr[ $i ]['gq']    = $mdate['event_date_gq_md'];
                $i ++;
            }
        }
        $event_dates = array_merge( $date_arr, $m_date_arr );
// echo '<pre>'; print_r($event_dates); echo '</pre>';
        return $event_dates;
    }
    function mep_gq_get_datewise_gq( $event_id, $date ) {
        $date_arr = mep_gq_get_event_dates_arr( $event_id );
        $gq       = '';
        foreach ( $date_arr as $_date_arr ) {
            if ( $_date_arr['start'] === $date ) {
                $gq = $_date_arr['gq'];
            }
        }
        return $gq;
    }
    function mep_gq_check_datewise_data( $event_id ) {
        $mep_event_ticket_type = get_post_meta( $event_id, 'mep_event_ticket_type', true ) ? get_post_meta( $event_id, 'mep_event_ticket_type', true ) : array();
        $date_arr              = mep_gq_get_event_dates_arr( $event_id );
        $gq                    = 0;
        foreach ( $date_arr as $_date_arr ) {
            $gq = (int) $_date_arr['gq'] + $gq;
        }
        return $gq;
    }
    add_filter( 'mep_event_total_seat_count', 'mep_gq_modifiy_event_total_seat_label', 90, 2 );
    function mep_gq_modifiy_event_total_seat_label( $total_left, $post_id ) {
        // enable_global_qty is 'on'/'off' (see save_global_quantity()) - never 'yes', so this
        // comparison always evaluated false, same copy-paste mistake as
        // mep_gq_modifiy_event_total_seat() above.
        $event_global_qty_status = get_post_meta( $post_id, 'enable_global_qty', true ) ? get_post_meta( $post_id, 'enable_global_qty', true ) : 'off';
        $count_datewise_gq       = mep_gq_check_datewise_data( $post_id );
        $total_left_gq           = $event_global_qty_status == 'on' || $count_datewise_gq > 0 ? 1 : $total_left;
        return $total_left_gq;
    }
    add_filter( 'mep_total_available_seat', 'mep_gq_modifiy_event_ticket_type_total_seat', 90, 4 );
    function mep_gq_modifiy_event_ticket_type_total_seat( $total_left, $event_id, $field = '', $event_date = '' ) {
        $mep_gq_type             = MPWEM_Global_Function::get_post_info( $event_id, 'mep_gq_type', 'global' );
        $event_global_qty_status = get_post_meta( $event_id, 'enable_global_qty', true ) ? get_post_meta( $event_id, 'enable_global_qty', true ) : 'off';
        if ( $mep_gq_type == 'global' && $event_global_qty_status == 'on' ) {
            $total_seat = (int) get_post_meta( $event_id, 'mep_gq_total_seat', true );
            $total_resv = get_post_meta( $event_id, 'mep_gq_total_resv_seat', true ) ? get_post_meta( $event_id, 'mep_gq_total_resv_seat', true ) : 0;
            $total_sold = ! empty( $event_date ) ? (int) mep_gq_ticket_total_sold( $event_id, $event_date ) : (int) mep_ticket_sold( $event_id );
            $total_left = (int) $total_seat - ( (int) $total_sold + (int) $total_resv );
        } elseif ( $mep_gq_type == 'datewise' ) {
            $total_seat  = mep_gq_get_datewise_gq( $event_id, $event_date );
            $total_resv  = get_post_meta( $event_id, 'mep_gq_total_resv_seat', true ) ? get_post_meta( $event_id, 'mep_gq_total_resv_seat', true ) : 0;
            $total_sold  = ! empty( $event_date ) ? (int) mep_gq_ticket_total_sold( $event_id, $event_date ) : (int) mep_ticket_sold( $event_id );
            $_total_left = (int) $total_seat - ( (int) $total_sold + (int) $total_resv );
            $total_left  = ! empty( $total_seat ) ? $_total_left : $total_left;
        }
        return apply_filters( 'mep_gq_total_left_sect', $total_left, $event_id, $event_date );
    }
    if (!is_plugin_active('woocommerce-event-manager-addon-early-bird/early-bird.php')) {
	    if ( ! function_exists( 'mep_early_bird_column' ) ) {
	    function mep_early_bird_column( $event_id ) {
        $show_advance_column = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_early_bird_status', 'off' );
        $active_category     = $show_advance_column == 'on' ? 'mActive' : 'mpwem-ticket-col-hidden';
        ?>
        <th class="_min_250 <?php echo esc_attr( $active_category ); ?>" data-collapse="#mep_enable_early_bird_status" title="<?php esc_attr_e( 'Sale Start Date & Time', 'mage-eventpress' ); ?>"><?php esc_html_e( 'Sale Start Date & Time', 'mage-eventpress' ); ?></th>
        <?php
    }
    }
    if ( ! function_exists( 'mep_early_bird_column_saved' ) ) {
    add_action( 'mpwem_add_sale_period_input_box', 'mep_early_bird_column_saved', 90, 2 );
    function mep_early_bird_column_saved( $event_id, $ticket_info = [] ) {
        $early_bird_status   = MPWEM_Global_Function::get_post_info( $event_id, 'mep_enable_early_bird_status', 'off' );
        $active_category     = $early_bird_status == 'on' ? 'mActive' : 'mpwem-ticket-col-hidden';
        $sale_start          = is_array($ticket_info) && array_key_exists( 'option_sale_start_date_t', $ticket_info ) ? $ticket_info['option_sale_start_date_t'] : '';
        ?>
        <div class="mpwem-card-date-wrapper <?php echo esc_attr( $active_category ); ?>" data-collapse="#mep_enable_early_bird_status">
            <div style="font-size: 11px; color: #646970; margin-bottom: 0;text-align:left; font-weight: 600; text-transform: uppercase;"><?php esc_html_e('Start Date', 'mage-eventpress'); ?></div>
            <div class="mpwem-card-date-field">
                <?php MPWEM_Date_Settings::date_item( 'option_sale_start_date[]', $sale_start ); ?>
                <label class="mpwem-card-time-field">
                    <input type="time" value="<?php echo esc_attr( strlen(trim((string)$sale_start)) > 10 ? date( 'H:i', strtotime( $sale_start ) ) : '' ); ?>" name="option_sale_start_time[]" class="formControl"/>
                </label>
            </div>
        </div>
        <?php
    }
    }
    if ( ! function_exists( 'mep_early_bird_save_data' ) ) {
        add_filter('mpwem_ticket_type_arr_save', 'mep_early_bird_save_data');
        function mep_early_bird_save_data($data) {
            $sale_start_date = isset($_POST['option_sale_start_date']) ? mage_array_strip($_POST['option_sale_start_date']) : array();
            $sale_start_time = isset($_POST['option_sale_start_time']) ? mage_array_strip($_POST['option_sale_start_time']) : array();
            
            if (is_array($sale_start_date) && sizeof($sale_start_date) > 0) {
                $count = count($data);
                for ($i = 0; $i < $count; $i++) {
                    if (is_array($data) && array_key_exists( $i, $data )) {
                        $s_date = isset($sale_start_date[$i]) ? stripslashes(strip_tags($sale_start_date[$i])) : '';
                        $s_time = isset($sale_start_time[$i]) ? stripslashes(strip_tags($sale_start_time[$i])) : '';
                        
                        $data[$i]['option_sale_start_date'] = $s_date;
                        $data[$i]['option_sale_start_time'] = $s_time;
                        $data[$i]['option_sale_start_date_t'] = trim($s_date . ' ' . $s_time);
                    }
                }
            }
            return $data;
        }
    }
    if ( ! function_exists( 'mep_early_bird_startdatetime' ) ) {
        add_filter('mep_sale_start_datetime', 'mep_early_bird_startdatetime', 10, 3);
        function mep_early_bird_startdatetime($date, $event_id, $field) {
            return isset($field['option_sale_start_date_t']) ? date('Y-m-d H:i', strtotime($field['option_sale_start_date_t'])) : $date;
        }
    }
    if ( ! function_exists( 'mpwem_early_date_filter' ) ) {
        add_filter('mpwem_early_date', 'mpwem_early_date_filter', 10, 3);
        function mpwem_early_date_filter($return, $ticket_type, $event_id) {
            $early_bird_status = get_post_meta( $event_id, 'mep_enable_early_bird_status', true );
            if ( $early_bird_status !== 'on' ) {
                return $return;
            }
            // A blank Sale Starts (saved as ' ') sets no limit; see get_ticket_sale_datetime().
            $sale_start_datetime = MPWEM_Functions::get_ticket_sale_datetime( $ticket_type, 'start' );
            if ($sale_start_datetime) {
                $current_time = current_time('Y-m-d H:i');
                if (strtotime($current_time) > strtotime($sale_start_datetime)) {
                    return true;
                } else {
                    return false;
                }
            }
            return $return;
        }
    }
    }
