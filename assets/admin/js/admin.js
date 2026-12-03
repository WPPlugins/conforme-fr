( function () {
	'use strict';

	var pickers = document.querySelectorAll( '[data-wccfr-url-picker]' );

	if ( ! pickers.length ) {
		return;
	}

	function normalizeHost( host ) {
		host = ( host || '' ).toLowerCase().trim().replace( /\.+$/, '' );

		return host.replace( /^www\./, '' );
	}

	function isOffDomain( url, siteHost ) {
		if ( ! siteHost ) {
			return false;
		}

		try {
			var host = normalizeHost( new URL( url, window.location.href ).hostname );

			return host !== siteHost && host.slice( -( siteHost.length + 1 ) ) !== '.' + siteHost;
		} catch ( error ) {
			return false;
		}
	}

	pickers.forEach( function ( picker ) {
		var limit = parseInt( picker.getAttribute( 'data-limit' ) || '8', 10 );
		var siteHost = normalizeHost( picker.getAttribute( 'data-wccfr-url-picker-host' ) || '' );
		var field = picker.querySelector( '[data-wccfr-url-picker-field]' );
		var search = picker.querySelector( '[data-wccfr-url-search]' );
		var results = picker.querySelector( '[data-wccfr-url-results]' );
		var resultButtons = Array.prototype.slice.call( picker.querySelectorAll( '[data-wccfr-url-result]' ) );
		var noResult = picker.querySelector( '[data-wccfr-url-no-result]' );
		var list = picker.querySelector( '[data-wccfr-url-list]' );
		var custom = picker.querySelector( '[data-wccfr-url-custom]' );
		var addCustom = picker.querySelector( '[data-wccfr-url-add-custom]' );

		if ( ! field || ! search || ! results || ! list ) {
			return;
		}

		var labels = {};
		var selected = parseUrls( field.value );

		resultButtons.forEach( function ( button ) {
			var url = button.getAttribute( 'data-url' ) || '';

			if ( url ) {
				labels[ url ] = button.getAttribute( 'data-label' ) || url;
			}
		} );

		function parseUrls( value ) {
			return value
				.split( /[\r\n,]+/ )
				.map( function ( url ) {
					return url.trim();
				} )
				.filter( function ( url, index, urls ) {
					return url && urls.indexOf( url ) === index;
				} )
				.slice( 0, limit );
		}

		function sync() {
			field.value = selected.join( "\n" );
		}

		function renderSelected() {
			list.innerHTML = '';

			if ( ! selected.length ) {
				var empty = document.createElement( 'p' );
				empty.className = 'wccfr-url-picker__empty';
				empty.textContent = 'Aucune page selectionnee.';
				list.appendChild( empty );
			} else {
				selected.forEach( function ( url ) {
					var item = document.createElement( 'span' );
					var label = document.createElement( 'strong' );
					var value = document.createElement( 'small' );
					var remove = document.createElement( 'button' );

					item.className = 'wccfr-url-picker__item';
					label.textContent = labels[ url ] || url;
					value.textContent = url;

					if ( isOffDomain( url, siteHost ) ) {
						item.classList.add( 'is-off-domain' );

						var badge = document.createElement( 'span' );
						badge.className = 'wccfr-status-pill wccfr-status-pill--warning';
						badge.textContent = 'Hors domaine';
						label.appendChild( badge );
					}

					remove.type = 'button';
					remove.className = 'button-link';
					remove.textContent = 'Retirer';
					remove.addEventListener( 'click', function () {
						selected = selected.filter( function ( selectedUrl ) {
							return selectedUrl !== url;
						} );
						sync();
						render();
					} );

					item.appendChild( label );
					item.appendChild( value );
					item.appendChild( remove );
					list.appendChild( item );
				} );
			}

			if ( addCustom ) {
				addCustom.disabled = selected.length >= limit;
			}

			sync();
		}

		function renderResults() {
			var query = search.value.toLowerCase().trim();
			var shown = 0;

			resultButtons.forEach( function ( button ) {
				var url = button.getAttribute( 'data-url' ) || '';
				var text = button.textContent.toLowerCase() + ' ' + url.toLowerCase();
				var isSelected = selected.indexOf( url ) !== -1;
				var matches = !! query && text.indexOf( query ) !== -1;
				var visible = matches && ! isSelected && shown < 8 && selected.length < limit;

				button.hidden = ! visible;
				button.classList.toggle( 'is-hidden', ! visible );

				if ( visible ) {
					shown += 1;
				}
			} );

			if ( noResult ) {
				noResult.hidden = ! query || shown > 0 || selected.length >= limit;
				noResult.classList.toggle( 'is-hidden', ! query || shown > 0 || selected.length >= limit );
			}

			results.classList.toggle( 'is-disabled', selected.length >= limit );
			results.classList.toggle( 'is-idle', ! query );
		}

		function render() {
			renderSelected();
			renderResults();
		}

		function addUrl( url, label ) {
			url = ( url || '' ).trim();

			if ( ! url || selected.indexOf( url ) !== -1 || selected.length >= limit ) {
				return;
			}

			if ( label ) {
				labels[ url ] = label;
			}

			selected.push( url );
			search.value = '';
			sync();
			render();
			search.focus();
		}

		resultButtons.forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				addUrl(
					button.getAttribute( 'data-url' ) || '',
					button.getAttribute( 'data-label' ) || ''
				);
			} );
		} );

		search.addEventListener( 'input', renderResults );
		search.addEventListener( 'focus', function () {
			picker.classList.add( 'is-searching' );
		} );

		search.addEventListener( 'keydown', function ( event ) {
			var firstVisible = resultButtons.find( function ( button ) {
				return ! button.hidden;
			} );

			if ( 'Enter' === event.key && firstVisible ) {
				event.preventDefault();
				firstVisible.click();
			}
		} );

		if ( custom && addCustom ) {
			addCustom.addEventListener( 'click', function () {
				addUrl( custom.value, custom.value );
				custom.value = '';
			} );
		}

		render();
	} );
}() );

