<?php
/**
 * Uninstall: deletes the plugin options, role and surcharge tax rate rows.
 *
 * Orders keep their surcharge tax lines (fiscal records of the store); they are never touched. The
 * per-customer "in the regime" flag and tax ID are kept too, so customers do not lose them if the
 * plugin is installed again. The rate rows can only be deleted while WooCommerce is active; if it is
 * not, they stay inert (country "ZZ", never applied by WooCommerce).
 *
 * @package RecargoEquivalencia
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( class_exists( 'WC_Tax' ) ) {
	$receq_rate_ids = array();
	foreach ( array( 'receq_rate_ids', 'receq_rate_archive' ) as $receq_option ) {
		$receq_value = get_option( $receq_option, array() );
		if ( is_array( $receq_value ) ) {
			$receq_rate_ids = array_merge( $receq_rate_ids, 'receq_rate_ids' === $receq_option ? array_values( $receq_value ) : array_keys( $receq_value ) );
		}
	}
	foreach ( array_unique( array_map( 'intval', $receq_rate_ids ) ) as $receq_rate_id ) {
		$receq_row = $receq_rate_id > 0 ? WC_Tax::_get_tax_rate( $receq_rate_id ) : null;
		// Only rows of the plugin (country "ZZ"): never a rate of the store.
		if ( is_array( $receq_row ) && isset( $receq_row['tax_rate_country'] ) && 'ZZ' === $receq_row['tax_rate_country'] ) {
			WC_Tax::_delete_tax_rate( $receq_rate_id );
		}
	}
}

foreach ( array( 'method_role', 'method_profile', 'method_checkout', 're_21', 're_10', 're_4', 're_0', 're_tobacco', 'class_overrides', 'allowed_cif_letters', 'rate_label', 'rate_priority', 'rate_ids', 'rate_values', 'rate_archive', 'synced_state', 'report_cache_version' ) as $receq_option ) {
	delete_option( 'receq_' . $receq_option );
}

remove_role( 'receq_customer' );
