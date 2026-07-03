<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Managed-tier provider: POSTs to backend/product-images-setup /product-images/process.
// The backend handles Privy auth, quota, Replicate failover.

if (!defined('ABSPATH')) { exit; }

class Product_Images_Provider_Xpay_Managed {
	const API = PRODUCT_IMAGES_API_BASE;

	public static function call($feature, $payload) {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) {
			return new WP_Error('product_images_not_signed_in', __('Not signed in to xpay. Visit Settings → Sign in.', 'product-images-for-woocommerce'));
		}
		$body = wp_json_encode(array_merge(['feature' => $feature], $payload));
		$res = wp_remote_post(self::API . '/product-images/process', [
			'timeout' => 120,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type' => 'application/json',
				'X-Product-Images-Version' => PRODUCT_IMAGES_VERSION,
				'X-Product-Images-Site' => home_url(),
			],
			'body' => $body,
		]);
		if (is_wp_error($res)) return $res;
		$code = wp_remote_retrieve_response_code($res);
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if ($code === 402) {
			return new WP_Error('product_images_quota_exceeded', __('Free quota used up. Buy a bundle pack to continue.', 'product-images-for-woocommerce'), $json);
		}
		if ($code >= 400) {
			return new WP_Error('product_images_api_' . $code, isset($json['error']) ? $json['error'] : 'product_images_api_error', $json);
		}
		// Cache the updated usage in WP options so the dashboard widget can read it cheaply.
		if (isset($json['usage'])) update_option('product_images_last_usage', $json['usage'], false);
		return $json;
	}

	public static function get_usage() {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return null;
		$res = wp_remote_get(self::API . '/product-images/usage', [
			'timeout' => 10,
			'headers' => ['Authorization' => 'Bearer ' . $token],
		]);
		if (is_wp_error($res)) return null;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if (isset($json['usage'])) {
			update_option('product_images_last_usage', $json['usage'], false);
			return $json['usage'];
		}
		return null;
	}

	/**
	 * Generic authed POST to the managed backend. Returns decoded array or WP_Error.
	 *
	 * @param string $path Path beginning with '/'.
	 * @param array  $body Request body.
	 * @return array|WP_Error
	 */
	public static function post($path, $body = []) {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return new WP_Error('product_images_not_signed_in', 'Not signed in to xpay.');
		$res = wp_remote_post(self::API . $path, [
			'timeout' => 20,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type' => 'application/json',
				'X-Product-Images-Version' => PRODUCT_IMAGES_VERSION,
			],
			'body' => wp_json_encode($body),
		]);
		if (is_wp_error($res)) return $res;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if (wp_remote_retrieve_response_code($res) >= 400) {
			return new WP_Error('product_images_api_error', isset($json['error']) ? $json['error'] : 'api_error', $json);
		}
		return is_array($json) ? $json : [];
	}

	public static function create_checkout($sku = 'product_images_bundle_500') {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return new WP_Error('product_images_not_signed_in', 'Sign in first.');
		$res = wp_remote_post(self::API . '/product-images/checkout/session', [
			'timeout' => 15,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type' => 'application/json',
			],
			'body' => wp_json_encode([
				'sku' => $sku,
				'return_url' => admin_url('admin.php?page=product-images-settings&tab=billing'),
			]),
		]);
		if (is_wp_error($res)) return $res;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		return $json;
	}
}
