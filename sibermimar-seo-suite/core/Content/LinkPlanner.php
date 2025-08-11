<?php
/**
 * LinkPlanner: İç/Dış link yerleştirici ve yer tutucu çözümleyici
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Content;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class LinkPlanner {

	/**
	 * Final pass: İç/Dış link yer tutucularını gerçek bağlantıya çevirir ve içerik döndürür.
	 *  - <!--SM_INT_LINK:slug-or-id-->
	 *  - <!--SM_EXT_LINK:https://...-->
	 */
	public static function finalize_post( int $post_id, string $focus_kw = '' ) : string {
		$content = get_post_field('post_content', $post_id);
		if ( ! is_string($content) || $content === '' ) return (string) $content;

		$nofollow_ext = (bool) Options::get('links.external_nofollow', true);
		$new = $content;

		// İç link yer tutucular
		if ( preg_match_all('/<!--\s*SM_INT_LINK:([^\s>]+)\s*-->/', $new, $m, PREG_SET_ORDER) ) {
			foreach ( $m as $hit ) {
				$target = trim($hit[1]);
				$anchor = self::build_internal_anchor($post_id, $target, $focus_kw);
				$new = str_replace($hit[0], $anchor, $new);
			}
		}

		// Dış link yer tutucular
		if ( preg_match_all('/<!--\s*SM_EXT_LINK:(https?:\/\/[^\s>]+)\s*-->/', $new, $m, PREG_SET_ORDER) ) {
			foreach ( $m as $hit ) {
				$url = esc_url_raw($hit[1]);
				$anchor_text = self::best_anchor_text($focus_kw, parse_url($url, PHP_URL_HOST) ?: 'kaynak');
				$rel = $nofollow_ext ? 'nofollow noopener noreferrer' : 'noopener noreferrer';
				$anchor = sprintf('<a href="%s" target="_blank" rel="%s">%s</a>', esc_url($url), esc_attr($rel), esc_html($anchor_text));
				$new = str_replace($hit[0], $anchor, $new);
			}
		}

		return $new;
	}

	/**
	 * İç link ânkırı oluşturur (aynı yazıya link atmaz).
	 * $target slug (post_name) veya ID olabilir.
	 */
	public static function build_internal_anchor( int $current_post_id, string $target, string $focus_kw = '' ) : string {
		$anchor_text = '';
		$post_obj = null;

		// ID mi?
		if ( ctype_digit($target) ) {
			$post_obj = get_post( intval($target) );
		} else {
			// slug ile ara
			$post_obj = get_page_by_path( sanitize_title($target), OBJECT, 'post' );
			if ( ! $post_obj ) {
				// yakın slug için yedek: post_name = $target olan
				$posts = get_posts(['name'=>$target,'post_type'=>'post','post_status'=>'publish','numberposts'=>1]);
				if ( $posts ) { $post_obj = $posts[0]; }
			}
		}

		if ( $post_obj && intval($post_obj->ID) !== $current_post_id ) {
			$anchor_text = self::best_anchor_text($focus_kw, get_the_title($post_obj));
			$url = get_permalink($post_obj);
		} else {
			// bulunamadıysa anasayfaya no-op link koyma; yerine KW ile italik metin
			return '<em>'. esc_html($focus_kw ?: 'ilgili içerik') .'</em>';
		}

		return sprintf('<a href="%s">%s</a>', esc_url($url), esc_html($anchor_text));
	}

	/** Uygun anchor text: odak KW öncelikli; yoksa fallback başlık/kısa ad. */
	private static function best_anchor_text( string $focus_kw, string $fallback ) : string {
		$txt = trim($focus_kw);
		if ( $txt !== '' ) return $txt;
		$f = trim( wp_strip_all_tags($fallback) );
		// çok uzunsa kes
		if ( mb_strlen($f) > 64 ) $f = mb_substr($f, 0, 61) . '…';
		return $f ?: 'kaynak';
	}

	/**
	 * İçerik içinde mevcut <a> için rel/target güvenliği ve dofollow/nofollow kuralları uygula.
	 * (final_pass_images_and_attrs ile birlikte çağrılabilir, burada ayrı duruyor)
	 */
	public static function sanitize_all_links( string $html ) : string {
		$nofollow_ext = (bool) Options::get('links.external_nofollow', true);
		$home = preg_quote( home_url(), '/' );

		// target/_blank eklenecek harici linkler ve rel set
		$html = preg_replace_callback('/<a\b([^>]*)href=("|\')(.*?)\2([^>]*)>/i', function($m) use ($nofollow_ext,$home){
			$before = $m[0]; $attrs1=$m[1]; $href=$m[3]; $attrs2=$m[4];
			$is_external = (bool) preg_match('/^https?:\/\/(?!'.$home.')/i', $href);
			$attrs = $attrs1.$attrs2;

			// target
			if ( $is_external && ! preg_match('/\btarget=/i', $attrs) ) {
				$attrs .= ' target="_blank"';
			}
			// rel
			$rel_val = $is_external
				? ($nofollow_ext ? 'nofollow noopener noreferrer' : 'noopener noreferrer')
				: 'noopener';
			if ( preg_match('/\brel=("|\')([^"\']*)\1/i', $attrs, $rm) ) {
				$vals = array_unique(array_filter(preg_split('/\s+/', $rm[2])));
				$want = array_unique(array_filter(preg_split('/\s+/', $rel_val)));
				$merged = implode(' ', array_unique(array_merge($vals, $want)));
				$attrs = preg_replace('/\brel=("|\')[^"\']*\1/i', 'rel="'.$merged.'"', $attrs);
			} else {
				$attrs .= ' rel="'.$rel_val.'"';
			}

			return '<a'.$attrs.' href="'.$href.'">';
		}, $html);

		return $html;
	}
}
