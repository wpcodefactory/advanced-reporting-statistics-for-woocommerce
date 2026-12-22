<?php
/**
 * Advanced Reporting and Statistics for WooCommerce - Core - Dashboard widget
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_ARS_Dashboard' ) ) :

	/**
	 * WPFactory_WC_ARS_Dashboard class.
	 */
	class WPFactory_WC_ARS_Dashboard {

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_dashboard_setup', array( __CLASS__, 'add' ) );
		}

		/**
		 * Add the widget for users who may see reports, when it is on.
		 */
		public static function add() {
			if ( ! WPFactory_WC_ARS_Core::can() || 'no' === get_option( WPFactory_WC_ARS_Core::option( '_dashboard_widget' ), 'yes' ) ) {
				return;
			}
			wp_add_dashboard_widget( 'wpfactory_wc_ars_dashboard', __( 'Sales at a glance', 'webd-woocommerce-advanced-reporting-statistics' ), array( __CLASS__, 'render' ) );
		}

		/**
		 * The widget.
		 */
		public static function render() {
			$tz    = WPFactory_WC_ARS_Data::tz();
			$today = new DateTimeImmutable( 'today', $tz );
			$store = get_woocommerce_currency();
			$day   = WPFactory_WC_ARS_Data::report(
				array(
					'from'      => $today->format( 'Y-m-d' ),
					'to'        => $today->format( 'Y-m-d' ),
					'group'     => 'day',
					'date_type' => WPFactory_WC_ARS_Admin::date_type(),
				)
			);
			$args  = WPFactory_WC_ARS_Data::args(
				array(
					'from'      => $today->modify( 'first day of this month' )->format( 'Y-m-d' ),
					'to'        => $today->format( 'Y-m-d' ),
					'group'     => 'month',
					'date_type' => WPFactory_WC_ARS_Admin::date_type(),
				)
			);
			$month = WPFactory_WC_ARS_Data::report( $args );
			$prev  = WPFactory_WC_ARS_Data::report( WPFactory_WC_ARS_Data::compare_args( $args, 'previous' ) );
			$pick  = function ( $r ) use ( $store ) {
				return isset( $r['currencies'][ $store ] ) ? $r['currencies'][ $store ]['totals'] : WPFactory_WC_ARS_Data::zero();
			};
			$d     = $pick( $day );
			$m     = $pick( $month );
			$p     = $pick( $prev );
			echo '<style>.wpf-ars-dash{display:grid;grid-template-columns:1fr 1fr;gap:12px}.wpf-ars-dash div{background:#F7F4EA;border-radius:14px;padding:12px}.wpf-ars-dash b{display:block;font-size:20px;margin-top:2px}.wpf-ars-dash small{color:#5E5A4C}</style>';
			echo '<div class="wpf-ars-dash">';
			self::box( __( 'Sales today', 'webd-woocommerce-advanced-reporting-statistics' ), WPFactory_WC_ARS_Admin::money( $d['sales'], $store ), sprintf( /* translators: %s: number of orders. */ _n( '%s order', '%s orders', (int) $d['orders'], 'webd-woocommerce-advanced-reporting-statistics' ), number_format_i18n( $d['orders'] ) ) );
			$change = $p['sales'] > 0 ? round( ( $m['sales'] - $p['sales'] ) / $p['sales'] * 100 ) : null;
			/* translators: 1: change in percent, 2: sales of the same days last month. */
			$hint = null === $change ? '' : sprintf( __( '%1$s%% vs %2$s, same days last month', 'webd-woocommerce-advanced-reporting-statistics' ), ( $change > 0 ? '+' : '' ) . $change, WPFactory_WC_ARS_Admin::money( $p['sales'], $store ) );
			self::box( __( 'This month so far', 'webd-woocommerce-advanced-reporting-statistics' ), WPFactory_WC_ARS_Admin::money( $m['sales'], $store ), $hint );
			echo '</div><p style="margin:12px 0 0"><a href="' . esc_url( WPFactory_WC_ARS_Core::page_url() ) . '">' . esc_html__( 'Open the reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '</a></p>';
		}

		/**
		 * One box.
		 *
		 * @param string $label Label.
		 * @param string $value Value.
		 * @param string $hint  Hint.
		 */
		protected static function box( $label, $value, $hint ) {
			echo '<div><small>' . esc_html( $label ) . '</small><b>' . esc_html( $value ) . '</b><small>' . esc_html( $hint ) . '</small></div>';
		}
	}

endif;
