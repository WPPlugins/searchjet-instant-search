( function ( $ ) {
	$( function () {
		$( '#searchjet-add-to-menu' ).on( 'click', function () {
			var s = window.SearchJetNavMenu || {};
			if ( ! window.wpNavMenu || ! s.url ) {
				return;
			}
			var item = {};
			item[ '-1' ] = {
				'menu-item-type': 'custom',
				'menu-item-url': s.url,
				'menu-item-title': s.title,
				'menu-item-classes': 'searchjet-menu-search'
			};
			window.wpNavMenu.addItemToMenu( item, window.wpNavMenu.addMenuItemToBottom, function () {} );
		} );
	} );
} )( window.jQuery );
