<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// AI background removal (managed, async). Manual clicks go through
// Product_Images_Managed::run(); finish() writes the cutout back on success.
if (!defined('ABSPATH')) { exit; }

class Product_Images_BG_Remover {

	public static function boot() {
		add_action('wp_ajax_product_images_bg_remove', [__CLASS__, 'ajax_remove']);
		add_filter('product_images_finish_job', [__CLASS__, 'finish_job'], 10, 6);
	}

	public static function ajax_remove() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$attachment_id = isset($_POST['attachment_id']) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$tier = (isset($_POST['tier']) && 'premium' === sanitize_key(wp_unslash($_POST['tier']))) ? 'premium' : 'default';
		if (!$attachment_id) wp_send_json_error(['error' => 'missing_attachment_id']);
		$res = Product_Images_Managed::run('bg_remove', $attachment_id, [], $tier);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	// Write the cutout PNG back to the media library.
	public static function finish($attachment_id, $output, $tier) {
		$remote_url = is_array($output) ? (isset($output[0]) ? $output[0] : null) : $output;
		if (!$remote_url) return new WP_Error('product_images_no_output', 'no output url');
		$tmp = Product_Images_Image_Tools::download($remote_url);
		if (is_wp_error($tmp)) return $tmp;
		$filename = 'bgremoved-' . $attachment_id . '-' . time() . '.png';
		$uploads = wp_upload_dir();
		$dir = trailingslashit($uploads['path']) . 'product-images';
		if (!is_dir($dir)) wp_mkdir_p($dir);
		copy($tmp, $dir . '/' . $filename);
		wp_delete_file($tmp);
		$out_url = trailingslashit($uploads['url']) . 'product-images/' . $filename;
		update_post_meta($attachment_id, '_product_images_bg_removed_url', esc_url_raw($out_url));
		update_post_meta($attachment_id, '_product_images_bg_removed_at', current_time('mysql', true));
		update_post_meta($attachment_id, '_product_images_bg_removed_tier', sanitize_key($tier));
		return ['url' => $out_url, 'attachment_id' => $attachment_id];
	}

	public static function finish_job($null, $feature, $image_id, $output, $tier, $extra) {
		if ($feature !== 'bg_remove') return $null;
		return self::finish($image_id, $output, $tier);
	}
}
