<?php
/**
 * Surcharge tax rate rows managed by the plugin.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one WooCommerce tax rate row per tax class with a surcharge above 0 %.
 *
 * The rows exist so the surcharge is a real WooCommerce tax (own line in cart, orders, e-mails,
 * refunds and invoice plugins, with its label and percent stored in the order). They use the
 * country code "ZZ", which never matches a real address, so WooCommerce never applies them on its
 * own: only Tax_Integration adds them, and only for customers in the regime. If the plugin is
 * deactivated or deleted, nobody is charged the surcharge by mistake.
 *
 * A row is never repurposed: WooCommerce reads the code, label and percent of a row again when an
 * order is refunded or recalculated, so changing a row would relabel older orders. When the percent
 * of a class changes, a new row is created and the old one is kept, inert, in the archive (rate id =>
 * percent). Rows are only deleted when the plugin is uninstalled.
 */
class Rate_Rows {

	/** Country code that never matches an address. */
	const INERT_COUNTRY = 'ZZ';

	/**
	 * Options.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Rate map.
	 *
	 * @var Rate_Map
	 */
	private $map;

	/**
	 * Tax store.
	 *
	 * @var Tax_Store
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param Options   $options Options.
	 * @param Rate_Map  $map     Rate map.
	 * @param Tax_Store $store   Tax store.
	 */
	public function __construct( Options $options, Rate_Map $map, Tax_Store $store ) {
		$this->options = $options;
		$this->map     = $map;
		$this->store   = $store;
	}

	/**
	 * Creates, updates or removes the rows so they match the settings and the store VAT rates.
	 *
	 * @return array<string,int> Class slug => rate id.
	 */
	public function sync() {
		$old        = $this->ids();
		$old_values = $this->values();
		$archive    = $this->archive();
		$new        = array();
		$values     = array();

		// Installs from before the archive existed: keep their current rows known.
		foreach ( $old as $slug => $id ) {
			if ( ! isset( $archive[ $id ] ) && isset( $old_values[ $slug ] ) ) {
				$archive[ $id ] = (float) $old_values[ $slug ];
			}
		}

		foreach ( array_merge( array( '' ), $this->store->class_slugs() ) as $slug ) {
			$surcharge = $this->map->surcharge_for( $slug, $this->vat_rate_for_class( $slug, array_keys( $archive ) ) );
			if ( null === $surcharge || $surcharge <= 0 ) {
				continue;
			}
			$row = $this->row( $slug, $surcharge );
			$id  = $this->reusable_row( $slug, $surcharge, $archive );
			if ( $id > 0 ) {
				// Same class and percent: only the label or priority can change.
				$this->store->update( $id, $row );
			} else {
				$id = $this->store->insert( $row );
			}
			$new[ $slug ]    = $id;
			$values[ $slug ] = $surcharge;
			$archive[ $id ]  = $surcharge;
		}

		update_option( $this->options->name( 'rate_ids' ), $new );
		update_option( $this->options->name( 'rate_values' ), $values );
		update_option( $this->options->name( 'rate_archive' ), $archive );
		return $new;
	}

