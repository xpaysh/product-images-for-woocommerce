<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

class Product_Images_BG_Remover {

	public static function boot() {
		add_action('wp_ajax_product_images_bg_remove', [__CLASS__, 'ajax_remove']);
		add_filter('product_images_run_job', [__CLASS__, 'run_job'], 10, 4);
	}

	public static function ajax_remove() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$attachment_id = isset($_POST['attachment_id']) ? (int) wp_unslash($_POST['attachment_id']) : 0;
		$tier = (isset($_POST['tier']) && 'premium' === sanitize_key(wp_unslash($_POST['tier']))) ? 'premium' : 'default';
		if (!$attachment_id) wp_send_json_error(['error' => 'missing_attachment_id']);
		$res = self::process($attachment_id, $tier);
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	public static function process($attachment_id, $tier = 'default') {
		$url = wp_get_attachment_url($attachment_id);
		if (!$url) return new WP_Error('product_images_no_attachment', 'attachment not found');
		$mode = Product_Images_Plugin::auth_mode();
		if ($mode === 'managed') {
			$res = Product_Images_Provider_Xpay_Managed::call('bg_remove', ['image_url' => $url, 'tier' => $tier]);
		} elseif ($mode === 'byo') {
			$res = Product_Images_Provider_Replicate::call('bg_remove', ['image_url' => $url], $tier);
		} else {
			return new WP_Error('product_images_no_auth', 'sign in or paste a Replicate key');
		}
		if (is_wp_error($res)) return $res;
		$out_url = is_array($res['output']) ? $res['output'][0] : $res['output'];
		return self::write_back($attachment_id, $out_url, $tier);
	}

	private static function write_back($attachment_id, $remote_url, $tier) {
		$tmp = Product_Images_Image_Tools::download($remote_url);
		if (is_wp_error($tmp)) return $tmp;
		$filename = 'bgremoved-' . $attachment_id . '-' . time() . '.png';
		$uploads = wp_upload_dir();
		$dir = trailingslashit($uploads['path']) . 'product-images';
		if (!is_dir($dir)) wp_mkdir_p($dir);
		$path = $dir . '/' . $filename;
		// copy + delete instead of rename() (WP.AlternativeFunctions.rename_rename).
		copy($tmp, $path);
		wp_delete_file($tmp);
		$out_url = trailingslashit($uploads['url']) . 'product-images/' . $filename;
		update_post_meta($attachment_id, '_product_images_bg_removed_url', esc_url_raw($out_url));
		update_post_meta($attachment_id, '_product_images_bg_removed_at', current_time('mysql', true));
		update_post_meta($attachment_id, '_product_images_bg_removed_tier', sanitize_key($tier));
		return ['url' => $out_url, 'attachment_id' => $attachment_id];
	}

	public static function run_job($null, $feature, $image_id, $payload) {
		if ($feature !== 'bg_remove') return $null;
		return self::process($image_id, isset($payload['tier']) ? $payload['tier'] : 'default');
	}
}
