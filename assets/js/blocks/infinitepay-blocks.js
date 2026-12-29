/**
 * InfinitePay — Checkout Blocks integration (sem build).
 *
 * Usa globals registrados pelo Woo Blocks (wc.wcBlocksRegistry, wc.wcSettings).
 * Sem JSX para dispensar webpack no MVP. Se migrar para JSX, usar
 * @woocommerce/dependency-extraction-webpack-plugin.
 *
 * @see https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/checkout-payment-methods/payment-method-integration
 */
( function () {
	'use strict';

	if ( ! window.wc || ! window.wc.wcBlocksRegistry || ! window.wc.wcSettings ) {
		return;
	}

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting = window.wc.wcSettings.getSetting;
	var createElement = window.wp && window.wp.element ? window.wp.element.createElement : null;
	var decodeEntities = window.wp && window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities : function ( s ) { return s; };

	if ( ! registerPaymentMethod || ! createElement ) {
		return;
	}

	var settings = getSetting( 'infinitepay_data', {} );
	var title = decodeEntities( settings.title || 'Pix e Cartão via InfinitePay' );
	var description = decodeEntities( settings.description || '' );
	var icon = settings.icon || '';

	function Label() {
		var children = [ title ];
		if ( icon ) {
			children.push(
				createElement( 'img', {
					key: 'icon',
					src: icon,
					alt: '',
					style: { height: '20px', width: 'auto', marginLeft: '8px', verticalAlign: 'middle' },
				} )
			);
		}
		return createElement( 'span', null, children );
	}

	function Content() {
		if ( ! description ) {
			return createElement(
				'p',
				null,
				'Pague com Pix (aprovação imediata) ou cartão em até 12x em ambiente seguro da InfinitePay.'
			);
		}
		return createElement( 'p', null, description );
	}

	registerPaymentMethod( {
		name: 'infinitepay',
		label: createElement( Label, null ),
		content: createElement( Content, null ),
		edit: createElement( Content, null ),
		canMakePayment: function () {
			return true;
		},
		supports: {
			features: ( settings.supports && settings.supports.length ) ? settings.supports : [ 'products' ],
		},
	} );
} )();
