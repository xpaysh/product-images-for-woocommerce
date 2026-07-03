<?php
// SPDX-License-Identifier: GPL-2.0-or-later
//
// Dashboard-initiated bulk processing, plugin side. The dashboard on
// app.xpay.sh enqueues a work-list on the backend; this poller pulls a slice
// on the existing minute cron, runs each job LOCALLY through the same feature
// classes a manual click would use (so quota is metered the same way), then
// reports the outcome back. Runs only in managed mode — the /jobs endpoints
// are Privy-authed by the merchant's xpay token.
//
// See docs/todos/product-images-architecture-pivot-from-llms-txt-learnings.md §2(ii).
if (!defined('ABSPATH')) { exit; }

class Product_Images_Remote_Jobs {

	const CLAIM_PER_TICK = 5;

	public static function boot() {
		// Ride the existing every-minute tick that drains the local queue.
		add_action('product_images_cron_jobs_tick', [__CLASS__, 'poll_and_run']);
	}

	public static function poll_and_run() {
		if (Product_Images_Plugin::auth_mode() !== 'managed') {
			return; // Remote jobs require a signed-in xpay session to authenticate.
		}
		$claim = Product_Images_Provider_Xpay_Managed::post('/product-images/jobs/claim', ['limit' => self::CLAIM_PER_TICK]);
		if (is_wp_error($claim) || empty($claim['jobs'])) {
			return;
		}
		$results = [];
		foreach ($claim['jobs'] as $job) {
			$results[] = self::run_one($job);
		}
		if ($results) {
			Product_Images_Provider_Xpay_Managed::post('/product-images/jobs/report', ['results' => $results]);
		}
	}

	private static function run_one($job) {
		$sk = isset($job['sk']) ? (string) $job['sk'] : '';
		$feature = isset($job['feature']) ? (string) $job['feature'] : '';
		$tier = (isset($job['tier']) && $job['tier'] === 'premium') ? 'premium' : 'default';

		// Scope jobs come from the dashboard, which doesn't know this store's
		// attachment ids. Expand locally and hand off to the LOCAL queue (drained
		// at 5/min by the same cron) so a huge catalog doesn't run in one tick.
		if (isset($job['kind']) && $job['kind'] === 'scope') {
			$scope = isset($job['scope']) ? (string) $job['scope'] : '';
			$queued = self::expand_scope($scope, $feature, $tier);
			return ['sk' => $sk, 'status' => 'done', 'output_url' => '', 'error' => '', 'queued' => $queued];
		}

		$image_id = isset($job['attachment_id']) ? (int) $job['attachment_id'] : 0;
		$payload = isset($job['payload']) && is_array($job['payload']) ? $job['payload'] : [];
		$res = self::dispatch($feature, $image_id, $tier, $payload);
		if (is_wp_error($res)) {
			return ['sk' => $sk, 'status' => 'failed', 'error' => $res->get_error_message()];
		}
		$url = is_array($res) && isset($res['url']) ? $res['url'] : '';
		return ['sk' => $sk, 'status' => 'done', 'output_url' => $url];
	}

	// Resolve a dashboard scope directive to attachment ids and enqueue them into
	// the local job queue. Returns the count queued.
	private static function expand_scope($scope, $feature, $tier) {
		$ids = [];
		if ($scope === 'missing_alt') {
			$ids = Product_Images_Alt_Text::find_missing_alt(500);
			$feature = 'alt_text';
		} elseif ($scope === 'all_products') {
			$ids = self::all_product_image_ids(1000);
		}
		$n = 0;
		foreach ($ids as $id) {
			Product_Images_Job_Queue::enqueue((int) $id, $feature, ['tier' => $tier]);
			$n++;
		}
		return $n;
	}

	// Featured + gallery image ids across published products, de-duplicated.
	private static function all_product_image_ids($limit = 1000) {
		if (!function_exists('wc_get_product')) return [];
		$product_ids = get_posts([
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		]);
		$out = [];
		foreach ($product_ids as $pid) {
			$product = wc_get_product($pid);
			if (!$product) continue;
			$candidate = array_merge([$product->get_image_id()], $product->get_gallery_image_ids());
			foreach ($candidate as $img) {
				$img = (int) $img;
				if ($img > 0) $out[$img] = true;
				if (count($out) >= $limit) break 2;
			}
		}
		return array_keys($out);
	}

	private static function dispatch($feature, $image_id, $tier, $payload) {
		switch ($feature) {
			case 'bg_remove':
				return Product_Images_BG_Remover::process($image_id, $tier);
			case 'scene_gen':
				$prompt = isset($payload['prompt']) ? (string) $payload['prompt'] : '';
				return Product_Images_Scene_Gen::process($prompt, $image_id, $tier);
			case 'enhance':
				$scale = isset($payload['scale']) ? (int) $payload['scale'] : 2;
				return Product_Images_Enhancer::process($image_id, $scale, $tier);
			case 'alt_text':
				return Product_Images_Alt_Text::process($image_id, $tier);
			case 'auto_crop':
				$ratio = isset($payload['ratio']) ? (string) $payload['ratio'] : '1:1';
				return Product_Images_Auto_Crop::process($image_id, $ratio);
			default:
				return new WP_Error('product_images_unknown_feature', 'unknown feature: ' . $feature);
		}
	}
}
