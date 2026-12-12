( function () {
	document.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( '[data-sp-print]' ) ) {
			document.querySelectorAll( '.sp-report details' ).forEach( function ( el ) {
				el.open = true;
			} );
			window.print();
		}
	} );
} )();
