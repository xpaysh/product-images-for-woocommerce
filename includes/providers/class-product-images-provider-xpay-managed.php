<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Managed-tier provider: POSTs to backend/product-images-setup /product-images/process.
// The backend handles Privy auth, quota, Replicate failover.

if (!defined('ABSPATH')) { exit; }

class Product_Images_Provider_Xpay_Managed {
	const API = PRODUCT_IMAGES_API_BASE;

	/**
	 * Authed request headers. The X-Product-Images-Site header is the site key
	 * the backend partitions quota, audit and the fixes log by (per site).
	 *
	 * @param string $token Bearer token.
	 * @return array
	 */
	private static function headers($token) {
		return [
			'Authorization'            => 'Bearer ' . $token,
			'Content-Type'             => 'application/json',
			'X-Product-Images-Site'    => home_url(),
			'X-Product-Images-Version' => PRODUCT_IMAGES_VERSION,
		];
	}

	public static function get_usage() {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return null;
		$res = wp_remote_get(self::API . '/product-images/usage?site=' . rawurlencode(home_url()), [
			'timeout' => 10,
			'headers' => self::headers($token),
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
	 * Record the site → account (email) mapping right after sign-in.
	 *
	 * @param string $email Email captured from the OAuth return.
	 * @return array|WP_Error
	 */
	public static function connect($email = '') {
		// The WP administrator's own email is the reliable, always-present
		// contact and is what we map the site to. (The Privy account email,
		// passed in $email, is only a fallback and is empty for Google/OAuth
		// logins.) Sent only on this explicit connect action, and disclosed.
		$user     = wp_get_current_user();
		$wp_email = ($user && !empty($user->user_email)) ? $user->user_email : '';
		return self::post('/product-images/connect', [
			'email'          => sanitize_email($wp_email ? $wp_email : $email),
			'home_url'       => home_url(),
			'wp_version'     => get_bloginfo('version'),
			'wc_version'     => defined('WC_VERSION') ? WC_VERSION : '',
			'plugin_version' => PRODUCT_IMAGES_VERSION,
		]);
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
		if (!$token) return new WP_Error('product_images_not_signed_in', 'Not signed in to xpay✦ Commerce.');
		$res = wp_remote_post(self::API . $path, [
			'timeout' => 20,
			'headers' => self::headers($token),
			'body' => wp_json_encode($body),
		]);
		if (is_wp_error($res)) return $res;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if (wp_remote_retrieve_response_code($res) >= 400) {
			return new WP_Error('product_images_api_error', isset($json['error']) ? $json['error'] : 'api_error', $json);
		}
		return is_array($json) ? $json : [];
	}

	/**
	 * Poll an async prediction's status. Returns decoded array or WP_Error.
	 *
	 * @param string $prediction_id Replicate prediction id from POST /process.
	 * @return array|WP_Error
	 */
	public static function status($prediction_id) {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return new WP_Error('product_images_not_signed_in', 'Not signed in to xpay✦ Commerce.');
		$res = wp_remote_get(self::API . '/product-images/process/status?id=' . rawurlencode($prediction_id), [
			'timeout' => 20,
			'headers' => self::headers($token),
		]);
		if (is_wp_error($res)) return $res;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		if (wp_remote_retrieve_response_code($res) >= 400) {
			return new WP_Error('product_images_status_error', isset($json['error']) ? $json['error'] : 'status_error', $json);
		}
		return is_array($json) ? $json : [];
	}

	public static function create_checkout($sku = 'product_images_bundle_500') {
		$opts = get_option('product_images_settings', []);
		$token = isset($opts['xpay_token']) ? $opts['xpay_token'] : '';
		if (!$token) return new WP_Error('product_images_not_signed_in', 'Sign in first.');
		$res = wp_remote_post(self::API . '/product-images/checkout/session', [
			'timeout' => 15,
			'headers' => self::headers($token),
			'body' => wp_json_encode([
				'sku' => $sku,
				'home_url' => home_url(),
				'return_url' => admin_url('admin.php?page=product-images-settings&tab=billing'),
			]),
		]);
		if (is_wp_error($res)) return $res;
		$json = json_decode(wp_remote_retrieve_body($res), true);
		return $json;
	}
}
