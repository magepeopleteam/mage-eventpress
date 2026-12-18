<?php
	/**
	 * Plugin Name: Event Booking Manager for WooCommerce
	 * Plugin URI: http://mage-people.com
	 * Description: A Complete Event Solution for WordPress by MagePeople..
	 * Version: 5.7.18
	 * Author: MagePeople Team
	 * Author URI: http://www.mage-people.com/
	 * Text Domain: mage-eventpress
	 * Domain Path: /languages/
	 */
	
	if (!defined('ABSPATH')) {
		die;
	} // Cannot access pages directly.

	require_once __DIR__ . '/vendor/appneck/wordpress-sdk/appneck-wordpress-sdk/appneck-sdk.php';
	appneck_sdk_load_latest();

	$GLOBALS['mage_eventpress_appneck_sdk'] = \Appneck\Sdk\Sdk::bootstrap(
		'pk_kPwWvzEZBtD3hCWNQtOFMdcIPEnXcxyA',  // your API key
		'sk_pW81mYkN7UbGmF7sw7fMxMp0WdTajG2wa5OcpAOViNTYUqBN', // your product secret
		'https://appneck.com',                  // the Appneck server URL
		__FILE__                                // so the SDK can hook activation/deactivation
	);

	include_once(ABSPATH . 'wp-admin/includes/plugin.php');
	if (!defined('MPWEM_PLUGIN_DIR')) {
		define('MPWEM_PLUGIN_DIR', dirname(__FILE__));
	}
	if (!defined('MPWEM_PLUGIN_URL')) {
		define('MPWEM_PLUGIN_URL', plugins_url() . '/' . plugin_basename(dirname(__FILE__)));
	}
	if (!defined('MPWEM_PLUGIN_VERSION')) {
		define('MPWEM_PLUGIN_VERSION', '5.7.18');
	}

	// Legacy Appsero tracking opt-in -> Appneck consent (so old opt-ins are not asked twice).
	require_once MPWEM_PLUGIN_DIR . '/inc/mep_appneck_consent_migration.php';

	// Declare High-Performance Order Storage support. WooCommerce hides the HPOS toggle
	// behind an incompatibility warning for every order-touching plugin that stays silent,
	// so this has to be stated explicitly. All order reads/writes in this plugin go through
	// the WC_Order CRUD API (see mep_get_order_meta_map() for the modules that used to read
	// orders with get_post_meta( $order_id )), which works under either storage engine.
	add_action( 'before_woocommerce_init', function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	} );

	// WooCommerce Fallback Stub Functions to prevent Fatal Errors when WooCommerce is inactive.
	// We hook this to plugins_loaded so that WooCommerce (if active or being activated) has loaded first,
	// preventing any redeclaration conflicts.
	add_action( 'plugins_loaded', 'mpwem_define_woocommerce_fallbacks', 1 );
	function mpwem_define_woocommerce_fallbacks() {
		if ( class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Detect if WooCommerce is being activated during this request to avoid redeclaration conflicts
		$is_activating = false;
		if ( isset( $GLOBALS['mpwem_activating_woocommerce'] ) && $GLOBALS['mpwem_activating_woocommerce'] ) {
			$is_activating = true;
		}
		if ( ! $is_activating && ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) || isset( $_SERVER['argv'] ) ) ) {
			// Web activation check (single or bulk). Bulk-selecting plugins and choosing
			// "Activate" from the Bulk actions dropdown sends action=activate-selected,
			// not "activate" — that case was previously missed entirely (the $_REQUEST
			// ['checked'] loop below was nested inside the 'activate'-only check), so
			// bulk-activating WooCommerce alongside other plugins still hit the
			// "Cannot redeclare get_woocommerce_currency_symbol()" fatal.
			if ( isset( $_REQUEST['action'] ) && in_array( $_REQUEST['action'], array( 'activate', 'activate-selected', 'error_scrape' ), true ) ) {
				if ( isset( $_REQUEST['plugin'] ) && strpos( $_REQUEST['plugin'], 'woocommerce.php' ) !== false ) {
					$is_activating = true;
				}
				if ( isset( $_REQUEST['checked'] ) && is_array( $_REQUEST['checked'] ) ) {
					foreach ( $_REQUEST['checked'] as $checked_plugin ) {
						if ( strpos( $checked_plugin, 'woocommerce.php' ) !== false ) {
							$is_activating = true;
							break;
						}
					}
				}
			}
			// CLI / script activation check
			if ( ! $is_activating && isset( $_SERVER['argv'] ) && is_array( $_SERVER['argv'] ) ) {
				foreach ( $_SERVER['argv'] as $arg ) {
					if ( strpos( $arg, 'woocommerce' ) !== false ) {
						$is_activating = true;
						break;
					}
				}
			}
		}

		if ( ! $is_activating ) {
			if ( ! class_exists( 'MPWEM_WC_Cart_Fallback' ) ) {
				class MPWEM_WC_Cart_Fallback {
					public function get_cart() { return array(); }
					public function empty_cart() {}
				}
			}
			if ( ! class_exists( 'MPWEM_WC_Customer_Fallback' ) ) {
				class MPWEM_WC_Customer_Fallback {
					public function get_is_vat_exempt() { return false; }
				}
			}
			if ( ! class_exists( 'MPWEM_WC_Fallback' ) ) {
				class MPWEM_WC_Fallback {
					public $cart;
					public $customer;
					public $version = '0.0.0';
					public function __construct() {
						$this->cart = new MPWEM_WC_Cart_Fallback();
						$this->customer = new MPWEM_WC_Customer_Fallback();
					}
				}
			}
			if ( ! function_exists( 'WC' ) ) {
				function WC() {
					static $instance = null;
					if ( null === $instance ) {
						$instance = new MPWEM_WC_Fallback();
					}
					return $instance;
				}
			}
			if ( ! function_exists( 'wc_get_orders' ) ) {
				function wc_get_orders( $args = array() ) { return array(); }
			}
			if ( ! function_exists( 'wc_get_order' ) ) {
				function wc_get_order( $order_id ) { return false; }
			}
			if ( ! function_exists( 'wc_get_product' ) ) {
				function wc_get_product( $product_id ) { return false; }
			}
			if ( ! function_exists( 'wc_price' ) ) {
				function wc_price( $price, $args = array() ) {
					$amount   = (float) $price;
					$settings = wp_parse_args(
						(array) get_option( 'mep_currency_settings', [] ),
						[
							'mep_currency_symbol'       => '$',
							'mep_currency_position'     => 'left',
							'mep_currency_decimal_sep'  => '.',
							'mep_currency_thousand_sep' => ',',
							'mep_currency_num_decimals' => 2,
						]
					);
					$symbol   = (string) $settings['mep_currency_symbol'];
					$position = (string) $settings['mep_currency_position'];
					$dec_sep  = (string) $settings['mep_currency_decimal_sep'];
					$thou_sep = (string) $settings['mep_currency_thousand_sep'];
					$decimals = (int) $settings['mep_currency_num_decimals'];
					$number   = number_format( $amount, $decimals, $dec_sep, $thou_sep );
					switch ( $position ) {
						case 'right':       return '<span class="woocommerce-Price-amount amount">' . $number . '<span class="woocommerce-Price-currencySymbol">' . esc_html( $symbol ) . '</span></span>';
						case 'left_space':  return '<span class="woocommerce-Price-amount amount"><span class="woocommerce-Price-currencySymbol">' . esc_html( $symbol ) . '</span>&nbsp;' . $number . '</span>';
						case 'right_space': return '<span class="woocommerce-Price-amount amount">' . $number . '&nbsp;<span class="woocommerce-Price-currencySymbol">' . esc_html( $symbol ) . '</span></span>';
						default:            return '<span class="woocommerce-Price-amount amount"><span class="woocommerce-Price-currencySymbol">' . esc_html( $symbol ) . '</span>' . $number . '</span>';
					}
				}
			}
			if ( ! function_exists( 'get_woocommerce_currency' ) ) {
				function get_woocommerce_currency() { return 'USD'; }
			}
			if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
				function get_woocommerce_currency_symbol( $currency = 'USD' ) {
					$settings = get_option( 'mep_currency_settings', [] );
					return isset( $settings['mep_currency_symbol'] ) ? (string) $settings['mep_currency_symbol'] : '$';
				}
			}
			if ( ! function_exists( 'wc_prices_include_tax' ) ) {
				function wc_prices_include_tax() { return false; }
			}
			if ( ! function_exists( 'wc_get_price_thousand_separator' ) ) {
				function wc_get_price_thousand_separator() {
					$settings = get_option( 'mep_currency_settings', [] );
					return isset( $settings['mep_currency_thousand_sep'] ) ? (string) $settings['mep_currency_thousand_sep'] : ',';
				}
			}
			if ( ! function_exists( 'wc_get_price_decimal_separator' ) ) {
				function wc_get_price_decimal_separator() {
					$settings = get_option( 'mep_currency_settings', [] );
					return isset( $settings['mep_currency_decimal_sep'] ) ? (string) $settings['mep_currency_decimal_sep'] : '.';
				}
			}
			if ( ! function_exists( 'is_woocommerce' ) ) {
				function is_woocommerce() { return false; }
			}
			if ( ! function_exists( 'is_product' ) ) {
				function is_product() { return false; }
			}
			if ( ! function_exists( 'wc_get_cart_url' ) ) {
				function wc_get_cart_url() { return ''; }
			}
			if ( ! function_exists( 'wc_get_checkout_url' ) ) {
				function wc_get_checkout_url() { return ''; }
			}
		}
	}

	if (is_plugin_active('woocommerce-event-manager-addon-recurring-event/recurring_events.php')) {
		deactivate_plugins( '/woocommerce-event-manager-addon-recurring-event/recurring_events.php' );
	}
	if (is_plugin_active('woocommerce-event-manager-addon-global-quantity/global-quantity.php')) {
		deactivate_plugins( '/woocommerce-event-manager-addon-global-quantity/global-quantity.php' );
	}
	if (is_plugin_active('woocommerce-event-manager-addon-early-bird/early-bird.php')) {
		deactivate_plugins( '/woocommerce-event-manager-addon-early-bird/early-bird.php' );
	}

	/**
	 * Set a transient on plugin activation to trigger the
	 * WooCommerce check / redirect on next admin page load.
	 */
	register_activation_hook( __FILE__, 'mpwem_on_plugin_activation' );
	function mpwem_on_plugin_activation() {
		set_transient( 'mpwem_plugin_activated', true, 60 );

		// Re-enable the first-run "Import Dummy Events" prompt on activation when the
		// site still has no published events. These flags otherwise persist across
		// deactivate/reactivate, so once dismissed/imported the prompt never returns.
		// (Query the DB directly: the mep_events post type may not be registered yet
		// at activation time.)
		global $wpdb;
		$published_events = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'mep_events' AND post_status = 'publish'"
		);
		if ( 0 === $published_events ) {
			delete_option( 'mep_dummy_already_inserted' );
			delete_option( 'mep_dummy_import_dismissed' );
		}
	}

	/**
	 * Always load the WooCommerce Installer module in admin.
	 * It handles: activation redirect when WooCommerce IS active,
	 * and shows the beautiful popup when WooCommerce is NOT active.
	 */
	if ( is_admin() ) {
		require_once MPWEM_PLUGIN_DIR . '/inc/MPWEM_Woo_Installer.php';
	}

	// add_action('activated_plugin', 'mep_event_activation_redirect');
	require_once MPWEM_PLUGIN_DIR . '/inc/MPWEM_Dependencies.php';
	require_once MPWEM_PLUGIN_DIR . '/inc/blocks.php';

	// Register block editor assets
	add_action('init', 'mep_register_block_assets');
	function mep_register_block_assets() {
		if (!function_exists('register_block_type')) {
			return;
		}

		// Register block editor script
		wp_register_script(
			'mep-blocks-editor',
			plugins_url('assets/blocks/event-list-block.js', __FILE__),
			array(
				'wp-blocks',
				'wp-i18n',
				'wp-element',
				'wp-editor',
				'wp-components',
				'wp-block-editor'
			),
			filemtime(plugin_dir_path(__FILE__) . 'assets/blocks/event-list-block.js'),
			array('in_footer' => true)
		);

		// Register editor styles
		wp_register_style(
			'mep-blocks-editor',
			plugins_url('assets/blocks/editor.css', __FILE__),
			array('wp-edit-blocks'),
			filemtime(plugin_dir_path(__FILE__) . 'assets/blocks/editor.css')
		);

		// Register front-end styles
		wp_register_style(
			'mep-blocks-style',
			plugins_url('assets/blocks/style.css', __FILE__),
			array(),
			filemtime(plugin_dir_path(__FILE__) . 'assets/blocks/style.css')
		);

		// Enqueue block editor assets
		if (is_admin()) {
			wp_enqueue_script('mep-blocks-editor');
			//wp_enqueue_style('mep-blocks-editor');
			// Register block editor script
			wp_register_script(
				'mep-blocks-editor',
				plugins_url('assets/blocks/event-list-block.js', __FILE__),
				array(
					'wp-blocks',
					'wp-i18n',
					'wp-element',
					'wp-editor',
					'wp-components',
					'wp-block-editor'
				),
				MPWEM_PLUGIN_VERSION,
				array('in_footer' => true)
			);

			// Register editor styles
			wp_register_style(
				'mep-blocks-editor',
				plugins_url('assets/blocks/editor.css', __FILE__),
				array('wp-edit-blocks'),
				MPWEM_PLUGIN_VERSION
			);

			// Register front-end styles
			wp_register_style(
				'mep-blocks-style',
				plugins_url('assets/blocks/style.css', __FILE__),
				array(),
				MPWEM_PLUGIN_VERSION
			);

			// Enqueue block editor assets
			if (is_admin()) {
				wp_enqueue_script('mep-blocks-editor');
				//wp_enqueue_style('mep-blocks-editor');
			}
		}

		// Added Settings link to plugin action links
		add_filter('plugin_action_links', 'mep_plugin_action_link', 10, 2);
		function mep_plugin_action_link($links_array, $plugin_file_name) {
			if (strpos($plugin_file_name, basename(__FILE__))) {
				array_unshift($links_array, '<a href="' . esc_url(admin_url()) . 'edit.php?post_type=mep_events&page=mep_event_settings_page">' . __('Settings', 'mage-eventpress') . '</a>');
			}
			return $links_array;
		}
		// Added links to plugin row meta
		add_filter('plugin_row_meta', 'mep_plugin_row_meta', 10, 2);
		function mep_plugin_row_meta($links_array, $plugin_file_name) {
			if (strpos($plugin_file_name, basename(__FILE__))) {
				if (! mep_check_plugin_installed('mage-eventpress-pro/woocommerce-event-manager-pro.php')) {
					$wbbm_links = array(
						'docs' => '<a href="' . esc_url("https://docs.mage-people.com/woocommerce-event-manager/") . '" target="_blank">' . __('Docs', 'mage-eventpress') . '</a>',
						'support' => '<a href="' . esc_url("https://mage-people.com/my-account") . '" target="_blank">' . __('Support', 'mage-eventpress') . '</a>',
						'get_pro' => '<a href="' . esc_url("https://mage-people.com/product/mage-woo-event-booking-manager-pro/") . '" target="_blank" class="mep_plugin_pro_meta_link">' . __('Upgrade to PRO Version', 'mage-eventpress') . '</a>'
					);
				}
				else {
					$wbbm_links = array(
						'docs' => '<a href="' . esc_url("https://docs.mage-people.com/woocommerce-event-manager/") . '" target="_blank">' . __('Docs', 'mage-eventpress') . '</a>',
						'support' => '<a href="' . esc_url("https://mage-people.com/my-account") . '" target="_blank">' . __('Support', 'mage-eventpress') . '</a>'
					);
				}
				$links_array = array_merge($links_array, $wbbm_links);
			}
			return $links_array;
		}
	}
	
	remove_action( 'admin_init', 'mep_re_meta_boxs',200);

