<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}product_images_jobs");
delete_option('product_images_settings');
delete_option('product_images_last_usage');
delete_option('product_images_compliance_count');
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_product_images_%'");
wp_clear_scheduled_hook('product_images_cron_jobs_tick');
