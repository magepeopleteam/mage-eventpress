<?php
	/**
	 * Regression test: Shop Managers and other manage_woocommerce roles reach the Events
	 * screens meant for them, and nothing more.
	 *
	 * Since the Shop Manager grant was limited to registered Events pages, pages added
	 * with manage_options could never register for these users (core checks the
	 * capability before it registers a page), and a "no" given while admin_menu was still
	 * running was cached for the whole request. Move Attendees, Waitlist, Settings and
	 * the other pages below answered 403 even to WooCommerce's own Shop Manager.
	 *
	 * Checks, over real HTTP requests to this site:
	 *  - Administrator, Shop Manager and a custom "event coordinator" role (manage_woocommerce
	 *    without manage_options) open every Events page listed below; an Editor does not.
	 *  - MCP Server, Template Override and PDF Template Override stay Administrator-only.
	 *  - The grant does not follow an Events page name onto core screens.
	 *  - The Edit Attendee popup helpers and the Move Attendees AJAX answer the coordinator.
	 *  - The grant stays undecided while admin_menu runs, then follows page registration.
	 *  - Free and PRO carry the same copy of mep_is_shop_manager_eventpress_request().
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/shop-manager-event-pages.php
	 *
	 * Needs WooCommerce and this plugin active; PRO pages are checked when PRO is active.
	 * Refused on a "production" site unless `allow-production` is passed. Deletes the
	 * users and posts it creates.
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI.' );
	}
	if ( ! function_exists( 'mep_is_shop_manager_eventpress_request' ) || ! class_exists( 'WooCommerce' ) ) {
		WP_CLI::error( 'WooCommerce and Event Booking Manager for WooCommerce must be active.' );
	}
	$mep_sm_args = isset( $args ) && is_array( $args ) ? $args : array();
	if ( 'production' === wp_get_environment_type() && ! in_array( 'allow-production', $mep_sm_args, true ) ) {
		WP_CLI::error( 'This site reports a production environment; pass allow-production to override.' );
	}

	$mep_sm_pro     = defined( 'MPWEM_PLUGIN_DIR_PRO' ) || function_exists( 'mep_pro_grant_shop_manager_access' );
	$mep_sm_results = array();
	$mep_sm_check   = function ( $name, $pass, $detail = '' ) use ( &$mep_sm_results ) {
		$mep_sm_results[] = (bool) $pass;
		WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
	};
	$mep_sm_session = function ( $user_id ) {
		$expiration = time() + HOUR_IN_SECONDS;
		$token      = WP_Session_Tokens::get_instance( $user_id )->create( $expiration );
		$cookies    = array(
			AUTH_COOKIE      => wp_generate_auth_cookie( $user_id, $expiration, 'auth', $token ),
			LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user_id, $expiration, 'logged_in', $token ),
		);
		$nonce      = function ( $action ) use ( $user_id, $cookies ) {
			$saved                       = isset( $_COOKIE[ LOGGED_IN_COOKIE ] ) ? $_COOKIE[ LOGGED_IN_COOKIE ] : null;
			$_COOKIE[ LOGGED_IN_COOKIE ] = $cookies[ LOGGED_IN_COOKIE ];
			$prev                        = get_current_user_id();
			wp_set_current_user( $user_id );
			$value = wp_create_nonce( $action );
			wp_set_current_user( $prev );
			if ( null === $saved ) {
				unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
			} else {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $saved;
			}

			return $value;
		};

		return array( 'cookies' => $cookies, 'nonce' => $nonce );
	};
	$mep_sm_request = function ( $method, $url, $cookies, $body = array() ) {
		$args = array( 'cookies' => $cookies, 'timeout' => 60, 'redirection' => 0 );
		$res  = 'POST' === $method ? wp_remote_post( $url, $args + array( 'body' => $body ) ) : wp_remote_get( $url, $args );

		return is_wp_error( $res ) ? array( 'code' => 0, 'body' => $res->get_error_message() ) : array( 'code' => (int) wp_remote_retrieve_response_code( $res ), 'body' => wp_remote_retrieve_body( $res ) );
	};
	$mep_sm_denied = function ( $response ) {
		return 200 !== $response['code'] || false !== stripos( $response['body'], 'not allowed to access this page' );
	};

	$mep_sm_users = array();
	$mep_sm_posts = array();
	$mep_sm_role  = 'zz_mep_sm_coordinator';
	try {
		// The customer's coordinator role: WooCommerce order and post capabilities, no manage_options.
		remove_role( $mep_sm_role );
		add_role( $mep_sm_role, 'ZZ Event Coordinator', array_fill_keys( array( 'read', 'upload_files', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'edit_private_posts', 'manage_categories', 'manage_woocommerce', 'view_woocommerce_reports', 'edit_shop_order', 'read_shop_order', 'edit_shop_orders', 'edit_others_shop_orders', 'publish_shop_orders', 'read_private_shop_orders', 'edit_private_shop_orders', 'edit_published_shop_orders' ), true ) );
		$mep_sm_user = function ( $role ) use ( &$mep_sm_users ) {
			$id = wp_insert_user( array( 'user_login' => 'zz_mep_sm_' . $role, 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'zz-mep-sm-' . $role . '@example.com', 'role' => $role ) );
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id->get_error_message() );
			}
			$mep_sm_users[] = $id;

			return $id;
		};
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		if ( ! $admins ) {
			WP_CLI::error( 'Needs an administrator account.' );
		}
		$sessions = array(
			'administrator' => $mep_sm_session( (int) $admins[0] ),
			'shop_manager'  => $mep_sm_session( $mep_sm_user( 'shop_manager' ) ),
			'coordinator'   => $mep_sm_session( $mep_sm_user( $mep_sm_role ) ),
			'editor'        => $mep_sm_session( $mep_sm_user( 'editor' ) ),
		);

		$event          = wp_insert_post( array( 'post_type' => 'mep_events', 'post_status' => 'publish', 'post_title' => 'ZZ SM regression event', 'post_author' => (int) $admins[0] ) );
		$mep_sm_posts[] = $event;
		update_post_meta( $event, 'mep_event_ticket_type', array( array( 'option_name_t' => 'ZZ Adult', 'option_price_t' => '10', 'option_qty_t' => '5' ) ) );

		// --- Events pages over HTTP -----------------------------------------------------------
		// Warm-up: the first admin request after activation may redirect to a welcome screen.
		$mep_sm_request( 'GET', admin_url( 'edit.php?post_type=mep_events&page=mep_event_settings_page' ), $sessions['administrator']['cookies'] );
		$open_pages = array( 'mep_event_settings_page', 'mep_calendar_settings', 'mpwem_quick_setup', 'mep_event_status_page', 'attendee_list', 'mep_event_orders' );
		$admin_only = array( 'mep_template_override' );
		if ( $mep_sm_pro ) {
			$open_pages = array_merge( $open_pages, array( 'mep_attendee_move', 'mep_bulk_attendee_date_edit', 'view_waitlist', 'email_to_waitlist', 'mep_email_to_attendee', 'backend_order', 'mep_event_sales_report', 'mep_er_settings' ) );
			$admin_only = array_merge( $admin_only, array( 'mep_mcp', 'mpwem_pdf_template_override' ) );
		} else {
			WP_CLI::log( 'SKIP  PRO pages (PRO inactive)' );
		}
		foreach ( $open_pages as $page ) {
			$url = admin_url( 'edit.php?post_type=mep_events&page=' . $page );
			foreach ( array( 'administrator', 'shop_manager', 'coordinator' ) as $who ) {
				$res = $mep_sm_request( 'GET', $url, $sessions[ $who ]['cookies'] );
				$mep_sm_check( sprintf( '%s opens %s', $who, $page ), ! $mep_sm_denied( $res ), 'HTTP ' . $res['code'] );
			}
			$res = $mep_sm_request( 'GET', $url, $sessions['editor']['cookies'] );
			$mep_sm_check( sprintf( 'editor is refused %s', $page ), $mep_sm_denied( $res ), 'HTTP ' . $res['code'] );
		}
		foreach ( $admin_only as $page ) {
			$url = admin_url( 'edit.php?post_type=mep_events&page=' . $page );
			$res = $mep_sm_request( 'GET', $url, $sessions['administrator']['cookies'] );
			$mep_sm_check( sprintf( 'administrator opens %s', $page ), ! $mep_sm_denied( $res ), 'HTTP ' . $res['code'] );
			foreach ( array( 'shop_manager', 'coordinator' ) as $who ) {
				$res = $mep_sm_request( 'GET', $url, $sessions[ $who ]['cookies'] );
				$mep_sm_check( sprintf( '%s is still refused %s', $who, $page ), $mep_sm_denied( $res ), 'HTTP ' . $res['code'] );
			}
		}
		if ( $mep_sm_pro ) {
			$res = $mep_sm_request( 'GET', admin_url( 'edit.php?post_type=mep_events&page=mep_attendee_move' ), $sessions['coordinator']['cookies'] );
			$mep_sm_check( 'Move Attendees renders its form for the coordinator', false !== strpos( $res['body'], 'mep-attendee-move-wrap' ) );
			$res = $mep_sm_request( 'GET', admin_url( 'edit.php?post_type=mep_events' ), $sessions['coordinator']['cookies'] );
			$mep_sm_check( 'the Events menu lists Move Attendees and Waitlist for the coordinator', false !== strpos( $res['body'], 'page=mep_attendee_move' ) && false !== strpos( $res['body'], 'page=view_waitlist' ) );
		}

		// --- No grant on core screens ---------------------------------------------------------
		foreach ( array( 'options-general.php?page=mep_event_settings_page', 'options-general.php?page=mep_attendee_move', 'options-general.php', 'plugins.php?page=mep_attendee_move' ) as $core ) {
			foreach ( array( 'shop_manager', 'coordinator' ) as $who ) {
				$res = $mep_sm_request( 'GET', admin_url( $core ), $sessions[ $who ]['cookies'] );
				$mep_sm_check( sprintf( '%s gets no grant on %s', $who, $core ), $mep_sm_denied( $res ) || false === strpos( $res['body'], 'option-site-visibility' ), 'HTTP ' . $res['code'] );
			}
		}

		// --- AJAX used by the attendee screens ------------------------------------------------
		if ( $mep_sm_pro ) {
			$ajax = admin_url( 'admin-ajax.php' );
			$res  = $mep_sm_request( 'POST', $ajax, $sessions['coordinator']['cookies'], array( 'action' => 'get_event_ticket_types', 'event_id' => $event ) );
			$mep_sm_check( 'Edit Attendee popup lists ticket types for the coordinator', false !== strpos( $res['body'], 'mep_attendee_event_ticket_type' ), substr( wp_strip_all_tags( $res['body'] ), 0, 60 ) );
			$res = $mep_sm_request( 'POST', $ajax, $sessions['editor']['cookies'], array( 'action' => 'get_event_ticket_types', 'event_id' => $event ) );
			$mep_sm_check( 'Edit Attendee popup ticket types stay closed to an editor', false === strpos( $res['body'], 'mep_attendee_event_ticket_type' ) );
			$res  = $mep_sm_request( 'POST', $ajax, $sessions['coordinator']['cookies'], array( 'action' => 'get_mep_attendee_event_datetimes', 'event_id' => $event ) );
			$json = json_decode( $res['body'], true );
			$mep_sm_check( 'Edit Attendee popup dates answer the coordinator', is_array( $json ) && ! empty( $json['success'] ), 'HTTP ' . $res['code'] );
			$res  = $mep_sm_request( 'POST', $ajax, $sessions['editor']['cookies'], array( 'action' => 'get_mep_attendee_event_datetimes', 'event_id' => $event ) );
			$json = json_decode( $res['body'], true );
			$mep_sm_check( 'Edit Attendee popup dates stay closed to an editor', ! is_array( $json ) || empty( $json['success'] ), 'HTTP ' . $res['code'] );
			if ( class_exists( 'MPWEM_Attendee_Move' ) && defined( 'MPWEM_Attendee_Move::NONCE_ACTION' ) ) {
				foreach ( array( 'coordinator' => true, 'editor' => false ) as $who => $expected ) {
					$res  = $mep_sm_request( 'POST', $ajax, $sessions[ $who ]['cookies'], array( 'action' => 'mep_attendee_move_get_event_info', 'nonce' => $sessions[ $who ]['nonce']( MPWEM_Attendee_Move::NONCE_ACTION ), 'event_id' => $event ) );
					$json = json_decode( $res['body'], true );
					$mep_sm_check( sprintf( 'Move Attendees AJAX %s the %s', $expected ? 'answers' : 'refuses', $who ), $expected === ( is_array( $json ) && ! empty( $json['success'] ) ), 'HTTP ' . $res['code'] );
				}
			} else {
				WP_CLI::log( 'SKIP  Move Attendees AJAX (class or nonce constant not found)' );
			}
		}

		// --- Decision timing (unit) -----------------------------------------------------------
		global $pagenow, $wp_current_filter, $wp_actions, $_registered_pages;
		$saved = array( 'pagenow' => $pagenow, 'get' => $_GET, 'screen' => isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : null, 'actions' => isset( $wp_actions['admin_menu'] ) ? $wp_actions['admin_menu'] : null, 'registered' => $_registered_pages );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		$GLOBALS['current_screen'] = WP_Screen::get( 'edit-mep_events' );
		$pagenow                   = 'edit.php';
		$_GET                      = array( 'post_type' => 'mep_events', 'page' => 'zz_mep_sm_probe_page' );
		$wp_actions['admin_menu']  = 1;
		$wp_current_filter[]       = 'admin_menu';
		$mep_sm_check( 'the grant is undecided while admin_menu runs', null === mep_is_shop_manager_eventpress_request() );
		array_pop( $wp_current_filter );
		$_registered_pages = is_array( $_registered_pages ) ? $_registered_pages : array();
		$mep_sm_check( 'after admin_menu an unregistered page gets no grant', false === mep_is_shop_manager_eventpress_request() );
		$_registered_pages[ get_plugin_page_hookname( 'zz_mep_sm_probe_page', 'edit.php?post_type=mep_events' ) ] = true;
		$mep_sm_check( 'after admin_menu a page registered under Events gets the grant', true === mep_is_shop_manager_eventpress_request() );
		$pagenow           = $saved['pagenow'];
		$_GET              = $saved['get'];
		$_registered_pages = $saved['registered'];
		if ( null === $saved['actions'] ) {
			unset( $wp_actions['admin_menu'] );
		} else {
			$wp_actions['admin_menu'] = $saved['actions'];
		}
		$GLOBALS['current_screen'] = $saved['screen'];

		// --- Free and PRO helper copies -------------------------------------------------------
		if ( $mep_sm_pro && defined( 'WP_PLUGIN_DIR' ) && is_readable( WP_PLUGIN_DIR . '/mage-eventpress-pro/woocommerce-event-manager-pro.php' ) ) {
			$body = function ( $file ) {
				$src = (string) file_get_contents( $file );
				$at  = strpos( $src, 'function mep_is_shop_manager_eventpress_request()' );
				$end = false === $at ? false : strpos( $src, "\n\t}\n}", $at );

				return false === $end ? '' : preg_replace( '/\s+/', ' ', substr( $src, $at, $end - $at ) );
			};
			$free = $body( MPWEM_PLUGIN_DIR . '/woocommerce-event-press.php' );
			$pro  = $body( WP_PLUGIN_DIR . '/mage-eventpress-pro/woocommerce-event-manager-pro.php' );
			$mep_sm_check( 'free and PRO share the same mep_is_shop_manager_eventpress_request()', '' !== $free && $free === $pro, strlen( $free ) . ' / ' . strlen( $pro ) . ' chars' );
		}
	} finally {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $mep_sm_posts as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $mep_sm_users as $id ) {
			wp_delete_user( $id );
		}
		remove_role( $mep_sm_role );
	}

	$mep_sm_failed = count( array_filter( $mep_sm_results, function ( $r ) {
		return ! $r;
	} ) );
	WP_CLI::log( sprintf( '%d/%d checks passed.', count( $mep_sm_results ) - $mep_sm_failed, count( $mep_sm_results ) ) );
	if ( $mep_sm_failed ) {
		WP_CLI::error( sprintf( '%d check(s) failed.', $mep_sm_failed ) );
	}
	WP_CLI::success( 'Shop Manager Events pages regression passed.' );
