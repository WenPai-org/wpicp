/**
 * WPICP 4.0 Admin Part 03: Electronic certificate gallery, live watermark preview, and metadata dialog.
 */
( function () {
	'use strict';

	var parts = ( window.WpicpAdminParts = window.WpicpAdminParts || {} );

	function syncCertWatermarks() {
		var layers = Array.from( document.querySelectorAll( '[data-wpicp-wm-layer]' ) );
		if ( ! layers.length ) {
			return;
		}
		var cfg = parts.getCfg();
		var enabledEl = document.querySelector( 'input[type="checkbox"][name$="[cert_watermark_enabled]"]' );
		var textEl = document.querySelector( 'input[name$="[cert_watermark_text]"]' );
		var layoutEl = document.querySelector( 'input[name$="[cert_watermark_layout]"]:checked' );
		var toneEl = document.querySelector( 'input[name$="[cert_watermark_tone]"]:checked' );

		var enabled = enabledEl ? enabledEl.checked : true;
		var rawText = textEl ? textEl.value.trim() : '';
		var resolved = ( rawText || '仅供 {site_name} 官网亮照公示使用，他用无效' )
			.replace( /\{site_name\}/g, cfg.siteName || '官网' )
			.replace( /\{domain\}/g, cfg.siteDomain || 'example.com' )
			.replace( /\{date\}/g, cfg.todayDate || '' );
		var layout = layoutEl ? layoutEl.value : 'tile';
		var tone = toneEl ? toneEl.value : 'standard';

		layers.forEach( function ( el ) {
			el.hidden = ! enabled;
			el.classList.remove( 'is-center', 'is-corner', 'is-light', 'is-strong', 'is-red' );
			if ( layout === 'center' ) {
				el.classList.add( 'is-center' );
			} else if ( layout === 'corner' ) {
				el.classList.add( 'is-corner' );
			}
			if ( tone === 'light' || tone === 'strong' || tone === 'red' ) {
				el.classList.add( 'is-' + tone );
			}
			el.innerHTML = layout === 'tile'
				? '<span>' + parts.escHtml( resolved ) + '</span><span>' + parts.escHtml( resolved ) + '</span>'
				: '<span>' + parts.escHtml( resolved ) + '</span>';
		} );
	}

	function initCertCatalog() {
		var grid = document.querySelector( '[data-wpicp-cert-grid]' );
		if ( ! grid ) {
			return;
		}
		var toolbar = document.querySelector( '[data-wpicp-cert-toolbar]' );
		var filterWrap = document.querySelector( '[data-wpicp-cert-filters]' );
		var searchEl = document.querySelector( '[data-wpicp-cert-search]' );
		var activeCat = 'all';

		function applyFilter() {
			var q = searchEl ? searchEl.value.trim().toLowerCase() : '';
			var cards = Array.from( grid.querySelectorAll( '[data-wpicp-cert-card]' ) );
			cards.forEach( function ( card ) {
				var cat = card.getAttribute( 'data-cert-cat' ) || '';
				var titleInp = card.querySelector( 'input[data-subkey="title"]' );
				var numInp = card.querySelector( 'input[data-subkey="number"]' );
				var hay = ( ( titleInp ? titleInp.value : '' ) + ' ' + ( numInp ? numInp.value : '' ) + ' ' + cat ).toLowerCase();
				card.hidden = ! ( ( activeCat === 'all' || cat === activeCat ) && ( ! q || hay.indexOf( q ) !== -1 ) );
			} );
		}

		function rebuildFilters() {
			var cards = Array.from( grid.querySelectorAll( '[data-wpicp-cert-card]' ) );
			if ( toolbar ) {
				toolbar.hidden = cards.length === 0;
			}
			if ( ! filterWrap ) {
				return;
			}
			var seen = {};
			cards.forEach( function ( card ) {
				var cat = card.getAttribute( 'data-cert-cat' ) || '营业执照';
				seen[ cat ] = ( seen[ cat ] || 0 ) + 1;
			} );
			if ( activeCat !== 'all' && ! seen[ activeCat ] ) {
				activeCat = 'all';
			}
			var html = '<button type="button" class="btn btn-sm ' + ( activeCat === 'all' ? 'btn-secondary' : 'btn-ghost' ) + '" data-wpicp-cert-group="all" aria-pressed="' + ( activeCat === 'all' ? 'true' : 'false' ) + '">全部 (' + cards.length + ')</button>';
			Object.keys( seen ).forEach( function ( cat ) {
				var on = activeCat === cat;
				html += '<button type="button" class="btn btn-sm ' + ( on ? 'btn-secondary' : 'btn-ghost' ) + '" data-wpicp-cert-group="' + parts.escHtml( cat ) + '" aria-pressed="' + ( on ? 'true' : 'false' ) + '">' + parts.escHtml( cat ) + '</button>';
			} );
			filterWrap.innerHTML = html;
			applyFilter();
		}

		grid._wpicpRebuildFilters = rebuildFilters;

		if ( filterWrap ) {
			filterWrap.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( '[data-wpicp-cert-group]' );
				if ( ! btn ) {
					return;
				}
				activeCat = btn.getAttribute( 'data-wpicp-cert-group' ) || 'all';
				filterWrap.querySelectorAll( '[data-wpicp-cert-group]' ).forEach( function ( b ) {
					var on = b === btn;
					b.classList.toggle( 'btn-secondary', on );
					b.classList.toggle( 'btn-ghost', ! on );
					b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				} );
				applyFilter();
			} );
		}

		if ( searchEl ) {
			searchEl.addEventListener( 'input', applyFilter );
		}
	}

	function initCertInteractions() {
		document.addEventListener( 'click', function ( event ) {
			var t = event.target;
			if ( ! t || ! t.closest ) {
				return;
			}

			// Add electronic certificate cards via Media Library (supports multi-select batch upload).
			if ( t.closest( '[data-wpicp-add-cert]' ) ) {
				event.preventDefault();
				var certGrid = document.querySelector( '[data-wpicp-cert-grid]' );
				var addSlot = certGrid ? certGrid.querySelector( '[data-wpicp-add-cert]' ) : null;
				if ( ! certGrid || ! addSlot ) {
					return;
				}
				parts.openMediaFrame( function ( items ) {
					items.forEach( function ( att ) {
						var card = document.createElement( 'div' );
						card.className = 'wpicp-certificates__card';
						card.setAttribute( 'data-wpicp-cert-card', '1' );
						card.setAttribute( 'data-cert-cat', '营业执照' );
						card.innerHTML =
							'<input type="hidden" data-subkey="image_id" value="' + parts.escHtml( att.id ) + '">' +
							'<input type="hidden" data-subkey="type" value="营业执照">' +
							'<input type="hidden" data-subkey="number" value="">' +
							'<input type="hidden" data-subkey="expires_at" value="">' +
							'<input type="hidden" data-subkey="visible" value="1">' +
							'<div class="wpicp-certificates__stage"><img src="' + parts.escHtml( att.url ) + '" alt=""><div class="wpicp-certificates__wm-admin" data-wpicp-wm-layer aria-hidden="true"></div></div>' +
							'<div class="wpicp-certificates__meta"><span data-cert-type-out>营业执照</span><span data-cert-exp-out>长期有效</span></div>' +
							'<input type="text" data-subkey="title" value="' + parts.escHtml( att.title || '电子证照扫描件' ) + '" aria-label="证照标题">' +
							'<div class="wpicp-certificates__foot"><button type="button" class="btn btn-ghost btn-sm" data-wpicp-cert-edit>编辑信息</button><button type="button" class="btn btn-ghost btn-sm" data-wpicp-del-cert>移除</button></div>';
						certGrid.insertBefore( card, addSlot );
					} );
					parts.reindexList( certGrid, '[data-wpicp-cert-card]', 'certificates' );
					if ( typeof certGrid._wpicpRebuildFilters === 'function' ) {
						certGrid._wpicpRebuildFilters();
					}
					syncCertWatermarks();
					parts.markDirty( certGrid );
				}, true );
				return;
			}

			var delCert = t.closest( '[data-wpicp-del-cert]' );
			if ( delCert ) {
				event.preventDefault();
				var cg = delCert.closest( '[data-wpicp-cert-grid]' );
				var cc = delCert.closest( '[data-wpicp-cert-card]' );
				if ( cc ) {
					cc.remove();
				}
				parts.reindexList( cg, '[data-wpicp-cert-card]', 'certificates' );
				if ( cg && typeof cg._wpicpRebuildFilters === 'function' ) {
					cg._wpicpRebuildFilters();
				}
				parts.markDirty( cg );
				return;
			}

			// Certificate metadata native <dialog>.
			var editCert = t.closest( '[data-wpicp-cert-edit]' );
			if ( editCert ) {
				event.preventDefault();
				var dlg = document.getElementById( 'wpicp-cert-dialog' );
				var cCard = editCert.closest( '[data-wpicp-cert-card]' );
				if ( ! dlg || ! cCard ) {
					return;
				}
				dlg._wpicpCard = cCard;
				var tInp = cCard.querySelector( 'input[data-subkey="title"]' );
				var tyInp = cCard.querySelector( 'input[data-subkey="type"]' );
				var nInp = cCard.querySelector( 'input[data-subkey="number"]' );
				var eInp = cCard.querySelector( 'input[data-subkey="expires_at"]' );
				var vInp = cCard.querySelector( 'input[data-subkey="visible"]' );
				document.getElementById( 'wpicp-dlg-title' ).value = tInp ? tInp.value : '';
				document.getElementById( 'wpicp-dlg-type' ).value = tyInp && tyInp.value ? tyInp.value : '营业执照';
				document.getElementById( 'wpicp-dlg-number' ).value = nInp ? nInp.value : '';
				document.getElementById( 'wpicp-dlg-exp' ).value = eInp ? eInp.value : '';
				var visEl = document.getElementById( 'wpicp-dlg-visible' );
				if ( visEl ) {
					visEl.checked = ! vInp || vInp.value !== '0';
				}
				if ( typeof dlg.showModal === 'function' ) {
					dlg.showModal();
				}
				return;
			}

			if ( t.closest( '[data-wpicp-dlg-close]' ) ) {
				var d1 = document.getElementById( 'wpicp-cert-dialog' );
				if ( d1 && typeof d1.close === 'function' ) {
					d1.close();
				}
				return;
			}

			if ( t.closest( '[data-wpicp-dlg-pick]' ) ) {
				var dPick = document.getElementById( 'wpicp-cert-dialog' );
				var cardPick = dPick && dPick._wpicpCard;
				if ( ! cardPick ) {
					return;
				}
				parts.openMediaFrame( function ( att ) {
					var hid = cardPick.querySelector( 'input[data-subkey="image_id"]' );
					var img = cardPick.querySelector( '.wpicp-certificates__stage img' );
					if ( hid ) {
						hid.value = String( att.id );
					}
					if ( img && att.url ) {
						img.src = att.url;
					}
					parts.markDirty( cardPick );
				} );
				return;
			}

			if ( t.closest( '[data-wpicp-dlg-save]' ) ) {
				var d2 = document.getElementById( 'wpicp-cert-dialog' );
				var target = d2 && d2._wpicpCard;
				if ( target ) {
					var tVal = document.getElementById( 'wpicp-dlg-title' ).value;
					var tyVal = document.getElementById( 'wpicp-dlg-type' ).value.trim() || '营业执照';
					var nVal = document.getElementById( 'wpicp-dlg-number' ).value;
					var eVal = document.getElementById( 'wpicp-dlg-exp' ).value;
					var vEl = document.getElementById( 'wpicp-dlg-visible' );
					var vis = ! vEl || vEl.checked;
					target.setAttribute( 'data-cert-cat', tyVal );
					target.querySelector( 'input[data-subkey="title"]' ).value = tVal;
					target.querySelector( 'input[data-subkey="type"]' ).value = tyVal;
					target.querySelector( 'input[data-subkey="number"]' ).value = nVal;
					target.querySelector( 'input[data-subkey="expires_at"]' ).value = eVal;
					target.querySelector( 'input[data-subkey="visible"]' ).value = vis ? '1' : '0';
					var tyOut = target.querySelector( '[data-cert-type-out]' );
					var eOut = target.querySelector( '[data-cert-exp-out]' );
					if ( tyOut ) {
						tyOut.textContent = tyVal;
					}
					if ( eOut ) {
						eOut.textContent = eVal || '长期有效';
					}
					var hostGrid = target.closest( '[data-wpicp-cert-grid]' );
					if ( hostGrid && typeof hostGrid._wpicpRebuildFilters === 'function' ) {
						hostGrid._wpicpRebuildFilters();
					}
					parts.markDirty( target );
				}
				if ( d2 && typeof d2.close === 'function' ) {
					d2.close();
				}
				parts.toast( '已更新证照台账信息，请点击保存按钮生效。' );
			}
		} );

		document.addEventListener( 'change', function ( e ) {
			if ( e.target && e.target.name && e.target.name.indexOf( 'cert_watermark_' ) !== -1 ) {
				syncCertWatermarks();
			}
		} );
		document.addEventListener( 'input', function ( e ) {
			if ( e.target && e.target.name && e.target.name.indexOf( 'cert_watermark_text' ) !== -1 ) {
				syncCertWatermarks();
			}
		} );
	}

	parts.syncCertWatermarks = syncCertWatermarks;
	parts.initCertCatalog = initCertCatalog;
	parts.initCertInteractions = initCertInteractions;
} )();
