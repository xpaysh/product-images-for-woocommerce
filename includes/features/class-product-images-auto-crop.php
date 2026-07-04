<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Marketplace-feed aspect-ratio auto-crop (1:1 GMC, 4:5 Pinterest, 16:9 video).
// The subject mask comes from the managed backend (bg_remove, 1 unit); the crop
// itself is local. Async: backend returns a cutout, finish() crops it.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Auto_Crop {

	public static function boot() {
		add_action('wp_ajax_product_images_auto_crop', [__CLASS__, 'ajax_run']);
		add_filter('product_images_finish_job', [__CLASS__, 'finish_job'], 10, 6);
	}

	public static function ajax_run() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('upload_files')) wp_send_json_error(['error' => 'forbidden'], 403);
		$id = isset($_POST['attachment_id']) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		$ratio = isset($_POST['ratio']) ? sanitize_text_field(wp_unslash($_POST['ratio'])) : '1:1';
		$res = Product_Images_Managed::run('auto_crop', $id, ['ratio' => $ratio], 'default');
		if (is_wp_error($res)) wp_send_json_error(['error' => $res->get_error_code(), 'message' => $res->get_error_message()]);
		wp_send_json_success($res);
	}

	// $output = the cutout PNG url from bg_remove; crop the ORIGINAL to $ratio
	// using the cutout's subject bounding box.
	public static function finish($attachment_id, $output, $tier, $extra) {
		$ratio = isset($extra['ratio']) ? (string) $extra['ratio'] : '1:1';
		$path = get_attached_file($attachment_id);
		if (!$path) return new WP_Error('product_images_no_attachment', 'attachment not found');
		$mask_url = is_array($output) ? (isset($output[0]) ? $output[0] : null) : $output;
		$bbox = $mask_url ? self::bbox_from_cutout($mask_url) : null;

		$editor = Product_Images_Image_Tools::crop_to_aspect($path, $ratio, $bbox);
		if (is_wp_error($editor)) return $editor;
		$filename = 'crop-' . sanitize_key($ratio) . '-' . $attachment_id . '.jpg';
		$saved = Product_Images_Image_Tools::save_as($editor, $filename, 'image/jpeg', 88);
		if (is_wp_error($saved)) return $saved;
		update_post_meta($attachment_id, '_product_images_crop_' . sanitize_key($ratio), esc_url_raw($saved['url']));
		return $saved;
	}

	public static function finish_job($null, $feature, $image_id, $output, $tier, $extra) {
		if ($feature !== 'auto_crop') return $null;
		return self::finish($image_id, $output, $tier, $extra);
	}

	private static function bbox_from_cutout($remote_url) {
		$tmp = Product_Images_Image_Tools::download($remote_url);
		if (is_wp_error($tmp)) return null;
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$img = @imagecreatefrompng($tmp);
		if (!$img) { wp_delete_file($tmp); return null; }
		$w = imagesx($img); $h = imagesy($img);
		$minx = $w; $miny = $h; $maxx = 0; $maxy = 0;
		// Coarse scan — every 4th pixel keeps this fast.
		for ($y = 0; $y < $h; $y += 4) {
			for ($x = 0; $x < $w; $x += 4) {
				$rgba = imagecolorat($img, $x, $y);
				$alpha = ($rgba & 0x7F000000) >> 24;
				if ($alpha < 50) { // alpha<50 = mostly opaque
					if ($x < $minx) $minx = $x;
					if ($y < $miny) $miny = $y;
					if ($x > $maxx) $maxx = $x;
					if ($y > $maxy) $maxy = $y;
				}
			}
		}
		imagedestroy($img); wp_delete_file($tmp);
		if ($maxx <= $minx || $maxy <= $miny) return null;
		return [$minx, $miny, $maxx - $minx, $maxy - $miny];
	}
}
