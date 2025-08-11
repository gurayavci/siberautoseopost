<?php
/**
 * SiberMimar SEO Suite – LLMClient (v1.8 – schema‑aware fallback + retry)
 * Author: SiberMimar 'Güray Avcı'
 *
 * Özellikler:
 *  - Options tabanlı yapılandırma (API key, model, timeout, temp, max tokens)
 *  - 408/429/5xx/Cloudflare 52x ve cURL 28'de otomatik retry + backoff
 *  - Model JSON şemasını desteklemiyorsa (400/response_format hatası) otomatik
 *    olarak düz tamamlama moduna düşer; üst katman JSONGuard ile toparlar.
 */

namespace SiberMimar\SEOSuite\LLM;

if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class LLMClient
{
    /** @var array */
    private $cfg;

    public function __construct(array $cfg = []) {

        $this->cfg = array_merge([
            'provider'       => 'openrouter',
            'profile'        => 'Free',       // Free|Pro
            'force_language' => 'tr-TR',
            'timeout'        => 45,           // saniye; Options'tan override edilir
            'model'          => '',
        ], $cfg);

        // LLM ayarlarını Options'tan çek
        $llm = Options::get('llm', []);
        if (!is_array($llm)) { $llm = []; }

        // API Keys
        $this->cfg['openrouter_api_key'] = (string)($llm['api_key_openrouter'] ?? '');
        $this->cfg['openai_api_key']     = (string)($llm['api_key_openai'] ?? '');

        // Varsayılan model – profile'a göre seç
        if (empty($this->cfg['model'])) {
            $profile = $this->cfg['profile'] ?: 'Free';
            if ($profile === 'Pro' && !empty($llm['model_pro'])) {
                $this->cfg['model'] = (string)$llm['model_pro'];
            } elseif (!empty($llm['model_free'])) {
                $this->cfg['model'] = (string)$llm['model_free'];
            } elseif (!empty($llm['article_model'])) {
                $this->cfg['model'] = (string)$llm['article_model']; // geriye dönük destek
            } elseif (!empty($llm['default_model'])) {
                $this->cfg['model'] = (string)$llm['default_model'];
            } else {
                $this->cfg['model'] = 'openrouter/auto';
            }
        }

        // Timeout'u Options'tan al (LLM Ayarları > Timeout)
        $this->cfg['timeout'] = (int) Options::getTimeout( (int)$this->cfg['timeout'] );
        if ($this->cfg['timeout'] < 30) { $this->cfg['timeout'] = 45; } // alt sınır
    }

    /* ============================
     *   Public Compatibility API
     * ============================ */

    public function complete_structured(string $system, string $prompt, array $schema = [], array $params = []) {
        // Şema ile dene; 400/uygunsuzlukta düz tamamlama fallback
        try {
            return $this->call_openrouter_structured($system, $prompt, $schema, $params);
        } catch (\RuntimeException $e) {
            $msg = strtolower($e->getMessage());
            if (
                strpos($msg, 'response_format') !== false ||
                strpos($msg, 'json_schema')     !== false ||
                strpos($msg, 'unsupported')     !== false ||
                strpos($msg, '400')             !== false
            ) {
                // fallback: düz tamamlama
                return $this->call_openrouter_plain($system, $prompt, $params);
            }
            throw $e;
        }
    }
    public function completeJSON(string $system, string $prompt, array $schema = [], array $params = []) {
        return $this->complete_structured($system, $prompt, $schema, $params);
    }
    public function complete_with_schema(string $system, string $prompt, array $schema = [], array $params = []) {
        return $this->complete_structured($system, $prompt, $schema, $params);
    }
    public function completeStructured(string $system, string $prompt, array $schema = [], array $params = []) {
        return $this->complete_structured($system, $prompt, $schema, $params);
    }
    public function create_structured(string $system, string $prompt, array $schema = [], array $params = []) {
        return $this->complete_structured($system, $prompt, $schema, $params);
    }
    public function generate_json(string $system, string $prompt, array $schema = [], array $params = []) {
        return $this->complete_structured($system, $prompt, $schema, $params);
    }
    public function complete(string $system, string $prompt, array $params = []) {
        return $this->call_openrouter_plain($system, $prompt, $params);
    }

    /* ============================
     *   OpenRouter – Core Calls
     * ============================ */

    private function call_openrouter_structured(string $system, string $prompt, array $schema, array $params) {
        $api_key = $this->cfg['openrouter_api_key'];
        if (empty($api_key)) {
            throw new \RuntimeException('OpenRouter API key bulunamadı (LLM Ayarları).');
        }

        $model       = $this->resolve_model($params);
        $temperature = isset($params['temperature']) ? (float)$params['temperature'] : Options::getTemperature(0.4);
        $max_tokens  = isset($params['max_tokens'])  ? (int)$params['max_tokens']  : Options::getMaxTokens(1800);
        $timeout     = (int)($this->cfg['timeout'] ?? 45);

        // Türkçe zorlaması
        $system = $this->force_turkish($system);

        $payload = [
            'model'    => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $prompt],
            ],
            'response_format' => [
                'type'        => 'json_schema',
                'json_schema' => [ 'name' => 'sm_schema', 'schema' => $schema ],
            ],
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
        ];

        return $this->http_with_retry($payload, $timeout, true);
    }

    private function call_openrouter_plain(string $system, string $prompt, array $params) {
        $api_key = $this->cfg['openrouter_api_key'];
        if (empty($api_key)) {
            throw new \RuntimeException('OpenRouter API key bulunamadı (LLM Ayarları).');
        }

        $model       = $this->resolve_model($params);
        $temperature = isset($params['temperature']) ? (float)$params['temperature'] : Options::getTemperature(0.4);
        $max_tokens  = isset($params['max_tokens'])  ? (int)$params['max_tokens']  : Options::getMaxTokens(1800);
        $timeout     = (int)($this->cfg['timeout'] ?? 45);

        $system = $this->force_turkish($system);

        $payload = [
            'model'    => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $prompt],
            ],
            'temperature' => $temperature,
            'max_tokens'  => $max_tokens,
        ];

        return $this->http_with_retry($payload, $timeout, false);
    }

    /* ============================
     *   Helpers
     * ============================ */

    private function resolve_model(array $params) : string {
        $model = isset($params['model']) && $params['model']
            ? (string)$params['model']
            : (string)$this->cfg['model'];

        if ($model === '' ) { $model = 'openrouter/auto'; }
        return $model;
    }

    private function force_turkish(string $system) : string {
        $force = trim((string)($this->cfg['force_language'] ?? ''));
        if ($force !== '') {
            $system = rtrim($system) . "\n\nDİL: Yalnızca Türkçe (tr-TR) yanıtlarsın.";
        }
        return $system;
    }

    /**
     * WP_HTTP ile OpenRouter çağrısı – retry/backoff
     * $structured = true ise response_format içerir; 400/uyumsuzlukta exception atar
     * (üst katman fallback ile düz tamamlama dener).
     */
    private function http_with_retry(array $payload, int $timeout_initial, bool $structured) {
        $url   = 'https://openrouter.ai/api/v1/chat/completions';
        $key   = (string)$this->cfg['openrouter_api_key'];
        $tries = 3;

        $timeout   = $timeout_initial;
        $maxTokens = isset($payload['max_tokens']) ? (int)$payload['max_tokens'] : 1800;

        for ($i = 1; $i <= $tries; $i++) {

            $args = [
                'headers' => [
                    'Authorization' => 'Bearer ' . $key,
                    'Content-Type'  => 'application/json',
                    'HTTP-Referer'  => home_url('/'),
                    'X-Title'       => 'SiberMimar SEO Suite',
                ],
                'timeout'     => $timeout,
                'redirection' => 0,
                'httpversion' => '1.1',
                'blocking'    => true,
                'body'        => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
            ];

            $res = wp_remote_post($url, $args);

            // WP_Error (ör. cURL 28)
            if ( is_wp_error($res) ) {
                if ($i < $tries && $this->should_retry_wp_error($res)) {
                    $this->backoff($i);
                    $timeout   += 20;
                    $maxTokens = (int) floor($maxTokens * ($i === 1 ? 0.75 : 0.60));
                    $payload['max_tokens'] = $maxTokens;
                    continue;
                }
                throw new \RuntimeException('LLM HTTP Hatası: ' . $res->get_error_message());
            }

            $code = (int) wp_remote_retrieve_response_code($res);
            $body = (string) wp_remote_retrieve_body($res);

            // 2xx ise parse etmeye çalış
            if ( $code >= 200 && $code < 300 ) {
                $json = json_decode($body, true);
                if (is_array($json)) {
                    $content = '';
                    if (isset($json['choices'][0]['message']['content'])) {
                        $content = (string)$json['choices'][0]['message']['content'];
                    } elseif (isset($json['choices'][0]['content'])) {
                        $content = (string)$json['choices'][0]['content'];
                    }
                    return $content !== '' ? $content : $body;
                }

                // JSON parse edilemezse ve deneme hakkı varsa – muhtemelen kısmi içerik
                if ($i < $tries) {
                    $this->backoff($i);
                    $timeout   += 20;
                    $maxTokens = (int) floor($maxTokens * ($i === 1 ? 0.75 : 0.60));
                    $payload['max_tokens'] = $maxTokens;
                    continue;
                }
                throw new \RuntimeException('LLM geçersiz yanıt içeriği (JSON parse edilemedi).');
            }

            // 400 ise ve şemalı istek yapıyorsak, muhtemelen response_format desteği yok
            if ($code === 400 && $structured && $this->mentions_schema_unsupported($body)) {
                throw new \RuntimeException('400 – Model response_format/json_schema desteklemiyor.');
            }

            // 408/429/5xx/Cloudflare 52x – tekrar dene
            if ( $i < $tries && $this->should_retry_status($code, $body) ) {
                $this->backoff($i, $code);
                $timeout   += 20;
                $maxTokens = (int) floor($maxTokens * ($i === 1 ? 0.75 : 0.60));
                $payload['max_tokens'] = $maxTokens;
                continue;
            }

            // Başarısız
            throw new \RuntimeException('LLM HTTP Hatası: ' . $code . ' ' . $body);
        }

        throw new \RuntimeException('LLM isteği başarısız.');
    }

    private function mentions_schema_unsupported(string $body) : bool {
        $b = strtolower($body);
        return strpos($b, 'response_format') !== false
            || strpos($b, 'json_schema') !== false
            || strpos($b, 'unsupported') !== false
            || strpos($b, 'not supported') !== false;
    }

    private function should_retry_wp_error(\WP_Error $err) : bool {
        $msg = strtolower($err->get_error_message());
        return (strpos($msg, 'operation timed out') !== false)
            || (strpos($msg, 'timed out after') !== false)
            || (strpos($msg, 'could not resolve host') !== false)
            || (strpos($msg, 'ssl') !== false);
    }

    private function should_retry_status(int $code, string $body) : bool {
        if ($code === 429 || $code === 408) return true;
        if ($code >= 500 && $code < 600)   return true;
        // Cloudflare 52x
        if (in_array($code, [520, 521, 522, 523, 524, 525, 526], true)) return true;
        if (stripos($body, 'retry') !== false && stripos($body, 'rate') !== false) return true;
        return false;
    }

    private function backoff(int $attempt, int $code = 0) : void {
        $mult = ($attempt === 1) ? 1.2 : 2.4;
        if ($code === 429) { $mult += 1.0; }
        usleep( (int) round($mult * 1_000_000) );
    }
}