/**
 * Grant WooCommerce Shop Managers access to Events plugin settings and menus.
 * Only runs when PRO version is not active to avoid conflicts.
 */
if ( ! function_exists( 'mep_pro_modify_admin_menu_capabilities' ) ) {
	add_action( 'admin_menu', 'mep_modify_admin_menu_capabilities', 999 );
	function mep_modify_admin_menu_capabilities() {
		// Only swap manage_options → manage_woocommerce when WooCommerce is active.
		// Without WooCommerce, manage_woocommerce is an unregistered capability so
		// no user would have it, which hides all plugin menus for everyone.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		global $menu, $submenu;

		if ( ! empty( $menu ) ) {
			foreach ( $menu as $key => $item ) {
				if ( isset( $item[2] ) && $item[2] === 'mep_events' ) {
					if ( isset( $item[1] ) && $item[1] === 'manage_options' ) {
						$menu[ $key ][1] = 'manage_woocommerce';
					}
				}
			}
		}

		$parents_to_modify = array( 'edit.php?post_type=mep_events', 'mep_events' );
		foreach ( $parents_to_modify as $parent ) {
			if ( isset( $submenu[ $parent ] ) ) {
				foreach ( $submenu[ $parent ] as $key => $sub_item ) {
					if ( isset( $sub_item[1] ) && $sub_item[1] === 'manage_options' ) {
						$submenu[ $parent ][ $key ][1] = 'manage_woocommerce';
					}
				}
			}
		}
	}
}

