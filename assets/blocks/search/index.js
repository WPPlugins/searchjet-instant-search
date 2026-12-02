( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'searchjet/search', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Search box', 'searchjet-instant-search' ) },
						el( TextControl, {
							label: __( 'Placeholder', 'searchjet-instant-search' ),
							value: a.placeholder,
							onChange: function ( v ) { props.setAttributes( { placeholder: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show the search button', 'searchjet-instant-search' ),
							checked: !! a.showButton,
							onChange: function ( v ) { props.setAttributes( { showButton: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Search products only', 'searchjet-instant-search' ),
							checked: !! a.productsOnly,
							onChange: function ( v ) { props.setAttributes( { productsOnly: v } ); }
						} )
					)
				),
				el( ServerSideRender, { block: 'searchjet/search', attributes: a } )
			);
		},
		save: function () { return null; }
	} );
} )( window.wp );
