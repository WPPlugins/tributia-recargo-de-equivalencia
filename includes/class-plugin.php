<?php
/**
 * Plugin bootstrap.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Woo_Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component. Runs on plugins_loaded.
 */
final class Plugin {

	/**
	 * Boots the plugin. Without WooCommerce it only shows an admin notice.
	 *
	 * @param bool|null $woocommerce_active Override detection (for tests). Non-booleans are ignored.
	 * @return Plugin|null
	 */
	public static function boot( $woocommerce_active = null ) {
		$active = is_bool( $woocommerce_active ) ? $woocommerce_active : Woo_Compat::is_woocommerce_active();
		if ( ! $active ) {
			Woo_Compat::add_missing_woocommerce_notice(
				static function () {
					return __( 'Tributia Recargo de Equivalencia for WooCommerce needs WooCommerce to be installed and active.', 'tributia-recargo-de-equivalencia' );
				}
			);
			return null;
		}
		$plugin = new self();
		$plugin->init();
		return $plugin;
	}

	/**
	 * Builds the rate rows service.
	 *
	 * @return Rate_Rows
	 */
	public static function rate_rows() {
		$options = Settings::options();
		return new Rate_Rows( $options, new Rate_Map( $options ), new Tax_Store() );
	}

	/**
	 * Activation: role for customers in the regime and surcharge rate rows.
	 */
	public static function activate() {
		add_role( Settings::ROLE, 'Cliente con recargo de equivalencia', array( 'read' => true ) );
		if ( class_exists( '\WC_Tax' ) ) {
			self::rate_rows()->sync();
		}
	}

	/**
	 * Deactivation. The surcharge rate rows are kept: they are inert (country "ZZ", nobody is charged
	 * while the plugin is off) and refunds of earlier orders need them to keep their surcharge code.
	 * They are deleted on uninstall. The role is kept so customers keep their status.
	 */
	public static function deactivate() {
		delete_option( Settings::PREFIX . 'synced_state' );
	}

	/**
	 * Registers hooks of every component.
	 */
	public function init() {
		$options     = Settings::options();
		$eligibility = new Eligibility( $options );
		$rows        = self::rate_rows();

		$opt_in = new Checkout_Opt_In( $options, $eligibility );

		( new Tax_Integration( $options, $eligibility, $rows, $opt_in ) )->register();
		$opt_in->register();
		( new Rate_Sync( $rows ) )->register();
		( new User_Profile( $eligibility ) )->register();
		( new Admin\Report_Page() )->register();

		foreach ( array( 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_order_refunded', 'woocommerce_delete_order', 'woocommerce_trash_order', 'woocommerce_untrash_order' ) as $hook ) {
			add_action( $hook, array( Report::class, 'invalidate_cache' ), 10, 0 );
		}

		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option', array( Settings::class, 'sanitize_option' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( RECEQ_FILE ), array( $this, 'action_links' ) );

		/**
		 * Fires when the plugin is loaded.
		 */
		do_action( 'receq_loaded' );
	}

	/**
	 * Adds the settings tab.
	 *
	 * @param mixed $pages Settings pages.
	 * @return mixed
	 */
	public function add_settings_page( $pages ) {
		if ( is_array( $pages ) && class_exists( '\WC_Settings_Page' ) ) {
			$pages[] = new Admin\Settings_Page( self::rate_rows() );
		}
		return $pages;
	}

	/**
	 * "Settings" link in the plugins list.
	 *
	 * @param mixed $links Links.
	 * @return mixed
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		$url = admin_url( 'admin.php?page=wc-settings&tab=' . Settings::TAB );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tributia-recargo-de-equivalencia' ) . '</a>' );
		return $links;
	}
}
