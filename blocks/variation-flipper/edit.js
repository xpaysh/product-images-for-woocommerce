/* SPDX-License-Identifier: GPL-2.0-or-later */
(function (wp) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var TextControl = wp.components.TextControl;
	wp.blocks.registerBlockType('product-images/variation-flipper', {
		edit: function (props) {
			return el('div', useBlockProps(),
				el(TextControl, {
					label: 'Product ID',
					type: 'number',
					value: props.attributes.productId,
					onChange: function (v) { props.setAttributes({ productId: parseInt(v, 10) || 0 }); }
				})
			);
		},
		save: function () { return null; }
	});
})(window.wp);
