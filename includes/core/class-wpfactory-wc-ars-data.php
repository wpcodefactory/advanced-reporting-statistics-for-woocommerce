<?php
/**
 * Advanced Reporting and Statistics for WooCommerce - Core - Data layer
 *
 * One place that turns orders into report numbers, for every screen, the export, the dashboard widget and AI.
 * Works the same with HPOS on or off and with WooCommerce Analytics on or off (it reads the order tables and the order
 * item tables, never the Analytics lookup tables). Dates are store time. Amounts are grouped per currency.
 *
 * Definitions (the same as WooCommerce Analytics > Revenue):
 * - Orders: parent orders placed in the range with a counted status.
 * - Gross sales: product line subtotals, before coupons, without tax and shipping.
 * - Coupons: cart discount, without tax.
 * - Refunds: refunds made in the range (on the day they were made), product part without tax and shipping.
 * - Net sales: gross sales - coupons - refunds.
 * - Tax and shipping: of the orders, minus what was refunded of them in the range.
 * - Sales (total sales): net sales + tax + shipping.
 * - Average order: net sales / orders.
 * A fully refunded order therefore adds 0 once the refund is in the same range, never a negative number twice.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @package WPFactory\WC_ARS
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_ARS_Data' ) ) :

	/**
	 * WPFactory_WC_ARS_Data class.
	 */
	class WPFactory_WC_ARS_Data {

		/**
		 * Cache group version option.
		 */
		const CACHE_VERSION_OPTION = 'wpfactory_wc_ars_cache_version';

		/**
		 * Statuses counted by default (the option the plugin always used; refunded keeps a full refund at 0).
		 *
		 * @return array
		 */
		public static function default_statuses() {
			return array( 'wc-completed', 'wc-processing', 'wc-on-hold', 'wc-refunded' );
		}

		/**
		 * Statuses counted, from the plugin's status option, cleaned.
		 *
		 * @return array
		 */
		public static function statuses() {
			$saved = get_option( WPFactory_WC_ARS_Core::option( '_status' ), self::default_statuses() );
			if ( ! is_array( $saved ) || empty( $saved ) ) {
				$saved = self::default_statuses();
			}
			$valid = array_keys( wc_get_order_statuses() );
			$saved = array_values( array_intersect( array_map( 'strval', $saved ), $valid ) );
			return $saved ? $saved : self::default_statuses();
		}

		/**
		 * Whether orders live in the HPOS tables.
		 *
		 * @return bool
		 */
		public static function hpos() {
			return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) &&
				\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}

		/**
		 * Store time zone.
		 *
		 * @return DateTimeZone
		 */
		public static function tz() {
			return wp_timezone();
		}

		/**
		 * Normalise report arguments.
		 *
		 * @param array $args from (Y-m-d), to (Y-m-d, inclusive), group (day|week|month|year), statuses, date_type (created|paid).
		 *
		 * @return array
		 */
		public static function args( $args ) {
			$tz    = self::tz();
			$today = new DateTimeImmutable( 'now', $tz );
			$from  = isset( $args['from'] ) ? self::parse_day( $args['from'] ) : null;
			$to    = isset( $args['to'] ) ? self::parse_day( $args['to'] ) : null;
			if ( ! $from ) {
				$from = $today->modify( 'first day of this month' )->format( 'Y-m-d' );
			}
			if ( ! $to ) {
				$to = $today->format( 'Y-m-d' );
			}
			if ( $to < $from ) {
				list( $from, $to ) = array( $to, $from );
			}
			$group = isset( $args['group'] ) && in_array( $args['group'], array( 'day', 'week', 'month', 'year' ), true ) ? $args['group'] : self::auto_group( $from, $to );
			$out   = array(
				'from'      => $from,
				'to'        => $to,
				'group'     => $group,
				'statuses'  => ! empty( $args['statuses'] ) && is_array( $args['statuses'] ) ? array_values( array_intersect( $args['statuses'], array_keys( wc_get_order_statuses() ) ) ) : self::statuses(),
				'date_type' => isset( $args['date_type'] ) && 'paid' === $args['date_type'] ? 'paid' : 'created',
			);
			if ( empty( $out['statuses'] ) ) {
				$out['statuses'] = self::statuses();
			}
			/**
			 * Filters report arguments. Extensions add their own keys and read them in `wpfactory_wc_ars_query_where`.
			 *
			 * @param array $out  Normalised arguments.
			 * @param array $args Raw arguments.
			 */
			return apply_filters( 'wpfactory_wc_ars_report_args', $out, $args );
		}

		/**
		 * Valid Y-m-d or null.
		 *
		 * @param mixed $day Day.
		 *
		 * @return string|null
		 */
		public static function parse_day( $day ) {
			$day = is_string( $day ) ? trim( $day ) : '';
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
				return null;
			}
			$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, self::tz() );
			return ( $d && $d->format( 'Y-m-d' ) === $day ) ? $day : null;
		}

		/**
		 * Group size that gives a readable chart.
		 *
		 * @param string $from From.
		 * @param string $to   To.
		 *
		 * @return string
		 */
		public static function auto_group( $from, $to ) {
			$days = self::days( $from, $to );
			if ( $days <= 45 ) {
				return 'day';
			}
			if ( $days <= 180 ) {
				return 'week';
			}
			return $days <= 1100 ? 'month' : 'year';
		}

		/**
		 * Days in an inclusive range.
		 *
		 * @param string $from From.
		 * @param string $to   To.
		 *
		 * @return int
		 */
		public static function days( $from, $to ) {
			$a = new DateTimeImmutable( $from, self::tz() );
			$b = new DateTimeImmutable( $to, self::tz() );
			return (int) $a->diff( $b )->days + 1;
		}

		/**
		 * The period before, of the same length, or the same days one year earlier.
		 *
		 * @param array  $args Normalised args.
		 * @param string $mode previous|year.
		 * @param string $range Optional preset: day and week presets compare with the same number of days just before.
		 *
		 * @return array
		 */
		public static function compare_args( $args, $mode, $range = '' ) {
			$tz   = self::tz();
			$from = new DateTimeImmutable( $args['from'], $tz );
			$to   = new DateTimeImmutable( $args['to'], $tz );
			if ( 'year' === $mode ) {
				$cf = $from->modify( '-1 year' );
				$ct = $to->modify( '-1 year' );
			} elseif ( '01' === $from->format( 'd' ) && ! in_array( $range, array( 'today', 'yesterday', 'this_week', 'last_week', 'last_7', 'last_30', 'last_90' ), true ) ) {
				// Ranges that start on the 1st (month so far, whole months, last 12 months): the same days, whole months back.
				$months = ( (int) $to->format( 'Y' ) * 12 + (int) $to->format( 'n' ) ) - ( (int) $from->format( 'Y' ) * 12 + (int) $from->format( 'n' ) ) + 1;
				$cf     = $from->modify( '-' . $months . ' months' );
				$tm     = $to->modify( 'first day of this month' )->modify( '-' . $months . ' months' );
				$last   = (int) $tm->format( 't' );
				$day    = $to->format( 'd' ) === $to->format( 't' ) ? $last : min( (int) $to->format( 'd' ), $last );
				$ct     = $tm->setDate( (int) $tm->format( 'Y' ), (int) $tm->format( 'm' ), $day );
			} else {
				$len = self::days( $args['from'], $args['to'] );
				$ct  = $from->modify( '-1 day' );
				$cf  = $ct->modify( '-' . ( $len - 1 ) . ' days' );
			}
			$c         = $args;
			$c['from'] = $cf->format( 'Y-m-d' );
			$c['to']   = $ct->format( 'Y-m-d' );
			return $c;
		}

		/**
		 * GMT segments of a local range with one UTC offset each (splits at daylight saving changes).
		 *
		 * @param string $from From (local day).
		 * @param string $to   To (local day, inclusive).
		 *
		 * @return array List of array( start_gmt, end_gmt, offset_seconds ), end exclusive.
		 */
		public static function segments( $from, $to ) {
			$tz    = self::tz();
			$start = new DateTimeImmutable( $from . ' 00:00:00', $tz );
			$end   = ( new DateTimeImmutable( $to . ' 00:00:00', $tz ) )->modify( '+1 day' );
			$s     = $start->getTimestamp();
			$e     = $end->getTimestamp();
			$cuts  = array( $s );
			$trans = $tz->getTransitions( $s, $e );
			if ( is_array( $trans ) ) {
				foreach ( $trans as $t ) {
					if ( $t['ts'] > $s && $t['ts'] < $e ) {
						$cuts[] = (int) $t['ts'];
					}
				}
			}
			$cuts[] = $e;
			$cuts   = array_values( array_unique( $cuts ) );
			sort( $cuts );
			$out = array();
			$n   = count( $cuts );
			for ( $i = 0; $i < $n - 1; $i++ ) {
				$a     = $cuts[ $i ];
				$b     = $cuts[ $i + 1 ];
				$off   = $tz->getOffset( new DateTimeImmutable( '@' . $a ) );
				$out[] = array( gmdate( 'Y-m-d H:i:s', $a ), gmdate( 'Y-m-d H:i:s', $b ), (int) $off );
			}
			return $out;
		}

		/**
		 * Bucket key of a local day for a group.
		 *
		 * @param string $day   Y-m-d.
		 * @param string $group day|week|month|year.
		 *
		 * @return string
		 */
		public static function bucket( $day, $group ) {
			switch ( $group ) {
				case 'year':
					return substr( $day, 0, 4 );
				case 'month':
					return substr( $day, 0, 7 );
				case 'week':
					$d     = new DateTimeImmutable( $day, self::tz() );
					$start = (int) get_option( 'start_of_week', 1 );
					$dow   = (int) $d->format( 'w' );
					$back  = ( $dow - $start + 7 ) % 7;
					return $d->modify( '-' . $back . ' days' )->format( 'Y-m-d' );
				default:
					return $day;
			}
		}

		/**
		 * All buckets in a range, in order, so the chart has no gaps.
		 *
		 * @param array $args Normalised args.
		 *
		 * @return array
		 */
		public static function buckets( $args ) {
			$tz   = self::tz();
			$d    = new DateTimeImmutable( $args['from'], $tz );
			$end  = new DateTimeImmutable( $args['to'], $tz );
			$keys = array();
			while ( $d <= $end ) {
				$keys[ self::bucket( $d->format( 'Y-m-d' ), $args['group'] ) ] = true;
				$d = $d->modify( '+1 day' );
			}
			return array_keys( $keys );
		}

		/**
		 * Order row source: table, columns and joins for the current storage.
		 *
		 * @return array
		 */
		protected static function source() {
			global $wpdb;
			if ( self::hpos() ) {
				$o  = $wpdb->prefix . 'wc_orders';
				$od = $wpdb->prefix . 'wc_order_operational_data';
				$oa = $wpdb->prefix . 'wc_order_addresses';
				return array(
					'from'     => "{$o} o LEFT JOIN {$od} od ON od.order_id = o.id LEFT JOIN {$oa} ba ON ba.order_id = o.id AND ba.address_type = 'billing'",
					'id'       => 'o.id',
					'parent'   => 'o.parent_order_id',
					'type'     => 'o.type',
					'status'   => 'o.status',
					'currency' => 'o.currency',
					'date'     => 'o.date_created_gmt',
					'paid'     => 'od.date_paid_gmt',
					'total'    => 'COALESCE(o.total_amount,0)',
					'tax'      => '(COALESCE(o.tax_amount,0)+COALESCE(od.shipping_tax_amount,0))', // tax_amount is the cart tax only.
					'shipping' => 'COALESCE(od.shipping_total_amount,0)',
					'ship_tax' => 'COALESCE(od.shipping_tax_amount,0)',
					'discount' => 'COALESCE(od.discount_total_amount,0)',
					'customer' => 'o.customer_id',
					'email'    => 'COALESCE(NULLIF(o.billing_email,\'\'), ba.email)',
					'country'  => 'ba.country',
					'payment'  => 'o.payment_method_title',
					'name'     => "TRIM(CONCAT(COALESCE(ba.first_name,''),' ',COALESCE(ba.last_name,'')))",
				);
			}
			$p  = $wpdb->posts;
			$pm = $wpdb->postmeta;
			$m  = function ( $key, $alias ) use ( $pm ) {
				return "LEFT JOIN {$pm} {$alias} ON {$alias}.post_id = o.ID AND {$alias}.meta_key = '{$key}'";
			};
			return array(
				'from'     => "{$p} o " . implode(
					' ',
					array(
						$m( '_order_total', 'm_total' ),
						$m( '_order_tax', 'm_tax' ),
						$m( '_order_shipping', 'm_ship' ),
						$m( '_order_shipping_tax', 'm_shiptax' ),
						$m( '_cart_discount', 'm_disc' ),
						$m( '_order_currency', 'm_cur' ),
						$m( '_customer_user', 'm_cust' ),
						$m( '_billing_email', 'm_email' ),
						$m( '_billing_country', 'm_country' ),
						$m( '_payment_method_title', 'm_pay' ),
						$m( '_billing_first_name', 'm_fn' ),
						$m( '_billing_last_name', 'm_ln' ),
						$m( '_date_paid', 'm_paid' ),
					)
				),
				'id'       => 'o.ID',
				'parent'   => 'o.post_parent',
				'type'     => 'o.post_type',
				'status'   => 'o.post_status',
				'currency' => 'm_cur.meta_value',
				'date'     => 'o.post_date_gmt',
				'paid'     => "IF(m_paid.meta_value > 0, DATE_ADD('1970-01-01 00:00:00', INTERVAL CAST(m_paid.meta_value AS UNSIGNED) SECOND), NULL)",
				'total'    => 'COALESCE(m_total.meta_value,0)+0',
				'tax'      => '(COALESCE(m_tax.meta_value,0)+COALESCE(m_shiptax.meta_value,0))',
				'shipping' => 'COALESCE(m_ship.meta_value,0)+0',
				'ship_tax' => 'COALESCE(m_shiptax.meta_value,0)+0',
				'discount' => 'COALESCE(m_disc.meta_value,0)+0',
				'customer' => 'CAST(COALESCE(m_cust.meta_value,0) AS UNSIGNED)',
				'email'    => 'm_email.meta_value',
				'country'  => 'm_country.meta_value',
				'payment'  => 'm_pay.meta_value',
				'name'     => "TRIM(CONCAT(COALESCE(m_fn.meta_value,''),' ',COALESCE(m_ln.meta_value,'')))",
			);
		}

		/**
		 * Rows of orders (and refunds) in a range, one per order, with local day. The core of every report.
		 *
		 * Uses FROM_UNIXTIME free arithmetic: day = DATE(gmt + offset) per daylight saving segment.
		 *
		 * @param array  $args Normalised args.
		 * @param string $kind orders|refunds.
		 *
		 * @return array
		 */
		public static function rows( $args, $kind ) {
			global $wpdb;
			$s        = self::source();
			$statuses = $args['statuses'];
			$out      = array();
			$where_x  = self::extra_where( $args, $s, $kind );
			foreach ( self::segments( $args['from'], $args['to'] ) as $seg ) {
				list( $a, $b, $off ) = $seg;
				if ( 'refunds' === $kind ) {
					// Refunds by the day they were made; the parent order must have a counted status.
					$parent_status = self::hpos() ? 'p.status' : 'p.post_status';
					$parent_join   = self::hpos() ? "{$wpdb->prefix}wc_orders p ON p.id = {$s['parent']}" : "{$wpdb->posts} p ON p.ID = {$s['parent']}";
					$in            = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
					$sql           = "SELECT {$s['id']} AS id, {$s['parent']} AS parent_id, {$s['currency']} AS currency,
							DATE(DATE_ADD({$s['date']}, INTERVAL %d SECOND)) AS day,
							{$s['total']} AS total, {$s['tax']} AS tax, {$s['shipping']} AS shipping, {$s['ship_tax']} AS ship_tax
						FROM {$s['from']} JOIN {$parent_join}
						WHERE {$s['type']} = 'shop_order_refund' AND {$parent_status} IN ({$in})
							AND {$s['date']} >= %s AND {$s['date']} < %s {$where_x}";
					$params        = array_merge( array( $off ), $statuses, array( $a, $b ) );
				} else {
					$date   = 'paid' === $args['date_type'] ? $s['paid'] : $s['date'];
					$in     = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
					$sql    = "SELECT {$s['id']} AS id, {$s['currency']} AS currency, {$s['status']} AS status,
							DATE(DATE_ADD({$date}, INTERVAL %d SECOND)) AS day,
							{$s['total']} AS total, {$s['tax']} AS tax, {$s['shipping']} AS shipping, {$s['ship_tax']} AS ship_tax,
							{$s['discount']} AS discount, {$s['customer']} AS customer_id, {$s['email']} AS email,
							{$s['country']} AS country, {$s['payment']} AS payment, {$s['name']} AS name
						FROM {$s['from']}
						WHERE {$s['type']} = 'shop_order' AND {$s['status']} IN ({$in})
							AND {$date} >= %s AND {$date} < %s {$where_x}";
					$params = array_merge( array( $off ), $statuses, array( $a, $b ) );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Table names and columns are built above from $wpdb; values are prepared.
				$res = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
				if ( $res ) {
					$out = array_merge( $out, $res );
				}
			}
			return $out;
		}

		/**
		 * Extra SQL conditions from extensions (prepared by them). Empty in the free edition.
		 *
		 * @param array  $args Normalised args.
		 * @param array  $s    Source columns.
		 * @param string $kind orders|refunds|items.
		 *
		 * @return string
		 */
		protected static function extra_where( $args, $s, $kind ) {
			/**
			 * Filters extra WHERE conditions of report queries. Return an array of prepared SQL fragments, each joined
			 * with AND. Columns: the keys of $s (for example $s['country']).
			 *
			 * @param array  $parts Prepared fragments.
			 * @param array  $args  Normalised args.
			 * @param array  $s     Source columns.
			 * @param string $kind  orders|refunds|items.
			 */
			$parts = apply_filters( 'wpfactory_wc_ars_query_where', array(), $args, $s, $kind );
			$parts = array_filter( array_map( 'strval', (array) $parts ) );
			return $parts ? ' AND ' . implode( ' AND ', $parts ) : '';
		}

		/**
		 * Line items of the orders and refunds in a range.
		 *
		 * @param array $order_ids  Counted order ids.
		 * @param array $refund_ids Refund ids in the range.
		 *
		 * @return array One row per line item or fee: order_id, item_id, name, type, product_id, variation_id, qty, subtotal, total, tax.
		 */
		public static function items( $order_ids, $refund_ids ) {
			global $wpdb;
			$ids = array_merge( array_map( 'intval', $order_ids ), array_map( 'intval', $refund_ids ) );
			if ( ! $ids ) {
				return array();
			}
			$out = array();
			foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
				$in  = implode( ',', array_map( 'intval', $chunk ) );
				$oi  = $wpdb->prefix . 'woocommerce_order_items';
				$oim = $wpdb->prefix . 'woocommerce_order_itemmeta';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer ids only.
				$res = $wpdb->get_results(
					"SELECT oi.order_id, oi.order_item_id AS item_id, oi.order_item_name AS name, oi.order_item_type AS type,
						MAX(CASE WHEN m.meta_key = '_product_id' THEN m.meta_value END) AS product_id,
						MAX(CASE WHEN m.meta_key = '_variation_id' THEN m.meta_value END) AS variation_id,
						MAX(CASE WHEN m.meta_key = '_qty' THEN m.meta_value END) AS qty,
						MAX(CASE WHEN m.meta_key = '_line_subtotal' THEN m.meta_value END) AS subtotal,
						MAX(CASE WHEN m.meta_key = '_line_total' THEN m.meta_value END) AS total,
						MAX(CASE WHEN m.meta_key = '_line_tax' THEN m.meta_value END) AS tax
					FROM {$oi} oi JOIN {$oim} m ON m.order_item_id = oi.order_item_id
						AND m.meta_key IN ('_product_id','_variation_id','_qty','_line_subtotal','_line_total','_line_tax')
					WHERE oi.order_item_type IN ('line_item','fee') AND oi.order_id IN ({$in})
					GROUP BY oi.order_item_id",
					ARRAY_A
				);
				if ( $res ) {
					$out = array_merge( $out, $res );
				}
			}
			return $out;
		}

		/**
		 * Coupon lines of orders.
		 *
		 * @param array $order_ids Order ids.
		 *
		 * @return array code, order_id, discount.
		 */
		public static function coupon_lines( $order_ids ) {
			global $wpdb;
			if ( ! $order_ids ) {
				return array();
			}
			$out = array();
			foreach ( array_chunk( array_map( 'intval', $order_ids ), 1000 ) as $chunk ) {
				$in  = implode( ',', $chunk );
				$oi  = $wpdb->prefix . 'woocommerce_order_items';
				$oim = $wpdb->prefix . 'woocommerce_order_itemmeta';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer ids only.
				$res = $wpdb->get_results(
					"SELECT oi.order_id, oi.order_item_name AS code, COALESCE(m.meta_value,0) AS discount
					FROM {$oi} oi LEFT JOIN {$oim} m ON m.order_item_id = oi.order_item_id AND m.meta_key = 'discount_amount'
					WHERE oi.order_item_type = 'coupon' AND oi.order_id IN ({$in})",
					ARRAY_A
				);
				if ( $res ) {
					$out = array_merge( $out, $res );
				}
			}
			return $out;
		}

		/**
		 * Tax lines of orders and refunds.
		 *
		 * @param array $ids Order and refund ids.
		 *
		 * @return array order_id, label, rate_id, tax, shipping_tax.
		 */
		public static function tax_lines( $ids ) {
			global $wpdb;
			if ( ! $ids ) {
				return array();
			}
			$out = array();
			foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
				$in  = implode( ',', $chunk );
				$oi  = $wpdb->prefix . 'woocommerce_order_items';
				$oim = $wpdb->prefix . 'woocommerce_order_itemmeta';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer ids only.
				$res = $wpdb->get_results(
					"SELECT oi.order_id, oi.order_item_name AS code,
						MAX(CASE WHEN m.meta_key = 'label' THEN m.meta_value END) AS label,
						MAX(CASE WHEN m.meta_key = 'rate_id' THEN m.meta_value END) AS rate_id,
						MAX(CASE WHEN m.meta_key = 'tax_amount' THEN m.meta_value END) AS tax,
						MAX(CASE WHEN m.meta_key = 'shipping_tax_amount' THEN m.meta_value END) AS shipping_tax
					FROM {$oi} oi JOIN {$oim} m ON m.order_item_id = oi.order_item_id
					WHERE oi.order_item_type = 'tax' AND oi.order_id IN ({$in})
					GROUP BY oi.order_item_id",
					ARRAY_A
				);
				if ( $res ) {
					$out = array_merge( $out, $res );
				}
			}
			return $out;
		}

		/**
		 * Empty totals.
		 *
		 * @return array
		 */
		public static function zero() {
			return array(
				'orders'       => 0,
				'items'        => 0,
				'gross'        => 0.0,
				'coupons'      => 0.0,
				'refunds'      => 0.0,
				'refunds_full' => 0.0,
				'net'          => 0.0,
				'tax'          => 0.0,
				'shipping'     => 0.0,
				'sales'        => 0.0,
				'avg'          => 0.0,
				'customers'    => 0,
			);
		}

		/**
		 * The full report for a range: totals, series and breakdowns, per currency.
		 *
		 * @param array $raw Raw args (see args()).
		 *
		 * @return array
		 */
		public static function report( $raw ) {
			$args = self::args( $raw );
			$key  = 'wpfactory_wc_ars_' . md5( wp_json_encode( array( $args, self::hpos(), get_option( self::CACHE_VERSION_OPTION, 1 ), get_option( 'timezone_string' ), get_option( 'gmt_offset' ) ) ) );
			$hit  = get_transient( $key );
			if ( is_array( $hit ) && ! empty( $hit['_v'] ) ) {
				return $hit;
			}
			$data       = self::build( $args );
			$data['_v'] = 1;
			set_transient( $key, $data, HOUR_IN_SECONDS );
			return $data;
		}

		/**
		 * Build the report without cache.
		 *
		 * @param array $args Normalised args.
		 *
		 * @return array
		 */
		public static function build( $args ) {
			$orders  = self::rows( $args, 'orders' );
			$refunds = self::rows( $args, 'refunds' );

			$order_ids  = wp_list_pluck( $orders, 'id' );
			$refund_ids = wp_list_pluck( $refunds, 'id' );
			$items      = self::items( $order_ids, $refund_ids );

			// Index helpers.
			$order_cur  = array();
			$order_day  = array();
			$order_info = array();
			foreach ( $orders as $o ) {
				$cur                     = $o['currency'] ? $o['currency'] : get_woocommerce_currency();
				$order_cur[ $o['id'] ]   = $cur;
				$order_day[ $o['id'] ]   = $o['day'];
				$order_info[ $o['id'] ]  = $o;
			}
			$refund_cur = array();
			$refund_day = array();
			foreach ( $refunds as $r ) {
				$cur                     = $r['currency'] ? $r['currency'] : get_woocommerce_currency();
				$refund_cur[ $r['id'] ] = $cur;
				$refund_day[ $r['id'] ] = $r['day'];
			}

			$buckets = self::buckets( $args );
			$cur     = array();
			$ensure  = function ( $c ) use ( &$cur, $buckets ) {
				if ( ! isset( $cur[ $c ] ) ) {
					$series = array();
					foreach ( $buckets as $b ) {
						$series[ $b ] = self::zero();
					}
					$cur[ $c ] = array(
						'totals'     => self::zero(),
						'series'     => $series,
						'products'   => array(),
						'categories' => array(),
						'customers'  => array(),
						'countries'  => array(),
						'payments'   => array(),
						'coupons'    => array(),
						'taxes'      => array(),
						'statuses'   => array(),
						'refunds'    => array(),
					);
				}
			};
			$add = function ( $c, $day, $field, $value ) use ( &$cur, $args ) {
				$cur[ $c ]['totals'][ $field ] += $value;
				$b = self::bucket( $day, $args['group'] );
				if ( isset( $cur[ $c ]['series'][ $b ] ) ) {
					$cur[ $c ]['series'][ $b ][ $field ] += $value;
				}
			};

			// Orders.
			$customers_seen = array();
			foreach ( $orders as $o ) {
				$c = $order_cur[ $o['id'] ];
				$ensure( $c );
				$tax      = (float) $o['tax'];
				$shipping = (float) $o['shipping'];
				$discount = (float) $o['discount'];
				$add( $c, $o['day'], 'orders', 1 );
				$add( $c, $o['day'], 'coupons', $discount );
				$add( $c, $o['day'], 'tax', $tax );
				$add( $c, $o['day'], 'shipping', $shipping );
				$ckey = $o['customer_id'] ? 'u' . $o['customer_id'] : 'e' . strtolower( (string) $o['email'] );
				$customers_seen[ $c ][ $ckey ] = true;

				// Breakdowns of orders.
				$net_order = (float) $o['total'] - $tax - $shipping;
				self::bump( $cur[ $c ]['countries'], $o['country'] ? $o['country'] : '', array( 'orders' => 1, 'sales' => (float) $o['total'], 'net' => $net_order ) );
				self::bump( $cur[ $c ]['payments'], $o['payment'] ? $o['payment'] : '', array( 'orders' => 1, 'sales' => (float) $o['total'], 'net' => $net_order ) );
				self::bump( $cur[ $c ]['statuses'], $o['status'], array( 'orders' => 1, 'sales' => (float) $o['total'] ) );
				self::bump(
					$cur[ $c ]['customers'],
					$ckey,
					array( 'orders' => 1, 'sales' => (float) $o['total'], 'net' => $net_order ),
					array( 'customer_id' => (int) $o['customer_id'], 'email' => (string) $o['email'], 'name' => (string) $o['name'], 'country' => (string) $o['country'], 'first' => $o['day'], 'last' => $o['day'] )
				);
				if ( $o['day'] > $cur[ $c ]['customers'][ $ckey ]['last'] ) {
					$cur[ $c ]['customers'][ $ckey ]['last'] = $o['day'];
				}
				if ( $o['day'] < $cur[ $c ]['customers'][ $ckey ]['first'] ) {
					$cur[ $c ]['customers'][ $ckey ]['first'] = $o['day'];
				}
			}

			// Refunds (made in the range).
			$refund_parent = array();
			foreach ( $refunds as $r ) {
				$c = $refund_cur[ $r['id'] ];
				$ensure( $c );
				$total    = -(float) $r['total'];   // Refund rows are negative.
				$tax      = -(float) $r['tax'];
				$shipping = -(float) $r['shipping'];
				$product  = $total - $tax - $shipping;
				$add( $c, $r['day'], 'refunds', $product );
				$add( $c, $r['day'], 'refunds_full', $total );
				$add( $c, $r['day'], 'tax', -$tax );
				$add( $c, $r['day'], 'shipping', -$shipping );
				$refund_parent[ $r['id'] ] = (int) $r['parent_id'];
				$cur[ $c ]['refunds'][]    = array(
					'id'     => (int) $r['id'],
					'order'  => (int) $r['parent_id'],
					'day'    => $r['day'],
					'amount' => $total,
				);
			}

			// Line items: gross, items sold, products, categories.
			$parents = array();
			foreach ( $items as $it ) {
				$is_refund = isset( $refund_cur[ $it['order_id'] ] );
				$c         = $is_refund ? $refund_cur[ $it['order_id'] ] : ( isset( $order_cur[ $it['order_id'] ] ) ? $order_cur[ $it['order_id'] ] : null );
				if ( null === $c ) {
					continue;
				}
				$day      = $is_refund ? $refund_day[ $it['order_id'] ] : $order_day[ $it['order_id'] ];
				if ( isset( $it['type'] ) && 'fee' === $it['type'] ) {
					// Order fees count in sales like WooCommerce Analytics; a refund already takes its fee part off.
					if ( ! $is_refund ) {
						$add( $c, $day, 'gross', (float) $it['total'] );
					}
					continue;
				}
				$qty      = (float) $it['qty'];
				$subtotal = (float) $it['subtotal'];
				$total    = (float) $it['total'];
				if ( ! $is_refund ) {
					$add( $c, $day, 'gross', $subtotal );
					$add( $c, $day, 'items', $qty );
				} else {
					// Refunded quantities come back negative; they are counted as returned items, not sold ones.
					$add( $c, $day, 'items', $qty );
				}
				$pid = (int) $it['product_id'];
				$vid = (int) $it['variation_id'];
				$key = $pid ? 'p' . $pid : 'n' . md5( (string) $it['name'] );
				self::bump(
					$cur[ $c ]['products'],
					$key,
					array( 'items' => $qty, 'net' => $total, 'orders' => $is_refund ? 0 : 1 ),
					array( 'product_id' => $pid, 'name' => (string) $it['name'], 'variations' => array() )
				);
				if ( $vid ) {
					self::bump( $cur[ $c ]['products'][ $key ]['variations'], 'v' . $vid, array( 'items' => $qty, 'net' => $total, 'orders' => $is_refund ? 0 : 1 ), array( 'variation_id' => $vid, 'name' => (string) $it['name'] ) );
				}
				if ( $pid ) {
					$parents[ $pid ] = true;
				}
			}

			// Categories of the products sold.
			$cats = self::product_categories( array_keys( $parents ) );
			foreach ( $cur as $c => $data ) {
				foreach ( $data['products'] as $key => $p ) {
					$terms = $p['product_id'] && isset( $cats[ $p['product_id'] ] ) ? $cats[ $p['product_id'] ] : array( 0 );
					foreach ( $terms as $term_id ) {
						self::bump( $cur[ $c ]['categories'], 't' . $term_id, array( 'items' => $p['items'], 'net' => $p['net'], 'products' => 1 ), array( 'term_id' => (int) $term_id ) );
					}
				}
			}

			// Coupons of the counted orders.
			foreach ( self::coupon_lines( $order_ids ) as $cl ) {
				$c = $order_cur[ $cl['order_id'] ];
				self::bump( $cur[ $c ]['coupons'], strtolower( (string) $cl['code'] ), array( 'orders' => 1, 'discount' => (float) $cl['discount'] ), array( 'code' => (string) $cl['code'] ) );
			}

			// Taxes by rate (orders and refunds in the range).
			foreach ( self::tax_lines( array_merge( $order_ids, $refund_ids ) ) as $tl ) {
				$is_refund = isset( $refund_cur[ $tl['order_id'] ] );
				$c         = $is_refund ? $refund_cur[ $tl['order_id'] ] : ( isset( $order_cur[ $tl['order_id'] ] ) ? $order_cur[ $tl['order_id'] ] : null );
				if ( null === $c ) {
					continue;
				}
				self::bump(
					$cur[ $c ]['taxes'],
					'r' . (int) $tl['rate_id'],
					array( 'orders' => $is_refund ? 0 : 1, 'tax' => (float) $tl['tax'], 'shipping_tax' => (float) $tl['shipping_tax'] ),
					array( 'label' => (string) ( $tl['label'] ? $tl['label'] : $tl['code'] ), 'code' => (string) $tl['code'] )
				);
			}

			// Finish totals and series.
			foreach ( $cur as $c => $data ) {
				$cur[ $c ]['totals']              = self::finish( $data['totals'] );
				$cur[ $c ]['totals']['customers'] = isset( $customers_seen[ $c ] ) ? count( $customers_seen[ $c ] ) : 0;
				foreach ( $data['series'] as $b => $row ) {
					$cur[ $c ]['series'][ $b ] = self::finish( $row );
				}
				foreach ( array( 'products', 'categories', 'customers', 'countries', 'payments', 'coupons', 'taxes', 'statuses' ) as $t ) {
					$cur[ $c ][ $t ] = self::sorted( $cur[ $c ][ $t ] );
				}
			}

			// Store currency first.
			$store = get_woocommerce_currency();
			uksort(
				$cur,
				function ( $a, $b ) use ( $store, $cur ) {
					if ( $a === $store ) {
						return -1;
					}
					if ( $b === $store ) {
						return 1;
					}
					return $cur[ $b ]['totals']['orders'] - $cur[ $a ]['totals']['orders'];
				}
			);
			if ( ! $cur ) {
				$ensure( $store );
				$cur[ $store ]['totals'] = self::finish( $cur[ $store ]['totals'] );
			}

			return array(
				'args'       => $args,
				'currencies' => $cur,
				'storage'    => self::hpos() ? 'hpos' : 'posts',
				'built'      => time(),
			);
		}

		/**
		 * Derived totals.
		 *
		 * @param array $t Totals.
		 *
		 * @return array
		 */
		public static function finish( $t ) {
			$t['net']   = round( $t['gross'] - $t['coupons'] - $t['refunds'], 2 );
			$t['sales'] = round( $t['net'] + $t['tax'] + $t['shipping'], 2 );
			$t['avg']   = $t['orders'] > 0 ? round( $t['net'] / $t['orders'], 2 ) : 0.0;
			foreach ( array( 'gross', 'coupons', 'refunds', 'refunds_full', 'tax', 'shipping' ) as $k ) {
				$t[ $k ] = round( $t[ $k ], 2 );
			}
			$t['items'] = round( $t['items'], 2 );
			return $t;
		}

		/**
		 * Add values to a keyed row.
		 *
		 * @param array  $list   Rows by key (by reference).
		 * @param string $key    Key.
		 * @param array  $values Numbers to add.
		 * @param array  $info   Fixed info on first sight.
		 */
		protected static function bump( &$list, $key, $values, $info = array() ) {
			if ( ! isset( $list[ $key ] ) ) {
				$list[ $key ] = array_merge( $info, array_fill_keys( array_keys( $values ), 0 ) );
				if ( ! isset( $list[ $key ]['key'] ) ) {
					$list[ $key ]['key'] = (string) $key;
				}
			}
			foreach ( $values as $k => $v ) {
				$list[ $key ][ $k ] += $v;
			}
		}

		/**
		 * Rows sorted by money then count, numbers rounded, keys kept in 'key'.
		 *
		 * @param array $list Rows.
		 *
		 * @return array
		 */
		protected static function sorted( $list ) {
			foreach ( $list as $k => $row ) {
				foreach ( $row as $f => $v ) {
					if ( is_float( $v ) ) {
						$list[ $k ][ $f ] = round( $v, 2 );
					}
				}
				if ( isset( $row['variations'] ) && $row['variations'] ) {
					$list[ $k ]['variations'] = self::sorted( $row['variations'] );
				}
			}
			$rows = array_values( $list );
			usort(
				$rows,
				function ( $a, $b ) {
					foreach ( array( 'net', 'sales', 'discount', 'tax', 'orders', 'items' ) as $f ) {
						if ( isset( $a[ $f ], $b[ $f ] ) && $a[ $f ] != $b[ $f ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Mixed int and float.
							return $a[ $f ] < $b[ $f ] ? 1 : -1;
						}
					}
					return 0;
				}
			);
			return $rows;
		}

		/**
		 * Product categories of parent product ids.
		 *
		 * @param array $ids Product ids.
		 *
		 * @return array product_id => term ids.
		 */
		public static function product_categories( $ids ) {
			global $wpdb;
			$out = array();
			if ( ! $ids ) {
				return $out;
			}
			foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
				$in = implode( ',', $chunk );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer ids only.
				$res = $wpdb->get_results(
					"SELECT tr.object_id AS id, tt.term_id FROM {$wpdb->term_relationships} tr
					JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat'
					WHERE tr.object_id IN ({$in})",
					ARRAY_A
				);
				foreach ( (array) $res as $r ) {
					$out[ (int) $r['id'] ][] = (int) $r['term_id'];
				}
			}
			return $out;
		}

		/**
		 * Forget cached reports (called when an order or refund changes).
		 */
		public static function flush() {
			update_option( self::CACHE_VERSION_OPTION, (int) get_option( self::CACHE_VERSION_OPTION, 1 ) + 1, false );
		}

		/**
		 * Hooks that keep the cache honest.
		 */
		public static function hooks() {
			foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_order_refunded', 'woocommerce_delete_order', 'woocommerce_trash_order', 'woocommerce_order_status_changed', 'woocommerce_refund_deleted' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'flush' ) );
			}
			foreach ( array( 'update_option_timezone_string', 'update_option_gmt_offset', 'update_option_start_of_week' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'flush' ) );
			}
		}
	}

endif;
