<?php
/**
 * RankMathWriter: Rank Math meta yazımı ve yardımcıları
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\SEO;
if ( ! defined('ABSPATH') ) { exit; }

final class RankMathWriter {

	/**
	 * Rank Math ile uyumlu meta alanlarını yazar.
	 * @param int   $post_id
	 * @param array $data ['title','meta_description','focus_keyword','pillar'=>bool]
	 */
	public static function apply_meta( int $post_id, array $data ) : void {
		$title  = trim( (string)($data['title'] ?? '') );
		$desc   = trim( (string)($data['meta_description'] ?? '') );
		$focus  = trim( (string)($data['focus_keyword'] ?? '') );
		$pillar = !empty($data['pillar']);

		if ( $focus !== '' ) {
			update_post_meta($post_id, 'rank_math_focus_keyword', $focus);
		}
		if ( $desc !== '' ) {
			update_post_meta($post_id, 'rank_math_description', $desc);
		}
		if ( $title !== '' ) {
			// Rank Math title meta anahtarı
			update_post_meta($post_id, 'rank_math_title', $title);
		}
		update_post_meta($post_id, 'rank_math_pillar_content', $pillar ? 'on' : 'off');
	}

	/**
	 * Başlık < 60 ve odak KW başta mı? Değilse düzeltir.
	 * @return string düzeltilmiş başlık
	 */
	public static function enforce_title( string $title, string $focus_kw, int $max = 60 ) : string {
		$t = wp_strip_all_tags($title);
		$f = trim($focus_kw);

		// Odak başta değilse başa taşı
		if ( $f !== '' ) {
			$lower = mb_strtolower($t);
			if ( strpos($lower, mb_strtolower($f)) !== 0 ) {
				$t = $f . ': ' . ltrim($t);
			}
		}
		// Kes
		if ( mb_strlen($t) > $max ) {
			$t = mb_substr($t, 0, $max - 1) . '…';
		}
		return $t;
	}

	/**
	 * Meta açıklaması 140–160 aralığına zorla.
	 */
	public static function enforce_meta_description( string $desc, int $min = 140, int $max = 160 ) : string {
		$d = trim( wp_strip_all_tags($desc) );
		$len = mb_strlen($d);
		if ( $len < $min ) {
			// Sonuna doğal bir genişletme ekle
			$pad = ' Daha fazla bilgi için yazımızın tamamını inceleyin.';
			while ( mb_strlen($d . $pad) < $min ) {
				$d .= ' ' . $pad;
			}
			$d .= $pad;
		}
		if ( mb_strlen($d) > $max ) {
			$d = mb_substr($d, 0, $max - 1) . '…';
		}
		return $d;
	}
}
