<?php
/**
 * Advanced Reporting and Statistics for WooCommerce - Core - Admin screens
 *
 * One page with screens (Overview, Products, Stock, Settings; Pro adds more through the `wpfactory_wc_ars_screens`
 * filter). The report area is rendered on the server, on first load and again by AJAX when a choice changes, so the
 * page and the AJAX answer are the same code.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_ARS_Admin' ) ) :

	/**
	 * WPFactory_WC_ARS_Admin class.
	 */
	class WPFactory_WC_ARS_Admin {

		/**
		 * User meta with the last view (range, compare, group).
		 */
		const VIEW_META = 'wpfactory_wc_ars_view';

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'wp_ajax_wpfactory_wc_ars_report', array( __CLASS__, 'ajax_report' ) );
			add_action( 'wp_ajax_wpfactory_wc_ars_save_setting', array( __CLASS__, 'ajax_save_setting' ) );
			add_action( 'admin_post_wpfactory_wc_ars_export', array( __CLASS__, 'export' ) );
		}

		/**
		 * Whether this is the plugin page.
		 *
		 * @return bool
		 */
		public static function is_page() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check.
			return is_admin() && isset( $_GET['page'] ) && WPFactory_WC_ARS_Core::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) );
		}

		/**
		 * Screens.
		 *
		 * @return array key => label.
		 */
		public static function screens() {
			$screens = array(
				'overview' => __( 'Overview', 'webd-woocommerce-advanced-reporting-statistics' ),
				'products' => __( 'Products', 'webd-woocommerce-advanced-reporting-statistics' ),
				'stock'    => __( 'Stock', 'webd-woocommerce-advanced-reporting-statistics' ),
				'settings' => __( 'Settings', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
			/**
			 * Filters the screens of the reports page. Add a screen and render it on `wpfactory_wc_ars_screen_{key}`.
			 *
			 * @param array $screens key => label.
			 */
			return apply_filters( 'wpfactory_wc_ars_screens', $screens );
		}

		/**
		 * Current screen.
		 *
		 * @return string
		 */
		public static function screen() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view choice.
			$s = isset( $_GET['screen'] ) ? sanitize_key( wp_unslash( $_GET['screen'] ) ) : 'overview';
			return array_key_exists( $s, self::screens() ) ? $s : 'overview';
		}

		/**
		 * Scripts and styles, on the plugin page only.
		 */
		public static function enqueue() {
			if ( ! self::is_page() ) {
				return;
			}
			$v = WPFactory_WC_ARS_Core::version();
			wp_enqueue_style( 'wpfactory-wc-ars-admin', WPFactory_WC_ARS_Core::url( 'assets/css/admin-ui.css' ), array(), $v );
			wp_enqueue_script( 'wpfactory-wc-ars-chart', WPFactory_WC_ARS_Core::url( 'js/chart.js' ), array(), '4.6.1', true );
			wp_enqueue_script( 'wpfactory-wc-ars-admin', WPFactory_WC_ARS_Core::url( 'assets/js/admin-ui.js' ), array( 'wpfactory-wc-ars-chart' ), $v, true );
			wp_localize_script(
				'wpfactory-wc-ars-admin',
				'wpfArs',
				array(
					'ajax'   => admin_url( 'admin-ajax.php' ),
					'nonce'  => wp_create_nonce( 'wpfactory_wc_ars' ),
					'action' => 'wpfactory_wc_ars_report',
					'save'   => 'wpfactory_wc_ars_save_setting',
					'money'  => self::money_format(),
					'i18n'   => array(
						'loading' => __( 'Loading the report...', 'webd-woocommerce-advanced-reporting-statistics' ),
						'error'   => __( 'The report could not load. Reload the page and try again.', 'webd-woocommerce-advanced-reporting-statistics' ),
						'saved'   => __( 'Saved', 'webd-woocommerce-advanced-reporting-statistics' ),
						'notSave' => __( 'Not saved. Reload the page and try again.', 'webd-woocommerce-advanced-reporting-statistics' ),
						'sales'   => __( 'Sales', 'webd-woocommerce-advanced-reporting-statistics' ),
						'orders'  => __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ),
						'net'     => __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ),
						'trend'   => __( 'Trend', 'webd-woocommerce-advanced-reporting-statistics' ),
						'writing' => __( 'Writing the summary...', 'webd-woocommerce-advanced-reporting-statistics' ),
						'connect' => __( 'Open the AI Credits screen', 'webd-woocommerce-advanced-reporting-statistics' ),
					),
				)
			);
		}

		/**
		 * Store money format for the chart.
		 *
		 * @return array
		 */
		public static function money_format() {
			return array(
				'decimals' => wc_get_price_decimals(),
				'dec'      => wc_get_price_decimal_separator(),
				'thou'     => wc_get_price_thousand_separator(),
				'pos'      => get_option( 'woocommerce_currency_pos', 'left' ),
			);
		}

		/**
		 * Presets of the date range.
		 *
		 * @return array key => label.
		 */
		public static function presets() {
			return array(
				'this_month' => __( 'This month so far', 'webd-woocommerce-advanced-reporting-statistics' ),
				'today'      => __( 'Today', 'webd-woocommerce-advanced-reporting-statistics' ),
				'yesterday'  => __( 'Yesterday', 'webd-woocommerce-advanced-reporting-statistics' ),
				'this_week'  => __( 'This week so far', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_week'  => __( 'Last week', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_7'     => __( 'Last 7 days', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_30'    => __( 'Last 30 days', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_month' => __( 'Last month', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_90'    => __( 'Last 90 days', 'webd-woocommerce-advanced-reporting-statistics' ),
				'this_year'  => __( 'This year so far', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_year'  => __( 'Last year', 'webd-woocommerce-advanced-reporting-statistics' ),
				'last_12m'   => __( 'Last 12 months', 'webd-woocommerce-advanced-reporting-statistics' ),
				'custom'     => __( 'Custom range', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
		}

		/**
		 * Dates of a preset, in store time.
		 *
		 * @param string $preset Preset key.
		 *
		 * @return array from, to.
		 */
		public static function preset_dates( $preset ) {
			$tz    = WPFactory_WC_ARS_Data::tz();
			$today = new DateTimeImmutable( 'today', $tz );
			$sow   = (int) get_option( 'start_of_week', 1 );
			$back  = ( (int) $today->format( 'w' ) - $sow + 7 ) % 7;
			$week  = $today->modify( '-' . $back . ' days' );
			switch ( $preset ) {
				case 'today':
					return array( $today, $today );
				case 'yesterday':
					$y = $today->modify( '-1 day' );
					return array( $y, $y );
				case 'this_week':
					return array( $week, $today );
				case 'last_week':
					return array( $week->modify( '-7 days' ), $week->modify( '-1 day' ) );
				case 'last_7':
					return array( $today->modify( '-6 days' ), $today );
				case 'last_30':
					return array( $today->modify( '-29 days' ), $today );
				case 'last_90':
					return array( $today->modify( '-89 days' ), $today );
				case 'last_month':
					return array( $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) );
				case 'this_year':
					return array( $today->setDate( (int) $today->format( 'Y' ), 1, 1 ), $today );
				case 'last_year':
					$y = (int) $today->format( 'Y' ) - 1;
					return array( $today->setDate( $y, 1, 1 ), $today->setDate( $y, 12, 31 ) );
				case 'last_12m':
					return array( $today->modify( 'first day of this month' )->modify( '-11 months' ), $today );
				default:
					return array( $today->modify( 'first day of this month' ), $today );
			}
		}

		/**
		 * The view asked for: from the request, else the user's last view, else this month.
		 *
		 * @param array $src Source (request data).
		 *
		 * @return array preset, from, to, compare, group, tab.
		 */
		public static function view( $src ) {
			$saved  = get_user_meta( get_current_user_id(), self::VIEW_META, true );
			$saved  = is_array( $saved ) ? $saved : array();
			$pick   = function ( $key, $default ) use ( $src, $saved ) {
				if ( isset( $src[ $key ] ) && ( '' !== $src[ $key ] || isset( $src['range'] ) ) ) {
					// A value sent with the filters form, even empty (a cleared filter), wins over the saved view.
					return sanitize_text_field( wp_unslash( $src[ $key ] ) );
				}
				return isset( $saved[ $key ] ) ? $saved[ $key ] : $default;
			};
			$preset = $pick( 'range', 'this_month' );
			if ( ! array_key_exists( $preset, self::presets() ) ) {
				$preset = 'this_month';
			}
			if ( 'custom' === $preset ) {
				$from = WPFactory_WC_ARS_Data::parse_day( $pick( 'from', '' ) );
				$to   = WPFactory_WC_ARS_Data::parse_day( $pick( 'to', '' ) );
				if ( ! $from || ! $to ) {
					$preset = 'this_month';
				}
			}
			if ( 'custom' !== $preset ) {
				list( $f, $t ) = self::preset_dates( $preset );
				$from          = $f->format( 'Y-m-d' );
				$to            = $t->format( 'Y-m-d' );
			}
			$compare = $pick( 'compare', 'previous' );
			$compare = in_array( $compare, array( 'previous', 'year', 'none' ), true ) ? $compare : 'previous';
			// The script unticks the group when the range changes: the form then sends no group and the size is chosen again.
			$group   = isset( $src['range'] ) && ! isset( $src['group'] ) ? '' : $pick( 'group', '' );
			$group   = in_array( $group, array( 'day', 'week', 'month', 'year' ), true ) ? $group : '';
			if ( $group && self::too_many_points( $from, $to, $group ) ) {
				$group = '';
			}
			$tab  = $pick( 'tab', 'period' );
			$tab  = array_key_exists( $tab, self::tabs() ) ? $tab : 'period';
			$view = array(
				'range'   => $preset,
				'from'    => $from,
				'to'      => $to,
				'compare' => $compare,
				'group'   => $group,
				'tab'     => $tab,
			);
			/**
			 * Filters the view. Extensions add their own keys (filters) from the request or the saved view.
			 *
			 * @param array    $view  View.
			 * @param callable $pick  function( $key, $default ): value from the request, else the saved view.
			 */
			return apply_filters( 'wpfactory_wc_ars_view', $view, $pick );
		}

		/**
		 * Whether a group would give an unreadable chart (more than 400 points).
		 *
		 * @param string $from  From.
		 * @param string $to    To.
		 * @param string $group Group.
		 *
		 * @return bool
		 */
		public static function too_many_points( $from, $to, $group ) {
			$days = WPFactory_WC_ARS_Data::days( $from, $to );
			$per  = array(
				'day'   => 1,
				'week'  => 7,
				'month' => 30,
				'year'  => 365,
			);
			return ( $days / $per[ $group ] ) > 400;
		}

		/**
		 * Remember the view for the user.
		 *
		 * @param array $view View.
		 */
		public static function remember( $view ) {
			update_user_meta( get_current_user_id(), self::VIEW_META, $view );
		}

		/**
		 * Table tabs of the overview.
		 *
		 * @return array key => label.
		 */
		public static function tabs() {
			$tabs = array(
				'period'     => __( 'By period', 'webd-woocommerce-advanced-reporting-statistics' ),
				'orders'     => __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ),
				'products'   => __( 'Products', 'webd-woocommerce-advanced-reporting-statistics' ),
				'categories' => __( 'Categories', 'webd-woocommerce-advanced-reporting-statistics' ),
				'countries'  => __( 'Countries', 'webd-woocommerce-advanced-reporting-statistics' ),
				'payments'   => __( 'Payment methods', 'webd-woocommerce-advanced-reporting-statistics' ),
				'coupons'    => __( 'Coupons', 'webd-woocommerce-advanced-reporting-statistics' ),
				'taxes'      => __( 'Tax', 'webd-woocommerce-advanced-reporting-statistics' ),
				'refunds'    => __( 'Refunds', 'webd-woocommerce-advanced-reporting-statistics' ),
				'statuses'   => __( 'Order status', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
			/**
			 * Filters the table tabs of the overview.
			 *
			 * @param array $tabs key => label.
			 */
			return apply_filters( 'wpfactory_wc_ars_tabs', $tabs );
		}

		/**
		 * Report arguments of a view.
		 *
		 * @param array $view View.
		 *
		 * @return array
		 */
		public static function report_args( $view ) {
			$args = array(
				'from'      => $view['from'],
				'to'        => $view['to'],
				'group'     => $view['group'],
				'date_type' => self::date_type(),
			);
			/**
			 * Filters the report arguments of a view (extensions pass their filter keys on).
			 *
			 * @param array $args Report arguments.
			 * @param array $view View.
			 */
			return apply_filters( 'wpfactory_wc_ars_view_args', $args, $view );
		}

		/**
		 * Date used for orders: created or paid.
		 *
		 * @return string
		 */
		public static function date_type() {
			return 'paid' === get_option( WPFactory_WC_ARS_Core::option( '_date_type' ), 'created' ) ? 'paid' : 'created';
		}

		/**
		 * The page.
		 */
		public static function render() {
			if ( ! WPFactory_WC_ARS_Core::can() ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to see the reports.', 'webd-woocommerce-advanced-reporting-statistics' ) );
			}
			$screen = self::screen();
			echo '<div class="wrap wpf-ars" data-screen="' . esc_attr( $screen ) . '">';
			echo '<h1 class="wpf-ars-wp-title">' . esc_html__( 'Reporting & Statistics', 'webd-woocommerce-advanced-reporting-statistics' ) . '</h1>';
			self::topbar( $screen );
			echo '<main class="page">';
			if ( has_action( 'wpfactory_wc_ars_screen_' . $screen ) ) {
				/**
				 * Renders a screen added by the `wpfactory_wc_ars_screens` filter.
				 */
				do_action( 'wpfactory_wc_ars_screen_' . $screen );
			} elseif ( 'settings' === $screen ) {
				self::screen_settings();
			} elseif ( 'stock' === $screen ) {
				self::screen_stock();
			} else {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view choice.
				$view = self::view( $_GET );
				self::remember( $view );
				self::screen_report( $screen, $view );
			}
			echo '</main></div>';
		}

		/**
		 * Top bar with the brand and the screens.
		 *
		 * @param string $current Current screen.
		 */
		public static function topbar( $current ) {
			echo '<header class="topbar"><div class="left"><div class="brand">';
			echo '<img class="brand-mark" src="' . esc_url( WPFactory_WC_ARS_Core::url( 'assets/img/icon.svg' ) ) . '" width="32" height="32" alt="">';
			echo esc_html__( 'Reporting & Statistics', 'webd-woocommerce-advanced-reporting-statistics' );
			echo ' <span class="edition">' . ( WPFactory_WC_ARS_Core::IS_PRO ? esc_html__( 'Pro', 'webd-woocommerce-advanced-reporting-statistics' ) : esc_html__( 'Free', 'webd-woocommerce-advanced-reporting-statistics' ) ) . '</span>';
			echo '</div><nav class="nav" aria-label="' . esc_attr__( 'Reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '">';
			foreach ( self::screens() as $key => $label ) {
				$on = $key === $current;
				printf(
					'<a href="%1$s" class="%2$s"%3$s>%4$s</a>',
					esc_url( WPFactory_WC_ARS_Core::page_url( 'overview' === $key ? array() : array( 'screen' => $key ) ) ),
					$on ? 'on' : '',
					$on ? ' aria-current="page"' : '',
					esc_html( $label )
				);
			}
			echo '</nav></div>';
			/**
			 * Fires at the right of the top bar (AI credits pill).
			 */
			do_action( 'wpfactory_wc_ars_topbar_end' );
			echo '</header>';
		}

		/**
		 * Overview and Products screens: head, filters, report area.
		 *
		 * @param string $screen Screen.
		 * @param array  $view   View.
		 */
		public static function screen_report( $screen, $view ) {
			$title = 'products' === $screen ? __( 'Products', 'webd-woocommerce-advanced-reporting-statistics' ) : __( 'Overview', 'webd-woocommerce-advanced-reporting-statistics' );
			$lead  = self::lead();
			echo '<div class="page-head"><div><div class="eyebrow">' . esc_html__( 'Reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div>';
			echo '<h1>' . esc_html( $title ) . '</h1><p class="lead">' . esc_html( $lead ) . '</p></div>';
			echo '<div class="head-actions">';
			self::export_button( $screen, $view, 'overview' === $screen ? $view['tab'] : 'products' );
			/**
			 * Fires in the head actions of a report screen (AI summary button).
			 *
			 * @param string $screen Screen.
			 * @param array  $view   View.
			 */
			do_action( 'wpfactory_wc_ars_head_actions', $screen, $view );
			echo '</div></div>';

			self::filters( $view, $screen );

			echo '<div class="report" aria-live="polite" data-report>';
			self::report_area( $screen, $view );
			echo '</div>';
		}

		/**
		 * Lead line: which orders, which time zone.
		 *
		 * @return string
		 */
		public static function lead() {
			$names = array();
			$all   = wc_get_order_statuses();
			foreach ( WPFactory_WC_ARS_Data::statuses() as $s ) {
				if ( isset( $all[ $s ] ) ) {
					$names[] = $all[ $s ];
				}
			}
			$tz = wp_timezone_string();
			/* translators: 1: order statuses, 2: time zone. */
			return sprintf( __( 'Orders counted: %1$s. Dates in store time (%2$s).', 'webd-woocommerce-advanced-reporting-statistics' ), implode( ', ', $names ), $tz );
		}

		/**
		 * Export button (a link to admin-post, with a nonce).
		 *
		 * @param string $screen Screen.
		 * @param array  $view   View.
		 * @param string $tab    Table.
		 */
		public static function export_button( $screen, $view, $tab ) {
			$query = array_merge(
				$view,
				array(
					'action'   => 'wpfactory_wc_ars_export',
					'tab'      => $tab,
					'_wpnonce' => wp_create_nonce( 'wpfactory_wc_ars_export' ),
				)
			);
			// Empty filters stay in the link, so the export does not fill them from a view saved in another tab.
			$url   = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), admin_url( 'admin-post.php' ) );
			echo '<a class="btn btn-secondary" data-export href="' . esc_url( $url ) . '">' . esc_html__( 'Export CSV', 'webd-woocommerce-advanced-reporting-statistics' ) . '</a>';
		}

		/**
		 * Filter bar.
		 *
		 * @param array  $view   View.
		 * @param string $screen Screen.
		 */
		public static function filters( $view, $screen ) {
			echo '<form class="card filters-card" data-filters method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><div class="card-body filters">';
			echo '<input type="hidden" name="page" value="' . esc_attr( WPFactory_WC_ARS_Core::PAGE ) . '">';
			if ( 'overview' !== $screen ) {
				echo '<input type="hidden" name="screen" value="' . esc_attr( $screen ) . '">';
			}
			echo '<input type="hidden" name="tab" value="' . esc_attr( $view['tab'] ) . '">';
			echo '<label class="field"><span class="field-label">' . esc_html__( 'Dates', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span><select class="ctl" name="range" data-range>';
			foreach ( self::presets() as $key => $label ) {
				if ( 'custom' !== $key ) {
					list( $f, $t ) = self::preset_dates( $key );
					$label        .= ' (' . self::range_label( $f->format( 'Y-m-d' ), $t->format( 'Y-m-d' ) ) . ')';
				}
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $view['range'], $key, false ), esc_html( $label ) );
			}
			echo '</select></label>';
			$custom = 'custom' === $view['range'];
			echo '<span class="custom-dates"' . ( $custom ? '' : ' hidden' ) . ' data-custom>';
			echo '<label class="field"><span class="field-label">' . esc_html__( 'From', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span><input class="ctl" type="date" name="from" value="' . esc_attr( $view['from'] ) . '"></label>';
			echo '<label class="field"><span class="field-label">' . esc_html__( 'To', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span><input class="ctl" type="date" name="to" value="' . esc_attr( $view['to'] ) . '"></label>';
			echo '</span>';
			echo '<label class="field"><span class="field-label">' . esc_html__( 'Compare to', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span><select class="ctl" name="compare">';
			$compare = array(
				'previous' => __( 'The period before', 'webd-woocommerce-advanced-reporting-statistics' ),
				'year'     => __( 'Same days last year', 'webd-woocommerce-advanced-reporting-statistics' ),
				'none'     => __( 'No comparison', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
			foreach ( $compare as $key => $label ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $view['compare'], $key, false ), esc_html( $label ) );
			}
			echo '</select></label>';
			$group = $view['group'] ? $view['group'] : WPFactory_WC_ARS_Data::auto_group( $view['from'], $view['to'] );
			echo '<fieldset class="field"><legend class="field-label">' . esc_html__( 'Group by', 'webd-woocommerce-advanced-reporting-statistics' ) . '</legend><span class="seg">';
			$groups = array(
				'day'   => __( 'Day', 'webd-woocommerce-advanced-reporting-statistics' ),
				'week'  => __( 'Week', 'webd-woocommerce-advanced-reporting-statistics' ),
				'month' => __( 'Month', 'webd-woocommerce-advanced-reporting-statistics' ),
				'year'  => __( 'Year', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
			foreach ( $groups as $key => $label ) {
				$dis = self::too_many_points( $view['from'], $view['to'], $key );
				printf(
					'<label class="seg-opt%4$s"><input type="radio" name="group" value="%1$s"%2$s%3$s><span>%5$s</span></label>',
					esc_attr( $key ),
					checked( $group, $key, false ),
					$dis ? ' disabled' : '',
					$dis ? ' is-disabled' : '',
					esc_html( $label )
				);
			}
			echo '</span></fieldset>';
			/**
			 * Fires at the end of the filter bar. Pro adds product, category, country, payment and customer filters.
			 *
			 * @param array  $view   View.
			 * @param string $screen Screen.
			 */
			do_action( 'wpfactory_wc_ars_filters', $view, $screen );
			if ( ! WPFactory_WC_ARS_Core::IS_PRO ) {
				echo '<div class="field pro-field"><span class="field-label">' . esc_html__( 'More filters', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span>';
				echo '<select class="ctl" disabled aria-describedby="wpf-ars-pro-filters"><option>' . esc_html__( 'Product, category, country, payment, customer', 'webd-woocommerce-advanced-reporting-statistics' ) . '</option></select>';
				echo '<span class="pro-note" id="wpf-ars-pro-filters">';
				printf(
					/* translators: %s: link to the Pro plugin. */
					esc_html__( 'You will need %s to filter reports.', 'webd-woocommerce-advanced-reporting-statistics' ),
					'<a href="' . esc_url( WPFactory_WC_ARS_Core::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Reporting & Statistics Pro', 'webd-woocommerce-advanced-reporting-statistics' ) . '</a>'
				);
				echo '</span></div>';
			}
			echo '<noscript><button class="btn btn-primary" type="submit">' . esc_html__( 'Show', 'webd-woocommerce-advanced-reporting-statistics' ) . '</button></noscript>';
			echo '</div></form>';
		}

		/**
		 * Short label of a date range.
		 *
		 * @param string $from From.
		 * @param string $to   To.
		 *
		 * @return string
		 */
		public static function range_label( $from, $to ) {
			$tz = WPFactory_WC_ARS_Data::tz();
			$f  = new DateTimeImmutable( $from, $tz );
			$t  = new DateTimeImmutable( $to, $tz );
			if ( $from === $to ) {
				return wp_date( 'M j, Y', $f->getTimestamp(), $tz );
			}
			if ( $f->format( 'Y' ) === $t->format( 'Y' ) ) {
				/* translators: 1: start date, 2: end date. */
				return sprintf( __( '%1$s to %2$s', 'webd-woocommerce-advanced-reporting-statistics' ), wp_date( 'M j', $f->getTimestamp(), $tz ), wp_date( 'M j, Y', $t->getTimestamp(), $tz ) );
			}
			/* translators: 1: start date, 2: end date. */
			return sprintf( __( '%1$s to %2$s', 'webd-woocommerce-advanced-reporting-statistics' ), wp_date( 'M j, Y', $f->getTimestamp(), $tz ), wp_date( 'M j, Y', $t->getTimestamp(), $tz ) );
		}

		/**
		 * Label of a bucket.
		 *
		 * @param string $key   Bucket key.
		 * @param array  $args  Report args.
		 *
		 * @return string
		 */
		public static function bucket_label( $key, $args ) {
			$tz = WPFactory_WC_ARS_Data::tz();
			switch ( $args['group'] ) {
				case 'year':
					return $key;
				case 'month':
					$d = new DateTimeImmutable( $key . '-01', $tz );
					return wp_date( 'M Y', $d->getTimestamp(), $tz );
				case 'week':
					$start = max( $key, $args['from'] );
					$end   = ( new DateTimeImmutable( $key, $tz ) )->modify( '+6 days' )->format( 'Y-m-d' );
					$end   = min( $end, $args['to'] );
					$s     = new DateTimeImmutable( $start, $tz );
					$e     = new DateTimeImmutable( $end, $tz );
					if ( $start === $end ) {
						return wp_date( 'M j', $s->getTimestamp(), $tz );
					}
					/* translators: 1: start date, 2: end date. */
					return sprintf( __( '%1$s to %2$s', 'webd-woocommerce-advanced-reporting-statistics' ), wp_date( 'M j', $s->getTimestamp(), $tz ), $s->format( 'm' ) === $e->format( 'm' ) ? wp_date( 'j', $e->getTimestamp(), $tz ) : wp_date( 'M j', $e->getTimestamp(), $tz ) );
				default:
					$d = new DateTimeImmutable( $key, $tz );
					return wp_date( 'M j', $d->getTimestamp(), $tz );
			}
		}

		/**
		 * The report area (tiles, chart, tables) for a view.
		 *
		 * @param string $screen Screen.
		 * @param array  $view   View.
		 */
		public static function report_area( $screen, $view ) {
			$report  = WPFactory_WC_ARS_Data::report( self::report_args( $view ) );
			$args    = $report['args'];
			$compare = null;
			if ( 'none' !== $view['compare'] ) {
				$cargs   = WPFactory_WC_ARS_Data::compare_args( $args, $view['compare'], $view['range'] );
				$compare = WPFactory_WC_ARS_Data::report( $cargs );
			}
			$label  = self::range_label( $args['from'], $args['to'] );
			$clabel = $compare ? self::range_label( $compare['args']['from'], $compare['args']['to'] ) : '';
			echo '<p class="range-line"><b>' . esc_html( $label ) . '</b>';
			if ( $compare ) {
				/* translators: %s: date range. */
				echo ' <span class="muted">' . esc_html( sprintf( __( 'compared with %s', 'webd-woocommerce-advanced-reporting-statistics' ), $clabel ) ) . '</span>';
			}
			echo '</p>';

			/**
			 * Fires above the report (AI summary card).
			 *
			 * @param array      $report  Report.
			 * @param array|null $compare Compared report.
			 * @param string     $screen  Screen.
			 * @param array      $view    View.
			 */
			do_action( 'wpfactory_wc_ars_before_report', $report, $compare, $screen, $view );

			$has_orders = false;
			foreach ( $report['currencies'] as $data ) {
				if ( $data['totals']['orders'] > 0 || $data['totals']['refunds_full'] > 0 ) {
					$has_orders = true;
				}
			}
			if ( ! $has_orders ) {
				echo '<div class="card empty"><p class="t">' . esc_html__( 'No orders in this period', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p>';
				echo '<p>' . esc_html__( 'Try "Last month" or "This year so far", or check which order statuses count in Settings.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p></div>';
				return;
			}

			foreach ( $report['currencies'] as $cur => $data ) {
				$prev = $compare && isset( $compare['currencies'][ $cur ] ) ? $compare['currencies'][ $cur ] : null;
				if ( count( $report['currencies'] ) > 1 ) {
					/* translators: %s: currency code. */
					echo '<h2 class="cur-title">' . esc_html( sprintf( __( 'In %s', 'webd-woocommerce-advanced-reporting-statistics' ), $cur ) ) . '</h2>';
				}
				if ( 'products' === $screen ) {
					self::products_screen_table( $cur, $data, $prev );
					continue;
				}
				self::tiles( $cur, $data['totals'], $prev ? $prev['totals'] : null, $clabel );
				echo '<div class="grid-2">';
				self::chart_card( $cur, $data, $prev, $args, $label, $clabel );
				echo '<div class="stack">';
				self::top_list(
					__( 'Top products', 'webd-woocommerce-advanced-reporting-statistics' ),
					array_slice( $data['products'], 0, 5 ),
					function ( $r ) {
						return $r['name'];
					},
					function ( $r ) {
						/* translators: %s: number of items. */
						return sprintf( _n( '%s sold', '%s sold', (int) $r['items'], 'webd-woocommerce-advanced-reporting-statistics' ), number_format_i18n( $r['items'] ) );
					},
					function ( $r ) use ( $cur ) {
						return self::money( $r['net'], $cur );
					},
					WPFactory_WC_ARS_Core::page_url( array( 'screen' => 'products' ) ),
					__( 'All products', 'webd-woocommerce-advanced-reporting-statistics' )
				);
				$countries = $data['countries'];
				usort(
					$countries,
					function ( $a, $b ) {
						return $b['orders'] <=> $a['orders'];
					}
				);
				$countries = array_slice( $countries, 0, 5 );
				$max       = $countries ? max( wp_list_pluck( $countries, 'orders' ) ) : 1;
				echo '<div class="card"><div class="card-head"><h2 class="card-title">' . esc_html__( 'Where orders came from', 'webd-woocommerce-advanced-reporting-statistics' ) . '</h2></div><div class="card-body rows">';
				foreach ( $countries as $c ) {
					$pct = $max ? round( 100 * $c['orders'] / $max ) : 0;
					echo '<div class="row"><span>' . esc_html( self::country_name( $c['key'] ) ) . '</span><span class="bar" aria-hidden="true"><i style="width:' . (int) $pct . '%"></i></span><b>' . esc_html( number_format_i18n( $c['orders'] ) ) . '</b></div>';
				}
				echo '</div></div>';
				echo '</div></div>';
				self::tables_card( $cur, $data, $args, $view );
			}
			/**
			 * Fires below the report (Pro side box in free, more cards in Pro).
			 *
			 * @param array  $report Report.
			 * @param string $screen Screen.
			 */
			do_action( 'wpfactory_wc_ars_after_report', $report, $screen );
		}

		/**
		 * Money with the WooCommerce format, as plain text.
		 *
		 * @param float  $value    Value.
		 * @param string $currency Currency.
		 *
		 * @return string
		 */
		public static function money( $value, $currency ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $value, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
		}

		/**
		 * Country name of a code.
		 *
		 * @param string $code Code.
		 *
		 * @return string
		 */
		public static function country_name( $code ) {
			if ( '' === $code || 'n' . md5( '' ) === $code ) {
				return __( 'No country', 'webd-woocommerce-advanced-reporting-statistics' );
			}
			$all = WC()->countries ? WC()->countries->get_countries() : array();
			return isset( $all[ $code ] ) ? html_entity_decode( $all[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
		}

		/**
		 * Tiles with change.
		 *
		 * @param string     $cur    Currency.
		 * @param array      $t      Totals.
		 * @param array|null $p      Compared totals.
		 * @param string     $clabel Compared range label.
		 */
		public static function tiles( $cur, $t, $p, $clabel ) {
			$tiles = array(
				'sales'    => array( __( 'Sales', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Net sales plus tax and shipping. Refunds made in the period are taken off.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', 1 ),
				'net'      => array( __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Product sales after coupons and refunds, without tax and shipping. The same as WooCommerce Analytics.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', 1 ),
				'orders'   => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Orders placed in the period with a status that counts.', 'webd-woocommerce-advanced-reporting-statistics' ), 'count', 1 ),
				'avg'      => array( __( 'Average order', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Net sales divided by orders.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', 1 ),
				'items'    => array( __( 'Items sold', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Quantities sold, less quantities refunded.', 'webd-woocommerce-advanced-reporting-statistics' ), 'count', 1 ),
				'refunds'  => array( __( 'Refunds', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Product part of the refunds made in the period, without tax and shipping.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', -1 ),
				'tax'      => array( __( 'Tax', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Tax on products and shipping, less refunded tax.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', 0 ),
				'shipping' => array( __( 'Shipping', 'webd-woocommerce-advanced-reporting-statistics' ), __( 'Shipping charged, without tax, less refunded shipping.', 'webd-woocommerce-advanced-reporting-statistics' ), 'money', 0 ),
			);
			/**
			 * Filters the tiles. Each: array( label, help, money|count, direction 1 good up, -1 good down, 0 neutral ).
			 *
			 * @param array  $tiles Tiles.
			 * @param array  $t     Totals.
			 * @param string $cur   Currency.
			 */
			$tiles = apply_filters( 'wpfactory_wc_ars_tiles', $tiles, $t, $cur );
			echo '<div class="tiles">';
			foreach ( $tiles as $key => $tile ) {
				if ( ! isset( $t[ $key ] ) ) {
					continue;
				}
				list( $label, $help, $type, $dir ) = $tile;
				$value = 'money' === $type ? self::money( $t[ $key ], $cur ) : number_format_i18n( $t[ $key ], floor( $t[ $key ] ) == $t[ $key ] ? 0 : 2 ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float check.
				echo '<div class="tile"><div class="label">' . esc_html( $label ) . ' <span class="info" tabindex="0" role="img" aria-label="' . esc_attr( $help ) . '" title="' . esc_attr( $help ) . '">i</span></div>';
				echo '<div class="value">' . esc_html( $value ) . '</div>';
				if ( $p && isset( $p[ $key ] ) ) {
					echo self::delta( $t[ $key ], $p[ $key ], $dir, 'money' === $type ? self::money( $p[ $key ], $cur ) : number_format_i18n( $p[ $key ], floor( $p[ $key ] ) == $p[ $key ] ? 0 : 2 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, Universal.Operators.StrictComparisons.LooseEqual -- Escaped in delta().
				}
				echo '</div>';
			}
			echo '</div>';
		}

		/**
		 * Change line of a tile.
		 *
		 * @param float  $now  Now.
		 * @param float  $was  Before.
		 * @param int    $dir  1 up is good, -1 down is good, 0 neutral.
		 * @param string $text Before, formatted.
		 *
		 * @return string HTML.
		 */
		public static function delta( $now, $was, $dir, $text ) {
			/* translators: %s: value in the compared period. */
			$vs = sprintf( __( 'vs %s', 'webd-woocommerce-advanced-reporting-statistics' ), $text );
			if ( abs( $was ) < 0.005 ) {
				$cls = abs( $now ) < 0.005 ? 'flat' : ( $dir >= 0 ? 'up' : 'down' );
				return '<div class="delta ' . esc_attr( 0 === $dir ? 'flat' : $cls ) . '">' . esc_html( $vs ) . '</div>';
			}
			$pct   = ( $now - $was ) / abs( $was ) * 100;
			$sign  = $pct > 0.05 ? '+' : ( $pct < -0.05 ? '-' : '' );
			$good  = 0 === $dir || '' === $sign ? 'flat' : ( ( $pct > 0 ) === ( $dir > 0 ) ? 'up' : 'down' );
			$label = $sign . number_format_i18n( abs( $pct ), 1 ) . '%';
			return '<div class="delta ' . esc_attr( $good ) . '">' . esc_html( $label . ' ' . $vs ) . '</div>';
		}

		/**
		 * Chart card. Data in a data attribute; drawn by Chart.js.
		 *
		 * @param string     $cur    Currency.
		 * @param array      $data   Report of the currency.
		 * @param array|null $prev   Compared report of the currency.
		 * @param array      $args   Report args.
		 * @param string     $label  Range label.
		 * @param string     $clabel Compared range label.
		 */
		public static function chart_card( $cur, $data, $prev, $args, $label, $clabel ) {
			$labels = array();
			$series = array(
				'sales'  => array(),
				'orders' => array(),
				'net'    => array(),
			);
			foreach ( $data['series'] as $key => $row ) {
				$labels[] = self::bucket_label( $key, $args );
				foreach ( $series as $m => $unused ) {
					$series[ $m ][] = $row[ $m ];
				}
			}
			$cseries = null;
			if ( $prev ) {
				$cseries = array(
					'sales'  => array(),
					'orders' => array(),
					'net'    => array(),
				);
				foreach ( $prev['series'] as $row ) {
					foreach ( $cseries as $m => $unused ) {
						$cseries[ $m ][] = $row[ $m ];
					}
				}
			}
			$groups = array(
				'day'   => __( 'Sales by day', 'webd-woocommerce-advanced-reporting-statistics' ),
				'week'  => __( 'Sales by week', 'webd-woocommerce-advanced-reporting-statistics' ),
				'month' => __( 'Sales by month', 'webd-woocommerce-advanced-reporting-statistics' ),
				'year'  => __( 'Sales by year', 'webd-woocommerce-advanced-reporting-statistics' ),
			);
			$chart  = array(
				'currency' => $cur,
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol( $cur ), ENT_QUOTES, 'UTF-8' ),
				'labels'   => $labels,
				'series'   => $series,
				'compare'  => $cseries,
				'name'     => $label,
				'cname'    => $clabel,
				'trend'    => self::trend( $data['series'], $args ),
			);
			echo '<div class="card chart-card"><div class="card-head"><h2 class="card-title">' . esc_html( $groups[ $args['group'] ] ) . '</h2>';
			echo '<span class="seg seg-buttons" role="group" aria-label="' . esc_attr__( 'Chart measure', 'webd-woocommerce-advanced-reporting-statistics' ) . '">';
			echo '<button type="button" class="on" aria-pressed="true" data-measure="sales">' . esc_html__( 'Sales', 'webd-woocommerce-advanced-reporting-statistics' ) . '</button>';
			echo '<button type="button" aria-pressed="false" data-measure="orders">' . esc_html__( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ) . '</button>';
			echo '<button type="button" aria-pressed="false" data-measure="net">' . esc_html__( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ) . '</button>';
			echo '</span></div><div class="card-body">';
			echo '<div class="chart"><canvas role="img" aria-label="' . esc_attr( $groups[ $args['group'] ] ) . '" data-chart="' . esc_attr( wp_json_encode( $chart ) ) . '"></canvas></div>';
			if ( $chart['trend'] ) {
				echo '<p class="note">' . esc_html__( 'The dotted trend line is a straight-line fit of the full months shown, not a promise.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p>';
			}
			echo '</div></div>';
		}

		/**
		 * Straight-line trend of monthly sales, only with 6 or more full months.
		 *
		 * @param array $series Series.
		 * @param array $args   Args.
		 *
		 * @return array|null Values per point, null when not shown.
		 */
		public static function trend( $series, $args ) {
			if ( 'month' !== $args['group'] ) {
				return null;
			}
			$keys  = array_keys( $series );
			$today = ( new DateTimeImmutable( 'now', WPFactory_WC_ARS_Data::tz() ) )->format( 'Y-m' );
			$full  = array();
			foreach ( $keys as $i => $k ) {
				$first = $k . '-01' >= $args['from'];
				$last  = $k < $today && ( new DateTimeImmutable( $k . '-01', WPFactory_WC_ARS_Data::tz() ) )->format( 'Y-m-t' ) <= $args['to'];
				if ( $first && $last ) {
					$full[ $i ] = (float) $series[ $k ]['sales'];
				}
			}
			$n = count( $full );
			if ( $n < 6 ) {
				return null;
			}
			$sx  = array_sum( array_keys( $full ) );
			$sy  = array_sum( $full );
			$sxx = 0;
			$sxy = 0;
			foreach ( $full as $x => $y ) {
				$sxx += $x * $x;
				$sxy += $x * $y;
			}
			$den = $n * $sxx - $sx * $sx;
			if ( 0 == $den ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float check.
				return null;
			}
			$b   = ( $n * $sxy - $sx * $sy ) / $den;
			$a   = ( $sy - $b * $sx ) / $n;
			$out = array();
			foreach ( $keys as $i => $k ) {
				$out[] = round( max( 0, $a + $b * $i ), 2 );
			}
			return $out;
		}

		/**
		 * Small list card.
		 *
		 * @param string   $title    Title.
		 * @param array    $rows     Rows.
		 * @param callable $name     Name of a row.
		 * @param callable $hint     Hint of a row.
		 * @param callable $value    Value of a row.
		 * @param string   $more     Link.
		 * @param string   $more_txt Link text.
		 */
		public static function top_list( $title, $rows, $name, $hint, $value, $more, $more_txt ) {
			echo '<div class="card"><div class="card-head"><h2 class="card-title">' . esc_html( $title ) . '</h2><a href="' . esc_url( $more ) . '">' . esc_html( $more_txt ) . '</a></div><div class="card-body rows">';
			if ( ! $rows ) {
				echo '<p class="muted">' . esc_html__( 'Nothing sold in this period.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p>';
			}
			foreach ( $rows as $r ) {
				echo '<div class="row"><div><div class="t">' . esc_html( $name( $r ) ) . '</div><div class="h">' . esc_html( $hint( $r ) ) . '</div></div><b>' . esc_html( $value( $r ) ) . '</b></div>';
			}
			echo '</div></div>';
		}

		/**
		 * Table definitions: columns and rows for a tab, as plain values (used by the screen and the CSV).
		 *
		 * @param string $tab  Tab.
		 * @param string $cur  Currency.
		 * @param array  $data Report of the currency.
		 * @param array  $args Args.
		 *
		 * @return array columns (key => array( label, type )), rows (list of key => value), total (key => value or null).
		 */
		public static function table( $tab, $cur, $data, $args ) {
			$money  = 'money';
			$count  = 'count';
			$text   = 'text';
			$cols   = array();
			$rows   = array();
			$total  = null;
			$status = wc_get_order_statuses();
			switch ( $tab ) {
				case 'orders':
					$cols = array(
						'order'    => array( __( 'Order', 'webd-woocommerce-advanced-reporting-statistics' ), 'link' ),
						'date'     => array( __( 'Date', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'status'   => array( __( 'Status', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'customer' => array( __( 'Customer', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'country'  => array( __( 'Country', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'payment'  => array( __( 'Payment method', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'total'    => array( __( 'Total', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( WPFactory_WC_ARS_Data::rows( $args, 'orders' ) as $o ) {
						$c = $o['currency'] ? $o['currency'] : get_woocommerce_currency();
						if ( $c !== $cur ) {
							continue;
						}
						$rows[] = array(
							'order'    => array( '#' . $o['id'], self::order_link( $o['id'] ) ),
							'date'     => $o['day'],
							'status'   => isset( $status[ $o['status'] ] ) ? $status[ $o['status'] ] : $o['status'],
							'customer' => trim( $o['name'] ) ? trim( $o['name'] ) : __( 'Guest', 'webd-woocommerce-advanced-reporting-statistics' ),
							'country'  => self::country_name( (string) $o['country'] ),
							'payment'  => $o['payment'] ? $o['payment'] : '',
							'total'    => (float) $o['total'],
						);
					}
					usort(
						$rows,
						function ( $a, $b ) {
							return strcmp( $b['date'], $a['date'] );
						}
					);
					break;
				case 'products':
					$cols = array(
						'name'   => array( __( 'Product', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'items'  => array( __( 'Items sold', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'net'    => array( __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'orders' => array( __( 'Order lines', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
					);
					foreach ( $data['products'] as $p ) {
						$rows[] = array(
							'name'   => self::product_name( $p ),
							'items'  => $p['items'],
							'net'    => $p['net'],
							'orders' => $p['orders'],
						);
						foreach ( $p['variations'] as $v ) {
							$rows[] = array(
								'name'   => array( self::variation_name( $v ), '', 'sub' ),
								'items'  => $v['items'],
								'net'    => $v['net'],
								'orders' => $v['orders'],
							);
						}
					}
					$total = array(
						'name'  => __( 'Total', 'webd-woocommerce-advanced-reporting-statistics' ),
						'items' => $data['totals']['items'],
						'net'   => round( array_sum( wp_list_pluck( $data['products'], 'net' ) ), 2 ),
					);
					break;
				case 'categories':
					$cols = array(
						'name'     => array( __( 'Category', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'items'    => array( __( 'Items sold', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'net'      => array( __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'products' => array( __( 'Products', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
					);
					foreach ( $data['categories'] as $c ) {
						$term   = $c['term_id'] ? get_term( $c['term_id'], 'product_cat' ) : null;
						$rows[] = array(
							'name'     => $term && ! is_wp_error( $term ) ? $term->name : __( 'No category', 'webd-woocommerce-advanced-reporting-statistics' ),
							'items'    => $c['items'],
							'net'      => $c['net'],
							'products' => $c['products'],
						);
					}
					break;
				case 'countries':
					$cols = array(
						'name'   => array( __( 'Country', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders' => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'sales'  => array( __( 'Order totals', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'net'    => array( __( 'Without tax and shipping', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['countries'] as $c ) {
						$rows[] = array(
							'name'   => self::country_name( $c['key'] ),
							'orders' => $c['orders'],
							'sales'  => $c['sales'],
							'net'    => $c['net'],
						);
					}
					$total = self::sum_row( $rows, array( 'orders', 'sales', 'net' ) );
					break;
				case 'payments':
					$cols = array(
						'name'   => array( __( 'Payment method', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders' => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'sales'  => array( __( 'Order totals', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['payments'] as $c ) {
						$rows[] = array(
							'name'   => '' !== $c['key'] && 'n' . md5( '' ) !== $c['key'] ? $c['key'] : __( 'None', 'webd-woocommerce-advanced-reporting-statistics' ),
							'orders' => $c['orders'],
							'sales'  => $c['sales'],
						);
					}
					$total = self::sum_row( $rows, array( 'orders', 'sales' ) );
					break;
				case 'coupons':
					$cols = array(
						'name'     => array( __( 'Coupon', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders'   => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'discount' => array( __( 'Discount', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['coupons'] as $c ) {
						$rows[] = array(
							'name'     => strtoupper( $c['code'] ),
							'orders'   => $c['orders'],
							'discount' => $c['discount'],
						);
					}
					$total = self::sum_row( $rows, array( 'orders', 'discount' ) );
					break;
				case 'taxes':
					$cols = array(
						'name'         => array( __( 'Tax rate', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders'       => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'tax'          => array( __( 'Tax on products', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'shipping_tax' => array( __( 'Tax on shipping', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['taxes'] as $c ) {
						$rows[] = array(
							'name'         => $c['label'] . ( $c['code'] && $c['code'] !== $c['label'] ? ' (' . $c['code'] . ')' : '' ),
							'orders'       => $c['orders'],
							'tax'          => $c['tax'],
							'shipping_tax' => $c['shipping_tax'],
						);
					}
					$total = self::sum_row( $rows, array( 'orders', 'tax', 'shipping_tax' ) );
					break;
				case 'refunds':
					$cols = array(
						'date'   => array( __( 'Refunded on', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'order'  => array( __( 'Order', 'webd-woocommerce-advanced-reporting-statistics' ), 'link' ),
						'amount' => array( __( 'Amount', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['refunds'] as $r ) {
						$rows[] = array(
							'date'   => $r['day'],
							'order'  => array( '#' . $r['order'], self::order_link( $r['order'] ) ),
							'amount' => $r['amount'],
						);
					}
					usort(
						$rows,
						function ( $a, $b ) {
							return strcmp( $b['date'], $a['date'] );
						}
					);
					$total = array(
						'date'   => __( 'Total', 'webd-woocommerce-advanced-reporting-statistics' ),
						'amount' => $data['totals']['refunds_full'],
					);
					break;
				case 'statuses':
					$cols = array(
						'name'   => array( __( 'Status', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders' => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'sales'  => array( __( 'Order totals', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['statuses'] as $c ) {
						$rows[] = array(
							'name'   => isset( $status[ $c['key'] ] ) ? $status[ $c['key'] ] : $c['key'],
							'orders' => $c['orders'],
							'sales'  => $c['sales'],
						);
					}
					$total = self::sum_row( $rows, array( 'orders', 'sales' ) );
					break;
				default:
					$cols = array(
						'period'   => array( __( 'Period', 'webd-woocommerce-advanced-reporting-statistics' ), $text ),
						'orders'   => array( __( 'Orders', 'webd-woocommerce-advanced-reporting-statistics' ), $count ),
						'gross'    => array( __( 'Gross sales', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'coupons'  => array( __( 'Coupons', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'refunds'  => array( __( 'Refunds', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'net'      => array( __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'tax'      => array( __( 'Tax', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'shipping' => array( __( 'Shipping', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
						'sales'    => array( __( 'Sales', 'webd-woocommerce-advanced-reporting-statistics' ), $money ),
					);
					foreach ( $data['series'] as $key => $r ) {
						$row = array( 'period' => self::bucket_label( $key, $args ) );
						foreach ( array_keys( $cols ) as $k ) {
							if ( 'period' !== $k ) {
								$row[ $k ] = $r[ $k ];
							}
						}
						$rows[] = $row;
					}
					$total = array( 'period' => __( 'Total', 'webd-woocommerce-advanced-reporting-statistics' ) );
					foreach ( array_keys( $cols ) as $k ) {
						if ( 'period' !== $k ) {
							$total[ $k ] = $data['totals'][ $k ];
						}
					}
			}
			/**
			 * Filters a report table.
			 *
			 * @param array  $table Columns, rows, total.
			 * @param string $tab   Tab.
			 * @param string $cur   Currency.
			 * @param array  $data  Report of the currency.
			 * @param array  $args  Args.
			 */
			return apply_filters(
				'wpfactory_wc_ars_table',
				array(
					'columns' => $cols,
					'rows'    => $rows,
					'total'   => $total,
				),
				$tab,
				$cur,
				$data,
				$args
			);
		}

		/**
		 * Totals row of some columns.
		 *
		 * @param array $rows Rows.
		 * @param array $keys Columns to add.
		 *
		 * @return array
		 */
		protected static function sum_row( $rows, $keys ) {
			$out = array( 'name' => __( 'Total', 'webd-woocommerce-advanced-reporting-statistics' ) );
			foreach ( $keys as $k ) {
				$out[ $k ] = round( array_sum( wp_list_pluck( $rows, $k ) ), 2 );
			}
			return $out;
		}

		/**
		 * Edit link of an order.
		 *
		 * @param int $id Order id.
		 *
		 * @return string
		 */
		public static function order_link( $id ) {
			if ( WPFactory_WC_ARS_Data::hpos() ) {
				return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . (int) $id );
			}
			return admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
		}

		/**
		 * Product name: current name when the product exists, else the name on the order line.
		 *
		 * @param array $p Product row.
		 *
		 * @return string
		 */
		public static function product_name( $p ) {
			if ( $p['product_id'] ) {
				$product = wc_get_product( $p['product_id'] );
				if ( $product ) {
					return $product->get_name();
				}
			}
			/* translators: %s: product name from the order. */
			return sprintf( __( '%s (deleted)', 'webd-woocommerce-advanced-reporting-statistics' ), $p['name'] );
		}

		/**
		 * Variation name: its attributes.
		 *
		 * @param array $v Variation row.
		 *
		 * @return string
		 */
		public static function variation_name( $v ) {
			$product = wc_get_product( $v['variation_id'] );
			if ( $product && $product->is_type( 'variation' ) ) {
				$attrs = wc_get_formatted_variation( $product, true, false, false );
				if ( $attrs ) {
					return $attrs;
				}
			}
			return $v['name'];
		}

		/**
		 * Tables card with tabs.
		 *
		 * @param string $cur  Currency.
		 * @param array  $data Report of the currency.
		 * @param array  $args Args.
		 * @param array  $view View.
		 */
		public static function tables_card( $cur, $data, $args, $view ) {
			$tabs  = self::tabs();
			$tab   = $view['tab'];
			$table = self::table( $tab, $cur, $data, $args );
			echo '<div class="card tables-card"><nav class="tabs" aria-label="' . esc_attr__( 'Report tables', 'webd-woocommerce-advanced-reporting-statistics' ) . '">';
			foreach ( $tabs as $key => $label ) {
				$on = $key === $tab;
				printf( '<a href="%1$s" data-tab="%2$s" class="%3$s"%4$s>%5$s</a>', esc_url( add_query_arg( 'tab', $key ) ), esc_attr( $key ), $on ? 'on' : '', $on ? ' aria-current="page"' : '', esc_html( $label ) );
			}
			echo '</nav>';
			self::table_html( $table, $cur, 500 );
			echo '<div class="card-foot"><span class="pro-note">';
			if ( 'period' === $tab ) {
				esc_html_e( 'The totals row is the sum of the rows. Refunds are counted on the day they were made.', 'webd-woocommerce-advanced-reporting-statistics' );
			} elseif ( count( $table['rows'] ) > 500 ) {
				/* translators: %s: number of rows. */
				echo esc_html( sprintf( __( 'Showing the first 500 of %s rows. Export CSV for all of them.', 'webd-woocommerce-advanced-reporting-statistics' ), number_format_i18n( count( $table['rows'] ) ) ) );
			}
			echo '</span>';
			self::export_button( 'overview', $view, $tab );
			echo '</div></div>';
		}

		/**
		 * Table HTML.
		 *
		 * @param array  $table Table.
		 * @param string $cur   Currency.
		 * @param int    $limit Rows shown.
		 */
		public static function table_html( $table, $cur, $limit ) {
			if ( ! $table['rows'] ) {
				echo '<p class="card-body muted">' . esc_html__( 'Nothing to show for this period.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p>';
				return;
			}
			echo '<div class="tbl-wrap"><table><thead><tr>';
			foreach ( $table['columns'] as $col ) {
				echo '<th scope="col"' . ( in_array( $col[1], array( 'money', 'count' ), true ) ? ' class="num"' : '' ) . '>' . esc_html( $col[0] ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( array_slice( $table['rows'], 0, $limit ) as $row ) {
				echo '<tr>';
				foreach ( $table['columns'] as $key => $col ) {
					self::cell( isset( $row[ $key ] ) ? $row[ $key ] : '', $col[1], $cur );
				}
				echo '</tr>';
			}
			if ( $table['total'] ) {
				echo '<tr class="total">';
				foreach ( $table['columns'] as $key => $col ) {
					self::cell( isset( $table['total'][ $key ] ) ? $table['total'][ $key ] : '', $col[1], $cur );
				}
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}

		/**
		 * One cell.
		 *
		 * @param mixed  $v    Value.
		 * @param string $type Type.
		 * @param string $cur  Currency.
		 */
		protected static function cell( $v, $type, $cur ) {
			if ( is_array( $v ) ) {
				$text = (string) $v[0];
				$url  = isset( $v[1] ) ? $v[1] : '';
				$cls  = isset( $v[2] ) ? $v[2] : '';
				echo '<td' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . '>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text ) ) . '</td>';
				return;
			}
			if ( '' === $v || null === $v ) {
				echo '<td' . ( in_array( $type, array( 'money', 'count' ), true ) ? ' class="num"' : '' ) . '></td>';
				return;
			}
			if ( 'money' === $type ) {
				echo '<td class="num">' . esc_html( self::money( $v, $cur ) ) . '</td>';
			} elseif ( 'count' === $type ) {
				echo '<td class="num">' . esc_html( number_format_i18n( $v, floor( $v ) == $v ? 0 : 2 ) ) . '</td>'; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float check.
			} elseif ( 'text' === $type && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ) {
				$d = new DateTimeImmutable( $v, WPFactory_WC_ARS_Data::tz() );
				echo '<td>' . esc_html( wp_date( get_option( 'date_format' ), $d->getTimestamp(), WPFactory_WC_ARS_Data::tz() ) ) . '</td>';
			} else {
				echo '<td>' . esc_html( (string) $v ) . '</td>';
			}
		}

		/**
		 * Products screen table: products with variations, SKU, change and stock.
		 *
		 * @param string     $cur  Currency.
		 * @param array      $data Report of the currency.
		 * @param array|null $prev Compared report.
		 */
		public static function products_screen_table( $cur, $data, $prev ) {
			$before = array();
			if ( $prev ) {
				foreach ( $prev['products'] as $p ) {
					$before[ $p['key'] ] = $p['net'];
				}
			}
			$cols = array(
				'name'   => array( __( 'Product', 'webd-woocommerce-advanced-reporting-statistics' ), 'text' ),
				'sku'    => array( __( 'SKU', 'webd-woocommerce-advanced-reporting-statistics' ), 'text' ),
				'items'  => array( __( 'Items sold', 'webd-woocommerce-advanced-reporting-statistics' ), 'count' ),
				'net'    => array( __( 'Net sales', 'webd-woocommerce-advanced-reporting-statistics' ), 'money' ),
				'change' => array( __( 'Change', 'webd-woocommerce-advanced-reporting-statistics' ), 'change' ),
				'orders' => array( __( 'Order lines', 'webd-woocommerce-advanced-reporting-statistics' ), 'count' ),
				'stock'  => array( __( 'In stock', 'webd-woocommerce-advanced-reporting-statistics' ), 'stock' ),
			);
			echo '<div class="card"><div class="card-head"><label class="search"><span class="screen-reader-text">' . esc_html__( 'Find a product or SKU', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span><input class="ctl" type="search" data-find placeholder="' . esc_attr__( 'Find a product or SKU', 'webd-woocommerce-advanced-reporting-statistics' ) . '"></label></div>';
			if ( ! $data['products'] ) {
				echo '<p class="card-body muted">' . esc_html__( 'Nothing sold in this period.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p></div>';
				return;
			}
			echo '<div class="tbl-wrap"><table data-findable><thead><tr>';
			foreach ( $cols as $c ) {
				echo '<th scope="col"' . ( 'text' !== $c[1] ? ' class="num"' : '' ) . '>' . esc_html( $c[0] ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['products'] as $p ) {
				$product = $p['product_id'] ? wc_get_product( $p['product_id'] ) : null;
				$name    = self::product_name( $p );
				$sku     = $product ? $product->get_sku() : '';
				echo '<tr data-group="' . esc_attr( $p['key'] ) . '">';
				echo '<td>' . ( $product ? '<a href="' . esc_url( (string) get_edit_post_link( $product->get_id() ) ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</td>';
				echo '<td>' . esc_html( $sku ) . '</td>';
				self::cell( $p['items'], 'count', $cur );
				self::cell( $p['net'], 'money', $cur );
				echo self::change_cell( $p['net'], $prev ? ( isset( $before[ $p['key'] ] ) ? $before[ $p['key'] ] : 0 ) : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				self::cell( $p['orders'], 'count', $cur );
				echo self::stock_cell( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				echo '</tr>';
				foreach ( $p['variations'] as $v ) {
					$vp = wc_get_product( $v['variation_id'] );
					echo '<tr class="sub" data-group="' . esc_attr( $p['key'] ) . '"><td class="sub">' . esc_html( self::variation_name( $v ) ) . '</td><td>' . esc_html( $vp ? $vp->get_sku() : '' ) . '</td>';
					self::cell( $v['items'], 'count', $cur );
					self::cell( $v['net'], 'money', $cur );
					echo '<td class="num"></td>';
					self::cell( $v['orders'], 'count', $cur );
					echo self::stock_cell( $vp ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
					echo '</tr>';
				}
			}
			echo '</tbody></table></div><div class="card-foot"><span class="pro-note">' . esc_html__( 'Net sales per product are after coupons and refunds. Deleted products keep the name they had on the order.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span></div></div>';
		}

		/**
		 * Change cell.
		 *
		 * @param float      $now Now.
		 * @param float|null $was Before, null without comparison.
		 *
		 * @return string
		 */
		protected static function change_cell( $now, $was ) {
			if ( null === $was ) {
				return '<td class="num"></td>';
			}
			if ( abs( $was ) < 0.005 ) {
				return '<td class="num up">' . esc_html__( 'New', 'webd-woocommerce-advanced-reporting-statistics' ) . '</td>';
			}
			$pct = ( $now - $was ) / abs( $was ) * 100;
			$cls = $pct > 0.5 ? 'up' : ( $pct < -0.5 ? 'down' : 'flat' );
			return '<td class="num ' . esc_attr( $cls ) . '">' . esc_html( ( $pct > 0.5 ? '+' : ( $pct < -0.5 ? '-' : '' ) ) . number_format_i18n( abs( $pct ), 0 ) . '%' ) . '</td>';
		}

		/**
		 * Stock cell.
		 *
		 * @param WC_Product|null|false $product Product.
		 *
		 * @return string
		 */
		protected static function stock_cell( $product ) {
			if ( ! $product ) {
				return '<td class="num muted">' . esc_html__( 'n/a', 'webd-woocommerce-advanced-reporting-statistics' ) . '</td>';
			}
			if ( ! $product->managing_stock() ) {
				$st = $product->get_stock_status();
				if ( 'outofstock' === $st ) {
					return '<td class="num"><span class="chip chip-bad">' . esc_html__( 'Out of stock', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span></td>';
				}
				return '<td class="num muted">' . esc_html__( 'Not tracked', 'webd-woocommerce-advanced-reporting-statistics' ) . '</td>';
			}
			$qty = (float) $product->get_stock_quantity();
			$low = self::low_threshold( $product );
			if ( $qty <= 0 ) {
				return '<td class="num"><span class="chip chip-bad">' . esc_html( number_format_i18n( $qty ) ) . '</span></td>';
			}
			if ( $qty <= $low ) {
				/* translators: %s: stock quantity. */
				return '<td class="num"><span class="chip chip-warn">' . esc_html( sprintf( __( '%s left', 'webd-woocommerce-advanced-reporting-statistics' ), number_format_i18n( $qty ) ) ) . '</span></td>';
			}
			return '<td class="num">' . esc_html( number_format_i18n( $qty ) ) . '</td>';
		}

		/**
		 * Low stock threshold of a product (its own, its parent's, the store's).
		 *
		 * @param WC_Product $product Product.
		 *
		 * @return float
		 */
		public static function low_threshold( $product ) {
			$own = $product->get_low_stock_amount();
			if ( '' !== $own && null !== $own ) {
				return (float) $own;
			}
			if ( $product->get_parent_id() ) {
				$parent = wc_get_product( $product->get_parent_id() );
				if ( $parent && '' !== $parent->get_low_stock_amount() && null !== $parent->get_low_stock_amount() ) {
					return (float) $parent->get_low_stock_amount();
				}
			}
			return (float) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		}

		/**
		 * Stock screen: out of stock and low stock now.
		 */
		public static function screen_stock() {
			echo '<div class="page-head"><div><div class="eyebrow">' . esc_html__( 'Reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div><h1>' . esc_html__( 'Stock', 'webd-woocommerce-advanced-reporting-statistics' ) . '</h1>';
			echo '<p class="lead">' . esc_html__( 'Products that are out of stock or running low right now, by the stock WooCommerce has.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p></div></div>';
			$rows = self::stock_rows();
			/**
			 * Filters the stock rows (Pro adds sales pace and days left).
			 *
			 * @param array $rows Rows: product, qty, low, status.
			 */
			$rows    = apply_filters( 'wpfactory_wc_ars_stock_rows', $rows );
			$columns = apply_filters(
				'wpfactory_wc_ars_stock_columns',
				array(
					'name'   => __( 'Product', 'webd-woocommerce-advanced-reporting-statistics' ),
					'sku'    => __( 'SKU', 'webd-woocommerce-advanced-reporting-statistics' ),
					'qty'    => __( 'In stock', 'webd-woocommerce-advanced-reporting-statistics' ),
					'low'    => __( 'Low at', 'webd-woocommerce-advanced-reporting-statistics' ),
					'status' => __( 'Status', 'webd-woocommerce-advanced-reporting-statistics' ),
				)
			);
			echo '<div class="card">';
			if ( ! $rows ) {
				echo '<div class="empty"><p class="t">' . esc_html__( 'Nothing is out of stock or running low', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p><p>' . esc_html__( 'Products show here when they track stock and fall to their low stock amount.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p></div></div>';
			} else {
				echo '<div class="tbl-wrap"><table><thead><tr>';
				foreach ( $columns as $key => $label ) {
					echo '<th scope="col"' . ( in_array( $key, array( 'qty', 'low', 'sold', 'days' ), true ) ? ' class="num"' : '' ) . '>' . esc_html( $label ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $rows as $r ) {
					echo '<tr>';
					foreach ( $columns as $key => $label ) {
						switch ( $key ) {
							case 'name':
								echo '<td><a href="' . esc_url( (string) get_edit_post_link( $r['product']->get_parent_id() ? $r['product']->get_parent_id() : $r['product']->get_id() ) ) . '">' . esc_html( $r['product']->get_name() ) . '</a></td>';
								break;
							case 'sku':
								echo '<td>' . esc_html( $r['product']->get_sku() ) . '</td>';
								break;
							case 'status':
								$chip = 'out' === $r['status'] ? '<span class="chip chip-bad">' . esc_html__( 'Out of stock', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span>' : '<span class="chip chip-warn">' . esc_html__( 'Low', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span>';
								echo '<td>' . $chip . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
								break;
							default:
								$v = isset( $r[ $key ] ) ? $r[ $key ] : '';
								echo '<td class="num">' . esc_html( is_numeric( $v ) ? number_format_i18n( $v ) : (string) $v ) . '</td>';
						}
					}
					echo '</tr>';
				}
				echo '</tbody></table></div>';
				echo '<div class="card-foot"><span class="pro-note">' . esc_html__( 'Products without stock tracking show only when marked out of stock.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span></div></div>';
			}
			/**
			 * Fires below the stock table.
			 */
			do_action( 'wpfactory_wc_ars_after_stock' );
		}

		/**
		 * Out of stock and low stock products and variations, worst first.
		 *
		 * @return array
		 */
		public static function stock_rows() {
			$ids  = wc_get_products(
				array(
					'limit'  => 2000,
					'type'   => array( 'simple', 'variation', 'variable', 'external', 'grouped' ),
					'status' => array( 'publish', 'private' ),
					'return' => 'ids',
					'orderby' => 'ID',
				)
			);
			$vars = get_posts(
				array(
					'post_type'      => 'product_variation',
					'post_status'    => array( 'publish', 'private' ),
					'posts_per_page' => 5000,
					'fields'         => 'ids',
				)
			);
			$rows = array();
			foreach ( array_unique( array_merge( $ids, $vars ) ) as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p || $p->is_type( 'variable' ) && ! $p->managing_stock() ) {
					continue;
				}
				if ( $p->is_type( 'variation' ) && 'parent' === $p->get_manage_stock() ) {
					// Stock kept on the parent: the parent row covers its variations.
					continue;
				}
				if ( $p->managing_stock() ) {
					$qty = (float) $p->get_stock_quantity();
					$low = self::low_threshold( $p );
					if ( $qty > $low ) {
						continue;
					}
					$rows[] = array(
						'product' => $p,
						'qty'     => $qty,
						'low'     => $low,
						'status'  => $qty <= 0 ? 'out' : 'low',
					);
				} elseif ( 'outofstock' === $p->get_stock_status() ) {
					$rows[] = array(
						'product' => $p,
						'qty'     => '',
						'low'     => '',
						'status'  => 'out',
					);
				}
			}
			usort(
				$rows,
				function ( $a, $b ) {
					if ( $a['status'] !== $b['status'] ) {
						return 'out' === $a['status'] ? -1 : 1;
					}
					return (float) $a['qty'] <=> (float) $b['qty'];
				}
			);
			return $rows;
		}

		/**
		 * Settings screen. Every choice saves on change.
		 */
		public static function screen_settings() {
			echo '<div class="page-head"><div><div class="eyebrow">' . esc_html__( 'Reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div><h1>' . esc_html__( 'Settings', 'webd-woocommerce-advanced-reporting-statistics' ) . '</h1>';
			echo '<p class="lead">' . esc_html__( 'Choices save as you make them.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</p></div></div>';
			echo '<div class="card"><div class="card-body settings">';

			$saved = WPFactory_WC_ARS_Data::statuses();
			echo '<div class="row"><div><div class="t" id="wpf-ars-st">' . esc_html__( 'Orders that count as sales', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div>';
			echo '<div class="h">' . esc_html__( 'Refunds are always taken off. Refunded orders stay ticked so a full refund adds up to zero.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div></div>';
			echo '<fieldset class="checks" aria-labelledby="wpf-ars-st" data-setting="statuses">';
			foreach ( wc_get_order_statuses() as $key => $label ) {
				printf( '<label><input type="checkbox" value="%1$s"%2$s> %3$s</label>', esc_attr( $key ), checked( in_array( $key, $saved, true ), true, false ), esc_html( $label ) );
			}
			echo '</fieldset></div>';

			$dt = self::date_type();
			echo '<div class="row"><div><div class="t" id="wpf-ars-dt">' . esc_html__( 'Date used for orders', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div><div class="h">' . esc_html__( 'When the order was placed, or when it was paid. Orders not paid yet are left out with "Paid".', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div></div>';
			echo '<span class="seg" role="radiogroup" aria-labelledby="wpf-ars-dt" data-setting="date_type">';
			printf( '<label class="seg-opt"><input type="radio" name="wpf_ars_dt" value="created"%1$s><span>%2$s</span></label>', checked( $dt, 'created', false ), esc_html__( 'Placed', 'webd-woocommerce-advanced-reporting-statistics' ) );
			printf( '<label class="seg-opt"><input type="radio" name="wpf_ars_dt" value="paid"%1$s><span>%2$s</span></label>', checked( $dt, 'paid', false ), esc_html__( 'Paid', 'webd-woocommerce-advanced-reporting-statistics' ) );
			echo '</span></div>';

			$dash = 'no' !== get_option( WPFactory_WC_ARS_Core::option( '_dashboard_widget' ), 'yes' );
			echo '<div class="row"><div><div class="t">' . esc_html__( 'Dashboard widget', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div><div class="h">' . esc_html__( 'Today and this month so far, compared with last month, on the WordPress dashboard.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div></div>';
			printf( '<label class="switch"><input type="checkbox" data-setting="dashboard"%1$s> <span>%2$s</span></label></div>', checked( $dash, true, false ), esc_html__( 'Show', 'webd-woocommerce-advanced-reporting-statistics' ) );

			/**
			 * Fires at the end of the settings card (Pro: access role, more).
			 */
			do_action( 'wpfactory_wc_ars_settings_rows' );
			if ( ! WPFactory_WC_ARS_Core::IS_PRO ) {
				echo '<div class="row"><div><div class="t">' . esc_html__( 'Who can see reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div><div class="h">' . esc_html__( 'Administrators and shop managers can.', 'webd-woocommerce-advanced-reporting-statistics' ) . '</div>';
				echo '<div class="pro-note">';
				printf(
					/* translators: %s: link to the Pro plugin. */
					esc_html__( 'You will need %s to let another role see reports.', 'webd-woocommerce-advanced-reporting-statistics' ),
					'<a href="' . esc_url( WPFactory_WC_ARS_Core::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Reporting & Statistics Pro', 'webd-woocommerce-advanced-reporting-statistics' ) . '</a>'
				);
				echo '</div></div><select class="ctl" disabled aria-label="' . esc_attr__( 'Who can see reports', 'webd-woocommerce-advanced-reporting-statistics' ) . '"><option>' . esc_html__( 'Administrators and shop managers', 'webd-woocommerce-advanced-reporting-statistics' ) . '</option></select></div>';
			}
			echo '</div></div>';
			echo '<p class="save-state" role="status" aria-live="polite" data-save-state></p>';
		}

		/**
		 * AJAX: the report area for a view.
		 */
		public static function ajax_report() {
			check_ajax_referer( 'wpfactory_wc_ars', 'nonce' );
			if ( ! WPFactory_WC_ARS_Core::can() ) {
				wp_send_json_error( null, 403 );
			}
			$screen = isset( $_POST['screen'] ) ? sanitize_key( wp_unslash( $_POST['screen'] ) ) : 'overview';
			$screen = in_array( $screen, array( 'overview', 'products' ), true ) ? $screen : 'overview';
			$view   = self::view( $_POST );
			self::remember( $view );
			ob_start();
			self::report_area( $screen, $view );
			$html = ob_get_clean();
			ob_start();
			self::filters( $view, $screen );
			$filters = ob_get_clean();
			ob_start();
			self::export_button( $screen, $view, 'overview' === $screen ? $view['tab'] : 'products' );
			$export = ob_get_clean();
			wp_send_json_success(
				array(
					'html'    => $html,
					'filters' => $filters,
					'export'  => $export,
					'view'    => $view,
				)
			);
		}

		/**
		 * AJAX: save one setting.
		 */
		public static function ajax_save_setting() {
			check_ajax_referer( 'wpfactory_wc_ars', 'nonce' );
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( null, 403 );
			}
			$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			switch ( $key ) {
				case 'statuses':
					$list = array_values( array_intersect( array_filter( explode( ',', $value ) ), array_keys( wc_get_order_statuses() ) ) );
					if ( ! $list ) {
						wp_send_json_error( array( 'message' => __( 'Tick at least one status.', 'webd-woocommerce-advanced-reporting-statistics' ) ), 400 );
					}
					update_option( WPFactory_WC_ARS_Core::option( '_status' ), $list );
					break;
				case 'date_type':
					update_option( WPFactory_WC_ARS_Core::option( '_date_type' ), 'paid' === $value ? 'paid' : 'created' );
					break;
				case 'dashboard':
					update_option( WPFactory_WC_ARS_Core::option( '_dashboard_widget' ), 'true' === $value || 'yes' === $value ? 'yes' : 'no' );
					break;
				default:
					/**
					 * Saves a setting added by an extension. Return true when saved.
					 *
					 * @param bool   $saved Saved.
					 * @param string $key   Key.
					 * @param string $value Value.
					 */
					if ( ! apply_filters( 'wpfactory_wc_ars_save_setting', false, $key, $value ) ) {
						wp_send_json_error( null, 400 );
					}
			}
			WPFactory_WC_ARS_Data::flush();
			wp_send_json_success();
		}

		/**
		 * CSV export of a table (admin-post, nonce, capability).
		 */
		public static function export() {
			check_admin_referer( 'wpfactory_wc_ars_export' );
			if ( ! WPFactory_WC_ARS_Core::can() ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to export reports.', 'webd-woocommerce-advanced-reporting-statistics' ), 403 );
			}
			$view   = self::view( $_GET );
			$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'period';
			$tab    = array_key_exists( $tab, self::tabs() ) ? $tab : 'period';
			$report = WPFactory_WC_ARS_Data::report( self::report_args( $view ) );
			$name   = sanitize_file_name( 'sales-' . $tab . '-' . $view['from'] . '-to-' . $view['to'] . '.csv' );
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			$out   = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Output stream.
			$multi = count( $report['currencies'] ) > 1;
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM for spreadsheet apps.
			$first = true;
			foreach ( $report['currencies'] as $cur => $data ) {
				$table = self::table( $tab, $cur, $data, $report['args'] );
				$head  = array();
				foreach ( $table['columns'] as $c ) {
					$head[] = $c[0];
				}
				if ( $multi ) {
					array_unshift( $head, __( 'Currency', 'webd-woocommerce-advanced-reporting-statistics' ) );
				}
				if ( $first ) {
					fputcsv( $out, self::csv_safe( $head ) );
					$first = false;
				}
				$rows = $table['rows'];
				if ( $table['total'] ) {
					$rows[] = $table['total'];
				}
				foreach ( $rows as $row ) {
					$line = array();
					foreach ( $table['columns'] as $key => $c ) {
						$v = isset( $row[ $key ] ) ? $row[ $key ] : '';
						if ( is_array( $v ) ) {
							$v = $v[0];
						}
						if ( 'money' === $c[1] && is_numeric( $v ) ) {
							$v = wc_format_decimal( $v, wc_get_price_decimals() );
						} elseif ( is_float( $v ) ) {
							$v = floor( $v ) === $v ? (int) $v : wc_format_decimal( $v, 2 );
						}
						$line[] = $v;
					}
					if ( $multi ) {
						array_unshift( $line, $cur );
					}
					fputcsv( $out, self::csv_safe( $line ) );
				}
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Output stream.
			exit;
		}

		/**
		 * Keep spreadsheet formulas out of CSV cells.
		 *
		 * @param array $line Cells.
		 *
		 * @return array
		 */
		public static function csv_safe( $line ) {
			foreach ( $line as $i => $v ) {
				$v = (string) $v;
				if ( '' !== $v && in_array( $v[0], array( '=', '+', '@', "\t", "\r" ), true ) || ( '' !== $v && '-' === $v[0] && ! is_numeric( $v ) ) ) {
					$v = "'" . $v;
				}
				$line[ $i ] = $v;
			}
			return $line;
		}
	}

endif;
