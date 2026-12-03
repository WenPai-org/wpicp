/**
 * WPICP 4.0 Native Gutenberg Dynamic Blocks:
 * - `wpicp/compliance-bar`          (replaces `[wpicp]`)
 * - `wpicp/trust-badges`            (replaces `[wpicp_badges]`)
 * - `wpicp/certificates-directory`  (replaces `[wpicp_certificates layout="directory"]`)
 * - `wpicp/filing-field`            (replaces 10+ legacy field shortcodes)
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var createBlock = wp.blocks.createBlock;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ExternalLink = wp.components.ExternalLink;
	var ServerSideRender = wp.serverSideRender;
	var manageUrl = ( window.wpicpBlocksData && window.wpicpBlocksData.manageUrl ) || '';
	var certsUrl = ( window.wpicpBlocksData && window.wpicpBlocksData.certsUrl ) || manageUrl;

	if ( window.__wpicpBlocksParts && typeof window.__wpicpBlocksParts.registerPrimaryBlocks === 'function' ) {
		window.__wpicpBlocksParts.registerPrimaryBlocks( {
			registerBlockType: registerBlockType,
			createBlock: createBlock,
			el: el,
			Fragment: Fragment,
			InspectorControls: InspectorControls,
			useBlockProps: useBlockProps,
			PanelBody: PanelBody,
			SelectControl: SelectControl,
			TextControl: TextControl,
			ToggleControl: ToggleControl,
			ExternalLink: ExternalLink,
			ServerSideRender: ServerSideRender,
			manageUrl: manageUrl,
			certsUrl: certsUrl,
		} );
	}

	/* 3. Public Certificates Directory Block */
	registerBlockType( 'wpicp/certificates-directory', {
		title: '文派证照公示合集',
		description: '生成带主体抬头、分类筛选、防盗水印与左右翻页灯箱的前台企业资质与电子证照公示合集。',
		icon: 'portfolio',
		category: 'widgets',
		keywords: [ '证照', '营业执照', '资质', '亮照', '合集', 'WPICP' ],
		supports: {
			html: false,
			align: [ 'wide', 'full' ],
		},
		transforms: {
			from: [
				{
					type: 'shortcode',
					tag: 'wpicp_certificates',
					attributes: {},
				},
			],
		},
		edit: function ( props ) {
			var attrs = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: '公示合集布局', initialOpen: true },
						el( SelectControl, {
							label: '每行证照列数',
							value: String( attrs.columns || 3 ),
							options: [
								{ label: '2 列（大图展示）', value: '2' },
								{ label: '3 列（推荐标准）', value: '3' },
								{ label: '4 列（密集多证照）', value: '4' },
							],
							onChange: function ( v ) {
								setAttributes( { columns: parseInt( v, 10 ) || 3 } );
							},
						} ),
						el( TextControl, {
							label: '仅展示指定分类（留空展示全部）',
							value: attrs.category || '',
							placeholder: '例如：营业执照 或 食品经营许可',
							onChange: function ( v ) {
								setAttributes( { category: v } );
							},
						} ),
						el( ToggleControl, {
							label: '显示主体与备案抬头',
							checked: !! attrs.showHeader,
							onChange: function ( v ) {
								setAttributes( { showHeader: v } );
							},
						} ),
						el( ToggleControl, {
							label: '显示分类筛选标签',
							checked: !! attrs.showFilters,
							onChange: function ( v ) {
								setAttributes( { showFilters: v } );
							},
						} ),
						el( ToggleControl, {
							label: '显示证照编号与有效期',
							checked: !! attrs.showMeta,
							onChange: function ( v ) {
								setAttributes( { showMeta: v } );
							},
						} ),
						el( ToggleControl, {
							label: '底部附带官方信任徽章',
							checked: !! attrs.showBadges,
							onChange: function ( v ) {
								setAttributes( { showBadges: v } );
							},
						} ),
						certsUrl ? el( ExternalLink, { href: certsUrl }, '管理电子证照与水印设置' ) : null
					)
				),
				el(
					'div',
					blockProps,
					ServerSideRender
						? el( ServerSideRender, {
								block: 'wpicp/certificates-directory',
								attributes: attrs,
						  } )
						: el( 'p', null, '文派证照公示合集预览' )
				)
			);
		},
		save: function () {
			return null;
		},
	} );

	/* 4. Single Filing Field Block (Block-First replacement for 10+ legacy field shortcodes) */
	var legacyTagMap = {
		wpicp_license: 'icp',
		wpicp_wangan: 'mps',
		wpicp_company: 'company',
		wpicp_edi: 'edi',
		wpicp_app: 'app',
		wpicp_miniapp: 'miniapp',
		wpicp_email: 'email',
		wpicp_phone: 'phone',
		wpicp_province: 'province',
		wpicp_p: 'province_abbr',
	};

	var fieldTransforms = Object.keys( legacyTagMap ).map( function ( scTag ) {
		return {
			type: 'shortcode',
			tag: scTag,
			transform: function () {
				return createBlock( 'wpicp/filing-field', { field: legacyTagMap[ scTag ] } );
			},
		};
	} );

	registerBlockType( 'wpicp/filing-field', {
		title: '文派单条备案信息',
		description: '按字段单独输出 ICP 备案号、公安网安备号、主体名称、AI/算法备案号或证照公示页链接，替代传统短代码。',
		icon: 'id-alt',
		category: 'widgets',
		keywords: [ '备案号', 'ICP', '公网安备', '主体', '短代码', 'WPICP' ],
		supports: {
			html: false,
		},
		transforms: {
			from: fieldTransforms,
		},
		edit: function ( props ) {
			var attrs = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: '备案字段设置', initialOpen: true },
						el( SelectControl, {
							label: '选择输出字段',
							value: attrs.field,
							options: [
								{ label: '工信部 ICP 备案号', value: 'icp' },
								{ label: '公安机关联网备案号（含徽标）', value: 'mps' },
								{ label: '主办单位法定全称', value: 'company' },
								{ label: '增值电信许可证（EDI）', value: 'edi' },
								{ label: '生成式 AI 服务备案号', value: 'aigc' },
								{ label: '境内互联网算法备案号', value: 'algorithm' },
								{ label: '移动应用 APP 备案号', value: 'app' },
								{ label: '小程序备案号', value: 'miniapp' },
								{ label: '举报邮箱与电话', value: 'report' },
								{ label: '不良信息举报邮箱', value: 'email' },
								{ label: '投诉与举报电话', value: 'phone' },
								{ label: '所属省份名称', value: 'province' },
								{ label: '所属省份简称', value: 'province_abbr' },
								{ label: '电子证照公示合集页链接', value: 'certificates_link' },
							],
							onChange: function ( v ) {
								setAttributes( { field: v } );
							},
						} ),
						el( TextControl, {
							label: '前缀文案（选填）',
							value: attrs.prefix || '',
							placeholder: '例如：主办单位：',
							onChange: function ( v ) {
								setAttributes( { prefix: v } );
							},
						} ),
						el( SelectControl, {
							label: '对齐方式',
							value: attrs.align,
							options: [
								{ label: '靠左对齐', value: 'left' },
								{ label: '居中对齐', value: 'center' },
							],
							onChange: function ( v ) {
								setAttributes( { align: v } );
							},
						} ),
						manageUrl ? el( ExternalLink, { href: manageUrl }, '前往文派备案维护字段' ) : null
					)
				),
				el(
					'div',
					blockProps,
					ServerSideRender
						? el( ServerSideRender, {
								block: 'wpicp/filing-field',
								attributes: attrs,
						  } )
						: el( 'p', null, '文派单条备案信息预览' )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
