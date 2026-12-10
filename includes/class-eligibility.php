<?php
/**
 * Who pays the equivalence surcharge.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Options;
use RecargoEquivalencia\Core\Region_Detector;
use RecargoEquivalencia\Core\Tax_Id_Result;
use RecargoEquivalencia\Core\Tax_Id_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * A customer pays the surcharge when:
 * - the store marked them (role "Customer with surcharge" and/or the checkbox in their profile;
 *   each method can be switched off in the settings), and
 * - they have a valid Spanish tax ID (NIF, NIE, or CIF of an allowed entity type), and
 * - the delivery address is in the peninsula or the Balearic Islands (never in the Canary Islands,
 *   Ceuta or Melilla, where VAT does not apply).
 */
class Eligibility {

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
	 * Status of a customer.
	 *
	 * @param int $user_id User id (0 for guests).
	 * @return array{eligible:bool,reason:string,tax_id:string} Reason: ok, not_logged_in, not_marked,
	 *                                                          no_tax_id, invalid_tax_id, cif_type_not_allowed.
	 */
	public function customer_status( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return $this->status( false, 'not_logged_in' );
		}
		if ( ! $this->is_marked( $user_id ) ) {
			return $this->status( false, 'not_marked' );
		}

		$tax_id = $this->customer_tax_id( $user_id );
		if ( '' === $tax_id ) {
			return $this->status( false, 'no_tax_id' );
		}
		return $this->tax_id_status( $tax_id );
	}

	/**
	 * Checks a tax ID for the regime.
	 *
	 * @param string $tax_id Tax ID.
	 * @return array{eligible:bool,reason:string,tax_id:string}
	 */
	public function tax_id_status( $tax_id ) {
		$result = Tax_Id_Validator::validate( $tax_id );
		if ( ! $result->is_valid() ) {
			return $this->status( false, 'invalid_tax_id', $result->normalized );
		}
		if ( Tax_Id_Result::TYPE_CIF === $result->type ) {
			$allowed = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) $this->options->get( 'allowed_cif_letters' ) ) ) ) );
			if ( ! in_array( $result->normalized[0], $allowed, true ) ) {
				return $this->status( false, 'cif_type_not_allowed', $result->normalized );
			}
		}
		return $this->status( true, 'ok', $result->normalized );
	}

	/**
	 * Whether the store marked the customer as being in the regime.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public function is_marked( $user_id ) {
		if ( $this->options->get_bool( 'method_role' ) ) {
			$user = get_userdata( $user_id );
			if ( $user && in_array( Settings::ROLE, (array) $user->roles, true ) ) {
				return true;
			}
		}
		if ( $this->options->get_bool( 'method_profile' ) && 'yes' === get_user_meta( $user_id, Settings::USER_META_ENABLED, true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Tax ID of a customer. The one the store typed in the customer profile (this plugin's field) comes
	 * first: the customer cannot change it, so editing their own tax ID in My Account does not take them
	 * out of the regime. Then plugin 1 ("Datos fiscales") and its meta key.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function customer_tax_id( $user_id ) {
		$tax_id = trim( (string) get_user_meta( $user_id, Settings::USER_META_TAX_ID, true ) );
		if ( '' === $tax_id ) {
			$tax_id = trim( (string) apply_filters( 'dfnifwc_customer_tax_id', '', $user_id ) );
		}
		if ( '' === $tax_id ) {
			$tax_id = trim( (string) get_user_meta( $user_id, 'billing_dfnifwc_tax_id', true ) );
		}
		return $tax_id;
	}

	/**
	 * Whether the address is in the territory where the surcharge applies (peninsula and Balearic Islands).
	 *
	 * @param string $country  Country.
	 * @param string $state    WooCommerce province code.
	 * @param string $postcode Postcode.
	 * @return bool
	 */
	public function region_allows( $country, $state, $postcode ) {
		return Region_Detector::PENINSULA === Region_Detector::detect( $country, $state, $postcode )->region;
	}

	/**
	 * Builds a status array.
	 *
	 * @param bool   $eligible Eligible.
	 * @param string $reason   Reason.
	 * @param string $tax_id   Normalized tax ID.
	 * @return array{eligible:bool,reason:string,tax_id:string}
	 */
	private function status( $eligible, $reason, $tax_id = '' ) {
		return array(
			'eligible' => $eligible,
			'reason'   => $reason,
			'tax_id'   => $tax_id,
		);
	}
}
