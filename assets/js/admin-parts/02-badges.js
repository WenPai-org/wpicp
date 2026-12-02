/**
 * WPICP 4.0 Admin Part 02: Preset badges catalog, display preview workbench, and license/badge editors.
 */
( function () {
	'use strict';

	var parts = ( window.WpicpAdminParts = window.WpicpAdminParts || {} );

	/* 1. Preset badges 3-column grid */
	function initBadgeCatalog() {
		var grid = document.querySelector( '[data-wpicp-badge-grid]' );
		if ( ! grid ) {
			return;
		}
		var cards = Array.from( grid.querySelectorAll( '.wpicp-badges__card' ) );
		var countEl = document.querySelector( '[data-wpicp-badge-count]' );
		var searchEl = document.querySelector( '[data-wpicp-badge-search]' );
		var groupBtns = Array.from( document.querySelectorAll( '[data-wpicp-badge-group]' ) );
		var currentGroup = 'all';

		function updateCount() {
			var selected = cards.filter( function ( c ) {
				var inp = c.querySelector( 'input[type="checkbox"]' );
				var checked = !! ( inp && inp.checked );
				c.classList.toggle( 'is-selected', checked );
				return checked;
			} ).length;
			if ( countEl ) {
				countEl.textContent = '已选 ' + selected + ' / ' + cards.length;
			}
		}

		function applyFilter() {
			var q = searchEl ? searchEl.value.trim().toLowerCase() : '';
			cards.forEach( function ( c ) {
				var grp = c.getAttribute( 'data-group' ) || '';
				var text = ( c.textContent || '' ).toLowerCase();
				c.hidden = ! ( ( currentGroup === 'all' || grp === currentGroup ) && ( ! q || text.indexOf( q ) !== -1 ) );
			} );
		}

		cards.forEach( function ( c ) {
			var inp = c.querySelector( 'input[type="checkbox"]' );
			if ( inp ) {
				inp.addEventListener( 'change', updateCount );
			}
		} );

		groupBtns.forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				currentGroup = btn.getAttribute( 'data-wpicp-badge-group' ) || 'all';
				groupBtns.forEach( function ( b ) {
					var active = b === btn;
					b.classList.toggle( 'btn-secondary', active );
					b.classList.toggle( 'btn-ghost', ! active );
					b.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
				} );
				applyFilter();
			} );
		} );

		if ( searchEl ) {
			searchEl.addEventListener( 'input', applyFilter );
		}

		document.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-wpicp-badge-all]' ) ) {
				cards.forEach( function ( c ) {
					if ( ! c.hidden ) {
						var inp = c.querySelector( 'input[type="checkbox"]' );
						if ( inp ) {
							inp.checked = true;
						}
					}
				} );
				updateCount();
				parts.markDirty( grid );
			}
			if ( e.target.closest( '[data-wpicp-badge-clear]' ) ) {
				cards.forEach( function ( c ) {
					var inp = c.querySelector( 'input[type="checkbox"]' );
					if ( inp ) {
						inp.checked = false;
					}
				} );
				updateCount();
				parts.markDirty( grid );
			}
		} );

		updateCount();
	}

	/* 2. Display workbench live reactivity */
	function initDisplayWorkbench() {
		var stage = document.querySelector( '[data-wpicp-preview-stage]' );
		if ( ! stage ) {
			return;
		}

		function syncPreview() {
			var styleInput = document.querySelector( 'input[name$="[footer_style]"]:checked' );
			var alignInput = document.querySelector( 'input[name$="[footer_align]"]:checked' );
			var sepInput = document.querySelector( 'input[name$="[footer_separator]"]:checked' );
			var style = styleInput ? styleInput.value : 'standard';
			var align = alignInput ? alignInput.value : 'center';
			var sep = sepInput ? sepInput.value : '|';

			stage.querySelectorAll( '[data-wpicp-bar-variant]' ).forEach( function ( el ) {
				el.hidden = el.getAttribute( 'data-wpicp-bar-variant' ) !== style;
			} );
			stage.querySelectorAll( '.wpicp-bar' ).forEach( function ( bar ) {
				bar.classList.remove( 'wpicp-bar--align-center', 'wpicp-bar--align-left', 'wpicp-bar--align-between' );
				bar.classList.add( 'wpicp-bar--align-' + align );
				bar.querySelectorAll( '.wpicp-bar__sep' ).forEach( function ( s ) {
					s.textContent = sep === 'space' ? '' : sep;
				} );
			} );
		}

		document.addEventListener( 'click', function ( e ) {
			var bgBtn = e.target.closest( '[data-wpicp-stage-bg]' );
			if ( bgBtn ) {
				var mode = bgBtn.getAttribute( 'data-wpicp-stage-bg' );
				stage.classList.toggle( 'is-dark', mode === 'dark' );
				document.querySelectorAll( '[data-wpicp-stage-bg]' ).forEach( function ( b ) {
					var active = b === bgBtn;
					b.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
					b.classList.toggle( 'btn-secondary', active );
					b.classList.toggle( 'btn-ghost', ! active );
				} );
			}
		} );

		document.addEventListener( 'change', function ( e ) {
			if ( e.target && e.target.name && ( e.target.name.indexOf( '[footer_style]' ) !== -1 || e.target.name.indexOf( '[footer_align]' ) !== -1 || e.target.name.indexOf( '[footer_separator]' ) !== -1 ) ) {
				syncPreview();
			}
		} );
	}

	/* 3. Custom license & custom badge compact row editors */
	function initLicenseAndBadgeEditors() {
		document.addEventListener( 'click', function ( event ) {
			var t = event.target;
			if ( ! t || ! t.closest ) {
				return;
			}

			// Add custom license compact table row.
			if ( t.closest( '[data-wpicp-add-license]' ) ) {
				event.preventDefault();
				var licBox = document.querySelector( '[data-wpicp-license-rows]' );
				if ( ! licBox ) {
					return;
				}
				var licEmpty = document.querySelector( '[data-wpicp-license-empty]' );
				if ( licEmpty ) {
					licEmpty.hidden = true;
				}
				var licHead = licBox.querySelector( '.wpicp-editor__head' );
				if ( licHead ) {
					licHead.hidden = false;
				}
				var row = document.createElement( 'div' );
				row.className = 'wpicp-editor__row';
				row.innerHTML =
					'<input type="text" data-subkey="label" placeholder="网络文化经营许可证" aria-label="证照名称">' +
					'<input type="text" data-subkey="number" placeholder="粤网文〔2025〕0001-001号" aria-label="许可证编号">' +
					'<input type="url" data-subkey="url" placeholder="https://" aria-label="查验链接">' +
					'<div class="wpicp-editor__acts"><button type="button" class="btn btn-ghost btn-sm" data-wpicp-del-license>移除</button></div>';
				licBox.appendChild( row );
				parts.reindexList( licBox, '.wpicp-editor__row', 'custom_licenses' );
				parts.markDirty( licBox );
				return;
			}

			var delLic = t.closest( '[data-wpicp-del-license]' );
			if ( delLic ) {
				event.preventDefault();
				var lb = delLic.closest( '[data-wpicp-license-rows]' );
				var lr = delLic.closest( '.wpicp-editor__row' );
				if ( lr ) {
					lr.remove();
				}
				parts.reindexList( lb, '.wpicp-editor__row', 'custom_licenses' );
				parts.markDirty( lb );
				return;
			}

			// Add custom badge compact media row.
			if ( t.closest( '[data-wpicp-add-badge]' ) ) {
				event.preventDefault();
				var badgeBox = document.querySelector( '[data-wpicp-custom-badges]' );
				if ( ! badgeBox ) {
					return;
				}
				var bEmpty = document.querySelector( '[data-wpicp-badges-empty]' );
				if ( bEmpty ) {
					bEmpty.hidden = true;
				}
				var bHead = badgeBox.querySelector( '.wpicp-editor__media-head' );
				if ( bHead ) {
					bHead.hidden = false;
				}
				var brow = document.createElement( 'div' );
				brow.className = 'wpicp-editor__media-row';
				brow.innerHTML =
					'<input type="hidden" data-subkey="image_id" value="0">' +
					'<button type="button" class="wpicp-editor__thumb" data-wpicp-pick-badge-img aria-label="选择徽章图片">选择图片</button>' +
					'<input type="text" data-subkey="title" placeholder="如：ISO 27001 信息安全认证" aria-label="徽章名称">' +
					'<input type="url" data-subkey="url" placeholder="https://" aria-label="核验跳转链接">' +
					'<div class="wpicp-editor__acts"><button type="button" class="btn btn-ghost btn-sm" data-wpicp-pick-badge-img>更换</button><button type="button" class="btn btn-ghost btn-sm" data-wpicp-del-badge>移除</button></div>';
				badgeBox.appendChild( brow );
				parts.reindexList( badgeBox, '.wpicp-editor__media-row', 'badges' );
				parts.markDirty( badgeBox );
				return;
			}

			var pickBadge = t.closest( '[data-wpicp-pick-badge-img]' );
			if ( pickBadge ) {
				event.preventDefault();
				var mrow = pickBadge.closest( '.wpicp-editor__media-row' );
				if ( ! mrow ) {
					return;
				}
				parts.openMediaFrame( function ( att ) {
					var hid = mrow.querySelector( 'input[data-subkey="image_id"]' );
					var thumb = mrow.querySelector( '.wpicp-editor__thumb' );
					var titleInp = mrow.querySelector( 'input[data-subkey="title"]' );
					if ( hid ) {
						hid.value = String( att.id );
					}
					if ( thumb && att.url ) {
						thumb.classList.add( 'has-img' );
						thumb.innerHTML = '<img src="' + parts.escHtml( att.url ) + '" alt="">';
					}
					if ( titleInp && ! titleInp.value && att.title ) {
						titleInp.value = att.title;
					}
					parts.markDirty( mrow );
				} );
				return;
			}

			var delBadge = t.closest( '[data-wpicp-del-badge]' );
			if ( delBadge ) {
				event.preventDefault();
				var bb = delBadge.closest( '[data-wpicp-custom-badges]' );
				var br = delBadge.closest( '.wpicp-editor__media-row' );
				if ( br ) {
					br.remove();
				}
				parts.reindexList( bb, '.wpicp-editor__media-row', 'badges' );
				parts.markDirty( bb );
			}
		} );
	}

	parts.initBadgeCatalog = initBadgeCatalog;
	parts.initDisplayWorkbench = initDisplayWorkbench;
	parts.initLicenseAndBadgeEditors = initLicenseAndBadgeEditors;
} )();
