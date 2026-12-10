<?php
/**
 * Tax class → surcharge rate.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Options;
use RecargoEquivalencia\Core\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Decides the surcharge percent of each WooCommerce tax class.
 *
 * 1. A value typed for the class in the settings table wins.
 * 2. Classes whose slug mentions tobacco ("tabaco", "tobacco") use the tobacco rate.
 * 3. Otherwise the VAT rate of the class (21, 10, 4 or 0 %) picks the default surcharge.
 * 4. Any other VAT rate gets no surcharge: the plugin never guesses (the settings page warns).
 */
class Rate_Map {

	/** Key used in the settings form for the standard tax class (""). */
	const STANDARD_KEY = 'standard';

	/**
	 * Options.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param Options $options Options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Surcharge percent for a tax class, or null when there is none.
	 *
	 * @param string     $class_slug Tax class slug ("" = standard).
	 * @param float|null $vat_rate   VAT percent of the class in Spain, or null if unknown.
	 * @return float|null
	 */
	public function surcharge_for( $class_slug, $vat_rate ) {
		$overrides = $this->options->get( 'class_overrides' );
		// The settings form stores the standard class ("") under the key "standard".
		$key = ( '' === $class_slug && is_array( $overrides ) && ! isset( $overrides[''] ) ) ? self::STANDARD_KEY : $class_slug;
		if ( is_array( $overrides ) && isset( $overrides[ $key ] ) && '' !== trim( (string) $overrides[ $key ] ) ) {
			$value = Sanitize::decimal( $overrides[ $key ], -1.0 );
			if ( $value >= 0 ) {
				return $value;
			}
		}

		if ( preg_match( '/tabac|tobacco/i', (string) $class_slug ) ) {
			return $this->options->get_float( 're_tobacco' );
		}

		if ( null === $vat_rate ) {
			return null;
		}

		foreach ( array( 21, 10, 4, 0 ) as $vat ) {
			if ( abs( (float) $vat_rate - $vat ) < 0.0001 ) {
				return $this->options->get_float( 're_' . $vat );
			}
		}
		return null;
	}
}