( function () {
	'use strict';

	var nav = document.querySelector( '.wccfr-settings-nav' );

	if ( ! nav || 'undefined' === typeof IntersectionObserver ) {
		return;
	}

	var links = {};

	nav.querySelectorAll( 'a[href^="#"]' ).forEach( function ( link ) {
		links[ link.getAttribute( 'href' ).slice( 1 ) ] = link;
	} );

	var sections = Array.prototype.slice.call(
		document.querySelectorAll( '.wccfr-settings-main [id]' )
	).filter( function ( section ) {
		return links[ section.id ];
	} );

	if ( ! sections.length ) {
		return;
	}

	var observer = new IntersectionObserver(
		function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( ! entry.isIntersecting ) {
					return;
				}

				Object.keys( links ).forEach( function ( id ) {
					links[ id ].classList.remove( 'is-active' );
				} );

				links[ entry.target.id ].classList.add( 'is-active' );
			} );
		},
		{ rootMargin: '-70px 0px -65% 0px' }
	);

	sections.forEach( function ( section ) {
		observer.observe( section );
	} );
}() );

( function () {
	'use strict';

	var button = document.querySelector( '[data-wccfr-copy-diagnostic]' );

	if ( ! button || ! navigator.clipboard ) {
		return;
	}

	var target = document.querySelector( button.getAttribute( 'data-wccfr-copy-diagnostic' ) );

	if ( ! target ) {
		return;
	}

	var originalLabel = button.textContent;

	button.addEventListener( 'click', function () {
		var lines = Array.prototype.slice.call( target.querySelectorAll( ':scope > div' ) ).map( function ( row ) {
			var dt = row.querySelector( 'dt' );
			var dd = row.querySelector( 'dd' );

			return ( dt ? dt.textContent.trim() : '' ) + ': ' + ( dd ? dd.textContent.trim() : '' );
		} );

		navigator.clipboard.writeText( lines.join( '\n' ) ).then( function () {
			button.textContent = 'Copié !';
			window.setTimeout( function () {
				button.textContent = originalLabel;
			}, 2000 );
		} );
	} );
}() );

( function () {
	'use strict';

	var buttons = document.querySelectorAll( '[data-wccfr-copy-text]' );

	function copyWithSelection( text ) {
		var area = document.createElement( 'textarea' );
		var focused = document.activeElement;

		area.value = text;
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();

		var done = document.execCommand( 'copy' );

		area.remove();

		if ( focused ) {
			focused.focus();
		}

		return done ? Promise.resolve() : Promise.reject();
	}

	// navigator.clipboard only exists over https, and may be refused.
	function copy( text ) {
		if ( ! navigator.clipboard ) {
			return copyWithSelection( text );
		}

		return navigator.clipboard.writeText( text ).catch( function () {
			return copyWithSelection( text );
		} );
	}

	buttons.forEach( function ( button ) {
		// Only the visible text changes, not the hidden name that may follow it.
		var label = button.firstChild;
		var originalLabel = label ? label.nodeValue : '';

		button.addEventListener( 'click', function () {
			copy( button.getAttribute( 'data-wccfr-copy-text' ) || '' ).then( function () {
				label.nodeValue = 'Copié ✓';
				button.classList.add( 'is-copied' );
				window.setTimeout( function () {
					label.nodeValue = originalLabel;
					button.classList.remove( 'is-copied' );
				}, 2000 );
			} ).catch( function () {} );
		} );
	} );
}() );

( function () {
	'use strict';

	var triggers = document.querySelectorAll( '[data-wccfr-open-details]' );

	if ( ! triggers.length ) {
		return;
	}

	triggers.forEach( function ( trigger ) {
		trigger.addEventListener( 'click', function () {
			var target = document.querySelector( trigger.getAttribute( 'data-wccfr-open-details' ) );

			if ( target && 'DETAILS' === target.tagName ) {
				target.open = true;
			}
		} );
	} );
}() );

( function () {
	'use strict';

	var pickers = document.querySelectorAll( '[data-wccfr-file-picker]' );

	if ( ! pickers.length ) {
		return;
	}

	pickers.forEach( function ( picker ) {
		var input = picker.querySelector( '[data-wccfr-file-input]' );
		var status = picker.querySelector( '[data-wccfr-file-status]' );
		var form = picker.closest( 'form' );
		var submit = form ? form.querySelector( '[data-wccfr-file-submit]' ) : null;
		var originalStatus = status ? status.textContent : '';

		if ( ! input || ! status ) {
			return;
		}

		input.addEventListener( 'change', function () {
			var hasFile = input.files && input.files.length > 0;

			status.textContent = hasFile ? input.files[ 0 ].name : originalStatus;

			if ( submit ) {
				submit.disabled = ! hasFile;
			}
		} );
	} );
}() );
