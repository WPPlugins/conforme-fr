/* Settings screen: unsaved changes, module count, live product preview. */
( function () {
	'use strict';

	var form = document.querySelector( '[data-wccfr-dirty-form]' );

	if ( ! form ) {
		return;
	}

	var dirtyLabel = form.querySelector( '.is-dirty' );
	var cleanLabel = form.querySelector( '.is-clean' );
	var isDirty = false;
	var isSubmitting = false;

	function serialize() {
		return new URLSearchParams( new FormData( form ) ).toString();
	}

	var initial = serialize();

	function refreshState() {
		isDirty = serialize() !== initial;
		dirtyLabel.hidden = ! isDirty;
		cleanLabel.hidden = isDirty;
	}

	var counter = document.querySelector( '[data-wccfr-module-count]' );
	var switches = Array.prototype.slice.call( form.querySelectorAll( '[data-wccfr-module-switch]' ) );

	function refreshCount() {
		if ( ! counter ) {
			return;
		}

		var total = counter.textContent.split( '/' )[ 1 ] || String( switches.length );
		var on = switches.filter( function ( input ) {
			return input.checked;
		} ).length;

		counter.textContent = on + '/' + total;
	}

	var mentions = Array.prototype.slice.call( form.querySelectorAll( '[data-wccfr-mention]' ) );

	function refreshPreview() {
		mentions.forEach( function ( row ) {
			var key = row.getAttribute( 'data-wccfr-mention' );
			var sample = form.querySelector( '[data-wccfr-preview="' + key + '"]' );
			var input = row.querySelector( '[data-wccfr-mention-switch]' );
			var select = row.querySelector( 'select' );

			if ( ! sample || ! input || ! select ) {
				return;
			}

			var slot = form.querySelector( '[data-wccfr-slot="' + select.value + '"]' );

			sample.hidden = ! input.checked;

			if ( slot ) {
				slot.appendChild( sample );
			}
		} );
	}

	function refresh() {
		refreshState();
		refreshCount();
		refreshPreview();
	}

	form.addEventListener( 'input', refresh );
	form.addEventListener( 'change', refresh );
	form.addEventListener( 'reset', function () {
		// Fields get their initial values after this event.
		window.setTimeout( refresh, 0 );
	} );
	form.addEventListener( 'submit', function () {
		isSubmitting = true;
	} );

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( isDirty && ! isSubmitting ) {
			event.preventDefault();
		}
	} );

	refreshPreview();
}() );

( function () {
	'use strict';

	var nav = document.querySelector( '[data-wccfr-nav]' );
	var container = document.querySelector( '[data-wccfr-sections]' );

	if ( ! nav || ! container || 'undefined' === typeof IntersectionObserver ) {
		return;
	}

	var links = {};

	nav.querySelectorAll( 'a[href^="#"]' ).forEach( function ( link ) {
		links[ link.getAttribute( 'href' ).slice( 1 ) ] = link;
	} );

	var observer = new IntersectionObserver(
		function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( ! entry.isIntersecting ) {
					return;
				}

				Object.keys( links ).forEach( function ( id ) {
					links[ id ].classList.toggle( 'is-active', id === entry.target.id );
				} );
			} );
		},
		{ rootMargin: '-80px 0px -60% 0px' }
	);

	container.querySelectorAll( 'section[id]' ).forEach( function ( section ) {
		if ( links[ section.id ] ) {
			observer.observe( section );
		}
	} );
}() );
