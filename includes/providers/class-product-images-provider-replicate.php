<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// BYO-Replicate-key provider: direct call from WP to api.replicate.com.

if (!defined('ABSPATH')) { exit; }

class Product_Images_Provider_Replicate {
	const API = 'https://api.replicate.com/v1';

	private static $models = [
		'bg_remove' => [
			'default' => 'cjwbw/rembg',
			'premium' => 'bria/remove-bg',
		],
		'scene_gen' => [
			'default' => 'black-forest-labs/flux-schnell',
			'premium' => 'black-forest-labs/flux-1.1-pro',
		],
		'enhance' => [
			'default' => 'nightmareai/real-esrgan',
			'premium' => 'philz1337x/clarity-upscaler',
		],
		'alt_text' => [
			'default' => 'lucataco/moondream',
			'premium' => 'meta/llama-3.2-11b-vision-instruct',
		],
	];

	public static function call($feature, $payload, $tier = 'default') {
		$opts = get_option('product_images_settings', []);
		$key = isset($opts['replicate_key']) ? $opts['replicate_key'] : '';
		if (!$key) return new WP_Error('product_images_no_key', __('No Replicate API key configured.', 'product-images-for-woocommerce'));
		if (empty(self::$models[$feature][$tier])) $tier = 'default';
		$model = self::$models[$feature][$tier];

		$input = self::map_input($feature, $payload);
		$res = wp_remote_post(self::API . '/models/' . $model . '/predictions', [
			'timeout' => 90,
			'headers' => [
				'Authorization' => 'Bearer ' . $key,
				'Content-Type' => 'application/json',
				'Prefer' => 'wait=60',
			],
			'body' => wp_json_encode(['input' => $input]),
		]);
		if (is_wp_error($res)) return $res;
		$code = wp_remote_retrieve_response_code($res);
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if ($code >= 400) return new WP_Error('product_images_replicate_' . $code, isset($json['detail']) ? $json['detail'] : 'replicate error', $json);

		// Poll if still processing.
		$deadline = time() + 30;
		while (isset($json['status']) && in_array($json['status'], ['starting', 'processing'], true) && time() < $deadline) {
			sleep(2);
			$poll = wp_remote_get($json['urls']['get'], [
				'timeout' => 10,
				'headers' => ['Authorization' => 'Bearer ' . $key],
			]);
			if (is_wp_error($poll)) break;
			$json = json_decode(wp_remote_retrieve_body($poll), true);
		}
		if (empty($json['status']) || $json['status'] !== 'succeeded') {
			return new WP_Error('product_images_replicate_status', isset($json['status']) ? $json['status'] : 'unknown', $json);
		}
		return [
			'output' => $json['output'],
			'model_used' => $model,
			'slot' => $tier,
		];
	}

	private static function map_input($feature, $r) {
		switch ($feature) {
			case 'bg_remove':
				return ['image' => $r['image_url']];
			case 'scene_gen':
				return [
					'prompt' => isset($r['prompt']) ? $r['prompt'] : '',
					'output_format' => 'jpg',
					'output_quality' => 90,
				];
			case 'enhance':
				return [
					'image' => $r['image_url'],
					'scale' => isset($r['scale']) ? (int) $r['scale'] : 2,
				];
			case 'alt_text':
				return [
					'image' => $r['image_url'],
					'prompt' => isset($r['prompt']) ? $r['prompt'] : 'Write concise SEO alt text for this product image, 1 sentence, under 125 chars.',
				];
		}
		return $r;
	}
}
