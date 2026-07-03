<?php
/**
 * Install ping — the ONLY place the plugin contacts xpay.sh for lifecycle
 * telemetry (distinct from the AI providers, which are called only when a
 * merchant opts into AI features). Fires on activate, weekly via WP-Cron, on
 * deactivate, and on uninstall. Strictly opt-in: short-circuits when the
 * Privacy toggle is off, so turning it off truly stops all lifecycle egress.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @package ProductImagesForWooCommerce
 */

if (!defined('ABSPATH')) { exit; }

class Product_Images_Install_Ping {

	const OPT_ENABLED      = 'product_images_phone_home';
	const OPT_API_KEY      = 'product_images_ping_api_key';
	const OPT_BASE_URL     = 'product_images_ping_base_url';
	const OPT_LAST_PING_TS = 'product_images_last_ping_ts';

	/** Default production base URL. Override via the filter or wp_option. */
	const DEFAULT_BASE_URL = 'https://product-images.xpay.sh';

	/**
	 * Master toggle. OFF by default — lifecycle ping is strictly opt-in.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (int) get_option(self::OPT_ENABLED, 0) === 1;
	}

	/**
	 * Filterable backend base URL.
	 *
	 * @return string
	 */
	public static function base_url() {
		$url = get_option(self::OPT_BASE_URL, self::DEFAULT_BASE_URL);
		/**
		 * Filter the lifecycle-ping backend base URL.
		 *
		 * @param string $url Base URL (no trailing slash).
		 */
		$url = apply_filters('product_images_backend_base_url', $url);
		return untrailingslashit((string) $url);
	}

	/**
	 * Sha256 of the locally-stored api_key. Bootstrap on first call.
	 *
	 * @return string
	 */
	public static function api_key_hash() {
		$key = get_option(self::OPT_API_KEY, '');
		if (empty($key)) {
			$key = wp_generate_password(64, false, false);
			update_option(self::OPT_API_KEY, $key, false);
		}
		return hash('sha256', $key);
	}

	/**
	 * Slug derived from home_url host.
	 *
	 * @return string
	 */
	public static function slug() {
		$host = wp_parse_url(home_url(), PHP_URL_HOST);
		if (!is_string($host) || '' === $host) {
			return '';
		}
		return strtolower(str_replace('.', '-', $host));
	}

	/**
	 * Count of published WooCommerce products — size-segments installs.
	 *
	 * @return int
	 */
	private static function active_products() {
		if (!function_exists('wp_count_posts')) {
			return 0;
		}
		$counts = wp_count_posts('product');
		if (is_object($counts) && isset($counts->publish)) {
			return (int) $counts->publish;
		}
		return 0;
	}

	/**
	 * Common request args.
	 *
	 * @param array $extra Extra args merged on top.
	 * @return array
	 */
	private static function args($extra = array()) {
		global $wp_version;
		$wc_version = defined('WC_VERSION') ? WC_VERSION : '';
		$ua = sprintf(
			'Product-Images-for-WooCommerce/%s (WP %s; WC %s)',
			defined('PRODUCT_IMAGES_VERSION') ? PRODUCT_IMAGES_VERSION : '1.0.0',
			$wp_version,
			$wc_version
		);
		$args = array(
			'timeout' => 5,
			'headers' => array(
				'Content-Type'   => 'application/json',
				'Accept'         => 'application/json',
				'X-Xpay-Api-Key' => self::api_key_hash(),
				'User-Agent'     => $ua,
			),
		);
		return array_merge($args, $extra);
	}

	/**
	 * POST /product-images/installs.
	 *
	 * @param string $context 'activate' | 'weekly' | 'opt_in' | 'deactivate'.
	 * @return array|WP_Error|null
	 */
	public static function ping($context = 'activate') {
		if (!self::is_enabled()) {
			return null;
		}
		$slug = self::slug();
		if ('' === $slug) {
			return new WP_Error('product_images_no_slug', 'Could not derive slug from home_url.');
		}

		global $wp_version;
		$auth_mode = class_exists('Product_Images_Plugin') ? Product_Images_Plugin::auth_mode() : 'none';
		$payload = array(
			'slug'            => $slug,
			'home_url'        => home_url('/'),
			'wp_version'      => $wp_version,
			'wc_version'      => defined('WC_VERSION') ? WC_VERSION : null,
			'plugin_version'  => defined('PRODUCT_IMAGES_VERSION') ? PRODUCT_IMAGES_VERSION : null,
			'active_products' => self::active_products(),
			'auth_mode'       => $auth_mode,
			'context'         => $context,
		);

		$args = self::args(array(
			'method' => 'POST',
			'body'   => wp_json_encode($payload),
		));

		$res = wp_remote_post(self::base_url() . '/product-images/installs', $args);
		update_option(self::OPT_LAST_PING_TS, time(), false);

		if (is_wp_error($res)) {
			return $res;
		}
		$decoded = json_decode(wp_remote_retrieve_body($res), true);
		return is_array($decoded) ? $decoded : array();
	}

	/**
	 * DELETE /product-images/installs?slug=<slug>. Merchant-initiated purge.
	 *
	 * @return array|WP_Error|null
	 */
	public static function delete_install() {
		if (!self::is_enabled()) {
			return null;
		}
		// If no api_key has ever been generated, this install has never sent
		// anything — nothing to delete, and we won't mint an identifier now.
		if ('' === (string) get_option(self::OPT_API_KEY, '')) {
			return null;
		}
		$slug = self::slug();
		if ('' === $slug) {
			return new WP_Error('product_images_no_slug', 'No slug.');
		}
		$res = wp_remote_request(
			self::base_url() . '/product-images/installs?slug=' . rawurlencode($slug),
			self::args(array('method' => 'DELETE'))
		);
		if (is_wp_error($res)) {
			return $res;
		}
		$decoded = json_decode(wp_remote_retrieve_body($res), true);
		return is_array($decoded) ? $decoded : array();
	}
}
