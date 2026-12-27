<?php
/**
 * Advanced Reporting and Statistics for WooCommerce - Core - AI summary on WPFactory AI credits
 *
 * "Summarize this period": a short, plain summary of the report, written by AI. Only report totals go to the AI
 * (no customer names, emails or addresses). Nothing is sent until an administrator connects the site on the AI
 * Credits screen and a user clicks the button.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_ARS_AI' ) ) :

	/**
	 * WPFactory_WC_ARS_AI class.
	 */
	class WPFactory_WC_ARS_AI {

		/**
		 * Product id on the WPFactory AI server.
		 */
		const PRODUCT = 'sales-reports';

		/**
		 * Default model.
		 */
		const MODEL = 'claude-haiku-5-5';

		/**
		 * Hooks.
		 */
		public static function init() {
			$autoload = WPFactory_WC_ARS_Core::path( 'vendor/autoload.php' );
			if ( ! function_exists( 'wpfactory_ai' ) && is_readable( $autoload ) ) {
				require_once $autoload;
			}
			add_action( 'init', array( __CLASS__, 'register_product' ), 5 );
			add_action( 'wpfactory_wc_ars_topbar_end', array( __CLASS__, 'pill' ) );
			add_action( 'wpfactory_wc_ars_head_actions', array( __CLASS__, 'button' ), 10, 2 );
			add_action( 'wpfactory_wc_ars_before_report', array( __CLASS__, 'slot' ), 10, 4 );
			add_action( 'wp_ajax_wpfactory_wc_ars_ai_summary', array( __CLASS__, 'ajax_summary' ) );
		}

		/**
		 * The WPFactory AI library.
		 *
		 * @return object|null
		 */
		public static function lib() {
			return function_exists( 'wpfactory_ai' ) ? wpfactory_ai() : null;
		}

		/**
		 * Register the product so it shows on the AI Credits screen.
		 */
		public static function register_product() {
			if ( self::lib() ) {
				self::lib()->register_product( self::PRODUCT, array( 'name' => __( 'Reporting & Statistics', 'webd-woocommerce-advanced-reporting-statistics' ) ) );
			}
		}

		/**
		 * Whether the site is connected.
		 *
		 * @return bool
		 */
		public static function connected() {
			return self::lib() && self::lib()->is_connected();
		}

		/**
		 * Credits pill in the top bar.
		 */
		public static function pill() {
			if ( ! self::lib() ) {
				return;
			}
			if ( self::connected() ) {
				echo wp_kses_post( self::lib()->pill( self::PRODUCT ) );
				return;
			}
			if ( current_user_can( 'manage_options' ) ) {
				echo '<a class="pill-credits" href="' . esc_url( self::lib()->admin_url() ) . '">' . esc_html__( 'Connect AI credits', 'webd-woocommerce-advanced-reporting-statistics' ) . '</a>';
			}
		}

		/**
		 * "Summarize this period" button on the Overview.
		 *
		 * @param string $screen Screen.
		 * @param array  $view   View.
		 */
		public static function button( $screen, $view ) {
			if ( 'overview' !== $screen || ! self::lib() ) {
				return;
			}
			echo '<button type="button" class="btn btn-primary" data-ai-summary data-nonce="' . esc_attr( wp_create_nonce( 'wpfactory_wc_ars_ai' ) ) . '">';
			echo '<svg class="spark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.2 6.3L20.5 10l-6.3 2.2L12 18.5l-2.2-6.3L3.5 10l6.3-1.7z"/></svg>';
			echo esc_html__( 'Summarize this period', 'webd-woocommerce-advanced-reporting-statistics' ) . '</button>';
		}

		/**
		 * Place for the summary, with a summary already written for this view in the last hour.
		 *
		 * @param array      $report  Report.
		 * @param array|null $compare Compared report.
		 * @param string     $screen  Screen.
		 * @param array      $view    View.
		 */
		public static function slot( $report, $compare, $screen, $view ) {
			if ( 'overview' !== $screen ) {
				return;
			}
			$cached = get_transient( self::cache_key( $view ) );
			echo '<div data-ai-slot aria-live="polite">';
			if ( is_array( $cached ) ) {
				echo self::card( $cached ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in card().
			}
			echo '</div>';
		}

		/**
		 * Cache key of a view for the current user.
		 *
		 * @param array $view View.
		 *
		 * @return string
		 */
		protected static function cache_key( $view ) {
			unset( $view['tab'] );
			return 'wpfactory_wc_ars_ai_' . md5( wp_json_encode( array( get_current_user_id(), $view, get_option( WPFactory_WC_ARS_Data::CACHE_VERSION_OPTION, 1 ) ) ) );
		}

		/**
		 * Summary card.
		 *
		 * @param array $s headline, points, credits.
		 *
		 * @return string
		 */
		public static function card( $s ) {
			$html  = '<div class="card ai"><div class="card-head"><h2 class="card-title">' . esc_html__( 'This period in short', 'webd-woocommerce-advanced-reporting-statistics' ) . '</h2>';
			$html .= '<span class="chip chip-n">' . esc_html__( 'Written by AI', 'webd-woocommerce-advanced-reporting-statistics' ) . '</span></div><div class="card-body">';
			$html .= '<p>' . esc_html( $s['headline'] ) . '</p>';
			if ( ! empty( $s['points'] ) ) {
				$html .= '<ul>';
				foreach ( $s['points'] as $p ) {
					$html .= '<li>' . esc_html( $p ) . '</li>';
				}
				$html .= '</ul>';
			}
			$html .= '<p class="ai-note">' . esc_html__( 'Written by AI from this report\'s totals only; no customer details were sent. Check the numbers before you act on them.', 'webd-woocommerce-advanced-reporting-statistics' );
			if ( ! empty( $s['credits'] ) ) {
				/* translators: %s: number of credits. */
				$html .= ' ' . esc_html( sprintf( _n( 'Used %s credit.', 'Used %s credits.', (int) $s['credits'], 'webd-woocommerce-advanced-reporting-statistics' ), number_format_i18n( $s['credits'] ) ) );
			}
			$html .= '</p>';
			/**
			 * Filters the summary card HTML (Pro adds "Ask about these numbers").
			 *
			 * @param string $html Card.
			 * @param array  $s    Summary.
			 */
			return apply_filters( 'wpfactory_wc_ars_ai_card', $html . '</div></div>', $s );
		}

		/**
		 * The report as compact facts for the model: totals, change, series, top lists. No personal data.
		 *
		 * @param array      $report  Report.
		 * @param array|null $compare Compared report.
		 *
		 * @return array
		 */
		public static function facts( $report, $compare ) {
			$args  = $report['args'];
			$facts = array(
				'store'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'period'     => WPFactory_WC_ARS_Admin::range_label( $args['from'], $args['to'] ),
				'compared'   => $compare ? WPFactory_WC_ARS_Admin::range_label( $compare['args']['from'], $compare['args']['to'] ) : null,
				'definition' => 'net = product sales after coupons and refunds, without tax and shipping; sales = net + tax + shipping; refunds counted on the day they were made',
				'currencies' => array(),
			);
			foreach ( $report['currencies'] as $cur => $d ) {
				$prev = $compare && isset( $compare['currencies'][ $cur ] ) ? $compare['currencies'][ $cur ] : null;
				$keep = array( 'orders', 'items', 'gross', 'coupons', 'refunds', 'net', 'tax', 'shipping', 'sales', 'avg' );
				$row  = array(
					'totals'  => array_intersect_key( $d['totals'], array_flip( $keep ) ),
					'before'  => $prev ? array_intersect_key( $prev['totals'], array_flip( $keep ) ) : null,
					'by_' . $args['group'] => array(),
				);
				foreach ( $d['series'] as $k => $s ) {
					$row[ 'by_' . $args['group'] ][] = array( WPFactory_WC_ARS_Admin::bucket_label( $k, $args ), $s['orders'], $s['net'] );
				}
				$before = array();
				if ( $prev ) {
					foreach ( $prev['products'] as $p ) {
						$before[ $p['key'] ] = $p['net'];
					}
				}
				foreach ( array_slice( $d['products'], 0, 10 ) as $p ) {
					$row['top_products'][] = array(
						'name'          => $p['name'],
						'items'         => $p['items'],
						'net'           => $p['net'],
						'net_before'    => isset( $before[ $p['key'] ] ) ? $before[ $p['key'] ] : 0,
					);
				}
				foreach ( array_slice( $d['countries'], 0, 6 ) as $c ) {
					$row['countries'][] = array( $c['key'] ? $c['key'] : 'none', $c['orders'] );
				}
				foreach ( array_slice( $d['coupons'], 0, 5 ) as $c ) {
					$row['coupons'][] = array( strtoupper( $c['code'] ), $c['orders'], $c['discount'] );
				}
				foreach ( array_slice( $d['payments'], 0, 5 ) as $c ) {
					$row['payment_methods'][] = array( $c['key'], $c['orders'] );
				}
				$row['customers']            = $d['totals']['customers'];
				$facts['currencies'][ $cur ] = $row;
			}
			return $facts;
		}

		/**
		 * Ask the model with a forced tool and return the tool input.
		 *
		 * @param string $task       Task (usage by task on the server).
		 * @param string $system     System prompt.
		 * @param string $prompt     User prompt.
		 * @param array  $tool       Tool definition.
		 * @param int    $max_tokens Most output tokens.
		 *
		 * @return array|WP_Error input of the tool, plus _credits.
		 */
		public static function ask_tool( $task, $system, $prompt, $tool, $max_tokens ) {
			$ai = self::lib();
			if ( ! $ai ) {
				return new WP_Error( 'wpf_ars_ai_missing', __( 'WPFactory AI is not available in this copy of the plugin.', 'webd-woocommerce-advanced-reporting-statistics' ) );
			}
			if ( ! $ai->is_connected() ) {
				/* translators: %s: address of the AI Credits screen. */
				return new WP_Error( 'wpf_ars_ai_not_connected', sprintf( __( 'Connect this site to WPFactory AI first. Each account gets free credits every month: %s', 'webd-woocommerce-advanced-reporting-statistics' ), $ai->admin_url() ) );
			}
			/**
			 * Filters the model of the AI features (claude-haiku-5-5 or claude-sonnet-5-5).
			 *
			 * @param string $model Model.
			 * @param string $task  Task.
			 */
			$model = (string) apply_filters( 'wpfactory_wc_ars_ai_model', self::MODEL, $task );
			$body  = array(
				'model'       => $model,
				'max_tokens'  => (int) $max_tokens,
				'system'      => $system,
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => $prompt,
					),
				),
				'tools'       => array( $tool ),
				'tool_choice' => false !== strpos( $model, 'haiku' ) ? array(
					'type' => 'tool',
					'name' => $tool['name'],
				) : array( 'type' => 'auto' ),
			);
			$r     = $ai->call( self::PRODUCT, $body, array( 'task' => $task ) );
			if ( is_wp_error( $r ) ) {
				if ( 'wpfactory_ai_insufficient_credits' === $r->get_error_code() ) {
					$data = (array) $r->get_error_data();
					/* translators: 1: credits needed, 2: credits left, 3: address to buy credits. */
					return new WP_Error( 'wpf_ars_ai_low', sprintf( __( 'Not enough AI credits: this needs about %1$d and %2$d are left. Buy credits: %3$s', 'webd-woocommerce-advanced-reporting-statistics' ), (int) ( isset( $data['estimate'] ) ? $data['estimate'] : 0 ), (int) ( isset( $data['balance'] ) ? $data['balance'] : 0 ), $ai->buy_url() ) );
				}
				return $r;
			}
			foreach ( (array) ( isset( $r['message']['content'] ) ? $r['message']['content'] : array() ) as $block ) {
				if ( isset( $block['type'], $block['name'], $block['input'] ) && 'tool_use' === $block['type'] && $block['name'] === $tool['name'] ) {
					$out             = (array) $block['input'];
					$out['_credits'] = isset( $r['credits'] ) ? (int) $r['credits'] : 0;
					return $out;
				}
			}
			if ( ! empty( $r['request_id'] ) ) {
				$ai->refund( $r['request_id'] );
			}
			return new WP_Error( 'wpf_ars_ai_empty', __( 'The AI did not send a usable answer. No credits were used; please try again.', 'webd-woocommerce-advanced-reporting-statistics' ) );
		}

		/**
		 * Instructions shared by the AI features.
		 *
		 * @return string
		 */
		public static function system() {
			return 'You explain WooCommerce sales reports to a store owner in plain, short English sentences. Use only the numbers given in the data; never invent numbers, causes or customer details. Name products as written. Money: write the currency code or symbol given. When the compared period exists, say what changed and by how much; when a change is small or the numbers are few, say so instead of guessing a reason. No markdown, no emojis, no dashes as punctuation.';
		}

		/**
		 * AJAX: summary of the current view.
		 */
		public static function ajax_summary() {
			check_ajax_referer( 'wpfactory_wc_ars_ai', 'nonce' );
			if ( ! WPFactory_WC_ARS_Core::can() ) {
				wp_send_json_error( null, 403 );
			}
			$view    = WPFactory_WC_ARS_Admin::view( $_POST );
			$key     = self::cache_key( $view );
			$cached  = get_transient( $key );
			if ( is_array( $cached ) ) {
				wp_send_json_success( array( 'html' => self::card( $cached ) ) );
			}
			$report  = WPFactory_WC_ARS_Data::report( WPFactory_WC_ARS_Admin::report_args( $view ) );
			$compare = 'none' !== $view['compare'] ? WPFactory_WC_ARS_Data::report( WPFactory_WC_ARS_Data::compare_args( $report['args'], $view['compare'], $view['range'] ) ) : null;
			$tool    = array(
				'name'         => 'report_summary',
				'description'  => 'The summary of the sales report.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'headline' => array(
							'type'        => 'string',
							'description' => 'One or two sentences: sales and orders for the period and the main change against the compared period.',
						),
						'points'   => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'maxItems'    => 4,
							'description' => 'Two to four short points: what drove the change (products, countries, coupons, refunds), each with its numbers.',
						),
					),
					'required'   => array( 'headline', 'points' ),
				),
			);
			$out     = self::ask_tool( 'summary', self::system(), "Summarize this report.\n\n" . wp_json_encode( self::facts( $report, $compare ) ), $tool, 700 );
			if ( is_wp_error( $out ) ) {
				wp_send_json_error( array( 'message' => $out->get_error_message() ) );
			}
			$summary = array(
				'headline' => sanitize_text_field( isset( $out['headline'] ) ? (string) $out['headline'] : '' ),
				'points'   => array_slice( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( isset( $out['points'] ) ? $out['points'] : array() ) ) ), 0, 4 ),
				'credits'  => (int) $out['_credits'],
			);
			/**
			 * Filters the AI summary before it is shown and cached.
			 *
			 * @param array $summary Summary.
			 * @param array $report  Report.
			 */
			$summary = apply_filters( 'wpfactory_wc_ars_ai_response', $summary, $report );
			set_transient( $key, $summary, HOUR_IN_SECONDS );
			wp_send_json_success( array( 'html' => self::card( $summary ) ) );
		}
	}

endif;
