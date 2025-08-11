<?php
/**
 * SiberMimar SEO Suite – Options Helper (v2.4)
 * Author: SiberMimar 'Güray Avcı'
 *
 * Tek option: sm_suite_settings
 * - Şema tabanlı sanitize
 * - Noktalı path (llm.model_free vb.) ile get()
 */

namespace SiberMimar\SEOSuite\Support;

if ( ! defined('ABSPATH') ) { exit; }

final class Options {

    const OPTION_KEY = 'sm_suite_settings';
    const MODEL_CAPS_TRANSIENT = 'sm_suite_model_caps_'; // + md5($model)

    /** Şema (varsayılanlar) */
    private static function schema() : array {
        return [
            'llm' => [
                'api_key_openrouter' => '',
                'api_key_openai'     => '',
                'model_free'         => 'openrouter/auto',
                'model_pro'          => '',
                'timeout'            => 60,     // sn
                'temperature'        => 0.4,
                'max_tokens'         => 1800,
                'force_language'     => 'tr-TR',

                // Görsel üretim
                'image_provider'     => 'stable_horde', // stable_horde | fal_flux | none
                'image_model'        => '',

                // Stable Horde alanları
                'stable_horde' => [
                    'api_key'  => '',
                    'base_url' => 'https://aihorde.net/api',
                ],
            ],
        ];
    }

    /** Option'ı ham döndür (şema + mevcutlar birleştirilir) */
    public static function all() : array {
        $saved = get_option(self::OPTION_KEY, []);
        if (!is_array($saved)) $saved = [];
        return self::deep_merge(self::schema(), $saved);
    }

    /** Path (dot) ile okuma */
    public static function get(string $path, $default = null) {
        $arr = self::all();
        if ($path === '' ) return $arr;

        $keys = explode('.', $path);
        foreach ($keys as $k) {
            if (!is_array($arr) || !array_key_exists($k, $arr)) {
                return $default;
            }
            $arr = $arr[$k];
        }
        return $arr;
    }

    /** LLM profil adı (bilgi amaçlı) */
    public static function getProfile(string $fallback = 'Free') : string {
        // Şimdilik sadece bilgi için döndürülüyor
        return $fallback;
    }

    public static function getTimeout(int $fallback = 60) : int {
        $v = (int) self::get('llm.timeout', $fallback);
        return $v > 0 ? $v : $fallback;
    }

    public static function getTemperature(float $fallback = 0.4) : float {
        $v = (float) self::get('llm.temperature', $fallback);
        return ($v >= 0 && $v <= 2) ? $v : $fallback;
    }

    public static function getMaxTokens(int $fallback = 1800) : int {
        $v = (int) self::get('llm.max_tokens', $fallback);
        return $v > 0 ? $v : $fallback;
    }

    public static function getArticleModel(string $fallback = '') : string {
        // Manual Composer’da bilgi satırı için
        $pro = (string) self::get('llm.model_pro', '');
        $free = (string) self::get('llm.model_free', '');
        return $pro ?: ($free ?: $fallback);
    }

    public static function getImageModel(string $fallback = '') : string {
        return (string) self::get('llm.image_model', $fallback);
    }

    public static function getImageProvider(string $fallback = 'stable_horde') : string {
        $v = (string) self::get('llm.image_provider', $fallback);
        return $v ?: $fallback;
    }

    /** JSON şema testi sonucu cache (manual composer rozet için) */
    public static function setModelCaps(string $model, array $caps, int $ttl = DAY_IN_SECONDS) : void {
        if ($model === '') return;
        set_transient(self::MODEL_CAPS_TRANSIENT . md5($model), [
            'model'      => $model,
            'caps'       => $caps,
            'tested_at'  => time(),
        ], $ttl);
    }

    public static function getModelCaps(string $model) : ?array {
        if ($model === '') return null;
        $v = get_transient(self::MODEL_CAPS_TRANSIENT . md5($model));
        return (is_array($v) && isset($v['caps'])) ? $v : null;
    }

    /** Kaydetme (POST'tan) */
    public static function save_from_post(array $post) : void {
        $current = self::all();

        // LLM
        $current['llm']['api_key_openrouter'] = self::san_key($post['llm']['api_key_openrouter'] ?? '');
        $current['llm']['api_key_openai']     = self::san_key($post['llm']['api_key_openai'] ?? '');
        $current['llm']['model_free']         = self::san_text($post['llm']['model_free'] ?? 'openrouter/auto');
        $current['llm']['model_pro']          = self::san_text($post['llm']['model_pro'] ?? '');
        $current['llm']['timeout']            = max(15, (int)($post['llm']['timeout'] ?? 60));
        $current['llm']['temperature']        = self::san_float($post['llm']['temperature'] ?? 0.4, 0.0, 2.0, 0.4);
        $current['llm']['max_tokens']         = max(256, (int)($post['llm']['max_tokens'] ?? 1800));
        $current['llm']['force_language']     = self::san_text($post['llm']['force_language'] ?? 'tr-TR');

        $current['llm']['image_provider']     = self::san_choice($post['llm']['image_provider'] ?? 'stable_horde', ['stable_horde','fal_flux','none'], 'stable_horde');
        $current['llm']['image_model']        = self::san_text($post['llm']['image_model'] ?? '');

        // Stable Horde
        $current['llm']['stable_horde']['api_key']  = self::san_key($post['llm']['stable_horde']['api_key'] ?? '');
        $current['llm']['stable_horde']['base_url'] = self::san_url($post['llm']['stable_horde']['base_url'] ?? 'https://aihorde.net/api');

        update_option(self::OPTION_KEY, $current, false);
    }

    /* === Sanitize yardımcıları === */

    private static function san_text($v) : string {
        $v = (string) $v;
        $v = wp_kses_post($v);
        $v = trim(preg_replace('/\s+/', ' ', $v));
        return $v;
    }

    private static function san_key($v) : string {
        $v = trim((string)$v);
        // API anahtarlarında +/_- ve nokta da yaygın; filtreyi esnek tut.
        $v = preg_replace('/[^A-Za-z0-9_\-\.\|\:\~]+/', '', $v);
        return $v;
    }

    private static function san_url($v) : string {
        $v = trim((string)$v);
        if ($v === '') return '';
        $v = esc_url_raw($v);
        // Sonda / olmasın
        return rtrim($v, '/');
    }

    private static function san_float($v, float $min, float $max, float $def) : float {
        $v = (float) $v;
        if ($v < $min || $v > $max) return $def;
        return $v;
    }

    private static function san_choice($v, array $choices, $def) {
        return in_array($v, $choices, true) ? $v : $def;
    }

    /** Basit derin birleştirme (saved üzerine schema varsayılanları) */
    private static function deep_merge(array $base, array $over) : array {
        foreach ($over as $k => $v) {
            if (is_array($v) && isset($base[$k]) && is_array($base[$k])) {
                $base[$k] = self::deep_merge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }
        return $base;
    }
}
