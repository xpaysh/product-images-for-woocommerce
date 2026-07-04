<?php
/**
 * Clean uninstall. Best-effort DELETE ping to remove our install row from
 * xpay.sh, then delete plugin options + attachment meta. The jobs table is
 * intentionally NOT dropped — mature WP plugins preserve their custom tables
 * so an uninstall + reinstall (debugging, accidental click) doesn't error on
 * a SchemaChange, and the queue is transient anyway.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @package ProductImagesForWooCommerce
 */

if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

// 1. Best-effort uninstall ping — only if the merchant had opted in. Read the
//    api_key + toggle + slug BEFORE deleting the options below. Synchronous,
//    5s timeout, errors ignored. The plugin code isn't loaded during uninstall,
//    so this is a standalone call rather than the Install_Ping class. Wrapped in
//    a closure so its locals stay out of global scope (PluginCheck prefix rule).
(function () {
	$phone_home = (int) get_option('product_images_phone_home', 0);
	$api_key    = (string) get_option('product_images_ping_api_key', '');
	$base_url   = (string) get_option('product_images_ping_base_url', 'https://product-images.xpay.sh');
	/** Honour the filter so self-hosted backends are reached at uninstall too. */
	$base_url = (string) apply_filters('product_images_backend_base_url', $base_url);
	$host     = wp_parse_url(home_url(), PHP_URL_HOST);
	$slug     = is_string($host) ? strtolower(str_replace('.', '-', $host)) : '';

	if (1 === $phone_home && '' !== $api_key && '' !== $slug) {
		wp_remote_request(
			untrailingslashit($base_url) . '/product-images/installs',
			array(
				'method'  => 'POST',
				'timeout' => 5,
				'headers' => array(
					'Content-Type'   => 'application/json',
					'Accept'         => 'application/json',
					'X-Xpay-Api-Key' => hash('sha256', $api_key),
				),
				'body'    => wp_json_encode(array(
					'slug'     => $slug,
					'home_url' => home_url('/'),
					'context'  => 'uninstall',
				)),
			)
		);
	}
})();

// 2. Delete plugin options.
delete_option('product_images_settings');
delete_option('product_images_last_usage');
delete_option('product_images_compliance_count');
delete_option('product_images_phone_home');
delete_option('product_images_ping_api_key');
delete_option('product_images_ping_base_url');
delete_option('product_images_last_ping_ts');

// 3. Delete attachment meta this plugin created.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM %i WHERE meta_key LIKE %s",
		$wpdb->postmeta,
		$wpdb->esc_like('_product_images_') . '%'
	)
);

// 4. Clear scheduled cron hooks.
wp_clear_scheduled_hook('product_images_cron_jobs_tick');
wp_clear_scheduled_hook('product_images_weekly_ping');
