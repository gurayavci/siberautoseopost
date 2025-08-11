<?php
/**
 * Admin: Test & Tanılama
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

final class TestBenchPage {

	public static function render() : void {
		if ( ! current_user_can('manage_options') ) { return; } ?>
		<div class="wrap sm-suite">
			<h1 class="sm-h1">Test & Tanılama</h1>

			<div class="sm-grid sm-2">
				<div class="sm-card">
					<h2>LLM Bağlantı</h2>
					<p><button class="button button-primary sm-ajax" data-action="sm_suite_llm_test">Bağlantı Testi</button></p>
					<div class="sm-ajax-result"></div>
				</div>

				<div class="sm-card">
					<h2>JSONGuard</h2>
					<p><button class="button sm-ajax" data-action="sm_suite_json_guard_test">Kırık JSON Onarım Testi</button></p>
					<div class="sm-ajax-result"></div>
				</div>

				<div class="sm-card">
					<h2>SEO Skor Analizi (Gerçek)</h2>
					<p><input type="text" class="regular-text" id="tb-title" placeholder="Başlık (opsiyonel)"></p>
					<p><input type="text" class="regular-text" id="tb-focus" placeholder="Odak Anahtar Kelime (zorunlu değil)"></p>
					<textarea class="large-text code" rows="8" id="tb-content" placeholder="Analiz etmek istediğiniz içerik HTML/metinini buraya yapıştırın..."></textarea>
					<p>
						<button class="button button-primary sm-ajax" data-action="sm_suite_analyze_text" id="tb-analyze">Analiz Et</button>
						<button class="button sm-ajax" data-action="sm_suite_seo_sim" data-source="#tb-content">Heuristik (Eski) Skor</button>
					</p>
					<div class="sm-ajax-result"></div>
				</div>

				<div class="sm-card">
					<h2>Görsel Üretimi</h2>
					<input type="text" class="regular-text" id="sm-img-prompt" placeholder="Görsel açıklaması (Türkçe)">
					<p><button class="button sm-ajax" data-action="sm_suite_image_test" data-source="#sm-img-prompt">Görsel Testi</button></p>
					<div class="sm-ajax-result"></div>
				</div>
			</div>

			<p class="description">Analiz butonu Rank Math kuralları ve okunabilirlik skorunu hesaplar.</p>
		</div>
		<?php
	}
}

// Admin JS, analyze_text çağrısında başlık & focus_kw’yi de gönderir
add_action('admin_footer', function(){
	if ( ! isset($_GET['page']) || $_GET['page'] !== 'sm-suite-testbench' ) return; ?>
	<script>
	(function($){
		$(document).on('click', '#tb-analyze', function(e){
			e.preventDefault();
			var payload = $('#tb-content').val() || '';
			var title   = $('#tb-title').val() || '';
			var focus   = $('#tb-focus').val() || '';
			var $btn = $(this);
			if($btn.data('busy')) return;
			$btn.data('busy', true).addClass('is-busy');

			var $box = $btn.closest('.sm-card').find('.sm-ajax-result');
			$box.removeClass('ok err').text('Analiz ediliyor...');

			$.post(SM_SUITE_AJAX.url, {
				action: 'sm_suite_analyze_text',
				_ajax_nonce: SM_SUITE_AJAX.nonce,
				payload: payload,
				title: title,
				focus_kw: focus
			}).done(function(res){
				if(res && res.success){
					$box.addClass('ok').html((res.data && res.data.html) ? res.data.html : 'Tamam.');
				}else{
					$box.addClass('err').text((res && res.data) ? res.data : 'Hata.');
				}
			}).fail(function(){ $box.addClass('err').text('İstek başarısız.'); })
			.always(function(){ $btn.data('busy', false).removeClass('is-busy'); });
		});
	})(jQuery);
	</script>
<?php });
