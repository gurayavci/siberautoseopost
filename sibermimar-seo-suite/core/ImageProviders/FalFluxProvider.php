<?php
/**
 * FalFluxProvider: fal.ai Flux.1‑schnell entegrasyonu (senkron basit akış)
 * Author: SiberMimar 'Güray Avcı'
 *
 * Not: fal.ai için API anahtarı gereklidir. Ücretli/ücretsiz planına göre sınırlamalar değişebilir.
 * Burada temel bir run uç noktası örneği verilmiştir.
 */

namespace SiberMimar\SEOSuite\ImageProviders;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class FalFluxProvider {

	public static function generate( string $prompt, array $opts = [] ) : array {
		$timeout = intval($opts['timeout'] ?? 60);
		$api_key = Options::get('image.api_key_flux', '');
		if ( empty($api_key) ) {
			return [ 'ok'=>false, 'error'=>'Flux için API anahtarı yok' ];
		}

		// Örnek uç nokta (fal.ai tarafında güncel endpoint değişebilir)
		$url = 'https://api.fal.ai/v1/run/fal-ai/flux/dev';

		$payload = [
			'prompt' => $prompt,
			'num_images' => 1,
			'image_size' => '768x512',
		];

		$args = [
			'timeout' => $timeout,
			'headers' => [
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			],
			'body' => wp_json_encode($payload),
		];

		$res = wp_safe_remote_post($url, $args);
		if ( is_wp_error($res) ) return [ 'ok'=>false, 'error'=>$res->get_error_message() ];

		$code = wp_remote_retrieve_response_code($res);
		$body = wp_remote_retrieve_body($res);
		if ( $code < 200 || $code >= 300 ) {
			return [ 'ok'=>false, 'error'=>'Flux HTTP '.$code.' '.$body ];
		}

		$data = json_decode($body, true);
		// Varsayımsal yanıt yapısı: images[0].b64
		$b64 = $data['images'][0]['b64'] ?? '';
		if ( ! $b64 ) return [ 'ok'=>false, 'error'=>'Flux çıktı boş' ];

		$bytes = base64_decode($b64);
		if ( $bytes === false ) return [ 'ok'=>false, 'error'=>'Flux base64 decode hatası' ];

		return [ 'ok'=>true, 'bytes'=>$bytes, 'mime'=>'image/png' ];
	}
}
