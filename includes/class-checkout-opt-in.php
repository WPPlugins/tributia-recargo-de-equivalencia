<?php
/**
 * "I am in the equivalence surcharge regime" checkbox at checkout (off by default).
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use RecargoEquivalencia\Core\Options;
use RecargoEquivalencia\Core\Tax_Id_Validator;
use RecargoEquivalencia\Core\Woo_Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Lets any buyer (also guests) declare at checkout that they are in the regime.
 *
 * The choice and the tax ID are kept in the WooCommerce session, which Tax_Integration reads while
 * the cart is calculated. They are captured:
 * - classic checkout: when the field changes ("update order review") and, authoritatively, from the
 *   posted data right before WooCommerce calculates the final totals;
 * - block checkout: through the Store API "cart/extensions" update callback (assets/js/checkout-opt-in.js)
 *   and, authoritatively, from the final checkout request before totals are calculated.
 * Ticking the box requires a tax ID valid for the regime. The surcharge still only applies in the
 * peninsula and the Balearic Islands (checked by Tax_Integration).
 */
class Checkout_Opt_In {

	const FIELD_OPT_IN      = 'billing_receq_opt_in';
	const FIELD_TAX_ID      = 'billing_receq_tax_id';
	const BLOCK_OPT_IN      = 'tributia-recargo-de-equivalencia/opt-in';
	const BLOCK_TAX_ID      = 'tributia-recargo-de-equivalencia/tax-id';
	const PLUGIN1_TAX_ID    = 'datos-fiscales-nif-cif-nie/tax-id';
	const SESSION_OPT_IN    = 'receq_opt_in';
	const SESSION_TAX_ID    = 'receq_opt_in_tax_id';
	const ORDER_META_OPT_IN = '_receq_opt_in';
	const ORDER_META_TAX_ID = '_receq_opt_in_tax_id';
	const UPDATE_NAMESPACE  = 'tributia-recargo-de-equivalencia';

	/**
	 * Options.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Eligibility.
	 *
	 * @var Eligibility
	 */
	private $eligibility;

	/**
	 * Constructor.
	 *
	 * @param Options     $options     Options.
	 * @param Eligibility $eligibility Eligibility.
	 */
	public function __construct( Options $options, Eligibility $eligibility ) {
		$this->options     = $options;
		$this->eligibility = $eligibility;
	}

	/**
	 * Whether the checkout checkbox is enabled in the settings.
	 *
	 * @return bool
	 */
	public function enabled() {
		return $this->options->get_bool( 'method_checkout' );
	}

