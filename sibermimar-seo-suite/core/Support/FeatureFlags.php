<?php
/**
 * Feature flags
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Support;

if ( ! defined('ABSPATH') ) { exit; }

final class FeatureFlags {

	private static function list() : array {
		// İleride A/B test veya geçici kapatma için kullanılacak bayraklar.
		return [
			'auto_writer'      => true,
			'manual_composer'  => true,
			'seo_rankmath100'  => true,
			'image_generation' => true,
			'diagnostics'      => true,
		];
	}

	public static function enabled( string $flag ) : bool {
		$flags = self::list();
		return isset($flags[$flag]) ? (bool)$flags[$flag] : false;
	}
}
