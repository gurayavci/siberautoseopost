<?php
/**
 * ImageSEO: Görsel SEO yardımcıları (dosya adı, alt/title/caption, EXIF temizliği)
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Image;
if ( ! defined('ABSPATH') ) { exit; }

final class ImageSEO {

	public static function tr_to_ascii( string $s ) : string {
		$map = [
			'ş'=>'s','Ş'=>'s','ı'=>'i','İ'=>'i','ç'=>'c','Ç'=>'c',
			'ğ'=>'g','Ğ'=>'g','ö'=>'o','Ö'=>'o','ü'=>'u','Ü'=>'u'
		];
		return strtr($s, $map);
	}

	public static function make_filename( string $focus_kw, string $extra = '' ) : string {
		$base = trim($focus_kw . ' ' . $extra);
		$base = self::tr_to_ascii($base);
		$base = strtolower($base);
		$base = preg_replace('/[^a-z0-9]+/', '-', $base);
		$base = trim($base, '-');
		if ( $base === '' ) $base = 'gorsel';
		return $base . '-' . date('Ymd-His');
	}

	public static function build_meta( string $focus_kw, string $title_hint = '' ) : array {
		$alt = trim($title_hint) !== '' ? $title_hint : $focus_kw . ' görseli';
		$title = $focus_kw . ' — detaylı anlatım';
		$caption = ucfirst($focus_kw) . ' hakkında açıklayıcı görsel.';
		return [
			'alt'     => $alt,
			'title'   => $title,
			'caption' => $caption,
			'description' => $caption,
		];
	}

	/**
	 * Editor ile yeniden kaydederek EXIF/metaveri izlerini minimize eder.
	 * (WP Image Editor yeniden yazarken çoğu metaveriyi atar.)
	 */
	public static function strip_exif_by_rewrite( string $file_path ) : bool {
		$editor = wp_get_image_editor( $file_path );
		if ( is_wp_error($editor) ) return false;
		// Kalite makul bir seviyede
		$editor->set_quality(90);
		$saved = $editor->save( $file_path );
		return ! is_wp_error($saved);
	}
}
