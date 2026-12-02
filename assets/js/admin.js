/**
 * WPICP 4.0 Admin Interactions entry point.
 *
 * Boots ordered browser modules registered under `assets/js/admin-parts/`:
 * 01-core.js -> 02-badges.js -> 03-certificates.js -> 04-audit.js
 */
( function () {
	'use strict';

	var parts = window.WpicpAdminParts || {};

	if ( typeof parts.initLicenseAndBadgeEditors === 'function' ) {
		parts.initLicenseAndBadgeEditors();
	}
	if ( typeof parts.initCertInteractions === 'function' ) {
		parts.initCertInteractions();
	}
	if ( typeof parts.initAuditActions === 'function' ) {
		parts.initAuditActions();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( typeof parts.initBadgeCatalog === 'function' ) {
			parts.initBadgeCatalog();
		}
		if ( typeof parts.initCertCatalog === 'function' ) {
			parts.initCertCatalog();
		}
		if ( typeof parts.initDisplayWorkbench === 'function' ) {
			parts.initDisplayWorkbench();
		}
		if ( typeof parts.initModuleToggles === 'function' ) {
			parts.initModuleToggles();
		}
		if ( typeof parts.syncCertWatermarks === 'function' ) {
			parts.syncCertWatermarks();
		}
	} );
} )();
