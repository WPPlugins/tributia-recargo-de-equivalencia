<?php
/**
 * Option names and default values.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Options;
use RecargoEquivalencia\Core\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Settings definition. Every rate is a default editable in WooCommerce → Settings → Recargo de equivalencia.
 */
final class Settings {

	const PREFIX = 'receq_';

	/** WooCommerce settings tab id. */
	const TAB = 'receq';

	/** Role of customers in the equivalence surcharge regime. */
	const ROLE = 'receq_customer';

	/** User meta: "this customer is in the regime" checkbox managed by the admin. */
	const USER_META_ENABLED = 'receq_enabled';

	/** User meta: tax ID typed in the profile when plugin 1 is not active. */
	const USER_META_TAX_ID = 'receq_tax_id';

	/** Order meta: whether the order was charged the surcharge ("yes"/"no"). */
	const ORDER_META_APPLIES = '_receq_applies';

	/**
	 * Default values.
	 *
	 * Surcharge rates of art. 161 of Ley 37/1992 del IVA: 5.2 % (VAT 21 %), 1.4 % (VAT 10 %),
	 * 0.5 % (VAT 4 %), 1.75 % (tobacco). VAT 0 % → 0 %.
	 *
	 * TODO-FISCAL: the regime is for retailers who are individuals or entities under "atribución de
	 * rentas" (art. 154 LIVA). Companies (CIF A, B...) cannot be in it. By default only NIF, NIE and CIF
	 * types E (comunidades de bienes) and J (sociedades civiles) are accepted; confirm with an adviser.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'method_role'         => 'yes',
			'method_profile'      => 'yes',
			'method_checkout'     => 'no',
			're_21'               => '5.2',
			're_10'               => '1.4',
			're_4'                => '0.5',
			're_0'                => '0',
			're_tobacco'          => '1.75',
			'class_overrides'     => array(),
			'allowed_cif_letters' => 'E,J',
			'rate_label'          => '',
			'rate_priority'       => '9',
			'rate_ids'            => array(),
			'rate_values'         => array(),
			'rate_archive'        => array(),
			'synced_state'        => array(),
		);
	}

	/**
	 * Options reader.
	 *
	 * @return Options
	 */
	public static function options() {
		return new Options( self::PREFIX, self::defaults() );
	}

	/**
	 * Sanitizes the rate fields of this tab (other options are returned untouched).
	 *
	 * @param mixed $value  Sanitized value from WooCommerce.
	 * @param array $option Field definition.
	 * @return mixed
	 */
	public static function sanitize_option( $value, $option = array() ) {
		$id = isset( $option['id'] ) ? (string) $option['id'] : '';
		if ( 0 === strpos( $id, self::PREFIX . 'class_overrides[' ) ) {
			return self::sanitize_rate( $value );
		}
		if ( preg_match( '/^' . self::PREFIX . 're_(21|10|4|0|tobacco)$/', $id ) ) {
			$clean = self::sanitize_rate( $value );
			if ( '' === $clean ) {
				$defaults = self::defaults();
				$clean    = $defaults[ substr( $id, strlen( self::PREFIX ) ) ];
			}
			return $clean;
		}
		if ( self::PREFIX . 'allowed_cif_letters' === $id ) {
			$letters = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) $value ) ) ) );
			$letters = array_intersect( $letters, str_split( 'ABCDEFGHJNPQRSUVW' ) );
			return implode( ',', array_unique( $letters ) );
		}
		return $value;
	}

	/**
	 * A percent between 0 and 100 as a plain decimal string ("5,2" → "5.2"); "" if empty or invalid.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_rate( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}
		$number = Sanitize::decimal( (string) $value, -1.0 );
		if ( $number < 0 || $number > 100 ) {
			return '';
		}
		return rtrim( rtrim( number_format( $number, 4, '.', '' ), '0' ), '.' );
	}
}
