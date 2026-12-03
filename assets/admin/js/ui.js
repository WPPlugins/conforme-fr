/* Redesigned screens: tabs, menus, anchors, chips, autosave, search. */
( function () {
	'use strict';

	function each( selector, callback, root ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( selector ), callback );
	}

	function normalize( text ) {
		return text.toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /[’]/g, "'" );
	}

	// Tabs: each button shows one panel of its group.
	each( '[data-wccfr-tabs]', function ( group ) {
		var name = group.getAttribute( 'data-wccfr-tabs' );
		var buttons = group.querySelectorAll( '[data-wccfr-tab]' );

		each( '[data-wccfr-tab]', function ( button ) {
			button.addEventListener( 'click', function () {
				var target = button.getAttribute( 'data-wccfr-tab' );

				Array.prototype.forEach.call( buttons, function ( other ) {
					other.setAttribute( 'aria-pressed', other === button ? 'true' : 'false' );
				} );

				each( '[data-wccfr-panel-of="' + name + '"]', function ( panel ) {
					panel.hidden = panel.getAttribute( 'data-wccfr-panel' ) !== target;
				} );
			} );
		}, group );
	} );

	// "More actions" menus close like any menu.
	function closeMenus( except ) {
		each( 'details.wccfr-ui-menu[open]', function ( menu ) {
			if ( menu !== except ) {
				menu.open = false;
			}
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		closeMenus( event.target.closest( 'details.wccfr-ui-menu' ) );
	} );

	document.addEventListener( 'keydown', function ( event ) {
		var menu = document.querySelector( 'details.wccfr-ui-menu[open]' );

		if ( 'Escape' === event.key && menu ) {
			menu.open = false;
			menu.querySelector( 'summary' ).focus();
		}
	} );

	// A link to a closed block opens it.
	function openTarget() {
		var target = window.location.hash.length > 1 ? document.getElementById( window.location.hash.slice( 1 ) ) : null;

		if ( target && 'DETAILS' === target.tagName ) {
			target.open = true;
			target.scrollIntoView();
		}
	}

	window.addEventListener( 'hashchange', openTarget );
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( 'a[href^="#"]' );

		// No hashchange when the anchor is already the current one.
		if ( link && link.getAttribute( 'href' ) === window.location.hash ) {
			openTarget();
		}
	} );
	openTarget();

	// "Annuler" closes the block it is in; the reset gives the values back.
	document.addEventListener( 'click', function ( event ) {
		var close = event.target.closest( '[data-wccfr-close]' );
		var block = close ? close.closest( 'details.wccfr-ui-item' ) : null;

		if ( block ) {
			block.open = false;
			block.querySelector( 'summary' ).focus();
		}
	} );

	// A long action says so, and cannot be started twice.
	document.addEventListener( 'submit', function ( event ) {
		var button = event.submitter;

		if ( button && button.hasAttribute( 'data-wccfr-busy' ) ) {
			button.textContent = button.getAttribute( 'data-wccfr-busy' );
			// Once sent: a disabled button is not part of the form.
			window.setTimeout( function () {
				button.disabled = true;
			}, 0 );
		}
	} );

	// File picker which also takes a dropped file.
	each( '[data-wccfr-drop]', function ( zone ) {
		var input = zone.querySelector( 'input[type="file"]' );
		var name = zone.querySelector( '[data-wccfr-drop-name]' );
		var submit = zone.closest( 'form' ).querySelector( '[data-wccfr-drop-submit]' );
		var prompt = name.textContent;

		function show() {
			name.textContent = input.files.length ? input.files[ 0 ].name : prompt;
			submit.hidden = ! input.files.length;
		}

		[ 'dragenter', 'dragover' ].forEach( function ( type ) {
			zone.addEventListener( type, function ( event ) {
				event.preventDefault();
				zone.classList.add( 'is-over' );
			} );
		} );

		[ 'dragleave', 'drop' ].forEach( function ( type ) {
			zone.addEventListener( type, function () {
				zone.classList.remove( 'is-over' );
			} );
		} );

		zone.addEventListener( 'drop', function ( event ) {
			event.preventDefault();

			if ( event.dataTransfer.files.length ) {
				input.files = event.dataTransfer.files;
				show();
			}
		} );

		input.addEventListener( 'change', show );
		show();
	} );

	function setField( field, values ) {
		field.value = values.join( '\n' );
		field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function getLines( field ) {
		return field.value.split( /[\r\n]+/ ).map( function ( line ) {
			return line.trim();
		} ).filter( function ( line, index, lines ) {
			return line && lines.indexOf( line ) === index;
		} );
	}

	function create( tag, className, text ) {
		var element = document.createElement( tag );

		element.className = className || '';
		element.textContent = text || '';

		if ( 'button' === tag ) {
			element.type = 'button';
		}

		return element;
	}

	// One value per line, shown as chips to pick.
	each( '[data-wccfr-chips]', function ( box ) {
		var field = box.querySelector( 'textarea' );
		var label = box.querySelector( 'label' );
		var presets = JSON.parse( box.getAttribute( 'data-wccfr-chips' ) );
		var group = create( 'div', 'wccfr-ui-chipset' );
		var adder = create( 'span' );
		var input = create( 'input' );
		var add = create( 'button', 'wccfr-ui-dashed', 'Ajouter' );
		var all = presets.concat( getLines( field ).filter( function ( value ) {
			return -1 === presets.indexOf( value );
		} ) );

		function draw( value ) {
			var chip = create( 'button', '', value );

			chip.setAttribute( 'aria-pressed', getLines( field ).indexOf( value ) !== -1 ? 'true' : 'false' );
			chip.addEventListener( 'click', function () {
				var values = getLines( field );
				var index = values.indexOf( value );

				if ( -1 === index ) {
					values.push( value );
				} else {
					values.splice( index, 1 );
				}

				chip.setAttribute( 'aria-pressed', -1 === index ? 'true' : 'false' );
				setField( field, values );
			} );
			group.insertBefore( chip, adder );
		}

		function addTyped() {
			var value = input.value.trim();

			if ( value && -1 === all.indexOf( value ) ) {
				all.push( value );
				setField( field, getLines( field ).concat( value ) );
				draw( value );
			}

			input.value = '';
			input.focus();
		}

		label.id = field.id + '-label';
		label.removeAttribute( 'for' );
		group.setAttribute( 'role', 'group' );
		group.setAttribute( 'aria-labelledby', label.id );
		input.type = 'text';
		input.placeholder = 'Autre';
		input.setAttribute( 'aria-label', 'Autre valeur' );
		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				event.stopPropagation();
				addTyped();
			}
		} );
		add.addEventListener( 'click', addTyped );
		adder.appendChild( input );
		adder.appendChild( add );
		group.appendChild( adder );
		all.forEach( draw );
		field.hidden = true;
		box.appendChild( group );
	} );

	// Pages to scan: one chip each, with its last result.
	each( '[data-wccfr-pages]', function ( box ) {
		var data = JSON.parse( box.getAttribute( 'data-wccfr-pages' ) );
		var field = box.querySelector( '[data-wccfr-pages-field]' );
		var list = box.querySelector( '[data-wccfr-pages-list]' );
		var panel = box.querySelector( '[data-wccfr-pages-panel]' );
		var search = box.querySelector( '[data-wccfr-pages-search]' );
		var results = box.querySelector( '[data-wccfr-pages-results]' );
		var open = create( 'button', 'wccfr-ui-dashed', '+ Ajouter une page' );

		function host( value ) {
			return value.toLowerCase().replace( /\.+$/, '' ).replace( /^www\./, '' );
		}

		function isOutside( url ) {
			try {
				var found = host( new URL( url ).hostname );
				var site = host( data.host );

				return found !== site && found.slice( -( site.length + 1 ) ) !== '.' + site;
			} catch ( error ) {
				return true;
			}
		}

		function nameOf( url ) {
			var choice = data.choices.filter( function ( item ) {
				return item.url === url;
			} )[ 0 ];

			return choice ? choice.label : url.replace( /^https?:\/\/[^/]+/, '' ) || url;
		}

		function render() {
			var urls = getLines( field ).slice( 0, data.limit );

			list.textContent = '';
			list.appendChild( create( 'span', '', 'Pages (' + urls.length + '/' + data.limit + ') :' ) );

			urls.forEach( function ( url ) {
				var status = isOutside( url ) ? { text: 'hors du site', state: 'warning' } : data.status[ url ] || { text: 'à scanner', state: 'new' };
				var chip = create( 'span', 'wccfr-ui-scanpage is-' + status.state );
				var remove = create( 'button', '', '×' );

				chip.title = url;
				chip.appendChild( create( 'span', '', nameOf( url ) + ' · ' + status.text ) );
				remove.setAttribute( 'aria-label', 'Retirer ' + nameOf( url ) );
				remove.addEventListener( 'click', function () {
					setField( field, getLines( field ).filter( function ( other ) {
						return other !== url;
					} ) );
					render();
					open.focus();
				} );
				chip.appendChild( remove );
				list.appendChild( chip );
			} );

			open.hidden = urls.length >= data.limit;
			panel.hidden = panel.hidden || open.hidden;
			open.setAttribute( 'aria-expanded', panel.hidden ? 'false' : 'true' );
			list.appendChild( open );
		}

		function addPage( url ) {
			setField( field, getLines( field ).concat( url ) );
			search.value = '';
			suggest();
			render();

			( panel.hidden ? list.lastChild : search ).focus();
		}

		function suggestion( url, name, detail ) {
			var item = create( 'li' );
			var button = create( 'button', '', name );

			button.appendChild( create( 'span', '', detail ) );
			button.addEventListener( 'click', function () {
				addPage( url );
			} );
			item.appendChild( button );
			results.appendChild( item );
		}

		function suggest() {
			var query = search.value.trim();
			var words = normalize( query );
			var chosen = getLines( field );

			results.textContent = '';

			if ( ! query ) {
				return;
			}

			if ( /^https?:\/\//i.test( query ) ) {
				if ( isOutside( query ) ) {
					results.appendChild( create( 'li', '', 'Cette adresse n\'est pas sur votre site.' ) );
				} else if ( -1 === chosen.indexOf( query ) ) {
					suggestion( query, nameOf( query ), query );
				}

				return;
			}

			data.choices.filter( function ( item ) {
				return -1 === chosen.indexOf( item.url ) && -1 !== normalize( item.label + ' ' + item.type ).indexOf( words );
			} ).slice( 0, 6 ).forEach( function ( item ) {
				suggestion( item.url, item.label, item.type );
			} );

			if ( ! results.firstChild ) {
				results.appendChild( create( 'li', '', 'Aucune page trouvée.' ) );
			}
		}

		open.addEventListener( 'click', function () {
			panel.hidden = ! panel.hidden;
			open.setAttribute( 'aria-expanded', panel.hidden ? 'false' : 'true' );

			if ( ! panel.hidden ) {
				search.focus();
			}
		} );
		search.addEventListener( 'input', suggest );
		search.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				var first = results.querySelector( 'button' );

				event.preventDefault();
				event.stopPropagation();

				if ( first ) {
					first.click();
				}
			}
		} );

		field.hidden = true;
		box.querySelector( '[data-wccfr-pages-label]' ).hidden = true;
		list.hidden = false;
		render();
	} );

	// Fields of the chosen legal regime.
	each( '[data-wccfr-regime]', function ( radio ) {
		radio.addEventListener( 'change', function () {
			each( '[data-wccfr-when]', function ( block ) {
				block.hidden = block.getAttribute( 'data-wccfr-when' ) !== radio.value;
			} );
		} );
	} );

	// Autosave: sends the whole form, and refreshes what depends on it.
	each( '[data-wccfr-autosave]', function ( form ) {
		var status = document.querySelector( '[data-wccfr-autosave-status]' );
		var labels = JSON.parse( form.getAttribute( 'data-wccfr-mark-labels' ) );
		var timer = null;
		var running = false;
		var again = false;
		var dirty = false;

		function show( state ) {
			status.className = 'wccfr-ui-topbar__status is-' + state;
			status.textContent = status.getAttribute( 'data-' + state );
		}

		function getData() {
			var data = new FormData( form );

			data.set( 'action', form.getAttribute( 'data-wccfr-autosave-action' ) );

			return data;
		}

		function refresh( data ) {
			Object.keys( data.html ).forEach( function ( key ) {
				each( '[data-wccfr-live="' + key + '"]', function ( block ) {
					// Untouched when nothing changed: a click may be under way.
					if ( block.wccfrHtml !== data.html[ key ] ) {
						block.wccfrHtml = data.html[ key ];
						block.innerHTML = data.html[ key ];
					}
				} );
			} );

			each( '[data-wccfr-mark]', function ( mark ) {
				var state = data.marks[ mark.getAttribute( 'data-wccfr-mark' ) ] || 'optional';

				mark.setAttribute( 'data-state', state );
				mark.textContent = labels[ state ];
			} );
		}

		function save() {
			window.clearTimeout( timer );

			if ( running ) {
				again = true;
				return;
			}

			running = true;
			dirty = false;
			show( 'saving' );

			window.fetch( form.getAttribute( 'data-wccfr-autosave' ), {
				method: 'POST',
				body: getData(),
				credentials: 'same-origin'
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( response.status );
				}

				return response.json();
			} ).then( function ( answer ) {
				refresh( answer.data );
				show( 'saved' );
			} ).catch( function () {
				dirty = true;
				show( 'failed' );
			} ).then( function () {
				running = false;

				if ( again ) {
					again = false;
					save();
				}
			} );
		}

		function plan( delay ) {
			dirty = true;
			window.clearTimeout( timer );
			timer = window.setTimeout( save, delay );
		}

		// The search box of the pages is not saved.
		function isSaved( target ) {
			return '' !== target.name;
		}

		form.addEventListener( 'input', function ( event ) {
			if ( isSaved( event.target ) ) {
				plan( 900 );
			}
		} );
		form.addEventListener( 'change', function ( event ) {
			if ( isSaved( event.target ) ) {
				plan( 150 );
			}
		} );
		form.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key && 'INPUT' === event.target.tagName ) {
				event.preventDefault();
				save();
			}
		} );
		form.addEventListener( 'submit', function () {
			dirty = false;
			window.clearTimeout( timer );
		} );
		window.addEventListener( 'pagehide', function () {
			if ( dirty ) {
				navigator.sendBeacon( form.getAttribute( 'data-wccfr-autosave' ), getData() );
			}
		} );

		show( 'saved' );
	} );

	// An action that cannot be undone asks once more.
	each( 'form[data-wccfr-confirm]', function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-wccfr-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	// A link to a closed block opens it.
	function openTarget() {
		var target = window.location.hash.length > 1 ? document.getElementById( window.location.hash.slice( 1 ) ) : null;

		if ( target && 'DETAILS' === target.tagName && target.closest( '.wccfr-ui' ) ) {
			target.open = true;
		}
	}

	openTarget();
	window.addEventListener( 'hashchange', openTarget );
	document.addEventListener( 'click', function ( event ) {
		// Same link twice: no hashchange, the block may have been closed since.
		if ( event.target.closest( '.wccfr-ui a[href^="#"]' ) ) {
			window.setTimeout( openTarget, 0 );
		}
	} );

	// Help: search and plan filter.
	var page = document.querySelector( '[data-wccfr-search]' );

	if ( ! page ) {
		return;
	}

	var input = page.querySelector( '[data-wccfr-search-input]' );
	var empty = page.querySelector( '[data-wccfr-search-empty]' );
	var filters = page.querySelectorAll( '[data-wccfr-filter]' );
	var plan = 'all';

	function refresh() {
		var words = normalize( input.value ).split( /\s+/ ).filter( Boolean );
		var found = 0;

		each( '[data-wccfr-search-hide]', function ( block ) {
			block.hidden = words.length > 0;
		}, page );

		each( '[data-wccfr-search-section]', function ( section ) {
			var visible = 0;
			var heading = normalize( section.querySelector( 'h2' ).textContent );

			each( '[data-wccfr-search-item]', function ( item ) {
				var text = heading + ' ' + normalize( item.textContent );
				var itemPlan = item.getAttribute( 'data-wccfr-plan' );
				var show = words.every( function ( word ) {
					return text.indexOf( word ) !== -1;
				} ) && ( ! itemPlan || 'all' === plan || itemPlan === plan );

				item.hidden = ! show;
				visible += show ? 1 : 0;
			}, section );

			section.hidden = words.length > 0 && 0 === visible;
			found += visible;
		}, page );

		empty.hidden = 0 === words.length || found > 0;
	}

	function setPlan( value ) {
		plan = value;

		Array.prototype.forEach.call( filters, function ( button ) {
			button.setAttribute( 'aria-pressed', button.getAttribute( 'data-wccfr-filter' ) === value ? 'true' : 'false' );
		} );
	}

	input.addEventListener( 'input', function () {
		setPlan( 'all' );
		refresh();
	} );

	Array.prototype.forEach.call( filters, function ( button ) {
		button.addEventListener( 'click', function () {
			setPlan( button.getAttribute( 'data-wccfr-filter' ) );
			refresh();
		} );
	} );

	// A frequent question must be visible whatever was searched before.
	page.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( 'a[href^="#"]' ) && '' !== input.value ) {
			input.value = '';
			refresh();
		}
	} );
}() );
