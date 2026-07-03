<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

class Product_Images_Scene_Gen {
	public static function boot() {
		add_action('wp_ajax_product_images_scene_gen', [__CLASS__, 'ajax_generate']);
		add_filter('product_images_run_job', [__CLASS__, 'run_job'], 10, 4);
	}

	public static function ajax_generate() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$prompt = isset($_POST['prompt']) ? sanitize_textarea_field(wp_unslash($_POST['prompt'])) : '';
		$attachment_id = isset($_POST['attachment_id']) ? (int) wp_unslash($_POST['attachment_id']) : 0;
		$tier = (isset($_POST['tier']) && 'premium' === sanitize_key(wp_unslash($_POST['tier']))) ? 'premium' : 'default';
		if (!$prompt) wp_send_json_error(['error' => 'missing_prompt']);
		$res = self::process($prompt, $attachment_id, $tier);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function process($prompt, $attachment_id = 0, $tier = 'default') {
		$mode = Product_Images_Plugin::auth_mode();
		$payload = ['prompt' => $prompt];
		if ($mode === 'managed') {
			$res = Product_Images_Provider_Xpay_Managed::call('scene_gen', array_merge($payload, ['tier' => $tier]));
		} elseif ($mode === 'byo') {
			$res = Product_Images_Provider_Replicate::call('scene_gen', $payload, $tier);
		} else {
			return new WP_Error('product_images_no_auth', 'sign in or paste a Replicate key');
		}
		if (is_wp_error($res)) return $res;
		$out = is_array($res['output']) ? $res['output'][0] : $res['output'];
		return ['url' => $out, 'attachment_id' => $attachment_id];
	}

	public static function run_job($null, $feature, $image_id, $payload) {
		if ($feature !== 'scene_gen') return $null;
		return self::process(isset($payload['prompt']) ? $payload['prompt'] : '', $image_id, isset($payload['tier']) ? $payload['tier'] : 'default');
	}
}
