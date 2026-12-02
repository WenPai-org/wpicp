/**
 * WPICP 4.0 Admin Part 04: Ad-Law scanner, access check, WordYeah sync, and module toggles.
 */
( function () {
	'use strict';

	var parts = ( window.WpicpAdminParts = window.WpicpAdminParts || {} );

	function renderScanResults( container, findings ) {
		if ( ! container ) {
			return;
		}
		var i18n = parts.getI18n();
		if ( ! findings.length ) {
			container.innerHTML = parts.noticeHtml( 'ok', i18n.doneZero || '扫描完成，未发现《广告法》极限词风险。' );
			return;
		}
		var summary = ( i18n.doneHits || '扫描完成，共发现 %d 处风险表达。' ).replace( '%d', String( findings.length ) );
		var html = '<div class="wenpai-stack">';
		html += parts.noticeHtml( 'warn', summary );
		html += '<div class="wenpai-table-wrap"><table class="tbl"><thead><tr>';
		html += '<th scope="col">来源内容</th><th scope="col">风险用语</th><th scope="col">上下文摘录</th><th scope="col">合规替代建议</th><th scope="col">操作</th>';
		html += '</tr></thead><tbody>';
		findings.forEach( function ( item ) {
			var suggestions = Array.isArray( item.suggestions ) ? item.suggestions.join( ' / ' ) : '';
			html += '<tr>';
			html += '<td><span class="t">' + parts.escHtml( item.post_title || '' ) + '</span><div class="d">' + parts.escHtml( item.post_type || '' ) + '</div></td>';
			html += '<td class="wpicp-audit__term"><span class="t">' + parts.escHtml( item.term || '' ) + '</span><div class="d">' + parts.escHtml( item.category_label || item.category || '' ) + '</div></td>';
			html += '<td class="wpicp-audit__excerpt">' + parts.highlightTerm( item.excerpt || '', item.term || '' ) + '</td>';
			html += '<td>' + parts.escHtml( suggestions ) + '</td>';
			html += '<td class="wpicp-audit__actions"><div class="wenpai-row">';
			if ( item.edit_url ) {
				html += '<a class="btn btn-sm btn-ghost" href="' + parts.escHtml( item.edit_url ) + '" target="_blank" rel="noopener noreferrer">' + parts.escHtml( i18n.editPost || '直达编辑' ) + '</a>';
			}
			html += '<button type="button" class="btn btn-sm btn-ghost" data-wpicp-allowlist-add="' + parts.escHtml( item.term || '' ) + '">' + parts.escHtml( i18n.addAllowlist || '加入白名单' ) + '</button>';
			html += '</div></td></tr>';
		} );
		html += '</tbody></table></div></div>';
		container.innerHTML = html;
	}

	function setProgress( progressWrap, pct ) {
		if ( ! progressWrap ) {
			return;
		}
		var bar = progressWrap.querySelector( '.progress[role="progressbar"]' ) || progressWrap.querySelector( '.progress' );
		var fill = progressWrap.querySelector( '.progress i' );
		var meta = progressWrap.querySelector( '.progress-wrap .meta' );
		if ( bar ) {
			bar.setAttribute( 'aria-valuenow', String( pct ) );
		}
		if ( fill ) {
			fill.style.width = pct + '%';
		}
		if ( meta ) {
			meta.textContent = pct + '%';
		}
	}

	async function runFullSiteScan() {
		var cfg = parts.getCfg();
		var i18n = parts.getI18n();
		if ( ! cfg.restScanSiteUrl ) {
			return;
		}
		var scope = document.querySelector( '[data-wpicp-scanner]' ) || document;
		var progressWrap = scope.querySelector( '[data-wpicp-scan-progress]' );
		var resultsWrap = scope.querySelector( '[data-wpicp-scan-results]' );
		var buttons = document.querySelectorAll( '[data-wpicp-scan-start]' );

		buttons.forEach( function ( btn ) {
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
		} );
		if ( progressWrap ) {
			progressWrap.hidden = false;
			setProgress( progressWrap, 0 );
		}
		if ( resultsWrap ) {
			resultsWrap.innerHTML = '<p class="meta">' + parts.escHtml( i18n.scanning || '正在扫描站点内容…' ) + '</p>';
		}

		var page = 1;
		var totalPages = 1;
		var allFindings = [];
		try {
			while ( page <= totalPages ) {
				var res = await window.fetch( cfg.restScanSiteUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.restNonce || '',
					},
					body: JSON.stringify( { page: page, per_page: 20, accumulated_hits: allFindings.length } ),
				} );
				if ( ! res.ok ) {
					throw new Error( 'HTTP ' + res.status );
				}
				var data = await res.json();
				totalPages = Math.max( 1, parseInt( data.total_pages || 1, 10 ) );
				if ( Array.isArray( data.items ) ) {
					allFindings = allFindings.concat( data.items );
				}
				setProgress( progressWrap, Math.min( 100, Math.round( ( page / totalPages ) * 100 ) ) );
				page += 1;
			}
			if ( progressWrap ) {
				progressWrap.hidden = true;
			}
			renderScanResults( resultsWrap, allFindings );
			var hitStat = document.querySelector( '[data-wenpai-stat-hub="wpicp-adlaw-drawer"] .wenpai-statbar__item:last-child dd' );
			if ( hitStat ) {
				hitStat.innerHTML = String( allFindings.length ) + ' <small>处风险</small>';
			}
		} catch ( err ) {
			if ( progressWrap ) {
				progressWrap.hidden = true;
			}
			if ( resultsWrap ) {
				resultsWrap.innerHTML = parts.noticeHtml( 'bad', i18n.failed || '巡检请求未完成，请稍后重试。' );
			}
		} finally {
			buttons.forEach( function ( btn ) {
				btn.disabled = false;
				btn.removeAttribute( 'aria-busy' );
			} );
		}
	}

	async function addTermToAllowlist( button ) {
		var cfg = parts.getCfg();
		var i18n = parts.getI18n();
		var term = button.getAttribute( 'data-wpicp-allowlist-add' );
		if ( ! term || ! cfg.restAllowlistUrl ) {
			return;
		}
		button.disabled = true;
		try {
			var res = await window.fetch( cfg.restAllowlistUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
				body: JSON.stringify( { term: term } ),
			} );
			if ( res.ok ) {
				button.textContent = i18n.addedAllow || '已加入白名单';
				parts.toast( ( i18n.addedAllow || '已加入白名单' ) + '：' + term );
			} else {
				button.disabled = false;
			}
		} catch ( e ) {
			button.disabled = false;
		}
	}

	async function runAccessCheck( button ) {
		var cfg = parts.getCfg();
		var i18n = parts.getI18n();
		if ( ! cfg.restAccessCheckUrl ) {
			return;
		}
		var orig = button.textContent;
		button.disabled = true;
		button.textContent = i18n.checking || '检测中…';
		try {
			var res = await window.fetch( cfg.restAccessCheckUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
			} );
			if ( res.ok ) {
				parts.toast( '首页备案与接入商体检完成，正在刷新结果…' );
				window.setTimeout( function () {
					window.location.reload();
				}, 500 );
				return;
			}
			parts.toast( '检测请求失败，请稍后重试。' );
		} catch ( e ) {
			parts.toast( '检测请求异常，请检查网络连接。' );
		}
		button.disabled = false;
		button.textContent = orig;
	}

	async function syncWordYeah( button ) {
		var cfg = parts.getCfg();
		var i18n = parts.getI18n();
		if ( ! cfg.restWordYeahSyncUrl ) {
			return;
		}
		var orig = button.textContent;
		button.disabled = true;
		button.textContent = i18n.syncing || '同步中…';
		try {
			var res = await window.fetch( cfg.restWordYeahSyncUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
			} );
			var data = res.ok ? await res.json() : null;
			parts.toast( ( data && data.message ) || '已完成远程词库检查。' );
			if ( data && data.ok && data.status === 'updated' ) {
				window.setTimeout( function () {
					window.location.reload();
				}, 700 );
				return;
			}
		} catch ( e ) {
			parts.toast( '暂无法连接 api.wpcy.com，已保持内置词库。' );
		}
		button.disabled = false;
		button.textContent = orig;
	}

	function initAuditActions() {
		document.addEventListener( 'click', function ( event ) {
			var t = event.target;
			if ( ! t || ! t.closest ) {
				return;
			}
			if ( t.closest( '[data-wpicp-scan-start]' ) ) {
				event.preventDefault();
				runFullSiteScan();
				return;
			}
			var allowBtn = t.closest( '[data-wpicp-allowlist-add]' );
			if ( allowBtn ) {
				event.preventDefault();
				addTermToAllowlist( allowBtn );
				return;
			}
			var accessBtn = t.closest( '[data-wpicp-run-access-check]' );
			if ( accessBtn ) {
				event.preventDefault();
				runAccessCheck( accessBtn );
				return;
			}
			var wyBtn = t.closest( '[data-wpicp-sync-wordyeah]' );
			if ( wyBtn ) {
				event.preventDefault();
				syncWordYeah( wyBtn );
			}
		} );
	}

	function initModuleToggles() {
		function submitModuleToggle( modKey, enabled, label, triggerEl ) {
			var cfg = parts.getCfg();
			if ( ! cfg.restModulesUrl ) {
				parts.toast( '当前离线预览不可保存模块开关。' );
				return;
			}
			if ( triggerEl ) {
				triggerEl.disabled = true;
			}
			fetch( cfg.restModulesUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.restNonce || '',
				},
				body: JSON.stringify( {
					module: modKey,
					enabled: !! enabled,
					network: !! cfg.isNetwork,
				} ),
			} )
				.then( function ( r ) {
					if ( ! r.ok ) {
						throw new Error( 'HTTP ' + r.status );
					}
					return r.json();
				} )
				.then( function () {
					var name = label || modKey;
					parts.toast( ( enabled ? '已开启「' : '已关闭「' ) + name + '」，正在更新顶栏…' );
					window.setTimeout( function () {
						window.location.reload();
					}, 180 );
				} )
				.catch( function () {
					if ( triggerEl ) {
						triggerEl.disabled = false;
						if ( triggerEl.type === 'checkbox' ) {
							triggerEl.checked = ! enabled;
						}
					}
					parts.toast( '模块开关保存失败，请刷新页面后重试。' );
				} );
		}

		document.addEventListener( 'change', function ( e ) {
			var wrap = e.target && e.target.closest ? e.target.closest( '[data-wpicp-module-toggle]' ) : null;
			if ( ! wrap || e.target.type !== 'checkbox' ) {
				return;
			}
			var modKey = wrap.getAttribute( 'data-wpicp-module-toggle' ) || '';
			var label = wrap.getAttribute( 'data-wpicp-module-label' ) || '';
			if ( modKey ) {
				submitModuleToggle( modKey, e.target.checked, label, e.target );
			}
		} );

		document.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest ? e.target.closest( '[data-wpicp-module-enable]' ) : null;
			if ( ! btn ) {
				return;
			}
			e.preventDefault();
			var modKey = btn.getAttribute( 'data-wpicp-module-enable' ) || '';
			if ( modKey ) {
				submitModuleToggle( modKey, true, ( btn.textContent || '' ).trim(), btn );
			}
		} );
	}

	parts.initAuditActions = initAuditActions;
	parts.initModuleToggles = initModuleToggles;
} )();