if ( ! function_exists( 'mep_is_shop_manager_eventpress_request' ) ) {
	/**
	 * Whether the current request targets an EventPress screen, settings group,
	 * AJAX handler or REST route that Shop Managers may use.
	 *
	 * Every marker is checked against the endpoint it belongs to, so a marker
	 * appended to an unrelated core screen (for example ?page=mep_x or
	 * ?post_type=mep_events on options-general.php) never matches.
	 *
	 * @return bool|null True/false when decided, null when it cannot be decided
	 *                   yet (admin menu not registered) and must not be cached.
	 */
	function mep_is_shop_manager_eventpress_request() {
		global $pagenow;

		if ( wp_doing_ajax() ) {
			if ( ! isset( $_REQUEST['action'] ) || ! is_string( $_REQUEST['action'] ) ) {
				return false;
			}
			$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) );
			// Never extended to Shop Managers: the licence handlers write site options by
			// name, the MCP screen hands out an administrator's access token, and the template
			// actions write files into the active theme.
			if ( in_array( $action, array( 'mep_wl_ajax_license_activate', 'mep_wl_ajax_license_deactivate', 'mep_mcp', 'mep_copy_template_to_theme', 'mep_remove_template_from_theme' ), true ) ) {
				return false;
			}
			// AJAX actions registered by EventPress PRO under legacy prefixes.
			$legacy_actions = array(
				'wbbm_get_bus_details',
				'wbbm_get_order_details',
				'wbtm_tab_assign',
				'wtbm_activate_core_support',
				'wtbm_activate_pdf_support',
				'wtbm_activate_wc_support',
				'wtbm_install_core_support',
				'wtbm_install_pdf_support',
				'wtbm_install_wc_support',
				'generate_attendee_pdf',
				// Edit Attendee popup helpers (ticket types and dates of the chosen event).
				'get_event_ticket_types',
				'get_mep_attendee_event_datetimes',
			);
			return 0 === strpos( $action, 'mep_' ) || 0 === strpos( $action, 'mpwem_' ) || in_array( $action, $legacy_actions, true );
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			// Match the resolved route only, never the query string.
			$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
			if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
				$path   = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
				$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
				$pos    = strpos( $path, $prefix );
				$route  = false === $pos ? '' : '/' . substr( $path, $pos + strlen( $prefix ) );
			}
			return 0 === stripos( $route, '/mep/' ) || 0 === stripos( $route, '/mpwem/' );
		}

		if ( ! is_admin() ) {
			return false;
		}

		// EventPress admin pages are routed through edit.php?post_type=mep_events&page=…
		// (or admin.php for a top-level menu); core renders the plugin page and exits.
		if ( isset( $_GET['page'] ) && in_array( $pagenow, array( 'edit.php', 'admin.php' ), true ) ) {
			if ( ! is_string( $_GET['page'] ) ) {
				return false;
			}
			// Undecided until every page is registered. A "no" given while admin_menu is
			// still running (another add_submenu_page() checking manage_options before this
			// page exists) would otherwise be cached and deny the page for the whole request.
			if ( ! did_action( 'admin_menu' ) || doing_action( 'admin_menu' ) || ! function_exists( 'get_plugin_page_hookname' ) ) {
				return null;
			}
			global $_registered_pages;
			$page = plugin_basename( wp_unslash( $_GET['page'] ) );
			if ( 'mep_mcp' === $page ) {
				return false;
			}
			foreach ( array( 'edit.php?post_type=mep_events', 'mep_events' ) as $parent ) {
				if ( ! empty( $_registered_pages[ get_plugin_page_hookname( $page, $parent ) ] ) ) {
					return true;
				}
			}
			return false;
		}

		$post_type = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( in_array( $post_type, array( 'mep_events', 'mep_event_speaker' ), true ) && in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) ) {
			return true;
		}

		if ( 'post.php' === $pagenow && isset( $_GET['post'] ) ) {
			$post_id = absint( $_GET['post'] );
			return $post_id && 'mep_events' === get_post_type( $post_id );
		}

		if ( 'options.php' === $pagenow && isset( $_POST['option_page'] ) && is_string( $_POST['option_page'] ) ) {
			$option_page = wp_unslash( $_POST['option_page'] );
			$prefixes    = array(
				'mep_',
				'mpwem_',
				'general_setting_sec',
				'event_list_setting_sec',
				'single_event_setting_sec',
				'email_setting_sec',
				'style_setting_sec',
				'icon_setting_sec',
				'carousel_setting_sec',
				'mp_slider_settings',
			);
			foreach ( $prefixes as $prefix ) {
				if ( 0 === strpos( $option_page, $prefix ) ) {
					return true;
				}
			}
		}

		return false;
	}
}

