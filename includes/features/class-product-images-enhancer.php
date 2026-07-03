<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

class Product_Images_Enhancer {
	public static function boot() {
		add_action('wp_ajax_product_images_enhance', [__CLASS__, 'ajax_enhance']);
		add_filter('product_images_run_job', [__CLASS__, 'run_job'], 10, 4);
	}

	public static function ajax_enhance() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$id = isset($_POST['attachment_id']) ? (int) wp_unslash($_POST['attachment_id']) : 0;
		$scale = isset($_POST['scale']) ? max(2, min(4, (int) wp_unslash($_POST['scale']))) : 2;
		$res = self::process($id, $scale);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function process($attachment_id, $scale = 2, $tier = 'default') {
		$url = wp_get_attachment_url($attachment_id);
		if (!$url) return new WP_Error('product_images_no_attachment', 'attachment not found');
		$mode = Product_Images_Plugin::auth_mode();
		$payload = ['image_url' => $url, 'scale' => $scale];
		if ($mode === 'managed') {
			$res = Product_Images_Provider_Xpay_Managed::call('enhance', array_merge($payload, ['tier' => $tier]));
		} elseif ($mode === 'byo') {
			$res = Product_Images_Provider_Replicate::call('enhance', $payload, $tier);
		} else {
			return new WP_Error('product_images_no_auth', 'sign in or paste a Replicate key');
		}
		if (is_wp_error($res)) return $res;
		$out = is_array($res['output']) ? $res['output'][0] : $res['output'];
		update_post_meta($attachment_id, '_product_images_enhanced_url', esc_url_raw($out));
		update_post_meta($attachment_id, '_product_images_enhanced_at', current_time('mysql', true));
		return ['url' => $out, 'attachment_id' => $attachment_id];
	}

	public static function run_job($null, $feature, $image_id, $payload) {
		if ($feature !== 'enhance') return $null;
		return self::process($image_id, isset($payload['scale']) ? $payload['scale'] : 2, isset($payload['tier']) ? $payload['tier'] : 'default');
	}
}
