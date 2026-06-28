<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Gutenberg shoppable video block registration.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Video_Block {
	public static function boot() {
		add_action('init', [__CLASS__, 'register_block']);
	}

	public static function register_block() {
		if (!function_exists('register_block_type')) return;
		register_block_type(PRODUCT_IMAGES_DIR . 'blocks/shoppable-video');
		register_block_type(PRODUCT_IMAGES_DIR . 'blocks/variation-flipper');
		// model-viewer is opt-in (PRD §3 #12) — only register when enabled.
		$opts = get_option('product_images_settings', []);
		if (!empty($opts['enable_model_viewer'])) {
			register_block_type(PRODUCT_IMAGES_DIR . 'blocks/model-viewer');
		}
	}
}
