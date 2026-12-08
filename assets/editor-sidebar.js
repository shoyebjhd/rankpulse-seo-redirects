(function (wp) {
	'use strict';
	if (!wp || !wp.plugins || !wp.element || !wp.components || !wp.data) {
		return;
	}
	var el = wp.element.createElement;
	var registerPlugin = wp.plugins.registerPlugin;
	var PluginDocumentSettingPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	if (!PluginDocumentSettingPanel) {
		return;
	}
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;

	function EositeRankflowSidebar() {
		var data = useSelect(function (select) {
			var ed = select('core/editor');
			if (!ed) {
				return { title: '', link: '', meta: {} };
			}
			return {
				title: ed.getEditedPostAttribute('title') || '',
				link: ed.getPermalink() || '',
				meta: ed.getEditedPostAttribute('meta') || {}
			};
		}, []);

		var editPost = useDispatch('core/editor').editPost;
		var meta = data.meta || {};
		var seoTitle = meta._eosite_rflow_meta_title || '';
		var seoDesc = meta._eosite_rflow_meta_desc || '';
		var focusKw = meta._eosite_rflow_focus_kw || '';
		var noindex = meta._eosite_rflow_noindex === '1';

		var activeTitle = seoTitle || data.title || 'Post Title Preview';
		var titlePx = Math.round(activeTitle.length * 9);
		var descPx = Math.round(seoDesc.length * 6);
		var titleColor = titlePx > 600 ? '#dc2626' : (titlePx >= 320 ? '#059669' : '#d97706');
		var descColor = descPx > 960 ? '#dc2626' : (descPx >= 680 ? '#059669' : '#d97706');
		var kwInTitle = focusKw && activeTitle.toLowerCase().indexOf(focusKw.toLowerCase()) !== -1;

		function updateMeta(key, val) {
			var next = {};
			next[key] = val;
			editPost({ meta: next });
		}

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'eosite-rflow-seo-panel',
				title: 'EOSITE RankFlow SEO',
				icon: 'chart-line'
			},
			el(
				'div',
				{
					style: {
						padding: '10px 12px',
						background: '#f8fafc',
						border: '1px solid #e2e8f0',
						borderRadius: '8px',
						marginBottom: '12px'
					}
				},
				el('div', { style: { fontSize: '11px', color: '#475569', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }, data.link || 'https://example.com/post/'),
				el('div', { style: { fontSize: '15px', fontWeight: '600', color: '#1a0dab', margin: '3px 0' } }, activeTitle.slice(0, 65)),
				el('div', { style: { fontSize: '12px', color: '#475569', lineHeight: '1.4' } }, (seoDesc || 'Enter a compelling 140-158 character meta description for higher SERP CTR.').slice(0, 160))
			),
			el(TextControl, {
				label: 'SEO Title (' + titlePx + 'px / 600px)',
				value: seoTitle,
				onChange: function (v) { updateMeta('_eosite_rflow_meta_title', v); },
				help: el('span', { style: { color: titleColor, fontWeight: '600' } }, titlePx <= 600 ? 'Fits desktop SERP cleanly.' : 'Exceeds 600px — may truncate in Google.')
			}),
			el(TextareaControl, {
				label: 'Meta Description (' + descPx + 'px / 960px)',
				value: seoDesc,
				rows: 3,
				onChange: function (v) { updateMeta('_eosite_rflow_meta_desc', v); },
				help: el('span', { style: { color: descColor, fontWeight: '600' } }, descPx <= 960 ? 'Within optimal SERP pixel window.' : 'Exceeds 960px — consider trimming.')
			}),
			el(TextControl, {
				label: 'Focus Keyword',
				value: focusKw,
				onChange: function (v) { updateMeta('_eosite_rflow_focus_kw', v); },
				help: focusKw ? (kwInTitle ? 'Focus keyword detected in SEO Title.' : 'Tip: include focus keyword in your SEO Title.') : 'Optional target keyword check.'
			}),
			el(ToggleControl, {
				label: 'Noindex this page',
				checked: noindex,
				onChange: function (v) { updateMeta('_eosite_rflow_noindex', v ? '1' : ''); }
			})
		);
	}

	registerPlugin('eosite-rflow-seo-sidebar', {
		render: EositeRankflowSidebar
	});
})(window.wp);
