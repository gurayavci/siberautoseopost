<?php
/**
 * JSONGuard: LLM JSON çıktısını doğrula & onar
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\LLM;
if ( ! defined('ABSPATH') ) { exit; }

final class JSONGuard {

	/**
	 * Verilen ham metni şemaya uygun JSON'a onarmaya çalışır.
	 * @return array { ok:bool, data?:array, error?:string, attempts:int }
	 */
	public static function repair_to_schema( string $raw, array $schema, array $opts = [] ) : array {
		$max = intval($opts['max_repairs'] ?? 3);
		$attempts = 0;
		$last_err = 'unknown';

		$txt = self::strip_code_fences($raw);

		while ( $attempts < $max ) {
			$attempts++;

			$parsed = json_decode($txt, true);
			if ( is_array($parsed) ) {
				$valid = self::validate_schema($parsed, $schema);
				if ( $valid === true ) {
					return [ 'ok'=>true, 'data'=>$parsed, 'attempts'=>$attempts ];
				}
				$last_err = 'schema: ' . $valid;
			} else {
				$last_err = 'json_decode: ' . json_last_error_msg();
			}

			// basit onarım denemeleri
			$txt = self::basic_fixes($txt);
		}

		return [ 'ok'=>false, 'error'=>$last_err, 'attempts'=>$attempts ];
	}

	private static function strip_code_fences( string $s ) : string {
		$s = trim($s);
		// ```json ... ``` veya ``` ... ```
		$s = preg_replace('/^```(?:json)?\s*/i', '', $s);
		$s = preg_replace('/```$/', '', $s);
		// Satır başı/sonu bom vs
		return trim($s);
	}

	private static function basic_fixes( string $s ) : string {
		// trailing comma
		$s = preg_replace('/,\s*([}\]])/', '$1', $s);
		// invalid quotes for keys? (basitleştirilmiş yok say)
		// UTF-8 sorunlarını hafiflet
		$s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
		return trim($s);
	}

	/** Çok basit schema doğrulama (required & type) */
	private static function validate_schema( $data, array $schema ) {
		if ( ($schema['type']??'object') !== 'object' ) return true;
		if ( !is_array($data) ) return 'root not object';

		// required
		if ( !empty($schema['required']) ) {
			foreach ($schema['required'] as $rk) {
				if ( !array_key_exists($rk, $data) ) return "missing required: {$rk}";
			}
		}
		// properties type check (kısmi)
		if ( !empty($schema['properties']) ) {
			foreach ($schema['properties'] as $k => $prop ) {
				if ( !array_key_exists($k, $data) ) continue;
				$v = $data[$k];
				$t = $prop['type'] ?? null;
				if ( $t === 'string' && !is_string($v) ) return "prop {$k} not string";
				if ( $t === 'array'  && !is_array($v) )  return "prop {$k} not array";
			}
		}
		return true;
	}
}
