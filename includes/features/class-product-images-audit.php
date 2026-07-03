<?php
// SPDX-License-Identifier: GPL-2.0-or-later
//
// THE KILLER DIFFERENTIATOR per PRD §3 #8.
// Per-product score: passes/fails ChatGPT, Google AI, Pinterest, Amazon Rufus.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Audit {

	public static function boot() {
		add_action('wp_ajax_product_images_audit_product', [__CLASS__, 'ajax_audit']);
	}

	public static function ajax_audit() {
		check_ajax_referer('product_images_action', '_wpnonce');
		if (!current_user_can('edit_products')) wp_send_json_error(['error' => 'forbidden'], 403);
		$product_id = isset($_POST['product_id']) ? (int) wp_unslash($_POST['product_id']) : 0;
		if (!$product_id) wp_send_json_error(['error' => 'missing_product_id']);
		wp_send_json_success(self::audit_product($product_id));
	}

	public static function audit_product($product_id) {
		$product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
		if (!$product) return ['error' => 'not_a_product'];
		$image_id = $product->get_image_id();
		$gallery = $product->get_gallery_image_ids();
		$all = array_filter(array_merge([$image_id], $gallery));
		$findings = [];
		$score = 100;

		foreach ($all as $id) {
			$path = get_attached_file($id);
			$url = wp_get_attachment_url($id);
			if (!$path || !file_exists($path)) continue;
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$size = @getimagesize($path);
			if (!$size) continue;
			list($w, $h) = $size;
			$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

			// ChatGPT/ACP: requires JPEG or PNG.
			if (in_array($ext, ['webp', 'avif'], true)) {
				$findings[] = [
					'severity' => 'high',
					'channel' => 'ChatGPT',
					'attachment_id' => $id,
					'msg' => sprintf('Image %d is %s — ChatGPT carousel cannot render. Re-save as JPEG.', $id, strtoupper($ext)),
				];
				$score -= 15;
			}
			// Google AI Mode: 500×500 min (effective 30 Jun 2026).
			if ($w < 500 || $h < 500) {
				$findings[] = [
					'severity' => 'high',
					'channel' => 'Google AI Mode',
					'attachment_id' => $id,
					'msg' => sprintf('Image %d is %d×%d — below Google\'s 500×500 minimum. Enhance to 2x.', $id, $w, $h),
				];
				$score -= 10;
			}
			// Missing alt.
			$alt = get_post_meta($id, '_wp_attachment_image_alt', true);
			if (!$alt) {
				$findings[] = [
					'severity' => 'medium',
					'channel' => 'SEO + AI',
					'attachment_id' => $id,
					'msg' => sprintf('Image %d has no alt text. Run AI Alt Text.', $id),
				];
				$score -= 5;
			}
			// Pinterest: aspect 2:3 to 1:1 ideal.
			if ($h > 0) {
				$ratio = $w / $h;
				if ($ratio > 1.3 || $ratio < 0.6) {
					$findings[] = [
						'severity' => 'low',
						'channel' => 'Pinterest',
						'attachment_id' => $id,
						'msg' => sprintf('Image %d aspect ratio %.2f is outside Pinterest 2:3-1:1 ideal. Use Auto-Crop.', $id, $ratio),
					];
					$score -= 3;
				}
			}
		}

		$score = max(0, $score);
		return [
			'product_id' => $product_id,
			'score' => $score,
			'findings' => array_slice($findings, 0, 10),
			'image_count' => count($all),
		];
	}

	/**
	 * Compute a store-wide AI-shopper readiness rollup over a sample of
	 * published products and push it to the dashboard. Runs on the weekly cron
	 * in managed mode only. Sampling caps the cost on large catalogs.
	 *
	 * @return void
	 */
	public static function push_store_summary() {
		if (!class_exists('Product_Images_Plugin') || Product_Images_Plugin::auth_mode() !== 'managed') {
			return;
		}
		$ids = get_posts([
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]);
		if (empty($ids)) {
			return;
		}
		$total = 0;
		$sum = 0;
		$failing = 0;
		$by_channel = [];
		foreach ($ids as $pid) {
			$a = self::audit_product($pid);
			if (isset($a['error'])) continue;
			$total++;
			$sum += (int) $a['score'];
			if ((int) $a['score'] < 80) $failing++;
			foreach ($a['findings'] as $f) {
				$ch = isset($f['channel']) ? $f['channel'] : 'other';
				$by_channel[$ch] = isset($by_channel[$ch]) ? $by_channel[$ch] + 1 : 1;
			}
		}
		if ($total === 0) {
			return;
		}
		Product_Images_Provider_Xpay_Managed::post('/product-images/audit/summary', [
			'products'   => $total,
			'avg_score'  => (int) round($sum / $total),
			'failing'    => $failing,
			'by_channel' => $by_channel,
		]);
	}
}
