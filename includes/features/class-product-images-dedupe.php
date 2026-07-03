<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Compute pHash on new uploads, store in postmeta, expose a tools page
// that finds duplicates by Hamming distance.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Dedupe {
	public static function boot() {
		add_action('add_attachment', [__CLASS__, 'hash_on_upload']);
		add_action('wp_ajax_product_images_dedupe_scan', [__CLASS__, 'ajax_scan']);
	}

	public static function hash_on_upload($id) {
		$path = get_attached_file($id);
		if (!$path || !file_exists($path)) return;
		$mime = get_post_mime_type($id);
		if (!$mime || strpos($mime, 'image/') !== 0) return;
		$hash = Product_Images_Perceptual_Hash::dhash($path);
		if ($hash) update_post_meta($id, '_product_images_phash', $hash);
	}

	public static function ajax_scan() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('manage_options')) wp_send_json_error(['error' => 'forbidden'], 403);
		global $wpdb;
		// %i identifier placeholder (WP 6.2+); prepare() inlined so PluginCheck's
		// NotPrepared sniff can see it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT post_id, meta_value AS hash FROM %i WHERE meta_key = %s LIMIT %d",
			$wpdb->postmeta,
			'_product_images_phash',
			2000
		));
		$groups = [];
		foreach ($rows as $r) {
			$matched = false;
			foreach ($groups as &$g) {
				if (Product_Images_Perceptual_Hash::distance($g['hash'], $r->hash) < 8) {
					$g['ids'][] = (int) $r->post_id;
					$matched = true;
					break;
				}
			}
			if (!$matched) $groups[] = ['hash' => $r->hash, 'ids' => [(int) $r->post_id]];
		}
		$dupes = array_values(array_filter($groups, function ($g) { return count($g['ids']) > 1; }));
		wp_send_json_success(['groups' => $dupes, 'total_scanned' => count($rows)]);
	}
}
