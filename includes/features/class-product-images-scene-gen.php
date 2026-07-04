<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// AI scene generation (managed, async).
if (!defined('ABSPATH')) { exit; }

class Product_Images_Scene_Gen {
	public static function boot() {
		add_action('wp_ajax_product_images_scene_gen', [__CLASS__, 'ajax_generate']);
		add_filter('product_images_finish_job', [__CLASS__, 'finish_job'], 10, 6);
	}

	public static function ajax_generate() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$prompt = isset($_POST['prompt']) ? sanitize_textarea_field(wp_unslash($_POST['prompt'])) : '';
		$attachment_id = isset($_POST['attachment_id']) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$tier = (isset($_POST['tier']) && 'premium' === sanitize_key(wp_unslash($_POST['tier']))) ? 'premium' : 'default';
		if (!$prompt) wp_send_json_error(['error' => 'missing_prompt']);
		$res = Product_Images_Managed::run('scene_gen', $attachment_id, ['prompt' => $prompt], $tier);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function finish($attachment_id, $output, $tier) {
		$out = is_array($output) ? (isset($output[0]) ? $output[0] : null) : $output;
		if (!$out) return new WP_Error('product_images_no_output', 'no output url');
		return ['url' => $out, 'attachment_id' => $attachment_id];
	}

	public static function finish_job($null, $feature, $image_id, $output, $tier, $extra) {
		if ($feature !== 'scene_gen') return $null;
		return self::finish($image_id, $output, $tier);
	}
}
