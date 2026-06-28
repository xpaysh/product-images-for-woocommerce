/* SPDX-License-Identifier: GPL-2.0-or-later */
(function (wp) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var TextControl = wp.components.TextControl;
	wp.blocks.registerBlockType('product-images/shoppable-video', {
		edit: function (props) {
			var attrs = props.attributes;
			return el('div', useBlockProps(), [
				el('h3', { key: 'h' }, 'Shoppable Video'),
				el(TextControl, {
					key: 'v',
					label: 'Video URL',
					value: attrs.videoUrl,
					onChange: function (v) { props.setAttributes({ videoUrl: v }); }
				}),
				el(TextControl, {
					key: 'p',
					label: 'Poster image URL',
					value: attrs.posterUrl,
					onChange: function (v) { props.setAttributes({ posterUrl: v }); }
				}),
				el(TextControl, {
					key: 'pid',
					label: 'Product ID',
					type: 'number',
					value: attrs.productId,
					onChange: function (v) { props.setAttributes({ productId: parseInt(v, 10) || 0 }); }
				}),
				el(TextControl, {
					key: 'lbl',
					label: 'Overlay label',
					value: attrs.overlayLabel,
					onChange: function (v) { props.setAttributes({ overlayLabel: v }); }
				})
			]);
		},
		save: function () { return null; }
	});
})(window.wp);
