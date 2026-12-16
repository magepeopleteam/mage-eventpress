<?php
	/**
	 * Regression test: one broken add-on license row cannot cut off Event Settings.
	 *
	 * Add-ons print their License & Status row on mep_license_page_addon_list. A row that
	 * threw (Membership Price 4.0.9 printed MEP_DUP_NAME, which only Event Duplicator
	 * defines) stopped the whole settings page, so every panel after License & Status was
	 * missing and the sidebar buttons did nothing. mep_license_addon_rows_html() now runs
	 * each row on its own and shows a short notice in place of the broken one.
	 *
	 *   wp eval-file wp-content/plugins/mage-eventpress/tests/regression/license-row-isolation.php
	 *
	 * Adds only in-memory hooks; changes no data. Exits 1 on any failure.
	 *
	 * @package mage-eventpress
	 */

	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		die( 'Run this through WP-CLI.' );
	}

	$mep_lri_results = array();
	$mep_lri_check   = function ( $name, $pass, $detail = '' ) use ( &$mep_lri_results ) {
		$mep_lri_results[] = (bool) $pass;
		WP_CLI::log( sprintf( '%s  %s%s', $pass ? 'PASS' : 'FAIL', $name, '' !== $detail ? ' - ' . $detail : '' ) );
	};

	$mep_lri_check( 'helper is defined', function_exists( 'mep_license_addon_rows_html' ) );
	if ( ! function_exists( 'mep_license_addon_rows_html' ) ) {
		WP_CLI::halt( 1 );
	}

	$mep_lri_hook = 'mep_license_page_addon_list';
	$mep_lri_args = null;
	$mep_lri_before = function () {
		echo '<tr class="mep-lri-before"><td>before</td></tr>';
	};
	// Like the broken add-on: starts its row, opens a buffer of its own, then reads a constant that does not exist.
	$mep_lri_broken = function () {
		echo '<tr class="mep-lri-partial"><td>';
		ob_start();
		echo 'half a row';
		echo constant( 'MEP_LRI_MISSING_NAME' );
	};
	$mep_lri_xss = function () {
		throw new RuntimeException( '<img src=x onerror=alert(1)>' );
	};
	$mep_lri_after = function ( $arg = 'missing' ) use ( &$mep_lri_args ) {
		$mep_lri_args = $arg;
		echo '<tr class="mep-lri-after"><td>after</td></tr>';
	};
	add_action( $mep_lri_hook, $mep_lri_before, 1 );
	add_action( $mep_lri_hook, $mep_lri_broken, 2 );
	add_action( $mep_lri_hook, $mep_lri_xss, 3 );
	add_action( $mep_lri_hook, $mep_lri_after, 999, 1 );

	$mep_lri_level = ob_get_level();
	$mep_lri_error = '';
	try {
		$mep_lri_rows = mep_license_addon_rows_html();
	} catch ( Throwable $e ) {
		$mep_lri_rows  = '';
		$mep_lri_error = $e->getMessage();
	}
	$mep_lri_check( 'rows render without throwing', '' === $mep_lri_error, $mep_lri_error );
	$mep_lri_check( 'output buffers restored', ob_get_level() === $mep_lri_level, ob_get_level() . ' vs ' . $mep_lri_level );
	$mep_lri_check( 'row before the broken one kept', false !== strpos( $mep_lri_rows, 'mep-lri-before' ) );
	$mep_lri_check( 'row after the broken one kept', false !== strpos( $mep_lri_rows, 'mep-lri-after' ) );
	$mep_lri_check( 'partial output of the broken row dropped', false === strpos( $mep_lri_rows, 'mep-lri-partial' ) && false === strpos( $mep_lri_rows, 'half a row' ) );
	$mep_lri_check( 'broken rows replaced by notices', 2 === substr_count( $mep_lri_rows, 'mep-license-row-error' ) );
	$mep_lri_check( 'notice names the missing constant', false !== strpos( $mep_lri_rows, 'MEP_LRI_MISSING_NAME' ) );
	$mep_lri_check( 'error message is escaped', false === strpos( $mep_lri_rows, '<img' ) && false !== strpos( $mep_lri_rows, '&lt;img' ) );
	$mep_lri_check( 'callbacks get the same argument as do_action()', '' === $mep_lri_args, var_export( $mep_lri_args, true ) );
	$mep_lri_check( 'rows keep priority order', strpos( $mep_lri_rows, 'mep-lri-before' ) < strpos( $mep_lri_rows, 'mep-license-row-error' ) && strpos( $mep_lri_rows, 'mep-license-row-error' ) < strpos( $mep_lri_rows, 'mep-lri-after' ) );

	// The whole Event Settings page with the broken row hooked.
	$mep_lri_page = null;
	global $wp_filter;
	foreach ( $wp_filter as $mep_lri_h ) {
		foreach ( $mep_lri_h->callbacks as $mep_lri_cbs ) {
			foreach ( $mep_lri_cbs as $mep_lri_cb ) {
				if ( is_array( $mep_lri_cb['function'] ) && $mep_lri_cb['function'][0] instanceof MAGE_Events_Setting_Controls ) {
					$mep_lri_page = $mep_lri_cb['function'][0];
					break 3;
				}
			}
		}
	}
	$mep_lri_check( 'settings controller found', null !== $mep_lri_page );
	if ( $mep_lri_page ) {
		$mep_lri_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( $mep_lri_admins ? (int) $mep_lri_admins[0] : 1 );
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$mep_lri_error = '';
		ob_start();
		try {
			$mep_lri_page->plugin_page();
		} catch ( Throwable $e ) {
			$mep_lri_error = $e->getMessage();
		}
		$mep_lri_html = ob_get_clean();
		preg_match_all( '/class="mep-gs__nav-item[^"]*"\s+data-tab="([^"]+)"/', $mep_lri_html, $mep_lri_nav );
		preg_match_all( '/class="mep-gs__tab-panel[^"]*"\s+id="mep-tab-([^"]+)"/', $mep_lri_html, $mep_lri_panels );
		$mep_lri_check( 'settings page renders with a broken add-on row', '' === $mep_lri_error, $mep_lri_error );
		$mep_lri_check( 'every sidebar button has its panel', ! empty( $mep_lri_nav[1] ) && $mep_lri_nav[1] === $mep_lri_panels[1], count( $mep_lri_nav[1] ) . ' buttons, ' . count( $mep_lri_panels[1] ) . ' panels' );
		$mep_lri_last = end( $mep_lri_panels[1] );
		$mep_lri_check( 'panels after License & Status are drawn', 'mep_settings_licensing' !== $mep_lri_last && in_array( 'mep_settings_licensing', $mep_lri_panels[1], true ), 'last panel ' . $mep_lri_last );
		$mep_lri_check( 'License & Status shows the notice', false !== strpos( $mep_lri_html, 'mep-license-row-error' ) );
		wp_set_current_user( 0 );
	}

	remove_action( $mep_lri_hook, $mep_lri_before, 1 );
	remove_action( $mep_lri_hook, $mep_lri_broken, 2 );
	remove_action( $mep_lri_hook, $mep_lri_xss, 3 );
	remove_action( $mep_lri_hook, $mep_lri_after, 999 );

	$mep_lri_failed = count( array_filter( $mep_lri_results, function ( $r ) {
		return ! $r;
	} ) );
	WP_CLI::log( sprintf( '%d passed, %d failed', count( $mep_lri_results ) - $mep_lri_failed, $mep_lri_failed ) );
	if ( $mep_lri_failed ) {
		WP_CLI::halt( 1 );
	}
