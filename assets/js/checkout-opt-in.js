/**
 * Block checkout: when the buyer ticks "I am a retailer in the equivalence surcharge regime" or types
 * the tax ID, ask the server to recalculate the cart so the surcharge appears in the totals right away.
 *
 * The server also reads the final checkout request, so the order total is always right even if this
 * script does not run.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.wp.data || ! window.wc || ! window.wc.blocksCheckout ) {
		return;
	}

	var data = window.wp.data;
	var extensionCartUpdate = window.wc.blocksCheckout.extensionCartUpdate;
	var OPT_IN = 'tributia-recargo-de-equivalencia/opt-in';
	var TAX_IDS = [ 'datos-fiscales-nif-cif-nie/tax-id', 'tributia-recargo-de-equivalencia/tax-id' ];
	var last = null;
	var timer = null;

	function read() {
		var store = data.select( 'wc/store/checkout' );
		if ( ! store || typeof store.getAdditionalFields !== 'function' ) {
			return null;
		}
		var fields = store.getAdditionalFields() || {};
		var taxId = '';
		TAX_IDS.forEach( function ( key ) {
			if ( ! taxId && typeof fields[ key ] === 'string' ) {
				taxId = fields[ key ];
			}
		} );
		return { opt_in: !! fields[ OPT_IN ], tax_id: taxId };
	}

	data.subscribe( function () {
		var current = read();
		if ( ! current ) {
			return;
		}
		var key = JSON.stringify( current );
		if ( key === last ) {
			return;
		}
		var first = null === last;
		last = key;
		if ( first && ! current.opt_in ) {
			return;
		}
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			extensionCartUpdate( { namespace: 'tributia-recargo-de-equivalencia', data: current } );
		}, 500 );
	} );
}() );
