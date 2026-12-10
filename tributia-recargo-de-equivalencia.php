<?php
/**
 * Plugin Name:          Tributia Recargo de Equivalencia for WooCommerce
 * Description:          Charges the Spanish equivalence surcharge (recargo de equivalencia) to retailers in that VAT regime, as a separate WooCommerce tax on carts, orders, e-mails and refunds.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               Diego Dozo Domínguez
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          tributia-recargo-de-equivalencia
 * Domain Path:          /languages
 *
 * @package RecargoEquivalencia
 */

defined( 'ABSPATH' ) || exit;

define( 'RECEQ_VERSION', '1.0.0' );
define( 'RECEQ_FILE', __FILE__ );

require_once __DIR__ . '/core/class-autoloader.php';

\RecargoEquivalencia\Core\Autoloader::register( 'RecargoEquivalencia\\Core\\', __DIR__ . '/core' );
\RecargoEquivalencia\Core\Autoloader::register( 'RecargoEquivalencia\\', __DIR__ . '/includes' );

\RecargoEquivalencia\Core\Woo_Compat::declare_compatibility( __FILE__ );

register_activation_hook( __FILE__, array( '\RecargoEquivalencia\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\RecargoEquivalencia\Plugin', 'deactivate' ) );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'tributia-recargo-de-equivalencia', false, dirname( plugin_basename( RECEQ_FILE ) ) . '/languages' );
	},
	-10
);

// A closure, not the method itself: do_action() passes an empty string as first argument.
add_action(
	'plugins_loaded',
	static function () {
		\RecargoEquivalencia\Plugin::boot();
	}
);