if ( ! function_exists( 'mep_protect_event_meta_keys' ) ) {
	/**
	 * Keeps the plugin's own event settings out of core's generic meta editors.
	 *
	 * Core's Custom Fields box (post.php) and XML-RPC let anyone who may edit an event write
	 * any meta key that does not start with "_", skipping the validation the event editor
	 * applies: the single-event template name, date lists, coordinates and the linked
	 * product were all written that way. Those keys now need manage_options there. The
	 * event editor saves through its own handlers, which are unaffected. map_meta_cap is
	 * used rather than is_protected_meta, which would also hide the keys from multilingual
	 * plugins that copy meta between translations.
	 *
	 * @param string[] $caps    Primitive caps required.
	 * @param string   $cap     Meta capability checked.
	 * @param int      $user_id User.
	 * @param array    $args    Post ID, meta key.
	 * @return string[]
	 */
	function mep_protect_event_meta_keys( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ), true ) ) {
			return $caps;
		}
		$post_id  = isset( $args[0] ) ? (int) $args[0] : 0;
		$meta_key = isset( $args[1] ) && is_string( $args[1] ) ? $args[1] : '';
		if ( ! $post_id || '' === $meta_key || 'mep_events' !== get_post_type( $post_id ) ) {
			return $caps;
		}
		$owned = (bool) preg_match( '/^(mep_|mpwem_|event_|ex_|mp_event_)/', $meta_key )
			|| in_array( $meta_key, array( 'latitude', 'longitude', 'link_wc_product', 'link_mep_event', 'enable_global_qty', 'location_name', 'related_section_label', 'min_qty_all_must' ), true );
		if ( $owned && ! user_can( $user_id, 'manage_options' ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}
	add_filter( 'map_meta_cap', 'mep_protect_event_meta_keys', 10, 4 );
}

