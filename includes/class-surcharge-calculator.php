<?php
/**
 * Reference calculator for VAT plus equivalence surcharge.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

defined( 'ABSPATH' ) || exit;

/**
 * Pure calculator (no WordPress) used for the report, for exports and as the numeric reference in
 * tests. WooCommerce itself computes the taxes of carts and orders; this class mirrors its default
 * behaviour: each tax is rounded per line to the cent, half away from zero.
 *
 * The surcharge uses the same base as VAT (the net amount after discounts, shipping included).
 */
final class Surcharge_Calculator {

	/**
	 * Calculates VAT and surcharge for a list of lines.
	 *
	 * @param array $lines      Lines: array( 'tax_class' => string, 'net' => float, 'type' => 'line'|'shipping'|'fee' ).
	 *                          Negative nets are refunds.
	 * @param array $rates      Tax class => array( 'vat' => float, 're' => float ) in percent.
	 * @param bool  $include_re Whether the customer pays the surcharge.
	 * @return array {
	 *     @type array $lines  Each input line plus 'vat_rate', 're_rate', 'vat', 're'.
	 *     @type array $groups "vat|re" => array( vat_rate, re_rate, base, vat, re ).
	 *     @type array $totals base, vat, re, total.
	 * }
	 */
	public static function calculate( array $lines, array $rates, $include_re = true ) {
		$out    = array();
		$groups = array();
		$totals = array(
			'base' => 0,
			'vat'  => 0,
			're'   => 0,
		);

		foreach ( $lines as $line ) {
			$class    = isset( $line['tax_class'] ) ? (string) $line['tax_class'] : '';
			$net      = isset( $line['net'] ) ? (float) $line['net'] : 0.0;
			$vat_rate = isset( $rates[ $class ]['vat'] ) ? (float) $rates[ $class ]['vat'] : 0.0;
			$re_rate  = ( $include_re && isset( $rates[ $class ]['re'] ) ) ? (float) $rates[ $class ]['re'] : 0.0;

			$base_cents = self::to_cents( $net );
			$vat_cents  = self::tax_cents( $net, $vat_rate );
			$re_cents   = self::tax_cents( $net, $re_rate );

			$out[] = array_merge(
				$line,
				array(
					'vat_rate' => $vat_rate,
					're_rate'  => $re_rate,
					'vat'      => $vat_cents / 100.0,
					're'       => $re_cents / 100.0,
				)
			);

			$key = self::group_key( $vat_rate, $re_rate );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'vat_rate' => $vat_rate,
					're_rate'  => $re_rate,
					'base'     => 0,
					'vat'      => 0,
					're'       => 0,
				);
			}
			$groups[ $key ]['base'] += $base_cents;
			$groups[ $key ]['vat']  += $vat_cents;
			$groups[ $key ]['re']   += $re_cents;

			$totals['base'] += $base_cents;
			$totals['vat']  += $vat_cents;
			$totals['re']   += $re_cents;
		}

		foreach ( $groups as $key => $group ) {
			$groups[ $key ]['base'] = $group['base'] / 100.0;
			$groups[ $key ]['vat']  = $group['vat'] / 100.0;
			$groups[ $key ]['re']   = $group['re'] / 100.0;
		}

		return array(
			'lines'  => $out,
			'groups' => $groups,
			'totals' => array(
				'base'  => $totals['base'] / 100.0,
				'vat'   => $totals['vat'] / 100.0,
				're'    => $totals['re'] / 100.0,
				'total' => ( $totals['base'] + $totals['vat'] + $totals['re'] ) / 100.0,
			),
		);
	}

	/**
	 * Applies a percentage discount (for example a 10 % coupon) to every line, rounded to the cent.
	 *
	 * @param array $lines   Lines.
	 * @param float $percent Discount percent (0 to 100). Out-of-range values are clamped.
	 * @return array
	 */
	public static function apply_percent_discount( array $lines, $percent ) {
		$percent = max( 0.0, min( 100.0, (float) $percent ) );
		foreach ( $lines as $i => $line ) {
			$net                = isset( $line['net'] ) ? (float) $line['net'] : 0.0;
			$lines[ $i ]['net'] = self::to_cents( $net * ( 100 - $percent ) / 100 ) / 100.0;
		}
		return $lines;
	}

	/**
	 * Group key for a VAT rate and surcharge rate, for example "21|5.2".
	 *
	 * @param float $vat_rate VAT rate.
	 * @param float $re_rate  Surcharge rate.
	 * @return string
	 */
	public static function group_key( $vat_rate, $re_rate ) {
		return (string) (float) $vat_rate . '|' . (string) (float) $re_rate;
	}

	/**
	 * Tax amount in cents, rounded half away from zero.
	 *
	 * @param float $net  Net amount.
	 * @param float $rate Rate in percent.
	 * @return int
	 */
	private static function tax_cents( $net, $rate ) {
		// Round to 6 decimals first to remove binary floating point noise (0.1 × 5.2 = 0.52000000000000002).
		return (int) round( round( $net * $rate, 6 ), 0, PHP_ROUND_HALF_UP );
	}

	/**
	 * Amount in cents.
	 *
	 * @param float $amount Amount.
	 * @return int
	 */
	private static function to_cents( $amount ) {
		return (int) round( round( $amount * 100, 6 ), 0, PHP_ROUND_HALF_UP );
	}
}
