/**
 * Formatted view of a stored value. Only the text between tags can be changed here,
 * so block and HTML markup is saved exactly as it was.
 */
( function () {
	'use strict';

	// Even positions are text, odd positions are tags and comments.
	const tokenize = ( raw ) => raw.split( /(<!--[\s\S]*?-->|<\/?[a-zA-Z](?:"[^"]*"|'[^']*'|[^'">])*>)/ );
	const isHtml = ( raw ) => /<!--|<\/?[a-z][^>]*>|&(#\d+|#x[\da-f]+|\w+);/i.test( raw );
	const sameTags = ( a, b ) => a.length === b.length && a.every( ( token, i ) => i % 2 === 0 || token === b[ i ] );
	const encode = ( text ) => text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /\u00a0/g, '&nbsp;' );

	function decode( text ) {
		// A textarea turns codes such as &amp; into characters without running anything.
		const box = document.createElement( 'textarea' );
		box.innerHTML = text;
		return box.value;
	}

	// Only these tags are shown. Anything else is unwrapped, and these few are dropped entirely.
	const allowed = 'a abbr b blockquote br caption cite code dd div dl dt em figcaption figure h1 h2 h3 h4 h5 h6 hr i img li ol p pre q s section small span strong sub sup table tbody td tfoot th thead tr u ul'.split( ' ' );
	const dropped = 'script style iframe object embed noscript template'.split( ' ' );

	// Judged by how the browser reads the address, which ignores stray tabs and line breaks.
	function isSafeUrl( value ) {
		try {
			return [ 'http:', 'https:', 'mailto:', 'tel:' ].includes( new URL( value, 'https://example.invalid/' ).protocol );
		} catch ( error ) {
			return false;
		}
	}

	/**
	 * @param {string[]} tokens  From tokenize().
	 * @param {Function} include Whether the text token at an index gets its own element.
	 * @param {Function} fill    Fills that element.
	 */
	function render( tokens, include, fill ) {
		const html = tokens.map( ( token, i ) => ( i % 2 === 0 && include( i ) ? '\uE000' + i + '\uE001' : token ) ).join( '' );
		const source = document.createElement( 'template' );
		source.innerHTML = html;

		function copy( from, to ) {
			from.childNodes.forEach( ( node ) => {
				if ( 3 === node.nodeType ) {
					node.textContent.split( /\uE000(\d+)\uE001/ ).forEach( ( part, i ) => {
						if ( i % 2 ) {
							const span = document.createElement( 'span' );
							span.className = 'bsd-text';
							fill( span, Number( part ) );
							to.append( span );
						} else if ( part ) {
							to.append( part );
						}
					} );
					return;
				}
				const tag = 1 === node.nodeType ? node.localName : '';
				if ( ! tag || dropped.includes( tag ) ) {
					return;
				}
				if ( ! allowed.includes( tag ) ) {
					copy( node, to );
					return;
				}
				const clone = document.createElement( tag );
				[ 'href', 'src', 'alt', 'colspan', 'rowspan' ].forEach( ( name ) => {
					const value = node.getAttribute( name );
					// No script links.
					if ( value !== null && isSafeUrl( value ) ) {
						clone.setAttribute( name, value );
					}
				} );
				to.append( clone );
				copy( node, clone );
			} );
		}

		const view = document.createElement( 'div' );
		const blocks = /<(p|div|h\d|ul|ol|table|section|br|li)\b/i.test( html );
		view.className = 'bsd-view' + ( blocks ? '' : ' bsd-plain' );
		// Clicking a link while editing shouldn't leave the page.
		view.addEventListener( 'click', ( event ) => event.target.closest( 'a' ) && event.preventDefault() );
		copy( source.content, view );
		return view;
	}

	const api = { tokenize, isHtml, sameTags, encode, decode, render };
	if ( typeof module !== 'undefined' ) {
		module.exports = api;
	} else {
		window.bsdVisual = api;
	}
}() );
