<?php
// SPDX-License-Identifier: GPL-2.0-or-later
//
// THE MOAT FEATURE per PRD §3 #6.
// Serves WebP/AVIF to browsers; serves JPEG/PNG to AI shopper UAs (ChatGPT,
// Claude, Perplexity, GPTBot, etc.), required by OpenAI's Agentic Commerce
// Protocol spec (2026-01-30) which forbids WebP/AVIF in image_url.
//
// Implementation: rewrite the WP image URLs in product context when an AI UA
// is detected; falls back gracefully when no sibling JPEG/PNG exists.
if (!defined('ABSPATH')) { exit; }

class Acpimg_Format_Aware_Delivery {

	private static $ai_uas = [
		'ChatGPT-User', 'OpenAI', 'GPTBot', 'OAI-SearchBot',
		'Claude-User', 'Claude-Web', 'ClaudeBot', 'Anthropic',
		'Perplexity', 'PerplexityBot',
		'Google-Extended', 'GoogleOther',
		'Bingbot-AI', 'MetaAI',
		'YouBot', 'kagibot',
	];

	public static function boot() {
		add_filter('wp_get_attachment_image_src', [__CLASS__, 'maybe_rewrite_src'], 10, 4);
		add_filter('wp_get_attachment_url', [__CLASS__, 'maybe_rewrite_url'], 10, 2);
		add_filter('the_content', [__CLASS__, 'maybe_rewrite_content'], 999);
	}

	public static function is_ai_shopper() {
		$ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
		if (!$ua) return false;
		foreach (self::$ai_uas as $needle) {
			if (stripos($ua, $needle) !== false) return true;
		}
		return false;
	}

	public static function maybe_rewrite_src($image, $attachment_id, $size, $icon) {
		if (!$image || !self::is_ai_shopper()) return $image;
		$image[0] = self::to_jpeg_or_png($image[0]);
		return $image;
	}

	public static function maybe_rewrite_url($url, $attachment_id) {
		if (!self::is_ai_shopper()) return $url;
		return self::to_jpeg_or_png($url);
	}

	public static function maybe_rewrite_content($content) {
		if (!self::is_ai_shopper()) return $content;
		return preg_replace_callback('#https?://[^\s\'"]+\.(webp|avif)#i', function ($m) {
			// esc_url() the injected replacement: this return value flows back
			// into the_content, which WordPress outputs directly.
			return esc_url(self::to_jpeg_or_png($m[0]));
		}, $content);
	}

	// Try to find a sibling .jpg/.jpeg/.png for a .webp/.avif. If none, leave URL untouched.
	private static function to_jpeg_or_png($url) {
		if (!preg_match('#\.(webp|avif)(\?.*)?$#i', $url)) return $url;
		$base = preg_replace('#\.(webp|avif)(\?.*)?$#i', '', $url);
		foreach (['.jpg', '.jpeg', '.png'] as $ext) {
			$candidate = $base . $ext;
			// Quick HEAD probe with a short cache.
			$cache_key = 'acpimg_sibling_' . md5($candidate);
			$hit = get_transient($cache_key);
			if ($hit === 'yes') return $candidate;
			if ($hit === 'no') continue;
			$probe = wp_remote_head($candidate, ['timeout' => 2]);
			if (!is_wp_error($probe) && wp_remote_retrieve_response_code($probe) < 400) {
				set_transient($cache_key, 'yes', 6 * HOUR_IN_SECONDS);
				return $candidate;
			}
			set_transient($cache_key, 'no', HOUR_IN_SECONDS);
		}
		return $url;
	}
}
