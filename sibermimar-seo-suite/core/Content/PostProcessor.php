<?php
/**
 * PostProcessor: Görsel & link öznitelikleri ve yerleştirme için final geçiş
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Content;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Media\MediaHelper;
use SiberMimar\SEOSuite\Content\LinkPlanner;

final class PostProcessor {

	/**
	 * Final pass:
	 *  - Görsel yer tutucuları gerçeğe çevirir (MediaHelper)
	 *  - <img> alt/title/loading onarır; odak KW alt'a dahil edilir
	 *  - Tüm linklerde rel/target güvenliklerini tamamlar
	 */
	public static function final_pass_images_and_attrs( int $post_id, string $content, string $focus_kw = '' ) : string {
		$focus_kw = trim($focus_kw);

		// 1) Görsel yer tutucu → gerçek figure
		$new = MediaHelper::inject_image_placeholders($post_id, $content, $focus_kw);

		// 2) <img> etiketlerine alt/title/loading ekle/onar
		$new = self::sanitize_all_images($new, $focus_kw);

		// 3) Link rel/target ve nofollow mantığı
		$new = LinkPlanner::sanitize_all_links($new);

		return $new;
	}

	/** <img> alt/title/loading düzeltir; alt'ta odak KW yoksa ekler. */
	private static function sanitize_all_images( string $html, string $focus_kw ) : string {
		return preg_replace_callback('/<img\b([^>]*)>/i', function($m) use ($focus_kw){
			$attrs = $m[1];

			// alt
			if ( preg_match('/\balt=("|\')([^"\']*)\1/i', $attrs, $am) ) {
				$alt = $am[2];
				if ( $focus_kw !== '' && stripos($alt, $focus_kw) === false ) {
					$alt = trim($alt.' '.$focus_kw);
					$attrs = preg_replace('/\balt=("|\')[^"\']*\1/i', 'alt="'.esc_attr($alt).'"', $attrs);
				}
			} else {
				$attrs .= ' alt="'.esc_attr($focus_kw !== '' ? $focus_kw.' görseli' : 'görsel').'"';
			}

			// title
			if ( ! preg_match('/\btitle=/i', $attrs) && $focus_kw !== '' ) {
				$attrs .= ' title="'.esc_attr($focus_kw).'"';
			}

			// loading
			if ( ! preg_match('/\bloading=("|\')lazy\1/i', $attrs) ) {
				$attrs .= ' loading="lazy"';
			}

			return '<img'.$attrs.'>';
		}, $html);
	}
}
