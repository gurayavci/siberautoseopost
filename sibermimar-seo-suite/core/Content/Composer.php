<?php
/**
 * SiberMimar SEO Suite – Content Composer (v1.2, compatibility)
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Content;

use SiberMimar\SEOSuite\LLM\LLMClient;
use SiberMimar\SEOSuite\LLM\PromptTemplates;
use SiberMimar\SEOSuite\LLM\JSONGuard;

if ( ! defined('ABSPATH') ) { exit; }

final class Composer {

    /**
     * Manual Composer: konu girdisinden ön-üretim (önizleme) yapar.
     * - PromptTemplates::manual_prefill() ile şablon & şema alır
     * - LLMClient ile yapılandırılmış JSON döndürür (çoklu-metod uyumluluğu)
     * - JSONGuard ile doğrular/onarır
     */
    public static function prefill_from_topic(string $topic, array $args = []) : array {
        $args = is_array($args) ? $args : [];

        // Şablon/Şema
        if ( ! method_exists(PromptTemplates::class, 'manual_prefill') ) {
            $tpl = self::fallback_template($topic);
        } else {
            $tpl = PromptTemplates::manual_prefill($topic, $args);
        }

        // LLM Client
        $profile = $args['model_profile'] ?? 'Free';
        $timeout = isset($args['timeout']) ? (int)$args['timeout'] : 45;

        $client = new LLMClient([
            'force_language' => 'tr-TR',
            'timeout'        => $timeout,
            'profile'        => $profile,
        ]);

        // Yapılandırılmış yanıtı üret (metod adı uyumluluğu)
        $raw = self::call_llm_structured($client, $tpl, [
            'temperature' => isset($args['temperature']) ? (float)$args['temperature'] : 0.4,
            'max_tokens'  => isset($args['max_tokens']) ? (int)$args['max_tokens'] : 1800,
        ]);

        // JSONGuard – şemaya göre doğrula/onar
        $guarded = JSONGuard::validate_and_repair($raw, $tpl['schema'] ?? null, 3);

        // Son düzenleme
        $out = [
            'title'            => trim((string)($guarded['title'] ?? '')),
            'summary'          => trim((string)($guarded['summary'] ?? '')),
            'body'             => (string)($guarded['body'] ?? ''),
            'tags'             => array_values(array_filter(array_map('strval', (array)($guarded['tags'] ?? [])))),
            'focus_keyword'    => trim((string)($guarded['focus_keyword'] ?? '')),
            'meta_title'       => trim((string)($guarded['meta_title'] ?? '')),
            'meta_description' => trim((string)($guarded['meta_description'] ?? '')),
            'image_prompt'     => trim((string)($guarded['image_prompt'] ?? '')),
            'slug'             => trim((string)($guarded['slug'] ?? '')),
        ];

        if (count($out['tags']) < 30) {
            $seed = array_filter(array_unique(array_map('trim', array_merge(
                (array)$out['tags'],
                self::expand_tags_from_text($out['body']),
                self::expand_tags_from_text($out['summary']),
                $out['focus_keyword'] ? [$out['focus_keyword']] : [],
                [$topic]
            ))));
            $out['tags'] = array_slice($seed, 0, 60);
        }

        return $out;
    }

    /**
     * LLMClient içerisindeki farklı metod adlarıyla uyum:
     * Sırayla dener:
     *   - completeJSON($system,$prompt,$schema,$opts)
     *   - complete_with_schema(...)
     *   - completeStructured(...)
     *   - create_structured(...)
     *   - generate_json(...)
     *   - complete($system,$prompt,$opts)  // şemasız – JSONGuard ile onarmaya çalışır
     */
    private static function call_llm_structured($client, array $tpl, array $opts = []) : array {
        $system = (string)($tpl['system'] ?? '');
        $prompt = (string)($tpl['prompt'] ?? '');
        $schema = (array) ($tpl['schema'] ?? []);

        $candidates = [
            'completeJSON',
            'complete_with_schema',
            'completeStructured',
            'create_structured',
            'generate_json',
        ];

        foreach ($candidates as $method) {
            if (method_exists($client, $method)) {
                $res = $client->{$method}($system, $prompt, $schema, $opts);
                // Bazı client'lar string döner; bazıları dizi
                if (is_string($res)) {
                    $decoded = json_decode($res, true);
                    if (is_array($decoded)) { return $decoded; }
                    // JSON değilse, JSONGuard'a ham string verelim
                    return ['__raw' => $res];
                }
                if (is_array($res)) {
                    return $res;
                }
            }
        }

        // Hiçbiri yoksa son çare düz tamamlama:
        if (method_exists($client, 'complete')) {
            $raw = $client->complete($system, $prompt, $opts);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) { return $decoded; }
                return ['__raw' => $raw];
            }
            if (is_array($raw)) {
                return $raw;
            }
        }

        // Hâlâ olmazsa anlaşılır bir hata fırlat
        throw new \RuntimeException('LLMClient içinde yapılandırılmış çıktı üreten bir metod bulunamadı (completeJSON/complete_with_schema/completeStructured).');
    }

    /** Acil durum için minimal şablon */
    private static function fallback_template(string $topic) : array {
        return [
            'system' => "Türkçe içerik üret. Sadece JSON döndür.",
            'prompt' => "Konu: {$topic}\nBaşlık, özet, gövde(900+ kelime), tags(30+), focus_keyword, meta_title, meta_description, image_prompt, slug alanlarını JSON üret.",
            'schema' => [
                "type"=>"object",
                "properties"=>[
                    "title"=>["type"=>"string"],
                    "summary"=>["type"=>"string"],
                    "body"=>["type"=>"string"],
                    "tags"=>["type"=>"array","items"=>["type"=>"string"]],
                    "focus_keyword"=>["type"=>"string"],
                    "meta_title"=>["type"=>"string"],
                    "meta_description"=>["type"=>"string"],
                    "image_prompt"=>["type"=>"string"],
                    "slug"=>["type"=>"string"],
                ],
                "required"=>["title","summary","body","tags","focus_keyword","meta_title","meta_description","image_prompt","slug"],
                "additionalProperties"=>false
            ],
        ];
    }

    /** Basit etiket türetici */
    private static function expand_tags_from_text(string $text) : array {
        $text = mb_strtolower(strip_tags($text), 'UTF-8');
        $text = preg_replace('/[^a-z0-9ğüşöçıİĞÜŞÖÇ\s\-]/u', ' ', $text);
        $words = preg_split('/\s+/u', (string)$text, -1, PREG_SPLIT_NO_EMPTY);

        $stop = [
            've','ile','bir','da','de','bu','şu','o','için','gibi','çok','az','en','içinde','olarak','ancak','fakat',
            'veya','ya','ki','mi','ama','hem','hemde','ise','daha','her','herkes','şey','şeyler','üzerine','üzere',
            'i','ii','iii','iv','v','a','b','c','ç','d','e','f','g','h','ı','i','j','k','l','m','n','o','ö','p','r','s','ş','t','u','ü','v','y','z'
        ];

        $freq = [];
        foreach ($words as $w) {
            if (mb_strlen($w,'UTF-8') < 3) { continue; }
            if (in_array($w, $stop, true)) { continue; }
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }

        arsort($freq);
        $candidates = array_keys(array_slice($freq, 0, 80, true));

        $ngrams = [];
        for ($n=2; $n<=3; $n++) {
            for ($i=0; $i <= count($words)-$n; $i++) {
                $gram = trim(implode(' ', array_slice($words, $i, $n)));
                if (mb_strlen($gram,'UTF-8') >= 5 && !preg_match('/\d/', $gram)) {
                    $ngrams[$gram] = ($ngrams[$gram] ?? 0) + 1;
                }
            }
        }
        arsort($ngrams);
        $candidates = array_values(array_unique(array_merge($candidates, array_keys(array_slice($ngrams,0,40,true)))));

        return array_slice($candidates, 0, 100);
    }
}
