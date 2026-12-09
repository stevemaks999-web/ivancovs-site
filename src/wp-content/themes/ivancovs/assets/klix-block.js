( function () {
	var reg = window.wc.wcBlocksRegistry, el = window.wp.element.createElement;
	var d = window.wc.wcSettings.getSetting( 'klix_data', {} );
	var text = function () { return el( 'div', null, d.description || '' ); };
	reg.registerPaymentMethod( {
		name: 'klix',
		label: el( 'span', null, d.title || 'Klix' ),
		ariaLabel: d.title || 'Klix',
		content: el( text ),
		edit: el( text ),
		canMakePayment: function () { return true; },
		supports: { features: [ 'products' ] }
	} );
} )();
