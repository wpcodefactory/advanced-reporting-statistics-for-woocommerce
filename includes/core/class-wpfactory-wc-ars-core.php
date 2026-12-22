<?php
/**
 * Advanced Reporting and Statistics for WooCommerce - Core - Edition settings
 *
 * The names that differ between the free and the Pro edition live here, so the shared core can be copied to Pro by
 * `qa/sync-core.py` with plain replacements.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_ARS_Core' ) ) :

	/**
	 * WPFactory_WC_ARS_Core class.
	 */
	class WPFactory_WC_ARS_Core {

		/**
		 * Stored option prefix (unchanged since the first versions).
		 */
		const PREFIX = 'webdWoocommerceReportingStatistics';

		/**
		 * Admin page slug (unchanged since the first versions).
		 */
		const PAGE = 'webd-woocommerce-reporting-statistics';

		/**
		 * Whether this is the Pro edition.
		 */
		const IS_PRO = false;

		/**
		 * Plugin main file.
		 *
		 * @return string
		 */
		public static function file() {
			return WPFACTORY_WC_ARS_FILE;
		}

		/**
		 * Plugin version.
		 *
		 * @return string
		 */
		public static function version() {
			return WPFACTORY_WC_ARS_VERSION;
		}

		/**
		 * Full option name.
		 *
		 * @param string $suffix Suffix, for example '_status'.
		 *
		 * @return string
		 */
		public static function option( $suffix ) {
			return self::PREFIX . $suffix;
		}

		/**
		 * Plugin URL of a file.
		 *
		 * @param string $path Relative path.
		 *
		 * @return string
		 */
		public static function url( $path ) {
			return plugins_url( $path, self::file() );
		}

		/**
		 * Plugin path of a file.
		 *
		 * @param string $path Relative path.
		 *
		 * @return string
		 */
		public static function path( $path ) {
			return plugin_dir_path( self::file() ) . $path;
		}

		/**
		 * Capability needed to see reports. Shop managers have it; Pro can add a role.
		 *
		 * @return string
		 */
		public static function capability() {
			/**
			 * Filters the capability needed to see the reports.
			 *
			 * @param string $cap Capability.
			 */
			return (string) apply_filters( 'wpfactory_wc_ars_capability', 'manage_woocommerce' );
		}

		/**
		 * Whether the current user may see reports.
		 *
		 * @return bool
		 */
		public static function can() {
			return current_user_can( self::capability() ) || current_user_can( 'manage_woocommerce' );
		}

		/**
		 * Admin page URL.
		 *
		 * @param array $args Query args.
		 *
		 * @return string
		 */
		public static function page_url( $args = array() ) {
			return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
		}

		/**
		 * Pro product page.
		 *
		 * @return string
		 */
		public static function pro_url() {
			return 'https://wpfactory.com/item/woocommerce-advanced-reporting-and-statistics/';
		}
	}

endif;
