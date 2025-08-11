<?php
/**
 * SiberMimar SEO Suite – ModelRegistry (v1.0)
 * Author: SiberMimar 'Güray Avcı'
 *
 * OpenRouter model listesini çekip kısa süreli cache’ler.
 */

namespace SiberMimar\SEOSuite\LLM;

use SiberMimar\SEOSuite\Support\Options;

if ( ! defined('ABSPATH') ) { exit; }

final class ModelRegistry
{
    /**
     * @return array<int, array{id:string, label:string, tags:array}>
     */
    public static function get_models(bool $force_refresh = false): array {
        $tx_key = Options::TX_OPENROUTER_MODELS;

        if (!$force_refresh) {
            $cached = get_transient($tx_key);
            if (is_array($cached)) return $cached;
        }

        $api_key = Options::getOpenRouterKey();
        if ($api_key === '') {
            // API anahtarı yoksa boş dön; UI yine çalışır.
            return [];
        }

        $url  = 'https://openrouter.ai/api/v1/models';
        $args = [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Accept'        => 'application/json',
            ],
            'timeout' => 20,
        ];

        $res = wp_remote_get($url, $args);
        if (is_wp_error($res)) {
            return [];
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = (string) wp_remote_retrieve_body($res);
        if ($code < 200 || $code >= 300) {
            return [];
        }

        $json = json_decode($body, true);
        if (!is_array($json) || empty($json['data'])) {
            return [];
        }

        $out = [];
        foreach ((array)$json['data'] as $row) {
            $id   = isset($row['id']) ? (string)$row['id'] : '';
            if ($id === '') continue;

            $label = isset($row['name']) ? (string)$row['name'] : $id;
            $tags  = [];

            // Kapasite/özellik rozetleri (varsa)
            if (!empty($row['pricing']) && is_array($row['pricing'])) {
                $tags[] = 'priced';
            }
            if (!empty($row['context_length'])) {
                $tags[] = 'ctx:' . (int)$row['context_length'];
            }
            if (!empty($row['architecture']['modality'])) {
                $tags[] = (string)$row['architecture']['modality'];
            }

            $out[] = [
                'id'    => $id,
                'label' => $label,
                'tags'  => $tags,
            ];
        }

        // 10 dk cache
        set_transient($tx_key, $out, 10 * MINUTE_IN_SECONDS);
        return $out;
    }
}
