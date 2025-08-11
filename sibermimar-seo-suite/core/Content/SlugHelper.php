<?php
/**
 * SlugHelper: Kısa TR SEO-dostu slug üretimi
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Content;
if ( ! defined('ABSPATH') ) { exit; }

final class SlugHelper {

	public static function tr_to_ascii( string $s ) : string {
		$map = [
			'ş'=>'s','Ş'=>'s','ı'=>'i','İ'=>'i','ç'=>'c','Ç'=>'c',
			'ğ'=>'g','Ğ'=>'g','ö'=>'o','Ö'=>'o','ü'=>'u','Ü'=>'u'
		];
		return strtr($s, $map);
	}

	public static function make_slug( string $title, int $max_len = 60 ) : string {
		$s = self::tr_to_ascii($title);
		$s = strtolower($s);
		$s = preg_replace('/[^a-z0-9]+/','-',$s);
		$s = trim($s,'-');
		if ( strlen($s) > $max_len ) $s = substr($s,0,$max_len);
		$s = trim($s,'-');
		return $s ?: 'icerik';
	}
}
