<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }
$video = isset($attributes['videoUrl']) ? esc_url($attributes['videoUrl']) : '';
$poster = isset($attributes['posterUrl']) ? esc_url($attributes['posterUrl']) : '';
$product_id = isset($attributes['productId']) ? (int) $attributes['productId'] : 0;
$label = isset($attributes['overlayLabel']) ? esc_html($attributes['overlayLabel']) : 'Add to cart';
if (!$video) return '';
$add_url = $product_id ? esc_url(add_query_arg('add-to-cart', $product_id, wc_get_cart_url())) : '#';
?>
<div class="product-images-shoppable-video">
	<video controls playsinline preload="metadata" poster="<?php echo esc_url($poster); ?>">
		<source src="<?php echo esc_url($video); ?>" />
	</video>
	<?php if ($product_id): ?>
		<a class="product-images-shoppable-cta" href="<?php echo esc_url($add_url); ?>"><?php echo esc_html($label); ?></a>
	<?php endif; ?>
</div>
<?php
