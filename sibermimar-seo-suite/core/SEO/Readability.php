<?php
/**
 * Readability: Türkçe odaklı basit okunabilirlik ölçümleri
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\SEO;
if ( ! defined('ABSPATH') ) { exit; }

final class Readability {

	/**
	 * Basit TR okunabilirlik skoru (0–100; yüksek = kolay).
	 * Heuristik: cümle uzunluğu, yaklaşık hece sayımı.
	 */
	public static function score_tr( string $html ) : array {
		$text = wp_strip_all_tags($html);
		$text = trim(preg_replace('/\s+/', ' ', $text));

		$sentences = preg_split('/(?<=[\.\!\?])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
		$sent_count = max(1, count($sentences));
		$words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
		$word_count = max(1, count($words));

		$avg_words_per_sentence = $word_count / $sent_count;

		$syllables = 0;
		foreach ($words as $w) {
			$syllables += self::approx_syllables_tr($w);
		}
		$syllables_per_word = $syllables / $word_count;

		// Flesch'e benzer bir skala ama TR için düzeltilmiş katsayılarla
		$score = 206.835 - (1.1 * $avg_words_per_sentence) - (70 * $syllables_per_word);
		$score = max(0, min(100, $score));

		return [
			'score' => round($score),
			'sentences' => $sent_count,
			'words' => $word_count,
			'avg_wps' => round($avg_words_per_sentence, 2),
			'syllables_per_word' => round($syllables_per_word, 2),
		];
	}

	private static function approx_syllables_tr( string $w ) : int {
		// Türkçe sesli harfler
		$vowels = 'aeıioöuüAEIİOÖUÜ';
		$count = 0;
		$len = mb_strlen($w);
		for ($i=0; $i<$len; $i++){
			$ch = mb_substr($w, $i, 1);
			if ( mb_strpos($vowels, $ch) !== false ) $count++;
		}
		return max(1, $count);
	}
}
