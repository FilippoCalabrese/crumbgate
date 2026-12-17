/* Crumbgate blocks: editor side. Rendering happens on the server (same output as the shortcodes). */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var SSR = wp.serverSideRender;
	var be = wp.blockEditor;

	wp.blocks.registerBlockType( 'crumbgate/cookie-table', {
		edit: function () {
			return el( 'div', be.useBlockProps(), el( SSR, { block: 'crumbgate/cookie-table' } ) );
		},
		save: function () {
			return null;
		},
	} );

	wp.blocks.registerBlockType( 'crumbgate/preferences-link', {
		edit: function ( props ) {
			return el(
				'div',
				be.useBlockProps(),
				el( be.PlainText, {
					value: props.attributes.text,
					placeholder: __( 'Cookie preferences', 'crumbgate' ),
					onChange: function ( v ) {
						props.setAttributes( { text: v } );
					},
					'aria-label': __( 'Link text', 'crumbgate' ),
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