	/**
	 * Existing plugin row of a class with exactly this percent, or 0.
	 *
	 * @param string $slug    Class slug.
	 * @param float  $percent Surcharge percent.
	 * @param array  $archive Rate id => percent.
	 * @return int
	 */
	private function reusable_row( $slug, $percent, array $archive ) {
		foreach ( $this->store->rates_for_class( $slug ) as $id => $rate ) {
			$id = isset( $rate->tax_rate_id ) ? (int) $rate->tax_rate_id : (int) $id;
			if ( ! isset( $archive[ $id ] ) || self::INERT_COUNTRY !== (string) $rate->tax_rate_country ) {
				continue;
			}
			if ( abs( (float) $rate->tax_rate - (float) $percent ) < 0.00001 ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Tax classes with their real slugs, standard class first: slug => name.
	 *
	 * @param string $standard_label Name of the standard class.
	 * @return array<string,string>
	 */
	public function class_names( $standard_label ) {
		// "+" keeps numeric-looking slugs as keys (array_merge would renumber them).
		return array( '' => (string) $standard_label ) + $this->store->class_names();
	}

	/**
	 * Removes every row created by the plugin, current and archived (uninstall only: refunds of older
	 * orders made afterwards lose the surcharge code).
	 */
	public function remove_all() {
		foreach ( array_unique( array_merge( array_values( $this->ids() ), array_keys( $this->archive() ) ) ) as $id ) {
			if ( $this->store->exists( $id ) ) {
				$this->store->delete( $id );
			}
		}
		update_option( $this->options->name( 'rate_ids' ), array() );
		update_option( $this->options->name( 'rate_values' ), array() );
		update_option( $this->options->name( 'rate_archive' ), array() );
	}

	/**
	 * Class slug => rate id of the rows currently applied.
	 *
	 * @return array<string,int>
	 */
	public function ids() {
		$ids = $this->options->get( 'rate_ids' );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Every rate id the plugin ever created that may still be used by orders: current and archived.
	 *
	 * @return int[]
	 */
	public function all_ids() {
		return array_values( array_unique( array_merge( array_values( $this->ids() ), array_keys( $this->archive() ) ) ) );
	}

	/**
	 * Rate id => percent of every row created by the plugin.
	 *
	 * @return array<int,float>
	 */
	public function archive() {
		$archive = $this->options->get( 'rate_archive' );
		$out     = array();
		if ( is_array( $archive ) ) {
			foreach ( $archive as $id => $percent ) {
				$out[ (int) $id ] = (float) $percent;
			}
		}
		return $out;
	}

	/**
	 * Class slug => percent of the rows currently applied.
	 *
	 * @return array<string,float>
	 */
	private function values() {
		$values = $this->options->get( 'rate_values' );
		return is_array( $values ) ? $values : array();
	}

	/**
	 * Rate id of a class, or 0.
	 *
	 * @param string $slug Class slug.
	 * @return int
	 */
	public function id_for_class( $slug ) {
		$ids = $this->ids();
		return isset( $ids[ $slug ] ) ? $ids[ $slug ] : 0;
	}

	/**
	 * Surcharge percent of a class (as synced), or 0.
	 *
	 * @param string $slug Class slug.
	 * @return float
	 */
	public function rate_for_class( $slug ) {
		$values = $this->options->get( 'rate_values' );
		return ( is_array( $values ) && isset( $values[ $slug ] ) ) ? (float) $values[ $slug ] : 0.0;
	}

	/**
	 * Surcharge percent of a rate id (current or archived), or null if the id is not ours.
	 *
	 * @param int $rate_id Rate id.
	 * @return float|null
	 */
	public function rate_for_id( $rate_id ) {
		$slug = array_search( (int) $rate_id, $this->ids(), true );
		if ( false !== $slug ) {
			return $this->rate_for_class( $slug );
		}
		$archive = $this->archive();
		return isset( $archive[ (int) $rate_id ] ) ? $archive[ (int) $rate_id ] : null;
	}

	/**
	 * Label printed on carts, orders and invoices, for example "Recargo de equivalencia 5,2 %".
	 * It is the Spanish legal name of the tax, so it is not translated; it can be changed in the settings.
	 *
	 * @param float $percent Percent.
	 * @return string
	 */
	public function label( $percent ) {
		$base = trim( (string) $this->options->get( 'rate_label' ) );
		if ( '' === $base ) {
			$base = 'Recargo de equivalencia';
		}
		return $base . ' ' . self::format_percent( $percent ) . ' %';
	}

	/**
	 * Formats a percent the Spanish way: 5.2 → "5,2", 1.75 → "1,75", 5 → "5".
	 *
	 * @param float $percent Percent.
	 * @return string
	 */
	public static function format_percent( $percent ) {
		$text = rtrim( rtrim( number_format( (float) $percent, 4, '.', '' ), '0' ), '.' );
		return str_replace( '.', ',', $text );
	}

	/**
	 * General VAT percent of a class in Spain, ignoring the plugin's own rows. Null if there is none.
	 *
	 * Rows limited to a province, city or postcode (for example "ES, Las Palmas, 0 %" for the Canary
	 * Islands) are not the general rate: WooCommerce lists them first, so the row for the whole of
	 * Spain is preferred, then a row for every country, and only then a limited Spanish row.
	 *
	 * @param string     $slug Class slug.
	 * @param array|null $own  Ids of the plugin rows (default: every row the plugin created).
	 * @return float|null
	 */
	public function vat_rate_for_class( $slug, $own = null ) {
		$own     = array_map( 'intval', is_array( $own ) ? $own : $this->all_ids() );
		$limited = null;
		$any     = null;
		foreach ( $this->store->rates_for_class( $slug ) as $id => $rate ) {
			$id      = isset( $rate->tax_rate_id ) ? (int) $rate->tax_rate_id : (int) $id;
			$country = isset( $rate->tax_rate_country ) ? strtoupper( (string) $rate->tax_rate_country ) : '';
			if ( in_array( $id, $own, true ) || self::INERT_COUNTRY === $country ) {
				continue;
			}
			$general = ! self::is_limited( $rate );
			if ( 'ES' === $country && $general ) {
				return (float) $rate->tax_rate;
			}
			if ( 'ES' === $country && null === $limited ) {
				$limited = (float) $rate->tax_rate;
			}
			if ( '' === $country && $general && null === $any ) {
				$any = (float) $rate->tax_rate;
			}
		}
		return null !== $any ? $any : $limited;
	}

	/**
	 * Whether a tax rate row only applies to some provinces, cities or postcodes.
	 *
	 * @param object $rate Rate row as returned by WC_Tax::get_rates_for_tax_class().
	 * @return bool
	 */
	private static function is_limited( $rate ) {
		if ( isset( $rate->tax_rate_state ) && '' !== trim( (string) $rate->tax_rate_state ) ) {
			return true;
		}
		foreach ( array( 'postcode', 'city', 'postcode_count', 'city_count' ) as $key ) {
			if ( ! empty( $rate->$key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Row data for a class.
	 *
	 * @param string $slug    Class slug.
	 * @param float  $percent Surcharge percent.
	 * @return array
	 */
	private function row( $slug, $percent ) {
		return array(
			'tax_rate_country'  => self::INERT_COUNTRY,
			'tax_rate_state'    => '',
			'tax_rate'          => number_format( (float) $percent, 4, '.', '' ),
			'tax_rate_name'     => $this->label( $percent ),
			'tax_rate_priority' => max( 1, (int) $this->options->get( 'rate_priority' ) ),
			'tax_rate_compound' => 0,
			'tax_rate_shipping' => 1,
			'tax_rate_order'    => 0,
			'tax_rate_class'    => $slug,
		);
	}
}
