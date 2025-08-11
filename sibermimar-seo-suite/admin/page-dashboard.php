<?php
/**
 * Admin: Dashboard
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class DashboardPage {

	public static function render() : void {
		if ( ! current_user_can('manage_options') ) { return; }
		$opt = Options::get(); ?>
		<div class="wrap sm-suite">
			<h1 class="sm-h1">SiberMimar SEO Suite — Panel</h1>

			<div class="sm-grid sm-2">
				<div class="sm-card">
					<h2>LLM Durumu</h2>
					<ul class="sm-kv">
						<li><span>Sağlayıcı</span><b><?php echo esc_html($opt['llm']['provider'] ?? '-'); ?></b></li>
						<li><span>Ücretsiz Model</span><b><?php echo esc_html($opt['llm']['model_free'] ?? '-'); ?></b></li>
						<li><span>Pro Model</span><b><?php echo esc_html($opt['llm']['model_pro'] ?? '-'); ?></b></li>
						<li><span>Zorunlu Türkçe</span><b><?php echo !empty($opt['llm']['force_tr']) ? 'Açık' : 'Kapalı'; ?></b></li>
					</ul>
					<button class="button button-primary sm-ajax" data-action="sm_suite_llm_test">Bağlantı Testi</button>
					<div class="sm-ajax-result" id="sm-llm-test"></div>
				</div>

				<div class="sm-card">
					<h2>Otomatik Makale</h2>
					<ul class="sm-kv">
						<li><span>Günlük Kota</span><b><?php echo intval($opt['autoWriter']['daily_quota'] ?? 0); ?></b></li>
						<li><span>Zaman Aralığı</span><b><?php echo esc_html(($opt['autoWriter']['window_start']??'') . ' – ' . ($opt['autoWriter']['window_end']??'')); ?></b></li>
						<li><span>İş Aralığı (sn)</span><b><?php echo intval($opt['autoWriter']['interval_seconds'] ?? 0); ?></b></li>
						<li><span>Min. Kelime</span><b><?php echo intval($opt['autoWriter']['min_words'] ?? 0); ?></b></li>
					</ul>
					<button class="button sm-ajax" data-action="sm_suite_auto_preview">Bugün Planı Önizle</button>
					<button class="button button-primary sm-ajax" data-action="sm_suite_run_now">Şimdi Başlat</button>
					<div class="sm-ajax-result" id="sm-auto-preview"></div>
				</div>
			</div>

			<div class="sm-card">
				<h2>Hızlı Bağlantılar</h2>
				<p class="sm-links">
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-llm')); ?>">LLM Ayarları</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-auto-writer')); ?>">Auto Writer</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-manual')); ?>">Manual Composer</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-seo-rules')); ?>">SEO Kuralları</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-testbench')); ?>">Test & Tanılama</a>
					<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=sm-suite-logs')); ?>">Loglar</a>
				</p>
			</div>
		</div>
		<?php
	}
}
