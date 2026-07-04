<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Per-product meta box: live audit score + findings on the Edit Product screen.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Audit_Meta_Box {
	public static function boot() {
		add_action('add_meta_boxes', [__CLASS__, 'register']);
	}

	public static function register() {
		add_meta_box(
			'product-images-audit',
			__('AI Shopper Image Audit', 'product-images-for-woocommerce'),
			[__CLASS__, 'render'],
			'product',
			'side',
			'high'
		);
	}

	public static function render($post) {
		$audit = Product_Images_Audit::audit_product($post->ID);
		if (isset($audit['error'])) {
			echo '<p>' . esc_html($audit['error']) . '</p>';
			return;
		}
		$score = (int) $audit['score'];
		$class = $score >= 80 ? 'product-images-score-ok' : ($score >= 60 ? 'product-images-score-warn' : 'product-images-score-bad');
		echo '<div class="product-images-score ' . esc_attr($class) . '">' . esc_html($score) . ' / 100</div>';
		if (empty($audit['findings'])) {
			echo '<p>' . esc_html__('No issues — your images are AI-shopper ready.', 'product-images-for-woocommerce') . '</p>';
		} else {
			echo '<ul class="product-images-findings">';
			foreach ($audit['findings'] as $f) {
				echo '<li><strong>' . esc_html($f['channel']) . '</strong> — ' . esc_html($f['msg']) . '</li>';
			}
			echo '</ul>';
		}
	}
}
