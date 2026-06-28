/* SPDX-License-Identifier: GPL-2.0-or-later */
(function (wp) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	wp.blocks.registerBlockType('product-images/model-viewer', {
		edit: function (props) {
			var attrs = props.attributes;
			return el('div', useBlockProps(), [
				el(TextControl, { key: 's', label: 'GLB URL', value: attrs.src, onChange: function (v) { props.setAttributes({ src: v }); } }),
				el(TextControl, { key: 'a', label: 'Alt text', value: attrs.alt, onChange: function (v) { props.setAttributes({ alt: v }); } }),
				el(ToggleControl, { key: 'ar', label: 'Enable AR', checked: attrs.ar, onChange: function (v) { props.setAttributes({ ar: !!v }); } })
			]);
		},
		save: function () { return null; }
	});
})(window.wp);
