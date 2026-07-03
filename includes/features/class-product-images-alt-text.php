<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// AI alt text — generates and persists into the WP attachment _wp_attachment_image_alt meta.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Alt_Text {
	public static function boot() {
		add_action('wp_ajax_product_images_alt_text', [__CLASS__, 'ajax_run']);
		add_action('wp_ajax_product_images_alt_text_bulk', [__CLASS__, 'ajax_bulk']);
		add_filter('product_images_run_job', [__CLASS__, 'run_job'], 10, 4);
	}

	public static function ajax_run() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$id = isset($_POST['attachment_id']) ? (int) wp_unslash($_POST['attachment_id']) : 0;
		$res = self::process($id);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function ajax_bulk() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('manage_options')) wp_send_json_error(['error' => 'forbidden'], 403);
		$ids = self::find_missing_alt(200);
		foreach ($ids as $id) {
			Product_Images_Job_Queue::enqueue($id, 'alt_text');
		}
		wp_send_json_success(['enqueued' => count($ids)]);
	}

	public static function find_missing_alt($limit = 200) {
		global $wpdb;
		// %i identifier placeholders for both table names; prepare() inlined into
		// get_col() so PluginCheck's NotPrepared sniff can see it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col($wpdb->prepare(
			"SELECT p.ID FROM %i p
			LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = %s
			WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s
			AND (pm.meta_value IS NULL OR pm.meta_value = '')
			LIMIT %d",
			$wpdb->posts,
			$wpdb->postmeta,
			'_wp_attachment_image_alt',
			'image/%',
			(int) $limit
		));
		return array_map('intval', $ids);
	}

	public static function process($attachment_id, $tier = 'default') {
		$url = wp_get_attachment_url($attachment_id);
		if (!$url) return new WP_Error('product_images_no_attachment', 'attachment not found');
		$mode = Product_Images_Plugin::auth_mode();
		$payload = ['image_url' => $url];
		if ($mode === 'managed') {
			$res = Product_Images_Provider_Xpay_Managed::call('alt_text', array_merge($payload, ['tier' => $tier]));
		} elseif ($mode === 'byo') {
			$res = Product_Images_Provider_Replicate::call('alt_text', $payload, $tier);
		} else {
			return new WP_Error('product_images_no_auth', 'sign in or paste a Replicate key');
		}
		if (is_wp_error($res)) return $res;
		$text = is_array($res['output']) ? implode(' ', $res['output']) : (string) $res['output'];
		$text = trim(wp_strip_all_tags($text));
		if (strlen($text) > 0) {
			update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($text));
		}
		return ['alt' => $text, 'attachment_id' => $attachment_id];
	}

	public static function run_job($null, $feature, $image_id, $payload) {
		if ($feature !== 'alt_text') return $null;
		return self::process($image_id, isset($payload['tier']) ? $payload['tier'] : 'default');
	}
}
