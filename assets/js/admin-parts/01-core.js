/**
 * WPICP 4.0 Admin Part 01: Core shared helpers, media frame picker, and list reindexer.
 */
( function () {
	'use strict';

	var parts = ( window.WpicpAdminParts = window.WpicpAdminParts || {} );

	var NOTICE_ICONS = {
		ok: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 12.5 11.2 14.7 15.5 9.8M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
		warn: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 4.8 2.8 18a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3L13.7 4.8a2 2 0 0 0-3.4 0Z"/></svg>',
		bad: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 9 9 15m0-6 6 6M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
	};

	function getCfg() {
		return window.wpicpAdminData || {};
	}

	function getI18n() {
		var cfg = getCfg();
		return cfg.i18n || {};
	}

	function escHtml( str ) {
		var div = document.createElement( 'div' );
		div.textContent = String( str == null ? '' : str );
		return div.innerHTML;
	}

	function toast( msg ) {
		if ( typeof window.wenpaiToast === 'function' ) {
			window.wenpaiToast( msg );
		}
	}

	function markDirty( el ) {
		var form = el && el.closest ? el.closest( 'form' ) : document.querySelector( '.wenpai-app form' );
		if ( form ) {
			form.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	function noticeHtml( level, text ) {
		var cls = level === 'ok' || level === 'warn' || level === 'bad' ? 'notice ' + level : 'notice';
		var role = level === 'bad' ? 'alert' : 'status';
		var icon = NOTICE_ICONS[ level ] || NOTICE_ICONS.warn;
		return '<div class="' + cls + '" role="' + role + '">' + icon + '<span>' + escHtml( text ) + '</span></div>';
	}

	function highlightTerm( excerpt, term ) {
		var safeExcerpt = escHtml( excerpt );
		var safeTerm = escHtml( term );
		if ( ! safeTerm ) {
			return safeExcerpt;
		}
		return safeExcerpt.split( safeTerm ).join( '<mark class="wpicp-audit__mark">' + safeTerm + '</mark>' );
	}

	function openMediaFrame( callback, multiple ) {
		if ( ! window.wp || ! window.wp.media ) {
			toast( '媒体库脚本未就绪，请刷新重试。' );
			return;
		}
		var i18n = getI18n();
		var frame = window.wp.media( {
			title: i18n.pickMedia || '选择媒体图片',
			multiple: !! multiple,
			library: { type: 'image' },
			button: { text: i18n.useMedia || '使用此图片' },
		} );
		frame.on( 'select', function () {
			var selection = frame.state().get( 'selection' );
			if ( multiple ) {
				var items = [];
				selection.each( function ( model ) {
					var data = typeof model.toJSON === 'function' ? model.toJSON() : model;
					var url = ( data.sizes && data.sizes.medium && data.sizes.medium.url ) || ( data.sizes && data.sizes.thumbnail && data.sizes.thumbnail.url ) || data.url || '';
					items.push( { id: data.id || 0, url: url, title: data.title || '' } );
				} );
				if ( items.length ) {
					callback( items );
				}
				return;
			}
			var first = selection.first();
			if ( ! first ) {
				return;
			}
			var data = typeof first.toJSON === 'function' ? first.toJSON() : first;
			var url = ( data.sizes && data.sizes.medium && data.sizes.medium.url ) || ( data.sizes && data.sizes.thumbnail && data.sizes.thumbnail.url ) || data.url || '';
			callback( { id: data.id || 0, url: url, title: data.title || '' } );
		} );
		frame.open();
	}

	function reindexList( container, rowSelector, fieldName ) {
		if ( ! container ) {
			return;
		}
		var opt = container.getAttribute( 'data-option' ) || 'wpicp_settings';
		var rows = container.querySelectorAll( rowSelector );
		rows.forEach( function ( row, idx ) {
			row.setAttribute( 'data-index', String( idx ) );
			row.querySelectorAll( '[data-subkey]' ).forEach( function ( inp ) {
				var key = inp.getAttribute( 'data-subkey' );
				inp.setAttribute( 'name', opt + '[' + fieldName + '][' + idx + '][' + key + ']' );
			} );
		} );
	}

	parts.getCfg = getCfg;
	parts.getI18n = getI18n;
	parts.escHtml = escHtml;
	parts.toast = toast;
	parts.markDirty = markDirty;
	parts.noticeHtml = noticeHtml;
	parts.highlightTerm = highlightTerm;
	parts.openMediaFrame = openMediaFrame;
	parts.reindexList = reindexList;
} )();