	/**
	 * Registers hooks (only when enabled).
	 */
	public function register() {
		if ( ! $this->enabled() ) {
			return;
		}
		// Classic checkout.
		add_filter( 'woocommerce_billing_fields', array( $this, 'add_billing_fields' ), 30 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'capture_posted_data' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_order_review' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record_classic_order' ) );
		// Block checkout.
		add_action( 'woocommerce_init', array( $this, 'register_block_fields' ) );
		add_action( 'woocommerce_init', array( $this, 'register_update_callback' ) );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'capture_store_request' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'process_block_order' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_script' ) );
		// Clear the declaration only once the order is fully processed: WooCommerce recalculates the
		// cart after the order is updated from the request, and the total must keep the surcharge.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'clear_session' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'clear_session' ) );
	}

	/**
	 * Whether the "Datos fiscales" plugin already asks for the tax ID.
	 *
	 * @return bool
	 */
	private function plugin1_active() {
		return (bool) did_action( 'dfnifwc_loaded' );
	}

	/**
	 * Classic checkout fields.
	 *
	 * @param mixed $fields Billing fields.
	 * @return mixed
	 */
	public function add_billing_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		$fields[ self::FIELD_OPT_IN ] = array(
			'type'     => 'checkbox',
			'label'    => self::label(),
			'required' => false,
			'class'    => array( 'form-row-wide', 'update_totals_on_change' ),
			'priority' => 115,
		);
		if ( ! $this->plugin1_active() ) {
			$fields[ self::FIELD_TAX_ID ] = array(
				'type'        => 'text',
				'label'       => __( 'NIF/NIE (for the equivalence surcharge)', 'tributia-recargo-de-equivalencia' ),
				'required'    => false,
				'class'       => array( 'form-row-wide', 'update_totals_on_change' ),
				'priority'    => 116,
				'description' => __( 'Only if you ticked the box above.', 'tributia-recargo-de-equivalencia' ),
			);
		}
		return $fields;
	}

	/**
	 * Classic checkout: posted data, right before WooCommerce calculates the final totals.
	 *
	 * @param mixed $data Posted data.
	 * @return mixed
	 */
	public function capture_posted_data( $data ) {
		if ( is_array( $data ) ) {
			$this->set_session( ! empty( $data[ self::FIELD_OPT_IN ] ), self::tax_id_from_fields( $data ) );
		}
		return $data;
	}

	/**
	 * Classic checkout: "update order review" request while the customer fills in the form.
	 *
	 * @param mixed $post_data URL-encoded form data.
	 */
	public function capture_order_review( $post_data ) {
		if ( ! is_string( $post_data ) ) {
			return;
		}
		parse_str( $post_data, $data );
		$data = array_map(
			static function ( $value ) {
				return is_string( $value ) ? sanitize_text_field( wp_unslash( $value ) ) : '';
			},
			$data
		);
		$this->set_session( ! empty( $data[ self::FIELD_OPT_IN ] ), self::tax_id_from_fields( $data ) );
	}

	/**
	 * Classic checkout validation: the box needs a tax ID valid for the regime.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public function validate_classic( $data, $errors ) {
		if ( ! is_array( $data ) || empty( $data[ self::FIELD_OPT_IN ] ) || ! is_object( $errors ) ) {
			return;
		}
		$status = $this->eligibility->tax_id_status( self::tax_id_from_fields( $data ) );
		if ( ! $status['eligible'] ) {
			$errors->add( 'receq_opt_in_tax_id', self::tax_id_error( $status['reason'] ), array( 'id' => self::FIELD_OPT_IN ) );
		}
	}

	/**
	 * Classic checkout: records the declaration in the order.
	 *
	 * @param object $order Order being created.
	 */
	public function record_classic_order( $order ) {
		$this->record( $order );
	}

	/**
	 * Block checkout field definitions.
	 *
	 * @return array[]
	 */
	public function block_field_definitions() {
		$fields = array(
			array(
				'id'       => self::BLOCK_OPT_IN,
				'label'    => self::label(),
				'location' => 'order',
				'type'     => 'checkbox',
			),
		);
		if ( ! $this->plugin1_active() ) {
			$fields[] = array(
				'id'                => self::BLOCK_TAX_ID,
				'label'             => __( 'NIF/NIE (for the equivalence surcharge)', 'tributia-recargo-de-equivalencia' ),
				'optionalLabel'     => __( 'NIF/NIE (only for the equivalence surcharge)', 'tributia-recargo-de-equivalencia' ),
				'location'          => 'order',
				'type'              => 'text',
				'required'          => false,
				'sanitize_callback' => static function ( $value ) {
					return Tax_Id_Validator::normalize( $value );
				},
			);
		}
		return $fields;
	}

	/**
	 * Registers the block checkout fields (WooCommerce 8.6+).
	 */
	public function register_block_fields() {
		if ( ! Woo_Compat::supports_additional_checkout_fields() ) {
			return;
		}
		foreach ( $this->block_field_definitions() as $field ) {
			woocommerce_register_additional_checkout_field( $field );
		}
	}

	/**
	 * Registers the Store API callback used by assets/js/checkout-opt-in.js to refresh the totals.
	 */
	public function register_update_callback() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::UPDATE_NAMESPACE,
					'callback'  => array( $this, 'cart_update_callback' ),
				)
			);
		}
	}

	/**
	 * Store API update callback: the cart is recalculated by WooCommerce right after it.
	 *
	 * @param mixed $data array( 'opt_in' => bool, 'tax_id' => string ).
	 */
	public function cart_update_callback( $data ) {
		$data   = is_array( $data ) ? $data : array();
		$tax_id = isset( $data['tax_id'] ) && is_scalar( $data['tax_id'] ) ? sanitize_text_field( (string) $data['tax_id'] ) : '';
		$this->set_session( ! empty( $data['opt_in'] ), $tax_id );
	}

	/**
	 * Block checkout: final request, before WooCommerce calculates the order totals.
	 *
	 * @param object                 $customer WC_Customer.
	 * @param \WP_REST_Request|array $request Request.
	 */
	public function capture_store_request( $customer, $request ) {
		unset( $customer );
		$fields = ( isset( $request['additional_fields'] ) && is_array( $request['additional_fields'] ) ) ? $request['additional_fields'] : array();
		$tax_id = '';
		foreach ( array( self::PLUGIN1_TAX_ID, self::BLOCK_TAX_ID ) as $key ) {
			if ( '' === $tax_id && isset( $fields[ $key ] ) && is_scalar( $fields[ $key ] ) ) {
				$tax_id = sanitize_text_field( (string) $fields[ $key ] );
			}
		}
		$this->set_session( ! empty( $fields[ self::BLOCK_OPT_IN ] ), $tax_id );
	}

	/**
	 * Block checkout: validates the declaration when the order is placed (POST) and records it.
	 *
	 * @param object $order   Order.
	 * @param object $request WP_REST_Request.
	 * @throws RouteException When the box is ticked without a valid tax ID.
	 */
	public function process_block_order( $order, $request ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_method' ) || 'POST' !== $request->get_method() ) {
			return;
		}
		if ( 'yes' === $this->session_get( self::SESSION_OPT_IN ) ) {
			$status = $this->eligibility->tax_id_status( (string) $this->session_get( self::SESSION_TAX_ID ) );
			if ( ! $status['eligible'] ) {
				throw new RouteException( 'receq_opt_in_tax_id', esc_html( self::tax_id_error( $status['reason'] ) ), 400 );
			}
		}
		$this->record( $order );
	}

	/**
	 * Loads the block checkout script that refreshes the totals when the box changes.
	 */
	public function enqueue_script() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		// Only the block checkout needs it (and its dependencies); the classic checkout refreshes by itself.
		if ( function_exists( 'has_block' ) && ! has_block( 'woocommerce/checkout' ) ) {
			return;
		}
		wp_enqueue_script(
			'receq-checkout-opt-in',
			plugins_url( 'assets/js/checkout-opt-in.js', RECEQ_FILE ),
			array( 'wp-data', 'wc-blocks-checkout' ),
			RECEQ_VERSION,
			true
		);
	}

	/**
	 * Whether the current session declared the regime with a valid tax ID.
	 *
	 * @return bool
	 */
	public function session_applies() {
		if ( ! $this->enabled() || 'yes' !== $this->session_get( self::SESSION_OPT_IN ) ) {
			return false;
		}
		$status = $this->eligibility->tax_id_status( (string) $this->session_get( self::SESSION_TAX_ID ) );
		return $status['eligible'];
	}

	/**
	 * Checkbox label.
	 *
	 * @return string
	 */
	private static function label() {
		return __( 'I am a retailer in the equivalence surcharge regime (recargo de equivalencia)', 'tributia-recargo-de-equivalencia' );
	}

	/**
	 * Error for an invalid tax ID.
	 *
	 * @param string $reason Reason from Eligibility.
	 * @return string
	 */
	private static function tax_id_error( $reason ) {
		if ( 'cif_type_not_allowed' === $reason ) {
			return __( 'Companies cannot be in the equivalence surcharge regime. Untick the box or check your tax ID.', 'tributia-recargo-de-equivalencia' );
		}
		return __( 'To apply the equivalence surcharge we need your valid NIF or NIE.', 'tributia-recargo-de-equivalencia' );
	}

	/**
	 * Tax ID from classic checkout data: plugin 1 field first, then this plugin's field.
	 *
	 * @param array $data Data.
	 * @return string
	 */
	private static function tax_id_from_fields( array $data ) {
		foreach ( array( 'billing_dfnifwc_tax_id', self::FIELD_TAX_ID ) as $key ) {
			if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) && '' !== trim( (string) $data[ $key ] ) ) {
				return (string) $data[ $key ];
			}
		}
		return '';
	}

	/**
	 * Stores the declaration in the session.
	 *
	 * @param bool   $opt_in Ticked.
	 * @param string $tax_id Tax ID.
	 */
	private function set_session( $opt_in, $tax_id ) {
		$session = $this->session();
		if ( ! $session ) {
			return;
		}
		$session->set( self::SESSION_OPT_IN, $opt_in ? 'yes' : 'no' );
		$session->set( self::SESSION_TAX_ID, Tax_Id_Validator::normalize( $tax_id ) );
	}

	/**
	 * Records the declaration in the order (if ticked).
	 *
	 * @param object $order Order.
	 */
	private function record( $order ) {
		if ( is_object( $order ) && method_exists( $order, 'update_meta_data' ) && 'yes' === $this->session_get( self::SESSION_OPT_IN ) ) {
			$order->update_meta_data( self::ORDER_META_OPT_IN, 'yes' );
			$order->update_meta_data( self::ORDER_META_TAX_ID, (string) $this->session_get( self::SESSION_TAX_ID ) );
		}
	}

	/**
	 * Clears the declaration from the session after the order is processed.
	 */
	public function clear_session() {
		$session = $this->session();
		if ( $session ) {
			$session->set( self::SESSION_OPT_IN, 'no' );
			$session->set( self::SESSION_TAX_ID, '' );
		}
	}

	/**
	 * Session value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function session_get( $key ) {
		$session = $this->session();
		return $session ? $session->get( $key, '' ) : '';
	}

	/**
	 * WooCommerce session, if any.
	 *
	 * @return object|null
	 */
	private function session() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}
		$wc = WC();
		return ( is_object( $wc ) && ! empty( $wc->session ) && is_object( $wc->session ) ) ? $wc->session : null;
	}
}
