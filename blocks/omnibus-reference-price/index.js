( function ( blocks, element, blockEditor, serverSideRender ) {
	'use strict';

	var el = element.createElement;

	blocks.registerBlockType( 'wccfr/omnibus-reference-price', {
		edit: function ( props ) {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( serverSideRender, {
					block: 'wccfr/omnibus-reference-price',
					attributes: props.attributes
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender ) );
