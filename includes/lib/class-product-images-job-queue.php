<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Simple WP-Cron-driven job queue. Bulk operations enqueue jobs; the cron
// tick drains up to N per minute. Survives across pageviews — does not run
// on the user's request thread.

if (!defined('ABSPATH')) { exit; }

class Product_Images_Job_Queue {

	public static function boot() {
		add_action('product_images_cron_jobs_tick', [__CLASS__, 'drain']);
	}

	public static function create_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'product_images_jobs';
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			image_id BIGINT(20) UNSIGNED NOT NULL,
			feature VARCHAR(64) NOT NULL,
			status VARCHAR(32) NOT NULL DEFAULT 'pending',
			provider VARCHAR(32) DEFAULT NULL,
			cost_estimate DECIMAL(10,4) DEFAULT 0,
			payload LONGTEXT DEFAULT NULL,
			result LONGTEXT DEFAULT NULL,
			error TEXT DEFAULT NULL,
			started_at DATETIME DEFAULT NULL,
			completed_at DATETIME DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY feature (feature)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		dbDelta($sql);
	}

	public static function enqueue($image_id, $feature, $payload = []) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->prefix . 'product_images_jobs',
			[
				'image_id'   => (int) $image_id,
				'feature'    => sanitize_key($feature),
				'status'     => 'pending',
				'payload'    => wp_json_encode($payload),
				'created_at' => current_time('mysql', true),
			],
			['%d', '%s', '%s', '%s', '%s']
		);
		return $wpdb->insert_id;
	}

	public static function pending_count() {
		global $wpdb;
		// %i is the WP 6.2+ identifier placeholder; prepare() is inlined into the
		// $wpdb call so PluginCheck's NotPrepared sniff can see it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = %s",
				$wpdb->prefix . 'product_images_jobs',
				'pending'
			)
		);
	}

	public static function drain($limit = 5) {
		global $wpdb;
		$table = $wpdb->prefix . 'product_images_jobs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM %i WHERE status = %s ORDER BY id ASC LIMIT %d",
			$table,
			'pending',
			(int) $limit
		));
		if (!$rows) return;
		foreach ($rows as $row) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update($table, ['status' => 'running', 'started_at' => current_time('mysql', true)], ['id' => (int) $row->id], ['%s', '%s'], ['%d']);
			try {
				$payload = $row->payload ? json_decode($row->payload, true) : [];
				$result = apply_filters('product_images_run_job', null, $row->feature, $row->image_id, $payload);
				if (is_wp_error($result)) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->update($table, [
						'status' => 'failed',
						'error' => $result->get_error_message(),
						'completed_at' => current_time('mysql', true),
					], ['id' => (int) $row->id], ['%s', '%s', '%s'], ['%d']);
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update($table, [
					'status' => 'done',
					'result' => $result ? wp_json_encode($result) : null,
					'completed_at' => current_time('mysql', true),
				], ['id' => (int) $row->id], ['%s', '%s', '%s'], ['%d']);
			} catch (\Throwable $e) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update($table, [
					'status' => 'failed',
					'error' => $e->getMessage(),
					'completed_at' => current_time('mysql', true),
				], ['id' => (int) $row->id], ['%s', '%s', '%s'], ['%d']);
			}
		}
	}
}
