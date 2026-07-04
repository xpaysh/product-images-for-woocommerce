<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// On upload of a WebP/AVIF product image, autogenerate a JPEG sibling for
// AI shopper compliance. Notice in admin shows what we did + why.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Upload_Compliance {
	public static function boot() {
		add_filter('wp_handle_upload', [__CLASS__, 'after_upload'], 10, 2);
		add_action('admin_notices', [__CLASS__, 'admin_notice']);
	}

	public static function after_upload($upload, $context) {
		if (!isset($upload['file']) || !isset($upload['type'])) return $upload;
		$type = $upload['type'];
		if (!in_array($type, ['image/webp', 'image/avif'], true)) return $upload;

		$src = $upload['file'];
		$pi = pathinfo($src);
		$dest = $pi['dirname'] . '/' . $pi['filename'] . '.jpg';
		if (file_exists($dest)) return $upload;

		$editor = wp_get_image_editor($src);
		if (is_wp_error($editor)) return $upload;
		$editor->set_quality(88);
		$saved = $editor->save($dest, 'image/jpeg');
		if (!is_wp_error($saved)) {
			$compliance = get_option('product_images_compliance_count', 0);
			update_option('product_images_compliance_count', (int) $compliance + 1, false);
		}
		return $upload;
	}

	public static function admin_notice() {
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		if (!$screen || $screen->id !== 'upload') return;
		$count = (int) get_option('product_images_compliance_count', 0);
		if ($count <= 0) return;
		echo '<div class="notice notice-info is-dismissible"><p>' .
			esc_html( sprintf(
				/* translators: %d: number of JPEG sibling images that were auto-created. */
				__('Product Images: auto-saved %d AI-shopper-compatible JPEG siblings for your WebP/AVIF uploads. ChatGPT can now render them.', 'product-images-for-woocommerce'),
				$count
			) ) .
			'</p></div>';
	}
}
