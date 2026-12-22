<?php
/**
 * Plugin Name: Advanced Reporting and Statistics for WooCommerce
 * Plugin URI: https://extend-wp.com/advanced-reporting-statistics-plugin-for-woocommerce/
 * Description: A comprehensive WordPress Plugin for WooCommerce Reports, Statistics, Analytics & Forecasting Tool for Orders, Sales, Products, Countries, Payment Gateways Shipping, Tax, Refunds, Top Products.
 * Version: 5.4.5
 * Author: WPFactory
 * Author URI: https://wpfactory.com
 * Requires at least: 4.6
 * Requires PHP: 7.4
 * WC requires at least: 2.2
 * WC tested up to: 11.3
 * Requires Plugins: woocommerce
 * Text Domain: webd-woocommerce-advanced-reporting-statistics
 * Domain Path: /langs
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Created On: 23-01-2019
 * Updated On: 02-11-2026
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Declares compatibility with WooCommerce's High-Performance Order Storage (HPOS).
 *
 * Hooked from the main plugin file and placed before the dormant check so the
 * declaration still runs while the Pro version is active (in which case this plugin
 * stays activated but doesn't run, so it wouldn't be able to declare compatibility later).
 *
 * @since   4.1.8
 * @version 4.1.8
 */
add_action( 'before_woocommerce_init', 'wpfactory_wc_ars_declare_hpos_compatibility' );

/**
 * Declares compatibility with WooCommerce's High-Performance Order Storage (HPOS).
 *
 * @since   4.1.8
 * @version 4.1.8
 */
function wpfactory_wc_ars_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}

/**
 * Stops this (free) plugin's code from running while the Pro version is active.
 *
 * Both versions register the same admin pages and options, so they cannot run at
 * the same time. Instead of deactivating the Pro version without the user's
 * consent (which is not allowed by the WordPress.org plugin guidelines), this
 * plugin stays activated but remains dormant until the Pro version is deactivated.
 *
 * @since   4.1.8
 * @version 4.1.8
 */
if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$webd_wc_ars_pro_plugins = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
	'advanced-reporting-statistics-for-woocommerce-pro/woocommerce-reporting-statistics-pro.php',
	'woocommerce-reporting-statistics-pro/woocommerce-reporting-statistics-pro.php',
);

foreach ( $webd_wc_ars_pro_plugins as $webd_wc_ars_pro_plugin ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
	if ( ! is_plugin_active( $webd_wc_ars_pro_plugin ) ) {
		continue;
	}

	if ( ! function_exists( 'webd_wc_ars_pro_active_notice' ) ) {
		/**
		 * Tells the user why the free version is not running while the Pro version is active.
		 *
		 * @since   4.1.8
		 * @version 4.1.8
		 */
		function webd_wc_ars_pro_active_notice() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || 'plugins' !== $screen->id ) {
				return;
			}
			printf(
				'<div class="notice notice-info"><p>%s</p></div>',
				esc_html__( 'Advanced Reporting and Statistics for WooCommerce (free version) is disabled while the Pro version is active. Deactivate the Pro version to use the free one.', 'webd-woocommerce-advanced-reporting-statistics' )
			);
		}
	}
	add_action( 'admin_notices', 'webd_wc_ars_pro_active_notice' );

	return;
}

defined( 'WPFACTORY_WC_ARS_VERSION' ) || define( 'WPFACTORY_WC_ARS_VERSION', '5.4.5' );

defined( 'WPFACTORY_WC_ARS_FILE' ) || define( 'WPFACTORY_WC_ARS_FILE', __FILE__ );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpfactory-wc-ars.php';

if ( ! function_exists( 'wpfactory_wc_ars' ) ) {
	/**
	 * Returns the main instance of WPFactory_WC_ARS to prevent the need to use globals.
	 *
	 * @version 4.0.0
	 * @since   4.0.0
	 */
	function wpfactory_wc_ars() {
		return WPFactory_WC_ARS::instance();
	}
}

add_action( 'plugins_loaded', 'wpfactory_wc_ars' );

register_activation_hook( __FILE__, 'wpfactory_wc_ars_activate' );

if ( ! function_exists( 'wpfactory_wc_ars_activate' ) ) {
	/**
	 * On activation: set the counted order statuses once, when they are not set yet.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function wpfactory_wc_ars_activate() {
		if ( false === get_option( 'webdWoocommerceReportingStatistics_status' ) ) {
			update_option( 'webdWoocommerceReportingStatistics_status', array( 'wc-completed', 'wc-processing', 'wc-on-hold', 'wc-refunded' ) );
		}
	}
}
