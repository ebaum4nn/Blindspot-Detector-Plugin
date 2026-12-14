( function () {
	'use strict';

	// Word-level diff. Returns [ type, text ] pairs: 'same', 'del' or 'ins'.
	function diff( before, after ) {
		const a = before.match( /\w+|\s+|[^\w\s]/g ) || [];
		const b = after.match( /\w+|\s+|[^\w\s]/g ) || [];
		let start = 0;
		let endA = a.length;
		let endB = b.length;
		while ( start < endA && start < endB && a[ start ] === b[ start ] ) {
			start++;
		}
		while ( endA > start && endB > start && a[ endA - 1 ] === b[ endB - 1 ] ) {
			endA--;
			endB--;
		}

		const out = [];
		const push = ( type, text ) => {
			const last = out[ out.length - 1 ];
			if ( last && last[ 0 ] === type ) {
				last[ 1 ] += text;
			} else if ( text ) {
				out.push( [ type, text ] );
			}
		};
		push( 'same', a.slice( 0, start ).join( '' ) );

		const x = a.slice( start, endA );
		const y = b.slice( start, endB );
		if ( x.length * y.length > 4000000 ) {
			// Too large to compare word by word: show the changed stretch as a whole.
			push( 'del', x.join( '' ) );
			push( 'ins', y.join( '' ) );
		} else {
			const table = Array.from( { length: x.length + 1 }, () => new Uint32Array( y.length + 1 ) );
			for ( let i = x.length - 1; i >= 0; i-- ) {
				for ( let j = y.length - 1; j >= 0; j-- ) {
					table[ i ][ j ] = x[ i ] === y[ j ] ? table[ i + 1 ][ j + 1 ] + 1 : Math.max( table[ i + 1 ][ j ], table[ i ][ j + 1 ] );
				}
			}
			let i = 0;
			let j = 0;
			while ( i < x.length || j < y.length ) {
				if ( i < x.length && j < y.length && x[ i ] === y[ j ] ) {
					push( 'same', x[ i ] );
					i++;
					j++;
				} else if ( i < x.length && ( j >= y.length || table[ i + 1 ][ j ] >= table[ i ][ j + 1 ] ) ) {
					push( 'del', x[ i++ ] );
				} else {
					push( 'ins', y[ j++ ] );
				}
			}
		}
		push( 'same', a.slice( endA ).join( '' ) );
		return out;
	}

	const apostrophes = { '\u2019': [ '&#8217;', '&rsquo;' ], '\u2018': [ '&#8216;', '&lsquo;' ], "'": [ '&#039;', '&#39;', '&#8217;', '&rsquo;' ] };

	// Every way a found term might be stored, mapped to what it should become.
	function storedForms( suggestions ) {
		const forms = new Map();
		suggestions.forEach( ( { found, suggestion } ) => {
			const pairs = [ [ found, suggestion ] ];
			( apostrophes[ found[ 0 ] ] || [] ).forEach( ( code ) => pairs.push( [ code + found.slice( 1 ), code + suggestion.slice( 1 ) ] ) );
			[ [ '\u2013', '&#8211;' ], [ '\u2013', '&ndash;' ], [ '\u2014', '&#8212;' ], [ '\u2014', '&mdash;' ] ].forEach( ( [ dash, code ] ) => {
				if ( found.includes( dash ) ) {
					pairs.push( [ found.split( dash ).join( code ), suggestion.split( dash ).join( code ) ] );
				}
			} );
			pairs.forEach( ( [ from, to ] ) => forms.set( from, to ) );
		} );
		return forms;
	}

	// Longest first, so a full date wins over the year inside it.
	const anyOf = ( terms ) => [ ...terms ].sort( ( a, b ) => b.length - a.length ).map( ( term ) => term.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) ).join( '|' );

	// Replaces terms in the text but leaves links and file names alone, so they don't break.
	function applySuggestions( text, suggestions ) {
		const links = /((?:https?:\/\/|mailto:|\/wp-content\/)[^\s"'<>()]+|[\w%.-]+\.(?:jpe?g|png|gif|webp|svg|pdf|mp4|docx?|xlsx?)\b)/i;
		const forms = storedForms( suggestions );
		if ( ! forms.size ) {
			return text;
		}
		const pattern = new RegExp( anyOf( forms.keys() ), 'g' );
		return text
			.split( links )
			.map( ( part, i ) => ( i % 2 ? part : part.replace( pattern, ( found ) => forms.get( found ) ) ) )
			.join( '' );
	}

	if ( typeof module !== 'undefined' ) {
		module.exports = { diff, applySuggestions };
		return;
	}

	const form = document.getElementById( 'bsd-form' );
	const status = document.getElementById( 'bsd-status' );
	const app = document.getElementById( 'bsd-app' );
	const list = document.getElementById( 'bsd-list' );
	const panel = document.getElementById( 'bsd-panel' );
	const reviewButton = document.getElementById( 'bsd-review' );
	let unsaved = false;
	let selected = null;

	// Remember what was typed, so it survives a page reload (in this browser only).
	const storageKey = 'bsd-form';
	const remembered = [ 'old_start', 'new_start', 'new_end', 'old_url', 'new_url', 'old_year', 'new_year', 'terms', 'first_page', 'second_page' ].filter( ( name ) => form.elements[ name ] );
	const remember = () => {
		const values = Object.fromEntries( remembered.map( ( name ) => [ name, form.elements[ name ].value ] ) );
		window.localStorage.setItem( storageKey, JSON.stringify( values ) );
	};
	const saved = JSON.parse( window.localStorage.getItem( storageKey ) || '{}' );
	remembered.filter( ( name ) => name in saved && '' !== saved[ name ] ).forEach( ( name ) => {
		const field = form.elements[ name ];
		// Skip a saved page that is no longer in the list.
		if ( ! field.options || [ ...field.options ].some( ( option ) => option.value === saved[ name ] ) ) {
			field.value = saved[ name ];
		}
	} );
	form.addEventListener( 'input', remember );
	form.addEventListener( 'change', remember );

	// Only present when event dates are configured.
	document.getElementById( 'bsd-event' )?.addEventListener( 'change', ( event ) => {
		if ( event.target.value ) {
			[ form.elements.new_start.value, form.elements.new_end.value ] = event.target.value.split( '|' );
			remember();
		}
	} );

	// Content is only ever added as text, never as HTML.
	function el( tag, props, ...children ) {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children );
		return node;
	}

	// Wraps each found term in <mark>.
	function highlight( text, matches ) {
		const parts = text.split( new RegExp( '(' + anyOf( matches.map( ( m ) => m.found ) ) + ')', 'i' + 'g' ) );
		return parts.map( ( part, i ) => ( i % 2 ? el( 'mark', {}, part ) : part ) );
	}

	async function post( action, fields ) {
		const data = new FormData( form );
		data.set( 'action', action );
		data.set( '_ajax_nonce', data.get( '_wpnonce' ) );
		Object.entries( fields || {} ).forEach( ( [ key, value ] ) => data.set( key, value ) );
		const response = await fetch( window.bsdData.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } );
		const json = await response.json().catch( () => null );
		if ( ! json || ! json.success ) {
			throw new Error( ( json && json.data ) || 'The request failed. Reload the page and try again.' );
		}
		return json.data;
	}

	function links( item ) {
		const row = el( 'p', {} );
		// An accordion can appear on several pages, one address per line.
		const pages = item.permalink ? item.permalink.split( '\n' ) : [];
		pages.forEach( ( href, i ) => {
			const label = pages.length > 1 ? 'View page ' + ( i + 1 ) : 'View page';
			row.append( el( 'a', { href, target: '_blank', rel: 'noopener', title: href }, label ), ' ' );
		} );
		if ( item.edit ) {
			row.append( el( 'a', { href: item.edit, target: '_blank', rel: 'noopener' }, 'Edit' ) );
		}
		return row;
	}

	async function open( item, entry ) {
		if ( unsaved && ! window.confirm( 'Discard your unsaved change?' ) ) {
			return;
		}
		unsaved = false;
		selected = item;
		list.querySelectorAll( '.is-selected' ).forEach( ( node ) => node.classList.remove( 'is-selected' ) );
		entry.classList.add( 'is-selected' );

		const header = [ el( 'h2', {}, item.title ), el( 'p', {}, item.type + ' | ' + item.field ), links( item ) ];
		const context = el( 'pre', {}, ...highlight( item.context, item.matches ) );
		if ( ! item.ref ) {
			panel.replaceChildren( ...header, context, el( 'p', {}, 'This item can’t be edited here.' ) );
			return;
		}
		panel.replaceChildren( ...header, el( 'p', {}, 'Loading…' ) );

		let current;
		try {
			current = await post( 'bsd_load', { ref: JSON.stringify( item.ref ) } );
		} catch ( error ) {
			if ( selected === item ) {
				panel.replaceChildren( ...header, context, el( 'p', {}, error.message ) );
			}
			return;
		}
		// Another item may have been clicked while this one was loading.
		if ( selected === item ) {
			edit( item, entry, header, current );
		}
	}

	function edit( item, entry, header, current ) {
		const visual = window.bsdVisual;
		const original = el( 'div', {} );
		const formatted = el( 'div', {} );
		const input = el( 'textarea', { rows: 10, value: current.text, hidden: true } );
		const changes = el( 'div', {} );
		const showHtml = el( 'input', { type: 'checkbox' } );
		showHtml.addEventListener( 'change', () => {
			input.hidden = ! showHtml.checked;
		} );
		const message = el( 'p', { role: 'status' } );
		const apply = el( 'button', { type: 'button', className: 'button' }, 'Apply suggestion' );
		const reset = el( 'button', { type: 'button', className: 'button' }, 'Reset' );
		const save = el( 'button', { type: 'button', className: 'button button-primary' }, 'Save change' );
		const undo = el( 'button', { type: 'button', className: 'button', hidden: undefined === item.change }, 'Undo last save' );
		undo.addEventListener( 'click', async () => {
			undo.disabled = true;
			message.textContent = 'Undoing\u2026';
			try {
				current = await post( 'bsd_undo', { change: item.change } );
				delete item.change;
				undo.hidden = true;
				input.value = current.text;
				proposed = stored();
				entry.classList.remove( 'is-saved' );
				redraw();
				message.textContent = 'Undone.';
				loadRecent();
			} catch ( error ) {
				message.textContent = error.message;
			}
			undo.disabled = false;
		} );

		const suggestions = item.matches.filter( ( m ) => m.suggestion !== null );
		// The textarea uses plain line breaks, so compare the same way.
		const stored = () => current.text.replace( /\r\n/g, '\n' );
		// Start with the suggestion filled in, unless this item was already saved.
		let proposed = entry.classList.contains( 'is-saved' ) ? stored() : applySuggestions( stored(), suggestions );
		input.value = proposed;
		if ( ! entry.classList.contains( 'is-saved' ) ) {
			if ( proposed !== stored() ) {
				message.textContent = 'Suggestion filled in. Nothing is saved until you click Save change.';
			} else if ( suggestions.length ) {
				message.textContent = 'The suggestion couldn\u2019t be applied: the term is in a link or file name, or is stored differently. Edit the text by hand.';
			} else {
				message.textContent = 'There is no suggested value for this item. Edit the text by hand.';
			}
		}

		// Titles and plain fields are shown exactly as stored; HTML is shown formatted.
		const html = visual.isHtml( current.text );
		const read = ( token ) => ( html ? visual.decode( token ) : token );
		const hasText = ( token ) => '' !== read( token ).trim();

		function showOriginal() {
			const tokens = visual.tokenize( stored() );
			original.replaceChildren( visual.render( tokens, ( i ) => hasText( tokens[ i ] ), ( span, i ) => {
				span.append( ...highlight( read( tokens[ i ] ), item.matches ) );
			} ) );
		}

		// The editable view. Typing here changes only that piece of text in the stored value.
		function showNew() {
			const tokens = visual.tokenize( input.value );
			formatted.replaceChildren( visual.render( tokens, ( i ) => hasText( tokens[ i ] ), ( span, i ) => {
				const token = tokens[ i ];
				const text = read( token );
				span.textContent = text;
				try {
					span.contentEditable = 'plaintext-only';
				} catch ( error ) {
					span.contentEditable = 'true';
				}
				span.addEventListener( 'keydown', ( event ) => 'Enter' === event.key && event.preventDefault() );
				span.addEventListener( 'input', () => {
					// Browsers type some spaces as non-breaking ones.
					const typed = text.includes( '\u00a0' ) ? span.textContent : span.textContent.replace( /\u00a0/g, ' ' );
					tokens[ i ] = typed === text ? token : ( html ? visual.encode( typed ) : typed );
					input.value = tokens.join( '' );
					refresh();
				} );
			} ) );
		}

		function showChanges( before ) {
			const was = visual.tokenize( before );
			const now = visual.tokenize( input.value );
			const marked = ( from, to ) => diff( from, to ).map( ( [ type, text ] ) => ( 'same' === type ? text : el( type, {}, text ) ) );
			// If tags were edited, only the HTML itself can show the difference.
			if ( ! visual.sameTags( was, now ) ) {
				changes.replaceChildren( el( 'pre', {}, ...marked( before, input.value ) ) );
				return;
			}
			changes.replaceChildren( visual.render( now, ( i ) => hasText( was[ i ] ) || hasText( now[ i ] ), ( span, i ) => {
				span.append( ...marked( read( was[ i ] ), read( now[ i ] ) ) );
			} ) );
		}

		function refresh() {
			const before = stored();
			const changed = input.value !== before;
			// Only warn about leaving when something was typed by hand.
			unsaved = changed && input.value !== proposed;
			save.disabled = reset.disabled = ! changed;
			if ( changed ) {
				showChanges( before );
			} else {
				changes.replaceChildren( 'No changes yet.' );
			}
		}

		// Redraws everything, for changes that didn't come from typing in the formatted view.
		function redraw() {
			showOriginal();
			showNew();
			refresh();
		}

		apply.disabled = ! suggestions.length;
		apply.addEventListener( 'click', () => {
			const next = applySuggestions( input.value, suggestions );
			message.textContent = next === input.value ? 'Nothing could be applied automatically. Edit the text by hand.' : 'Check the changes below before saving.';
			input.value = next;
			redraw();
		} );
		reset.addEventListener( 'click', () => {
			input.value = current.text;
			redraw();
		} );
		input.addEventListener( 'input', () => {
			showNew();
			refresh();
		} );
		save.addEventListener( 'click', async () => {
			save.disabled = true;
			message.textContent = 'Saving…';
			try {
				current = await post( 'bsd_save', { ref: JSON.stringify( item.ref ), value: input.value, hash: current.hash } );
				input.value = current.text;
				proposed = stored();
				entry.classList.add( 'is-saved' );
				item.change = current.change;
				undo.hidden = false;
				redraw();
				loadRecent();
				message.textContent = 'Saved.';
			} catch ( error ) {
				refresh();
				message.textContent = error.message;
			}
		} );

		panel.replaceChildren(
			...header,
			el( 'h3', {}, 'Current' ),
			original,
			el( 'h3', {}, 'New' ),
			el( 'p', { className: 'description' }, 'Click into the text to edit it. To change links or formatting, edit the HTML.' ),
			formatted,
			el( 'p', {}, el( 'label', {}, showHtml, ' Edit HTML' ) ),
			input,
			el( 'p', {}, apply, ' ', reset, ' ', save, ' ', undo ),
			message,
			el( 'h3', {}, 'Changes' ),
			changes
		);
		redraw();
	}

	// Filters the list by whether any page displays the item. Shown once a report has run.
	const filter = el(
		'select',
		{},
		el( 'option', { value: '' }, 'All items' ),
		el( 'option', { value: 'found' }, 'Found on a page' ),
		el( 'option', { value: 'orphan' }, 'Not found on any page' )
	);
	const statusFilter = el(
		'select',
		{},
		el( 'option', { value: 'publish' }, 'Published' ),
		el( 'option', { value: 'other' }, 'Not published' ),
		el( 'option', { value: '' }, 'All' )
	);
	const filterBar = el( 'p', { hidden: true }, el( 'label', {}, 'Show ', filter ), ' ', el( 'label', {}, 'Status ', statusFilter ), ' ', el( 'span', {} ) );
	function applyFilter() {
		let shown = 0;
		[ ...list.children ].forEach( ( entry ) => {
			const orphan = entry.classList.contains( 'is-orphan' );
			const published = 'publish' === entry.dataset.status;
			entry.hidden = ( 'found' === filter.value && orphan ) || ( 'orphan' === filter.value && ! orphan )
				|| ( 'publish' === statusFilter.value && ! published ) || ( 'other' === statusFilter.value && published );
			shown += entry.hidden ? 0 : 1;
		} );
		filterBar.lastChild.textContent = shown + ' of ' + list.children.length + ' shown';
	}
	filter.addEventListener( 'change', applyFilter );
	statusFilter.addEventListener( 'change', applyFilter );
	status.after( filterBar );

	const recent = document.getElementById( 'bsd-recent' );
	async function loadRecent() {
		if ( ! recent.open ) {
			return;
		}
		const note = recent.querySelector( 'p' );
		try {
			const changes = await post( 'bsd_recent' );
			recent.querySelector( 'ul' ).replaceChildren(
				...changes.map( ( change ) => {
					const button = el( 'button', { type: 'button', className: 'button' }, 'Undo' );
					button.addEventListener( 'click', async () => {
						if ( ! window.confirm( 'Undo this change to "' + change.title + '"?' ) ) {
							return;
						}
						button.disabled = true;
						try {
							await post( 'bsd_undo', { change: change.change } );
							await loadRecent();
							note.textContent = 'Undone. Select the item again, or run the review again, to see it.';
						} catch ( error ) {
							note.textContent = error.message;
							button.disabled = false;
						}
					} );
					const marked = diff( change.old, change.new ).map( ( [ type, text ] ) => ( 'same' === type ? text : el( type, {}, text ) ) );
					return el( 'li', {}, el( 'strong', {}, change.title + ' \u00b7 ' + change.field ), ' ', el( 'small', {}, change.time + ' by ' + change.user ), el( 'pre', {}, ...marked ), button );
				} )
			);
			note.textContent = changes.length ? '' : 'No changes to undo.';
		} catch ( error ) {
			note.textContent = error.message;
		}
	}
	recent.addEventListener( 'toggle', loadRecent );

	reviewButton.addEventListener( 'click', async () => {
		if ( unsaved && ! window.confirm( 'Discard your unsaved change?' ) ) {
			return;
		}
		unsaved = false;
		selected = null;
		reviewButton.disabled = true;
		app.hidden = true;
		filterBar.hidden = true;
		status.textContent = 'Searching…';
		try {
			const items = await post( 'bsd_review' );
			list.replaceChildren(
				...items.map( ( item ) => {
					const button = el(
						'button',
						{ type: 'button' },
						el( 'strong', {}, 'P' + item.priority + ' · ' + item.title ),
						el( 'small', {}, 'publish' === item.status ? item.field : item.field + ' · ' + item.status ),
						el( 'span', {}, ...highlight( item.context, item.matches ) )
					);
					const entry = el( 'li', { className: item.title.endsWith( '(not found on any page)' ) ? 'is-orphan' : '' }, button );
					entry.dataset.status = item.status;
					button.addEventListener( 'click', () => open( item, entry ) );
					return entry;
				} )
			);
			panel.replaceChildren( el( 'p', {}, 'Select an item on the left.' ) );
			status.textContent = items.length + ' items to review.';
			app.hidden = ! items.length;
			filterBar.hidden = ! items.length;
			applyFilter();
		} catch ( error ) {
			status.textContent = error.message;
		}
		reviewButton.disabled = false;
	} );

	const suggestButton = document.getElementById( 'bsd-suggest' );
	suggestButton.addEventListener( 'click', async () => {
		const note = document.getElementById( 'bsd-suggest-status' );
		const box = document.getElementById( 'bsd-suggestions' );
		suggestButton.disabled = true;
		box.replaceChildren();
		note.textContent = 'Reading both sites\u2026';
		try {
			const found = await post( 'bsd_suggest' );
			const terms = form.elements.terms;
			const listed = () => terms.value.split( '\n' ).map( ( line ) => line.split( '=>' )[ 0 ].trim() );
			found.forEach( ( { value, type } ) => {
				const button = el( 'button', { type: 'button', className: 'button', disabled: listed().includes( value ) }, type + ': ' + value );
				button.addEventListener( 'click', () => {
					terms.value = ( terms.value.trim() ? terms.value.trim() + '\n' : '' ) + value + ' => ?';
					button.disabled = true;
					remember();
				} );
				box.append( button, ' ' );
			} );
			note.textContent = found.length ? 'Replace ? with the new value where you know it.' : 'Nothing matched on both sites.';
		} catch ( error ) {
			note.textContent = error.message;
		}
		suggestButton.disabled = false;
	} );

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( unsaved ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}() );
