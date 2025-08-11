<?php
/**
 * SiberMimar SEO Suite – LLM Ayarları (v2.5)
 * Author: SiberMimar 'Güray Avcı'
 *
 * - OpenRouter/OpenAI anahtarları
 * - Model (Free/Pro), Timeout, Temperature, Max Tokens
 * - Görsel üretim sağlayıcı ve Stable Horde alanları
 * - "Model JSON Şema Testi" butonu (otomatik) + sonuç rozeti (cache)
 */

namespace SiberMimar\SEOSuite\Admin;

if ( ! defined('ABSPATH') ) { exit; }

$__base = dirname(__DIR__); // .../sibermimar-seo-suite

if ( ! class_exists('\SiberMimar\SEOSuite\Support\Options') ) {
    @require_once $__base . '/core/Support/Options.php';
}
if ( ! class_exists('\SiberMimar\SEOSuite\LLM\LLMClient') ) {
    @require_once $__base . '/core/LLM/LLMClient.php';
}

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\LLM\LLMClient;

final class LLMAyarlarPage {

    const NONCE_SAVE  = 'sm_llm_save';
    const NONCE_TEST  = 'sm_llm_schema_test';
    const AJAX_TEST   = 'sm_suite_llm_schema_test';

    public static function register() : void {
        add_action('wp_ajax_' . self::AJAX_TEST, [__CLASS__,'ajax_schema_test']);
    }