if ( ! function_exists( 'mep_license_request_guard' ) ) {
	/**
	 * Guard for the licence AJAX actions every MagePeople event add-on ships.
	 *
	 * The add-ons share mep_wl_ajax_license_activate / _deactivate under one name, and
	 * whichever loads first answers for all of them. Several copies take the option names
	 * from the request with no capability check, some even for logged-out visitors, which
	 * lets anyone blank any site option. Every add-on needs this plugin, so this guard
	 * runs first (priority 1) whichever copy answers: administrators only, and only the
	 * four "<prefix>_license_{key,status,expire,order_id}" options of one prefix. Add-on
	 * screens that post no nonce keep working; PRO adds its own nonce check on top.
	 */
	function mep_license_request_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage licences.', 'mage-eventpress' ), '', array( 'response' => 403 ) );
		}
		$names = array();
		foreach ( array( 'key', 'status', 'expire', 'order_id' ) as $part ) {
			$field          = $part . '_option_name';
			$names[ $part ] = isset( $_REQUEST[ $field ] ) && is_string( $_REQUEST[ $field ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability checked above.
		}
		$prefix = preg_match( '/^([a-z0-9_]+)_license_key$/', $names['key'], $m ) ? $m[1] : '';
		$valid  = '' !== $prefix;
		foreach ( array( 'status', 'expire', 'order_id' ) as $part ) {
			$valid = $valid && $names[ $part ] === $prefix . '_license_' . $part;
		}
		if ( ! $valid ) {
			wp_die( esc_html__( 'Invalid licence request.', 'mage-eventpress' ), '', array( 'response' => 400 ) );
		}
	}
}
foreach ( array( 'mep_wl_ajax_license_activate', 'mep_wl_ajax_license_deactivate' ) as $mep_license_action ) {
	add_action( 'wp_ajax_' . $mep_license_action, 'mep_license_request_guard', 1 );
	add_action( 'wp_ajax_nopriv_' . $mep_license_action, 'mep_license_request_guard', 1 );
}
unset( $mep_license_action );

if ( ! function_exists( 'mep_pro_grant_shop_manager_access' ) ) {
	add_filter( 'user_has_cap', 'mep_grant_shop_manager_access', 10, 4 );
	function mep_grant_shop_manager_access( $allcaps, $caps, $args, $user ) {
		// Fast exit: this filter only matters for manage_options checks.
		if ( ! isset( $args[0] ) || $args[0] !== 'manage_options' ) {
			return $allcaps;
		}
		// Fast exit: only shop managers need elevation — skip everyone else immediately.
		if ( empty( $allcaps['manage_woocommerce'] ) || ! empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}

		// Cache the context result per user per request so the checks
		// below run at most ONCE per user rather than on every capability check.
		static $mep_cap_cache = array();
		$uid = isset( $user->ID ) ? (int) $user->ID : 0;
		if ( ! isset( $mep_cap_cache[ $uid ] ) ) {
			$is_eventpress_context = mep_is_shop_manager_eventpress_request();
			if ( null === $is_eventpress_context ) {
				return $allcaps;
			}
			$mep_cap_cache[ $uid ] = $is_eventpress_context;
		}

		if ( $mep_cap_cache[ $uid ] ) {
			$allcaps['manage_options'] = true;
		}

		return $allcaps;
	}
}