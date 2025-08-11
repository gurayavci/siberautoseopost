<?php
/**
 * TitleAB: Başlık A/B testi (frontend ve Rank Math title entegrasyonu)
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\SEO;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class TitleAB {

	public static function boot() : void {
		add_filter('the_title', [__CLASS__, 'filter_the_title'], 9, 2);
		add_filter('pre_get_document_title', [__CLASS__, 'filter_doc_title'], 9);
		// Rank Math başlığı (ön uç)
		add_filter('rank_math/frontend/title', [__CLASS__, 'filter_rankmath_title'], 9);
	}

	private static function enabled() : bool {
		$opt = Options::get();
		return ! empty($opt['ab']['enabled']);
	}

	public static function filter_the_title( $title, $post_id ){
		if ( ! self::enabled() || ! is_singular('post') || (int)get_queried_object_id() !== (int)$post_id ) return $title;
		$alt = self::choose_variant($post_id);
		return $alt ?: $title;
	}

	public static function filter_doc_title( $title ){
		if ( ! self::enabled() || ! is_singular('post') ) return $title;
		$alt = self::choose_variant( get_queried_object_id() );
		return $alt ?: $title;
	}

	public static function filter_rankmath_title( $title ){
		if ( ! self::enabled() || ! is_singular('post') ) return $title;
		$alt = self::choose_variant( get_queried_object_id() );
		return $alt ?: $title;
	}

	private static function choose_variant( int $post_id ) : string {
		$a = get_post_meta($post_id, 'sm_ab_title_a', true);
		$b = get_post_meta($post_id, 'sm_ab_title_b', true);
		if ( ! $a || ! $b ) return '';

		$method = Options::get('ab.method', 'cookie');
		if ( $method === 'day' ) {
			// Tek/çift güne göre
			$day = (int) current_time('d');
			return ($day % 2 === 0) ? $a : $b;
		}

		// Cookie yöntemi
		$key = 'sm_ab_'.$post_id;
		if ( empty($_COOKIE[$key]) ) {
			$val = (mt_rand(0,1) === 0) ? 'A' : 'B';
			$days = max(1, (int) Options::get('ab.cookie_days', 14));
			setcookie($key, $val, time() + $days*DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true);
			$_COOKIE[$key] = $val;
		}
		return ($_COOKIE[$key] === 'A') ? $a : $b;
	}
}
