<?php
/**
 * RankMathScorer: 100 puan hedefi için denetim ve otomatik onarım
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\SEO;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\SEO\RankMathWriter;
use SiberMimar\SEOSuite\SEO\Readability;

final class RankMathScorer {

	/**
	 * Gönderilen bileşenlere göre skor ve eksikler.
	 * @return array {score:int, issues:string[], fixed?:bool}
	 */
	public static function evaluate( string $title, string $content, string $focus_kw, string $meta_desc ) : array {
		$opt = Options::get();

		$issues = [];
		$score = 100;

		// 1) Odak KW zorlamaları
		if ( $focus_kw === '' ) {
			$issues[] = 'Odak anahtar kelime eksik';
			$score -= 20;
		} else {
			// başlık başta?
			$tl = mb_strtolower($title);
			if ( strpos($tl, mb_strtolower($focus_kw)) !== 0 ) {
				$issues[] = 'Başlık odak anahtar kelime ile başlamıyor';
				$score -= 8;
			}
			// ilk paragraf başlıyor mu?
			if ( ! self::first_paragraph_starts_with_kw($content, $focus_kw) ) {
				$issues[] = 'İlk paragraf odak anahtar kelime ile başlamıyor';
				$score -= 8;
			}
			// bir H2/H3'te geçiyor mu?
			if ( ! self::kw_in_heading($content, $focus_kw) ) {
				$issues[] = 'En az bir alt başlıkta odak anahtar kelime yok';
				$score -= 6;
			}
		}

		// 2) Title uzunluğu
		$title_max = intval($opt['seo']['title_max'] ?? 60);
		if ( mb_strlen($title) > $title_max ) {
			$issues[] = "Başlık çok uzun (>{$title_max})";
			$score -= 6;
		} elseif ( mb_strlen($title) < 20 ) {
			$issues[] = 'Başlık çok kısa (<20)';
			$score -= 3;
		}

		// 3) Meta açıklama aralığı
		$desc_min = intval($opt['seo']['desc_min'] ?? 140);
		$desc_max = intval($opt['seo']['desc_max'] ?? 160);
		$len = mb_strlen( trim( wp_strip_all_tags($meta_desc) ) );
		if ( $len < $desc_min || $len > $desc_max ) {
			$issues[] = "Meta açıklama hedef aralıkta değil ({$desc_min}-{$desc_max})";
			$score -= 8;
		}

		// 4) Görsel var mı?
		if ( ! self::has_image($content) ) {
			$issues[] = 'İçerikte en az bir görsel yok';
			$score -= 6;
		}

		// 5) İç link / dış link (placeholder da sayılır)
		if ( ! self::has_internal_link($content) ) {
			$issues[] = 'En az bir iç link yok';
			$score -= 5;
		}
		if ( ! self::has_external_link($content) ) {
			$issues[] = 'En az bir dış link yok';
			$score -= 5;
		}

		// 6) Kelime sayısı
		$min_words = intval(Options::get('autoWriter.min_words', 900));
		$wc = str_word_count( wp_strip_all_tags($content), 0, 'çğıöşüÇĞİÖŞÜ' );
		if ( $wc < $min_words ) {
			$issues[] = "Kelime sayısı düşük (<{$min_words})";
			$score -= 10;
		}

		// 7) Okunabilirlik
		$read = Readability::score_tr($content);
		if ( $read['score'] < 40 ) {
			$issues[] = 'Okunabilirlik düşük (TR skoru < 40)';
			$score -= 6;
		}

		return [
			'score'  => max(0, min(100, $score)),
			'issues' => $issues,
			'readability' => $read,
		];
	}

	/**
	 * Kaydedilen yazıyı otomatik 100 puan hedefi doğrultusunda düzeltir.
	 * İçerik/meta üzerinde değişiklikleri yazar.
	 */
	public static function auto_fix_post( int $post_id, array $ctx ) : void {
		$opt = Options::get();
		$title_max = intval($opt['seo']['title_max'] ?? 60);
		$desc_min  = intval($opt['seo']['desc_min'] ?? 140);
		$desc_max  = intval($opt['seo']['desc_max'] ?? 160);

		$title    = (string)($ctx['title'] ?? get_the_title($post_id));
		$content  = (string)($ctx['content'] ?? get_post_field('post_content', $post_id));
		$focus_kw = (string)($ctx['focus_kw'] ?? get_post_meta($post_id, 'rank_math_focus_keyword', true));
		$meta_desc= (string)($ctx['meta_desc'] ?? get_post_meta($post_id, 'rank_math_description', true));

		// Başlık düzelt
		$title_new = RankMathWriter::enforce_title($title, $focus_kw, $title_max);

		// Meta desc düzelt
		$meta_new  = RankMathWriter::enforce_meta_description($meta_desc, $desc_min, $desc_max);

		// İçerik: ilk paragrafı KW ile başlat
		if ( ! self::first_paragraph_starts_with_kw($content, $focus_kw) ) {
			$content = preg_replace_callback('/<p\b[^>]*>(.*?)<\/p>/is', function($m) use ($focus_kw){
				return '<p>'. esc_html($focus_kw) .' ' . $m[1] . '</p>';
			}, $content, 1);
			if ( $content === null ) { $content = '<p>'.esc_html($focus_kw).' ile başlayalım.</p>' . $content; }
		}

		// Görsel yoksa placeholder ekle
		if ( ! self::has_image($content) ) {
			$content .= "\n<p><!--SM_IMAGE:placeholder--></p>";
		}

		// Link placeholderları yoksa ekle
		if ( ! self::has_internal_link($content) ) {
			$content .= "\n<p><!--SM_INT_LINK:ornek-icerik--></p>";
		}
		if ( ! self::has_external_link($content) ) {
			$content .= "\n<p><!--SM_EXT_LINK:https://tr.wikipedia.org/--></p>";
		}

		// Değişiklikleri yaz
		if ( $title_new !== $title ) {
			wp_update_post([ 'ID'=>$post_id, 'post_title'=>$title_new ]);
		}
		if ( $content !== (string)$ctx['content'] ) {
			wp_update_post([ 'ID'=>$post_id, 'post_content'=>$content ]);
		}
		RankMathWriter::apply_meta($post_id, [
			'title'            => $title_new,
			'meta_description' => $meta_new,
			'focus_keyword'    => $focus_kw,
		]);
	}

	// ---------- Yardımcı kontroller ----------

	private static function first_paragraph_starts_with_kw( string $html, string $kw ) : bool {
		if ( $kw === '' ) return false;
		if ( preg_match('/<p\b[^>]*>(.*?)<\/p>/is', $html, $m) ) {
			$inner = trim( wp_strip_all_tags($m[1]) );
			return ( stripos($inner, $kw) === 0 );
		}
		return false;
	}

	private static function kw_in_heading( string $html, string $kw ) : bool {
		if ( $kw === '' ) return false;
		return (bool) preg_match('/<(h[2-3])\b[^>]*>[^<]*'.preg_quote($kw,'/').'[^<]*<\/\1>/iu', $html);
	}

	private static function has_image( string $html ) : bool {
		return (bool) preg_match('/<img\b[^>]*>/i', $html);
	}

	private static function has_internal_link( string $html ) : bool {
		if ( strpos($html, 'SM_INT_LINK:') !== false ) return true;
		// site içi link: href="/..." veya site URL
		$home = preg_quote( home_url(), '/' );
		return (bool) preg_match('/<a\b[^>]*href=("|\')(?:\/|'.$home.')[^"\']+\1/i', $html);
	}

	private static function has_external_link( string $html ) : bool {
		if ( strpos($html, 'SM_EXT_LINK:') !== false ) return true;
		$home = preg_quote( home_url(), '/' );
		return (bool) preg_match('/<a\b[^>]*href=("|\')(https?:\/\/(?!'.$home.'))[^"\']+\1/i', $html);
	}
}
