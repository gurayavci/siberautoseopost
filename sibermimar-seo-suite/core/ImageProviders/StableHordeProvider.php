<?php
/**
 * SiberMimar SEO Suite – StableHordeProvider (v1.3)
 * Author: SiberMimar 'Güray Avcı'
 *
 * Basit/kararlı senaryo:
 *  - /api/v2/generate/async ile istek atılır, job_id gelir
 *  - /api/v2/generate/status/{id} poll edilir (kısa süreli)
 *  - tamamlanınca en yüksek çözünürlüklü URL indirilir ve WordPress'e eklenir
 *
 * Not: Horde kümesi yoğun olduğunda dönüş uzun sürebilir. Bu sağlayıcı,
 * admin tarafında kısa süreli bekleme için optimize edilmiştir.
 */

namespace SiberMimar\SEOSuite\ImageProviders;

if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class StableHordeProvider
{
    public static function generate(string $prompt) {
        $apiKey  = (string) Options::get('llm.stable_horde.api_key', '');
        $baseUrl = (string) Options::get('llm.stable_horde.base_url', 'https://aihorde.net/api');

        if ($apiKey === '') {
            return new \WP_Error('sm-im-horde-nokey', 'Stable Horde API anahtarı girilmemiş.');
        }

        $endpoint = rtrim($baseUrl, '/') . '/v2/generate/async';

        $payload = [
            'params' => [
                'sampler_name'   => 'k_euler_a',
                'steps'          => 25,
                'width'          => 832,
                'height'         => 1216,
                'cfg_scale'      => 6.5,
                'karras'         => true,
                'clip_skip'      => 1,
                'vae'            => null,
                'seed'           => 0,
                'n'              => 1,
                'tiling'         => false,
                'hires_fix'      => false,
            ],
            'prompt' => $prompt,
            'censor_nsfw' => true,
            'shared' => false,
            // SDXL benzeri modeller otomatik seçilebilir; boş bırakılırsa küme seçer.
        ];

        $args = [
            'headers' => [
                'apikey'       => $apiKey,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 45,
            'body'    => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
        ];

        $res = wp_remote_post($endpoint, $args);
        if ( is_wp_error($res) ) {
            return $res;
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = json_decode( (string) wp_remote_retrieve_body($res), true );

        if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['id']) ) {
            return new \WP_Error('sm-im-horde-badresp', 'Stable Horde yanıtı geçersiz: ' . $code);
        }

        $jobId = $body['id'];

        // Kısa polling (maks 45 sn)
        $statusUrl = rtrim($baseUrl, '/') . '/v2/generate/status/' . rawurlencode($jobId);
        $started = time();
        $imageUrl = '';

        while ( time() - $started < 45 ) {
            $stRes = wp_remote_get($statusUrl, [
                'headers' => ['apikey'=>$apiKey],
                'timeout' => 15,
            ]);
            if ( is_wp_error($stRes) ) { return $stRes; }

            $stCode = (int) wp_remote_retrieve_response_code($stRes);
            $stBody = json_decode( (string) wp_remote_retrieve_body($stRes), true );

            if ( $stCode >= 200 && $stCode < 300 && is_array($stBody) ) {
                if (!empty($stBody['done']) && !empty($stBody['generations'][0]['img'])) {
                    $imageUrl = (string) $stBody['generations[0][img]'] ?? '';
                    // Bazı node'larda anahtar farklı isimde gelebiliyor:
                    if ($imageUrl === '' && !empty($stBody['generations'][0]['img'])) {
                        $imageUrl = (string)$stBody['generations'][0]['img'];
                    }
                    break;
                }
                // devam ediyor → kısa bekleme
                usleep(600000); // 0.6 sn
                continue;
            } else {
                break;
            }
        }

        if ($imageUrl === '') {
            return new \WP_Error('sm-im-horde-timeout', 'Stable Horde üretimi zaman aşımına uğradı.');
        }

        // Görseli medya kütüphanesine ekleyelim
        return self::sideload_image($imageUrl, $prompt);
    }

    private static function sideload_image(string $url, string $prompt) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url($url, 60);
        if ( is_wp_error($tmp) ) return $tmp;

        $file = [
            'name'     => 'sm-horde-' . wp_generate_password(8,false) . '.jpg',
            'type'     => 'image/jpeg',
            'tmp_name' => $tmp,
            'size'     => filesize($tmp),
            'error'    => 0,
        ];

        $attId = media_handle_sideload($file, 0, wp_strip_all_tags($prompt));
        if ( is_wp_error($attId) ) {
            @unlink($tmp);
            return $attId;
        }
        $url = wp_get_attachment_url($attId);
        return ['attachment_id'=>$attId, 'url'=>$url];
    }
}
