<?php
/**
 * TagGenerator: Etiket üretimi ve genişletme
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Content;
if ( ! defined('ABSPATH') ) { exit; }

final class TagGenerator {

	/** Var olanları zenginleştir; tekrarları sil; 30+ hedefle */
	public static function augment( array $tags, string $topic, string $focus_kw ) : array {
		$base = array_map('trim', $tags);
		$base[] = $focus_kw;
		foreach ( explode(' ', $focus_kw) as $w ) {
			if ( mb_strlen($w) > 3 ) $base[] = $w;
		}
		foreach ( preg_split('/[,\-\/]+/', $topic) as $p ) {
			$p = trim($p);
			if ( mb_strlen($p) > 3 ) $base[] = $p;
		}
		$extra = [
			'rehber','ipuçları','2025','fiyat','karşılaştırma','avantajlar','dezavantajlar','sık sorulan sorular',
			'nasıl yapılır','detaylı inceleme','güncel'
		];
		$base = array_merge($base, $extra);

		// normalize
		$out = [];
		foreach ($base as $t) {
			$t = trim( preg_replace('/\s+/', ' ', $t) );
			if ( $t !== '' ) $out[] = mb_strtolower($t);
		}
		$out = array_values(array_unique($out));

		// en az 30 etikete tamamla (gerekirse varyant türet)
		while ( count($out) < 30 ) {
			$out[] = $focus_kw . ' ' . (count($out)+1);
			$out = array_values(array_unique($out));
		}
		return $out;
	}
}
