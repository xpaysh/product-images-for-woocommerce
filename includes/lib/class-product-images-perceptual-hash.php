<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// 8x8 dHash perceptual hash — fast, dependency-free, good enough to detect
// duplicate product images merchants re-upload.

if (!defined('ABSPATH')) { exit; }

class Product_Images_Perceptual_Hash {

	public static function dhash($path) {
		if (!file_exists($path)) return null;
		// Resample to 9x8 grayscale; bit set if pixel left > pixel right.
		$src = self::load($path);
		if (!$src) return null;
		$small = imagecreatetruecolor(9, 8);
		imagecopyresampled($small, $src, 0, 0, 0, 0, 9, 8, imagesx($src), imagesy($src));
		$bits = '';
		for ($y = 0; $y < 8; $y++) {
			for ($x = 0; $x < 8; $x++) {
				$l = self::luminance(imagecolorat($small, $x, $y));
				$r = self::luminance(imagecolorat($small, $x + 1, $y));
				$bits .= ($l > $r) ? '1' : '0';
			}
		}
		imagedestroy($small);
		imagedestroy($src);
		// 64-bit hex.
		$hex = '';
		for ($i = 0; $i < 64; $i += 4) {
			$hex .= dechex(bindec(substr($bits, $i, 4)));
		}
		return $hex;
	}

	private static function luminance($rgb) {
		$r = ($rgb >> 16) & 0xff;
		$g = ($rgb >> 8) & 0xff;
		$b = $rgb & 0xff;
		return (int) (0.299 * $r + 0.587 * $g + 0.114 * $b);
	}

	private static function load($path) {
		if (!function_exists('imagecreatetruecolor')) return null; // GD not available.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$info = @getimagesize($path);
		if (!$info) return null;
		// GD decoders emit warnings on malformed input; silencing is intentional.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		switch ($info[2]) {
			case IMAGETYPE_JPEG: return @imagecreatefromjpeg($path);
			case IMAGETYPE_PNG: return @imagecreatefrompng($path);
			case IMAGETYPE_WEBP: return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
			case IMAGETYPE_GIF: return @imagecreatefromgif($path);
		}
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged
		return null;
	}

	// Hamming distance between two hex hashes. 0 = identical; <10 = visually similar.
	public static function distance($a, $b) {
		if (!$a || !$b || strlen($a) !== strlen($b)) return 64;
		$d = 0;
		for ($i = 0; $i < strlen($a); $i++) {
			$x = hexdec($a[$i]) ^ hexdec($b[$i]);
			while ($x) { $d += $x & 1; $x >>= 1; }
		}
		return $d;
	}
}
