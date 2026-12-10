<?php
/**
 * Surcharge collected by period and rate.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Period;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the report from order tax lines. Surcharge lines are recognised by their rate code
 * ("ES-RE-5,2"), stored in each order, so the report also works for orders whose rate row no longer
 * exists. Refunds are separate WooCommerce objects with negative amounts, counted on their own date.
 */
class Report {

	/** Rate code prefix of surcharge tax lines (see Tax_Integration::filter_rate_code()). */
	const CODE_PREFIX = 'ES-RE-';

	/**
	 * Totals in cents by rate key.
	 *
	 * @var array
	 */
	private $rows = array();

	/**
	 * Counters.
	 *
	 * @var array
	 */
	private $counts = array(
		'orders'  => 0,
		'refunds' => 0,
	);

	/**
	 * Surcharge entries of one order or refund: one per surcharge rate, with its base and amount.
	 *
	 * @param object $order WC_Order or WC_Order_Refund.
	 * @return array<int,array{rate:float,base:float,re:float}>
	 */
	public static function entries_from_order( $order ) {
		$entries = array();
		foreach ( $order->get_items( 'tax' ) as $tax ) {
			if ( 0 !== strpos( (string) $tax->get_rate_code(), self::CODE_PREFIX ) ) {
				continue;
			}
			$rate_id = (int) $tax->get_rate_id();
			$base    = 0.0;
			foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				$taxes = $item->get_taxes();
				if ( isset( $taxes['total'][ $rate_id ] ) && '' !== $taxes['total'][ $rate_id ] ) {
					$base += (float) $item->get_total();
				}
			}
			$entries[] = array(
				'rate' => (float) $tax->get_rate_percent(),
				'base' => round( $base, 2 ),
				're'   => round( (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total(), 2 ),
			);
		}
		return $entries;
	}

	/**
	 * Adds the entries of one order or refund.
	 *
	 * @param array $entries   Entries from entries_from_order().
	 * @param bool  $is_refund Whether it is a refund.
	 */
	public function add_order( array $entries, $is_refund = false ) {
		if ( ! $entries ) {
			return;
		}
		++$this->counts[ $is_refund ? 'refunds' : 'orders' ];
		$counted = array();
		foreach ( $entries as $entry ) {
			$key = (string) (float) $entry['rate'];
			if ( ! isset( $this->rows[ $key ] ) ) {
				$this->rows[ $key ] = array(
					'rate'    => (float) $entry['rate'],
					'base'    => 0,
					're'      => 0,
					'orders'  => 0,
					'refunds' => 0,
				);
			}
			$this->rows[ $key ]['base'] += (int) round( $entry['base'] * 100 );
			$this->rows[ $key ]['re']   += (int) round( $entry['re'] * 100 );
			// An order with two tax classes at the same rate counts once in that row.
			if ( ! isset( $counted[ $key ] ) ) {
				$counted[ $key ] = true;
				++$this->rows[ $key ][ $is_refund ? 'refunds' : 'orders' ];
			}
		}
	}

	/** Option bumped whenever an order changes; part of the cache key, so cached reports never go stale. */
	const CACHE_VERSION_OPTION = 'receq_report_cache_version';

	/**
	 * Report for a period, cached until any order changes (reading every order of a quarter on each page
	 * load is slow in large stores).
	 *
	 * @param Period   $period   Period.
	 * @param string[] $statuses Order statuses.
	 * @return Report
	 */
	public static function cached_for_period( Period $period, array $statuses ) {
		$key    = 'receq_report_' . md5( (string) wp_json_encode( array( $period->wc_date_query(), array_values( $statuses ), (int) get_option( self::CACHE_VERSION_OPTION, 0 ), RECEQ_VERSION ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['rows'], $cached['counts'] ) && is_array( $cached['rows'] ) && is_array( $cached['counts'] ) ) {
			$report         = new self();
			$report->rows   = $cached['rows'];
			$report->counts = $cached['counts'];
			return $report;
		}
		$report = self::for_period( $period, $statuses );
		set_transient(
			$key,
			array(
				'rows'   => $report->rows,
				'counts' => $report->counts,
			),
			DAY_IN_SECONDS
		);
		return $report;
	}

	/**
	 * Invalidates every cached report (hooked to order changes).
	 */
	public static function invalidate_cache() {
		update_option( self::CACHE_VERSION_OPTION, (int) get_option( self::CACHE_VERSION_OPTION, 0 ) + 1, false );
	}

	/**
	 * Rows sorted by rate, highest first.
	 *
	 * @return array<int,array{rate:float,base:float,re:float,orders:int,refunds:int}>
	 */
	public function rows() {
		$rows = array_values( $this->rows );
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['rate'] <=> $a['rate'];
			}
		);
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['base'] = $row['base'] / 100.0;
			$rows[ $i ]['re']   = $row['re'] / 100.0;
		}
		return $rows;
	}

	/**
	 * Grand totals.
	 *
	 * @return array{base:float,re:float,orders:int,refunds:int}
	 */
	public function totals() {
		$base = 0;
		$re   = 0;
		foreach ( $this->rows as $row ) {
			$base += $row['base'];
			$re   += $row['re'];
		}
		return array(
			'base'    => $base / 100.0,
			're'      => $re / 100.0,
			'orders'  => $this->counts['orders'],
			'refunds' => $this->counts['refunds'],
		);
	}

	/**
	 * Builds the report for a period, reading orders in batches (HPOS compatible).
	 *
	 * @param Period   $period   Period (by creation date).
	 * @param string[] $statuses Order statuses without the "wc-" prefix.
	 * @param int      $batch    Orders per query.
	 * @return Report
	 */
	public static function for_period( Period $period, array $statuses, $batch = 100 ) {
		$report  = new self();
		$parents = array();
		foreach ( array( 'shop_order', 'shop_order_refund' ) as $type ) {
			$page = 1;
			do {
				$args = array(
					'type'         => $type,
					'date_created' => $period->wc_date_query(),
					'limit'        => $batch,
					'page'         => $page,
					'paginate'     => true,
					'orderby'      => 'ID',
					'order'        => 'ASC',
				);
				if ( 'shop_order' === $type ) {
					$args['status'] = $statuses;
				}
				$result = wc_get_orders( $args );
				foreach ( $result->orders as $order ) {
					if ( 'shop_order_refund' === $type ) {
						$parent_id = (int) $order->get_parent_id();
						if ( ! isset( $parents[ $parent_id ] ) ) {
							$parent                = wc_get_order( $parent_id );
							$parents[ $parent_id ] = $parent && in_array( $parent->get_status(), $statuses, true );
						}
						if ( ! $parents[ $parent_id ] ) {
							continue;
						}
					}
					$report->add_order( self::entries_from_order( $order ), 'shop_order_refund' === $type );
				}
				++$page;
			} while ( $page <= (int) $result->max_num_pages );
		}
		return $report;
	}
}