    public static function render() : void {
        if ( ! current_user_can('manage_options') ) {
            wp_die('Yetkin yok.');
        }

        // Kaydet
        if ( isset($_POST['sm_llm_save']) ) {
            check_admin_referer(self::NONCE_SAVE);
            $posted = isset($_POST['sm']) ? (array) $_POST['sm'] : [];
            Options::save_from_post($posted);
            echo '<div class="notice notice-success"><p>Ayarlar kaydedildi.</p></div>';
        }

        $opt = Options::all();

        $freeModel   = (string) $opt['llm']['model_free'];
        $proModel    = (string) $opt['llm']['model_pro'];
        $timeout     = (int)    $opt['llm']['timeout'];
        $temperature = (float)  $opt['llm']['temperature'];
        $maxTokens   = (int)    $opt['llm']['max_tokens'];
        $forceLang   = (string) $opt['llm']['force_language'];

        $imgProv     = (string) $opt['llm']['image_provider'];
        $imgModel    = (string) $opt['llm']['image_model'];

        $hordeKey    = (string) $opt['llm']['stable_horde']['api_key'];
        $hordeUrl    = (string) $opt['llm']['stable_horde']['base_url'];

        $ajaxurl = admin_url('admin-ajax.php');
        $nonceTest = wp_create_nonce(self::NONCE_TEST);

        ?>
        <div class="wrap sm-suite">
            <h1 class="wp-heading-inline">LLM Ayarları</h1>
            <hr class="wp-header-end">

            <style>
                .sm-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:16px;margin:14px 0;box-shadow:0 2px 6px rgba(0,0,0,.03)}
                .sm-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
                .sm-field{margin:8px 0}
                .sm-field label{display:block;font-weight:600;margin-bottom:4px}
                .sm-rozet{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:6px 10px;font-size:12px;border:1px solid #e5e7eb;background:#f8fafc}
                .sm-rozet.ok{border-color:#10b98133;background:#ecfdf5;color:#065f46}
                .sm-rozet.warn{border-color:#f59e0b33;background:#fffbeb;color:#92400e}
                .sm-help{color:#475569}
                .sm-inline{display:flex;gap:8px;align-items:center}
                .sm-badge{font-size:11px;padding:3px 8px;border-radius:999px;background:#eef2ff;border:1px solid #e0e7ff}
                @media (max-width:1100px){ .sm-grid{grid-template-columns:1fr} }
            </style>

            <form method="post">
                <?php wp_nonce_field(self::NONCE_SAVE); ?>
                <input type="hidden" name="sm_llm_save" value="1" />

                <div class="sm-card">
                    <h2>API Anahtarları</h2>
                    <div class="sm-grid">
                        <div class="sm-field">
                            <label>OpenRouter API Key</label>
                            <input type="text" name="sm[llm][api_key_openrouter]" class="regular-text" value="<?php echo esc_attr($opt['llm']['api_key_openrouter']); ?>">
                        </div>
                        <div class="sm-field">
                            <label>OpenAI API Key (opsiyonel)</label>
                            <input type="text" name="sm[llm][api_key_openai]" class="regular-text" value="<?php echo esc_attr($opt['llm']['api_key_openai']); ?>">
                        </div>
                    </div>
                </div>

                <div class="sm-card">
                    <h2>Metin Üretim Modelleri</h2>
                    <div class="sm-grid">
                        <div>
                            <div class="sm-field sm-inline">
                                <label class="sm-inline">Ücretsiz Model (Free)</label>
                                <span id="sch-badge-free" class="sm-rozet"><?php echo self::schema_badge($freeModel); ?></span>
                            </div>
                            <input type="text" name="sm[llm][model_free]" class="regular-text" value="<?php echo esc_attr($freeModel); ?>" placeholder="openrouter/auto">
                            <p class="description sm-help">Örn: openrouter/auto, meta-llama/llama-3.1-70b-instruct, qwen/qwen-2.5-32b-instruct</p>
                            <p><button type="button" class="button" data-model-target="free" id="btn-test-free">Model JSON Şema Testi</button></p>
                        </div>

                        <div>
                            <div class="sm-field sm-inline">
                                <label class="sm-inline">Pro Model (opsiyonel)</label>
                                <span id="sch-badge-pro" class="sm-rozet"><?php echo self::schema_badge($proModel); ?></span>
                            </div>
                            <input type="text" name="sm[llm][model_pro]" class="regular-text" value="<?php echo esc_attr($proModel); ?>" placeholder="">
                            <p class="description sm-help">Örn: openai/gpt-4o-mini</p>
                            <p><button type="button" class="button" data-model-target="pro" id="btn-test-pro">Model JSON Şema Testi</button></p>
                        </div>
                    </div>

                    <div class="sm-grid">
                        <div class="sm-field">
                            <label>Timeout (saniye)</label>
                            <input type="number" min="15" step="5" name="sm[llm][timeout]" value="<?php echo esc_attr($timeout); ?>">
                            <p class="description sm-help">Yoğun üretimlerde 60–75 sn önerilir.</p>
                        </div>
                        <div class="sm-field">
                            <label>Temperature</label>
                            <input type="number" min="0" max="2" step="0.1" name="sm[llm][temperature]" value="<?php echo esc_attr($temperature); ?>">
                        </div>
                        <div class="sm-field">
                            <label>Max Tokens</label>
                            <input type="number" min="256" step="50" name="sm[llm][max_tokens]" value="<?php echo esc_attr($maxTokens); ?>">
                        </div>
                        <div class="sm-field">
                            <label>Zorunlu Dil</label>
                            <input type="text" name="sm[llm][force_language]" value="<?php echo esc_attr($forceLang); ?>">
                            <p class="description sm-help">Örn: tr-TR</p>
                        </div>
                    </div>
                </div>

                <div class="sm-card">
                    <h2>Görsel Üretim</h2>
                    <div class="sm-grid">
                        <div class="sm-field">
                            <label>Sağlayıcı</label>
                            <select name="sm[llm][image_provider]">
                                <option value="stable_horde" <?php selected($imgProv,'stable_horde'); ?>>Stable Horde (SDXL)</option>
                                <option value="fal_flux" <?php selected($imgProv,'fal_flux'); ?>>Fal.ai (Flux)</option>
                                <option value="none" <?php selected($imgProv,'none'); ?>>Kapalı</option>
                            </select>
                            <p class="description sm-help">Manual Composer/Auto Writer görsel üretimi bu sağlayıcıyı kullanır.</p>
                        </div>
                        <div class="sm-field">
                            <label>Görsel Model</label>
                            <input type="text" name="sm[llm][image_model]" class="regular-text" value="<?php echo esc_attr($imgModel); ?>" placeholder="Örn: SDXL, flux.1-schnell">
                        </div>
                    </div>

                    <h3>Stable Horde (SDXL)</h3>
                    <div class="sm-grid">
                        <div class="sm-field">
                            <label>API Key</label>
                            <input type="text" name="sm[llm][stable_horde][api_key]" class="regular-text" value="<?php echo esc_attr($hordeKey); ?>">
                            <p class="description sm-help">Hesabınızla oluşturduğunuz Horde anahtarı.</p>
                        </div>
                        <div class="sm-field">
                            <label>Base URL</label>
                            <input type="text" name="sm[llm][stable_horde][base_url]" class="regular-text" value="<?php echo esc_attr($hordeUrl); ?>">
                            <p class="description sm-help">Varsayılan: https://aihorde.net/api</p>
                        </div>
                    </div>
                </div>

                <p><button type="submit" class="button button-primary">Kaydet</button></p>
            </form>

            <script>
                (function($){
                    const ajaxurl = <?php echo wp_json_encode($ajaxurl); ?>;
                    const nonce   = <?php echo wp_json_encode($nonceTest); ?>;

                    function updateBadge($el, result){
                        if(!result){ $el.removeClass('ok warn').text('—'); return; }
                        const ok = !!result.ok;
                        const txt = ok ? 'Şema Destekli ✅ (son: ' + result.tested + ')' : 'Şema Desteklemiyor ⚠️ (son: ' + result.tested + ')';
                        $el.removeClass('ok warn').addClass(ok ? 'ok' : 'warn').text(txt);
                    }

                    function runTest(target){
                        const model = $('input[name="sm[llm][model_' + target + ']"]').val().trim();
                        if(!model){ alert('Model boş.'); return; }
                        const $badge = (target === 'free') ? $('#sch-badge-free') : $('#sch-badge-pro');
                        $badge.removeClass('ok warn').text('Test ediliyor…');

                        $.post(ajaxurl, {
                            action: <?php echo wp_json_encode(self::AJAX_TEST); ?>,
                            _ajax_nonce: nonce,
                            model: model
                        }).done(function(res){
                            if(!res || !res.success){ $badge.addClass('warn').text('Test başarısız.'); return; }
                            updateBadge($badge, res.data);
                        }).fail(function(){
                            $badge.addClass('warn').text('İstek başarısız.');
                        });
                    }

                    $('#btn-test-free').on('click', function(e){ e.preventDefault(); runTest('free'); });
                    $('#btn-test-pro').on('click',  function(e){ e.preventDefault(); runTest('pro');  });

                })(jQuery);
            </script>
        </div>
        <?php
    }

    /** AJAX: Model JSON Şema Testi */
    public static function ajax_schema_test() : void {
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error(['message'=>'Yetki yok.'], 403); }

        check_ajax_referer(self::NONCE_TEST);

        $model = isset($_POST['model']) ? sanitize_text_field( wp_unslash($_POST['model']) ) : '';
        if ($model === '') {
            wp_send_json_error(['message'=>'Model boş.'], 400);
        }

        try {
            $client = new LLMClient(['model'=>$model]);
            $system = "Rolün: SEO içerik yardımcısı. Sadece Türkçe (tr-TR) yanıtlarsın.";
            $prompt = "Sadece test: başlık ve 2 cümlelik gövde üret.";
            $schema = [
                'type'       => 'object',
                'required'   => ['title','body'],
                'properties' => [
                    'title' => ['type'=>'string'],
                    'body'  => ['type'=>'string'],
                ],
            ];

            // Şema ile dener; LLMClient içinde 400 olursa exception fırlatır
            $raw = $client->complete_structured($system, $prompt, $schema, ['max_tokens'=>350]);

            // Eğer içerik JSON string ise decode etmeye çalış
            $ok = true;
            $now = current_time('mysql');
            Options::setModelCaps($model, ['json_schema'=>true], DAY_IN_SECONDS);

            wp_send_json_success(['ok'=>$ok,'tested'=>$now], 200);

        } catch (\Throwable $e) {
            // Şema yok → rozet uyarılı
            $now = current_time('mysql');
            Options::setModelCaps($model, ['json_schema'=>false], DAY_IN_SECONDS);
            wp_send_json_success(['ok'=>false,'tested'=>$now,'message'=>$e->getMessage()], 200);
        }
    }

    /** İlk yüklemede rozet metni */
    private static function schema_badge(string $model) : string {
        if ($model === '') return '—';
        $caps = Options::getModelCaps($model);
        if (!$caps) return 'Test edilmedi';
        $ok = (bool) ($caps['caps']['json_schema'] ?? false);
        $dt = !empty($caps['tested_at']) ? date_i18n('Y-m-d H:i', $caps['tested_at']) : '—';
        return $ok ? "Şema Destekli ✅ (son: $dt)" : "Şema Desteklemiyor ⚠️ (son: $dt)";
    }
}

LLMAyarlarPage::register();
