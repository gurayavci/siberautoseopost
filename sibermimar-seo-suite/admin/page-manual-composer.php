<?php
/**
 * SiberMimar SEO Suite – Manual Composer (v2.4 – Settings-driven + Schema Badge)
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Admin;

if ( ! defined('ABSPATH') ) { exit; }

$__base = dirname(__DIR__);

if ( ! class_exists('\SiberMimar\SEOSuite\Support\Options') ) {
    @require_once $__base . '/core/Support/Options.php';
}
if ( ! class_exists('\SiberMimar\SEOSuite\Media\ImageService') ) {
    @require_once $__base . '/core/Media/ImageService.php';
}
if ( ! class_exists('\SiberMimar\SEOSuite\Content\Composer') ) {
    @require_once $__base . '/core/Content/Composer.php';
}

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\Media\ImageService;
use SiberMimar\SEOSuite\Content\Composer;

final class ManualComposerPage {

    const NONCE_PREFILL = 'sm_mc_prefill';
    const NONCE_IMAGE   = 'sm_mc_image';

    const AJAX_PREFILL  = 'sm_suite_mc_prefill';
    const AJAX_IMAGE    = 'sm_suite_mc_image';

    public static function register() : void {
        add_action('wp_ajax_' . self::AJAX_PREFILL, [__CLASS__, 'ajax_prefill']);
        add_action('wp_ajax_' . self::AJAX_IMAGE,   [__CLASS__, 'ajax_image']);
    }

    public static function render() : void {
        if ( ! current_user_can('manage_options') ) {
            wp_die( esc_html__( 'Bu sayfaya erişim izniniz yok.', 'sibermimar-seo-suite' ) );
        }

        $nonce_prefill = wp_create_nonce(self::NONCE_PREFILL);
        $nonce_image   = wp_create_nonce(self::NONCE_IMAGE);
        $ajaxurl       = admin_url('admin-ajax.php');

        // LLM Ayarları
        $profile       = Options::getProfile('Free');
        $timeout       = Options::getTimeout(45);
        $article_model = Options::getArticleModel('');
        $image_model   = Options::getImageModel('');

        // Şema testi rozeti
        $caps     = Options::getModelCaps($article_model ?: 'openrouter/auto');
        $sch_ok   = is_array($caps) ? (bool) ($caps['caps']['json_schema'] ?? false) : null;
        $sch_text = ($sch_ok === null) ? 'Şema: test edilmedi' : ($sch_ok ? 'Şema: ✅' : 'Şema: ⚠️');

        ?>
        <div class="wrap sm-suite sm-manual-composer">
            <h1 class="wp-heading-inline">Manual Composer</h1>
            <a href="<?php echo esc_url( admin_url('admin.php?page=sm-suite-llm') ); ?>" class="page-title-action">LLM Ayarları</a>
            <hr class="wp-header-end">

            <style>
                .smc-topbar{position:sticky;top:32px;background:#fff;border-bottom:1px solid #e5e7eb;padding:10px 0;z-index:10}
                .smc-topbar .row{display:flex;gap:10px;align-items:center;margin:6px 0}
                .smc-grid{display:grid;grid-template-columns:1.2fr .8fr;gap:16px;margin-top:16px}
                .smc-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:16px;box-shadow:0 2px 6px rgba(0,0,0,.03)}
                .smc-card h2{margin:0 0 10px;font-size:16px}
                .smc-field{margin-bottom:12px}
                .smc-field label{display:block;font-weight:600;margin-bottom:6px}
                .smc-body{min-height:360px;font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;}
                .smc-tags{min-height:100px}
                .smc-kpis{display:flex;gap:8px;flex-wrap:wrap}
                .smc-chip{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:999px;padding:4px 10px;font-size:12px;color:#0f172a}
                .smc-alert{display:none;border-radius:10px;padding:10px 12px;margin:10px 0}
                .smc-alert.success{background:#ecfdf5;border:1px solid #05966922;color:#065f46}
                .smc-alert.error{background:#fef2f2;border:1px solid #ef444422;color:#7f1d1d}
                .smc-actions{display:flex;gap:10px;align-items:center}
                .smc-actions .spinner{float:none;margin:0 6px}
                @media (max-width:1200px){ .smc-grid{grid-template-columns:1fr} .smc-topbar{top:0} }
            </style>

            <!-- Sticky Üst Çubuk -->
            <div class="smc-topbar">
                <div class="row">
                    <strong>Konu:</strong>
                    <input type="text" id="smc-topic" placeholder="Örn: Bayi hosting nedir, nasıl seçilir?">
                </div>

                <div class="row">
                    <label for="smc-focus" style="margin:0 6px 0 12px; font-weight:600;">Odak KW:</label>
                    <input type="text" id="smc-focus" placeholder="Örn: bayi hosting" style="min-width:200px;">
                    <button id="smc-prefill" class="button button-primary">Otomatik Doldur (Önizleme)</button>
                    <span class="spinner" id="smc-spinner"></span>
                    <span class="description">
                        Profil: <?php echo esc_html($profile); ?> —
                        Model: <?php echo esc_html($article_model ?: '—'); ?> —
                        Timeout: <?php echo intval($timeout); ?>sn —
                        <span class="smc-chip"><?php echo esc_html($sch_text); ?></span>
                    </span>
                </div>

                <div id="smc-alert" class="smc-alert"></div>
            </div>

            <div class="smc-grid">
                <div>
                    <div class="smc-card">
                        <h2>Başlık & Özet</h2>
                        <div class="smc-field">
                            <label>Başlık</label>
                            <input type="text" id="smc-title" maxlength="60" placeholder="Başlık">
                            <p class="description">Maks. 60 karakter.</p>
                        </div>
                        <div class="smc-field">
                            <label>Özet</label>
                            <textarea id="smc-summary" rows="4" placeholder="Kısa özet"></textarea>
                        </div>
                    </div>

                    <div class="smc-card">
                        <h2>Gövde</h2>
                        <textarea id="smc-body" class="smc-body" rows="18" placeholder="900+ kelimelik gövde"></textarea>
                        <div class="smc-kpis">
                            <span class="smc-chip" id="kpi-words">0 kelime</span>
                            <span class="smc-chip" id="kpi-tags">0 etiket</span>
                            <span class="smc-chip" id="kpi-title">Başlık 0/60</span>
                            <span class="smc-chip" id="kpi-meta">Meta 0/160</span>
                        </div>
                    </div>

                    <div class="smc-card">
                        <h2>Etiketler</h2>
                        <textarea id="smc-tags" class="smc-tags" placeholder="Etiketleri satır satır veya virgülle ayırarak girin (30+)."></textarea>
                        <p class="description">Önizleme en az 30 etiket döndürmeye çalışır.</p>
                    </div>

                    <div class="smc-card">
                        <h2>Görsel Prompt</h2>
                        <div class="smc-field">
                            <textarea id="smc-image" rows="6" placeholder="Görsel üretim promptu"></textarea>
                        </div>
                        <div class="smc-actions">
                            <button id="smc-genimg" class="button">Görsel Üret ve İçeriğe Ekle</button>
                            <span class="spinner" id="smc-img-spinner"></span>
                            <span class="description">Seçili görsel modeli: <?php echo esc_html($image_model ?: '—'); ?></span>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="smc-card">
                        <h2>Meta & Slug</h2>
                        <div class="smc-field">
                            <label>Odak Anahtar Kelime</label>
                            <input type="text" id="smc-focuskw" placeholder="Odak KW">
                        </div>
                        <div class="smc-field">
                            <label>Slug</label>
                            <input type="text" id="smc-slug" placeholder="kisa-seo-uyumlu-slug">
                        </div>
                        <div class="smc-field">
                            <label>Meta Title</label>
                            <input type="text" id="smc-meta-title" maxlength="60">
                            <p class="description">Maks. 60 karakter.</p>
                        </div>
                        <div class="smc-field">
                            <label>Meta Description</label>
                            <textarea id="smc-meta-desc" rows="4"></textarea>
                            <p class="description">140–160 karakter hedefi.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script>
        (function($){
            const ajaxUrl = <?php echo wp_json_encode($ajaxurl); ?>;
            const noncePrefill = <?php echo wp_json_encode($nonce_prefill); ?>;
            const nonceImage   = <?php echo wp_json_encode($nonce_image); ?>;

            function showAlert(type, text){
                const $alert = $('#smc-alert');
                $alert.removeClass('success error').addClass(type).text(text).show();
                setTimeout(()=> $alert.fadeOut(400), 6000);
            }

            function toTagsText(arr){
                return (arr||[]).join(', ');
            }

            function updateKpis(){
                const body = $('#smc-body').val() || '';
                const words = body.trim().split(/\s+/).filter(Boolean);
                $('#kpi-words').text(words.length + ' kelime');

                const tags = ($('#smc-tags').val() || '').split(/[\n,]+/).map(s=>s.trim()).filter(Boolean);
                $('#kpi-tags').text(tags.length + ' etiket');

                const title = $('#smc-title').val() || '';
                $('#kpi-title').text('Başlık ' + title.length + '/60');

                const md = $('#smc-meta-desc').val() || '';
                $('#kpi-meta').text('Meta ' + md.length + '/160');
            }

            $('#smc-body, #smc-tags, #smc-title, #smc-meta-desc').on('input', updateKpis);

            $('#smc-prefill').on('click', function(e){
                e.preventDefault();
                const topic = ($('#smc-topic').val() || '').trim();
                const focus = ($('#smc-focus').val() || '').trim();
                if (!topic){ showAlert('error','Konu boş olamaz.'); return; }

                $('#smc-spinner').addClass('is-active');
                $(this).prop('disabled', true);

                $.post(ajaxUrl, {
                    action: <?php echo wp_json_encode(self::AJAX_PREFILL); ?>,
                    _ajax_nonce: noncePrefill,
                    topic: topic,
                    focus_keyword: focus
                }).done(function(res){
                    if(!res || !res.success || !res.data){
                        showAlert('error', (res && res.data && res.data.message) ? res.data.message : 'Beklenmeyen yanıt.');
                        return;
                    }
                    const d = res.data;
                    $('#smc-title').val( d.title || '' );
                    $('#smc-summary').val( d.summary || '' );
                    $('#smc-body').val( d.body || '' );
                    $('#smc-focuskw').val( d.focus_keyword || '' );
                    $('#smc-meta-title').val( d.meta_title || '' );
                    $('#smc-meta-desc').val( d.meta_description || '' );
                    $('#smc-slug').val( d.slug || '' );
                    $('#smc-image').val( d.image_prompt || '' );
                    $('#smc-tags').val( toTagsText(Array.isArray(d.tags) ? d.tags : []) );
                    updateKpis();
                    showAlert('success', 'Önizleme hazır!');
                }).fail(function(xhr){
                    let msg = 'İstek başarısız.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message){
                        msg = xhr.responseJSON.data.message;
                    }
                    showAlert('error', msg);
                }).always(function(){
                    $('#smc-spinner').removeClass('is-active');
                    $('#smc-prefill').prop('disabled', false);
                });
            });

            $('#smc-genimg').on('click', function(e){
                e.preventDefault();
                const prompt = ($('#smc-image').val() || '').trim();
                if (!prompt){ showAlert('error','Görsel prompt boş olamaz.'); return; }

                $('#smc-img-spinner').addClass('is-active');

                $.post(ajaxUrl, {
                    action: <?php echo wp_json_encode(self::AJAX_IMAGE); ?>,
                    _ajax_nonce: nonceImage,
                    prompt: prompt
                }).done(function(res){
                    if(!res || !res.success || !res.data || !res.data.url){
                        showAlert('error', (res && res.data && res.data.message) ? res.data.message : 'Görsel üretilemedi.');
                        return;
                    }
                    const url = res.data.url;
                    const cur = $('#smc-body').val() || '';
                    $('#smc-body').val(cur + "\n\n<img src=\"" + url + "\" alt=\"\" loading=\"lazy\">\n");
                    updateKpis();
                    showAlert('success','Görsel üretildi ve içeriğe eklendi.');
                }).fail(function(xhr){
                    let msg = 'Görsel üretim isteği başarısız.';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message){
                        msg = xhr.responseJSON.data.message;
                    }
                    showAlert('error', msg);
                }).always(function(){
                    $('#smc-img-spinner').removeClass('is-active');
                });
            });

        })(jQuery);
        </script>
        <?php
    }

    public static function ajax_prefill() : void {
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error([ 'message' => 'Yetki yok.' ], 403);
        }
        check_ajax_referer(self::NONCE_PREFILL);

        $topic = isset($_POST['topic']) ? sanitize_text_field( wp_unslash($_POST['topic']) ) : '';
        $focus = isset($_POST['focus_keyword']) ? sanitize_text_field( wp_unslash($_POST['focus_keyword']) ) : '';

        if ($topic === '' ) {
            wp_send_json_error([ 'message' => 'Konu boş olamaz.' ], 400);
        }

        $args = [
            'model_profile' => Options::getProfile('Free'),
            'timeout'       => Options::getTimeout(45),
            'temperature'   => Options::getTemperature(0.4),
            'max_tokens'    => Options::getMaxTokens(1800),
            'focus_keyword' => $focus,
        ];

        try {
            $data = Composer::prefill_from_topic($topic, $args);
            $required = ['title','summary','body','tags','focus_keyword','meta_title','meta_description','image_prompt','slug'];
            foreach ($required as $k) {
                if ( ! array_key_exists($k, $data) ) {
                    wp_send_json_error([ 'message' => 'Eksik alan: ' . $k ], 500);
                }
            }
            wp_send_json_success($data, 200);
        } catch (\Throwable $e) {
            $msg = defined('WP_DEBUG') && WP_DEBUG ? $e->getMessage() : 'LLM isteği başarısız.';
            wp_send_json_error([ 'message' => $msg ], 500);
        }
    }

    public static function ajax_image() : void {
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error([ 'message' => 'Yetki yok.' ], 403);
        }
        check_ajax_referer(self::NONCE_IMAGE);

        $prompt = isset($_POST['prompt']) ? sanitize_text_field( wp_unslash($_POST['prompt']) ) : '';
        if ($prompt === '') {
            wp_send_json_error([ 'message' => 'Prompt boş olamaz.' ], 400);
        }

        try {
            $img = ImageService::generate_and_attach($prompt);
            if (is_wp_error($img)) {
                wp_send_json_error([ 'message' => $img->get_error_message() ], 500);
            }
            wp_send_json_success([
                'attachment_id' => $img['attachment_id'],
                'url'           => $img['url'],
            ], 200);
        } catch (\Throwable $e) {
            $msg = defined('WP_DEBUG') && WP_DEBUG ? $e->getMessage() : 'Görsel üretim sırasında hata.';
            wp_send_json_error([ 'message' => $msg ], 500);
        }
    }
}

ManualComposerPage::register();
