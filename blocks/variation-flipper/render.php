<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }
$pid = isset($attributes['productId']) ? (int) $attributes['productId'] : 0;
if (!$pid || !function_exists('wc_get_product')) return '';
$product = wc_get_product($pid);
if (!$product) return '';
$primary = wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail');
$swap = null;
if ($product->is_type('variable')) {
	foreach ($product->get_available_variations() as $v) {
		if (!empty($v['image']['src'])) { $swap = $v['image']['src']; break; }
	}
}
if (!$swap) {
	$g = $product->get_gallery_image_ids();
	if (!empty($g)) $swap = wp_get_attachment_image_url($g[0], 'woocommerce_thumbnail');
}
?>
<a class="product-images-flipper" href="<?php echo esc_url(get_permalink($pid)); ?>" data-product-images-swap="<?php echo esc_url($swap); ?>">
	<img class="product-images-primary" src="<?php echo esc_url($primary); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" />
</a>
<?php
