<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Local Tesseract OCR via shell_exec when available. Free, no Replicate
// units consumed. Surfaces detected in-image text into Product schema for
// Rufus + AI search ranking.
if (!defined('ABSPATH')) { exit; }

class Product_Images_OCR {
	public static function boot() {
		add_action('wp_ajax_product_images_ocr', [__CLASS__, 'ajax_run']);
	}

	public static function ajax_run() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$id = isset($_POST['attachment_id']) ? (int) $_POST['attachment_id'] : 0;
		$res = self::process($id);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function tesseract_available() {
		if (!function_exists('shell_exec')) return false;
		$which = @shell_exec('command -v tesseract 2>/dev/null');
		return $which && trim($which);
	}

	public static function process($attachment_id) {
		if (!self::tesseract_available()) return new WP_Error('product_images_no_tesseract', 'tesseract not available on host');
		$path = get_attached_file($attachment_id);
		if (!$path || !file_exists($path)) return new WP_Error('product_images_no_attachment', 'attachment not found');
		$out = @shell_exec('tesseract ' . escapeshellarg($path) . ' - 2>/dev/null');
		if (!$out) return new WP_Error('product_images_ocr_empty', 'ocr returned empty');
		$text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($out)));
		if ($text !== '') {
			update_post_meta($attachment_id, '_product_images_ocr_text', sanitize_text_field($text));
		}
		return ['text' => $text, 'attachment_id' => $attachment_id];
	}
}
