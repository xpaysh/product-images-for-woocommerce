<?php
/**
 * Clean uninstall. Deletes plugin options + attachment meta. Makes NO network
 * calls: the plugin never contacts our servers autonomously, and that includes
 * uninstall. The jobs table is intentionally NOT dropped, so an uninstall +
 * reinstall (debugging, accidental click) doesn't error on a schema change, and
 * the queue is transient anyway.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @package ProductImagesForWooCommerce
 */

if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

// 1. Delete plugin options (including legacy telemetry options from older builds).
delete_option('product_images_settings');
delete_option('product_images_last_usage');
delete_option('product_images_compliance_count');
delete_option('product_images_activation_redirect');
delete_option('product_images_phone_home');
delete_option('product_images_ping_api_key');
delete_option('product_images_ping_base_url');
delete_option('product_images_last_ping_ts');

// 2. Delete attachment meta this plugin created.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM %i WHERE meta_key LIKE %s",
		$wpdb->postmeta,
		$wpdb->esc_like('_product_images_') . '%'
	)
);

// 3. Clear scheduled cron hooks (incl. the legacy weekly cron from older builds).
wp_clear_scheduled_hook('product_images_cron_jobs_tick');
wp_clear_scheduled_hook('product_images_weekly_ping');
