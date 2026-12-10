<?php
/**
 * Adds the surcharge to the WooCommerce tax rates of eligible customers.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Every tax lookup of WooCommerce (cart items, fees, shipping, and order items when an order is
 * recalculated in the admin) goes through WC_Tax::find_rates() and its "woocommerce_find_rates"
 * filter. This class adds the surcharge rate next to the VAT rate when:
 * - the class has a surcharge row (Rate_Rows),
 * - VAT applies to the line (the surcharge never goes alone),
 * - the address is in the peninsula or the Balearic Islands, and
 * - the customer is in the regime (cart) or the order was charged the surcharge (order recalculation).
 *
 * A customer outside the regime gets exactly the same rates WooCommerce returned.
 */
class Tax_Integration {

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
	 * Rate rows.
	 *
	 * @var Rate_Rows
	 */
	private $rows;

	/**
	 * Checkout declaration ("I am in the regime" box), if enabled.
	 *
	 * @var Checkout_Opt_In|null
	 */
	private $opt_in;

	/**
	 * Order being recalculated, if any.
	 *
	 * @var object|null
	 */
	private $order = null;

	/**
	 * Customer decisions cached per request: user id => bool.
	 *
	 * @var array<int,bool>
	 */
	private $customer_cache = array();

	/**
	 * Constructor.
	 *
	 * @param Options              $options     Options.
	 * @param Eligibility          $eligibility Eligibility.
	 * @param Rate_Rows            $rows        Rate rows.
	 * @param Checkout_Opt_In|null $opt_in Checkout declaration.
	 */
	public function __construct( Options $options, Eligibility $eligibility, Rate_Rows $rows, $opt_in = null ) {
		$this->options     = $options;
		$this->eligibility = $eligibility;
		$this->rows        = $rows;
		$this->opt_in      = $opt_in instanceof Checkout_Opt_In ? $opt_in : null;
	}

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_filter( 'woocommerce_find_rates', array( $this, 'filter_rates' ), 20, 2 );
		add_filter( 'woocommerce_base_tax_rates', array( $this, 'filter_base_rates' ), 20 );
		add_filter( 'woocommerce_rate_code', array( $this, 'filter_rate_code' ), 10, 2 );
		add_action( 'woocommerce_order_before_calculate_taxes', array( $this, 'set_order_context' ), 10, 2 );
		add_action( 'woocommerce_order_after_calculate_totals', array( $this, 'clear_order_context' ) );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'clear_order_context' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record_checkout_decision' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'record_checkout_decision' ), 20 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'note_missed_surcharge' ), 20 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'note_missed_surcharge' ), 20 );
	}

	/**
	 * Adds an order note when a customer the store marked as being in the regime was not charged the
	 * surcharge because their tax ID is missing or not valid for the regime, so the store notices.
	 *
	 * @param mixed $order Order or order id (the classic checkout passes the id).
	 */
	public function note_missed_surcharge( $order ) {
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! is_object( $order ) || ! method_exists( $order, 'add_order_note' ) ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 || 'no' !== (string) $order->get_meta( Settings::ORDER_META_APPLIES, true ) || ! $this->eligibility->is_marked( $user_id ) ) {
			return;
		}
		$status = $this->eligibility->customer_status( $user_id );
		if ( in_array( $status['reason'], array( 'no_tax_id', 'invalid_tax_id', 'cif_type_not_allowed' ), true ) ) {
			$order->add_order_note( __( 'Equivalence surcharge not charged: the customer is marked as being in the regime, but their tax ID is missing or not valid for the regime. Check the tax ID in the customer profile.', 'tributia-recargo-de-equivalencia' ) );
		}
	}

	/**
	 * Filter callback of "woocommerce_find_rates".
	 *
	 * @param mixed $rates Matched rates: id => array( rate, label, shipping, compound ).
	 * @param array $args  Location and tax class.
	 * @return mixed
	 */
	public function filter_rates( $rates, $args = array() ) {
		if ( ! is_array( $rates ) || empty( $rates ) || ! is_array( $args ) ) {
			return $rates;
		}
		$class = isset( $args['tax_class'] ) ? (string) $args['tax_class'] : '';
		$id    = $this->rows->id_for_class( $class );
		$rate  = $this->rows->rate_for_class( $class );
		if ( ! $id || $rate <= 0 || isset( $rates[ $id ] ) || ! $this->has_vat( $rates ) ) {
			return $rates;
		}

		$country  = isset( $args['country'] ) ? (string) $args['country'] : '';
		$state    = isset( $args['state'] ) ? (string) $args['state'] : '';
		$postcode = isset( $args['postcode'] ) ? (string) $args['postcode'] : '';
		// The surcharge is a VAT regime: only stores based in the peninsula or the Balearic Islands charge it.
		// The "Canarias, Ceuta y Melilla" plugin tells where the store is based (default: peninsula).
		if ( 'peninsula' !== (string) apply_filters( 'ccmig_store_region', 'peninsula' ) ) {
			return $rates;
		}
		if ( ! $this->eligibility->region_allows( $country, $state, $postcode ) || ! $this->context_applies() ) {
			return $rates;
		}

		$shipping = 'no';
		foreach ( $rates as $vat ) {
			if ( isset( $vat['shipping'] ) && 'yes' === $vat['shipping'] ) {
				$shipping = 'yes';
			}
		}

		$rates[ $id ] = array(
			'rate'     => $rate,
			'label'    => $this->rows->label( $rate ),
			'shipping' => $shipping,
			'compound' => 'no',
		);
		return $rates;
	}

	/**
	 * Filter callback of "woocommerce_base_tax_rates": the shop base rates never include the surcharge.
	 *
	 * With prices entered VAT included, WooCommerce removes the base rates from the price to get the
	 * net amount and then applies the customer rates. If the base rates contained the surcharge, a 121 €
	 * product would still cost 121 € to a customer in the regime instead of 126,20 €.
	 *
	 * @param mixed $rates Base rates.
	 * @return mixed
	 */
	public function filter_base_rates( $rates ) {
		if ( ! is_array( $rates ) ) {
			return $rates;
		}
		return array_diff_key( $rates, array_flip( $this->rows->all_ids() ) );
	}

	/**
	 * Clear rate code for the surcharge rows, for example "ES-RE-5,2".
	 *
	 * @param string $code    Code built by WooCommerce.
	 * @param mixed  $rate_id Rate id.
	 * @return string
	 */
	public function filter_rate_code( $code, $rate_id = 0 ) {
		$rate = is_numeric( $rate_id ) ? $this->rows->rate_for_id( (int) $rate_id ) : null;
		return null === $rate ? $code : 'ES-RE-' . Rate_Rows::format_percent( $rate );
	}

	/**
	 * An order is about to be recalculated.
	 *
	 * @param array  $args  Calculation args.
	 * @param object $order Order.
	 */
	public function set_order_context( $args, $order = null ) {
		unset( $args );
		$this->order = is_object( $order ) ? $order : null;
	}

	/**
	 * Back to the cart (or the order recalculation finished).
	 */
	public function clear_order_context() {
		$this->order = null;
	}

	/**
	 * Records at checkout whether the order was charged the surcharge, from its tax lines.
	 *
	 * @param object $order Order being created.
	 */
	public function record_checkout_decision( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return;
		}
		$rate_ids = array();
		foreach ( $order->get_items( 'tax' ) as $item ) {
			$rate_ids[] = (int) $item->get_rate_id();
		}
		$this->record_decision( $order, $rate_ids );
	}

	/**
	 * Stores the decision in the order meta.
	 *
	 * @param object $order    Order.
	 * @param int[]  $rate_ids Tax rate ids of the order.
	 */
	public function record_decision( $order, array $rate_ids ) {
		$applies = (bool) array_intersect( array_map( 'intval', $rate_ids ), $this->rows->all_ids() );
		$order->update_meta_data( Settings::ORDER_META_APPLIES, $applies ? 'yes' : 'no' );
	}

	/**
	 * Whether the current cart or order pays the surcharge.
	 *
	 * @return bool
	 */
	private function context_applies() {
		if ( null !== $this->order ) {
			return $this->order_applies( $this->order );
		}
		if ( ! function_exists( 'WC' ) ) {
			return false;
		}
		$wc = WC();
		if ( ! is_object( $wc ) || empty( $wc->customer ) || ! is_object( $wc->customer ) ) {
			return false;
		}
		if ( $this->customer_applies( (int) $wc->customer->get_id() ) ) {
			return true;
		}
		return null !== $this->opt_in && $this->opt_in->session_applies();
	}

	/**
	 * Order decision: what was charged at checkout; for admin-created orders, the customer status
	 * (recorded in the order so later recalculations stay consistent).
	 *
	 * @param object $order Order.
	 * @return bool
	 */
	private function order_applies( $order ) {
		// The block checkout recalculates its draft order while the buyer fills in the form: decide live
		// (customer or checkout declaration) and never store a decision on drafts.
		$is_draft = method_exists( $order, 'get_status' ) && 'checkout-draft' === $order->get_status();
		if ( ! $is_draft ) {
			$recorded = (string) $order->get_meta( Settings::ORDER_META_APPLIES, true );
			if ( 'yes' === $recorded || 'no' === $recorded ) {
				return 'yes' === $recorded;
			}
		}
		// The checkout declaration lives in the buyer's session: it only counts for the checkout draft,
		// never for orders created or recalculated in the admin (the session there is the admin's).
		$applies = $this->customer_applies( (int) $order->get_customer_id() )
			|| ( $is_draft && null !== $this->opt_in && $this->opt_in->session_applies() );
		if ( ! $is_draft ) {
			$order->update_meta_data( Settings::ORDER_META_APPLIES, $applies ? 'yes' : 'no' );
		}
		return $applies;
	}

	/**
	 * Customer decision, cached for the request.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	private function customer_applies( $user_id ) {
		if ( ! isset( $this->customer_cache[ $user_id ] ) ) {
			$status                           = $this->eligibility->customer_status( $user_id );
			$this->customer_cache[ $user_id ] = $status['eligible'];
		}
		return $this->customer_cache[ $user_id ];
	}

	/**
	 * Whether the matched rates include a VAT rate above 0 %.
	 *
	 * @param array $rates Rates.
	 * @return bool
	 */
	private function has_vat( array $rates ) {
		foreach ( $rates as $rate ) {
			if ( isset( $rate['rate'] ) && (float) $rate['rate'] > 0 ) {
				return true;
			}
		}
		return false;
	}
}
