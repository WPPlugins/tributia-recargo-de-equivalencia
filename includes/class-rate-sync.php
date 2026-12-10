<?php
/**
 * Keeps the surcharge rate rows in sync with the settings and the store VAT rates.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

defined( 'ABSPATH' ) || exit;

/**
 * Re-syncs the rows when the settings are saved, when a VAT rate is added, edited or deleted,
 * and on admin page loads when the plugin version or the list of tax classes changed
 * (WooCommerce has no hook for new tax classes).
 */
class Rate_Sync {

	/**
	 * Rate rows.
	 *
	 * @var Rate_Rows
	 */
	private $rows;

	/**
	 * Returns the current tax class slugs.
	 *
	 * @var callable
	 */
	private $classes;

	/**
	 * True while syncing (our own row writes fire the same WooCommerce hooks).
	 *
	 * @var bool
	 */
	private $running = false;

	/**
	 * Constructor.
	 *
	 * @param Rate_Rows     $rows    Rate rows.
	 * @param callable|null $classes Tax class slugs provider (for tests). Defaults to WC_Tax.
	 */
	public function __construct( Rate_Rows $rows, $classes = null ) {
		$this->rows    = $rows;
		$this->classes = is_callable( $classes ) ? $classes : array( '\WC_Tax', 'get_tax_class_slugs' );
	}

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'woocommerce_update_options_' . Settings::TAB, array( $this, 'sync' ), 20 );
		add_action( 'woocommerce_tax_rate_added', array( $this, 'on_tax_rate_change' ) );
		add_action( 'woocommerce_tax_rate_updated', array( $this, 'on_tax_rate_change' ) );
		add_action( 'woocommerce_tax_rate_deleted', array( $this, 'on_tax_rate_change' ) );
		add_action( 'admin_init', array( $this, 'maybe_sync' ) );
	}

	/**
	 * A tax rate changed outside the plugin.
	 *
	 * @param int $rate_id Rate id.
	 */
	public function on_tax_rate_change( $rate_id = 0 ) {
		unset( $rate_id );
		if ( ! $this->running ) {
			$this->sync();
		}
	}

	/**
	 * Syncs the rows now.
	 */
	public function sync() {
		if ( $this->running ) {
			return;
		}
		$this->running = true;
		try {
			$this->rows->sync();
		} finally {
			$this->running = false;
		}
		update_option( Settings::PREFIX . 'synced_state', $this->state() );
	}

	/**
	 * Syncs on admin page loads only if something relevant changed.
	 */
	public function maybe_sync() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( get_option( Settings::PREFIX . 'synced_state', array() ) !== $this->state() ) {
			$this->sync();
		}
	}

	/**
	 * Current plugin version and tax classes.
	 *
	 * @return array
	 */
	private function state() {
		$classes = (array) call_user_func( $this->classes );
		sort( $classes );
		return array(
			'version' => RECEQ_VERSION,
			'classes' => md5( implode( '|', $classes ) ),
		);
	}
}
