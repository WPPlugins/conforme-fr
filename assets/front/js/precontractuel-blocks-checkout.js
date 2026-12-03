( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wc || ! wc.blocksCheckout || ! wc.wcSettings ) {
		return;
	}

	var data = wc.wcSettings.getSetting( 'wccfr-precontractuel_data', {} );

	if ( ! data.enabled || ! wc.blocksCheckout.ExperimentalOrderMeta ) {
		return;
	}

	var el = wp.element.createElement;
	var registerPlugin = wp.plugins.registerPlugin;
	var OrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;

	var Notice = function () {
		return el(
			OrderMeta,
			null,
			el(
				'div',
				{ className: 'wccfr-retractation wccfr-retractation--checkout-blocks' },
				el( 'strong', { className: 'wccfr-retractation__title' }, data.title || '' ),
				el( 'p', { className: 'wccfr-retractation__text' }, data.text || '' ),
				data.downloadUrl
					? el(
						'a',
						{ className: 'wccfr-retractation__link', href: data.downloadUrl },
						data.linkLabel || data.downloadUrl
					)
					: null
			)
		);
	};

	registerPlugin( 'wccfr-precontractuel', {
		render: Notice,
		scope: 'woocommerce-checkout'
	} );
}( window.wp, window.wc ) );
