( function ( blocks, element, blockEditor, serverSideRender ) {
	'use strict';

	var el = element.createElement;

	blocks.registerBlockType( 'wccfr/review-verification', {
		edit: function ( props ) {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( serverSideRender, {
					block: 'wccfr/review-verification',
					attributes: props.attributes
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender ) );
