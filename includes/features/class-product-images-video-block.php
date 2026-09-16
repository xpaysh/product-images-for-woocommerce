<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Gutenberg shoppable video block registration.
if (!defined('ABSPATH')) { exit; }

class Acpimg_Video_Block {
	public static function boot() {
		add_action('init', [__CLASS__, 'register_block']);
	}

	public static function register_block() {
		if (!function_exists('register_block_type')) return;
		register_block_type(ACPIMG_DIR . 'blocks/shoppable-video');
		register_block_type(ACPIMG_DIR . 'blocks/variation-flipper');
	}
}
