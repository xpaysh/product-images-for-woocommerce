<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// AI image enhancer (managed, async).
if (!defined('ABSPATH')) { exit; }

class Product_Images_Enhancer {
	public static function boot() {
		add_action('wp_ajax_product_images_enhance', [__CLASS__, 'ajax_enhance']);
		add_filter('product_images_finish_job', [__CLASS__, 'finish_job'], 10, 6);
	}

	public static function ajax_enhance() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$id = isset($_POST['attachment_id']) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$scale = isset($_POST['scale']) ? max(2, min(4, absint( wp_unslash( $_POST['scale'] ) ))) : 2;
		$tier = (isset($_POST['tier']) && 'premium' === sanitize_key(wp_unslash($_POST['tier']))) ? 'premium' : 'default';
		$res = Product_Images_Managed::run('enhance', $id, ['scale' => $scale], $tier);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function finish($attachment_id, $output, $tier) {
		$out = is_array($output) ? (isset($output[0]) ? $output[0] : null) : $output;
		if (!$out) return new WP_Error('product_images_no_output', 'no output url');
		update_post_meta($attachment_id, '_product_images_enhanced_url', esc_url_raw($out));
		update_post_meta($attachment_id, '_product_images_enhanced_at', current_time('mysql', true));
		return ['url' => $out, 'attachment_id' => $attachment_id];
	}

	public static function finish_job($null, $feature, $image_id, $output, $tier, $extra) {
		if ($feature !== 'enhance') return $null;
		return self::finish($image_id, $output, $tier);
	}
}
