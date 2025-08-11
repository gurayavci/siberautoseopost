<?php
/**
 * Admin: Auto Writer (kota + zaman penceresi)
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class AutoWriterPage {

	private static function st($s){ return sanitize_text_field($s); }

	public static function render() : void {
		if ( ! current_user_can('manage_options') ) { return; }

		if ( isset($_POST['sm_suite_aw_save']) ) {
			check_admin_referer('sm_suite_aw_save');
			$p = wp_unslash($_POST);

			$quota   = max(0, intval($p['daily_quota'] ?? 3));
			$wstart  = self::st($p['window_start'] ?? '09:00');
			$wend    = self::st($p['window_end']   ?? '23:00');
			$interval= max(30, intval($p['interval_seconds'] ?? 120));
			$minw    = max(300, intval($p['min_words'] ?? 900));

			Options::set('autoWriter.daily_quota', $quota);
			Options::set('autoWriter.window_start', $wstart);
			Options::set('autoWriter.window_end',   $wend);
			Options::set('autoWriter.interval_seconds', $interval);
			Options::set('autoWriter.min_words', $minw);

			\sm_suite_admin_notice('Otomatik makale ayarları kaydedildi.', 'success');
		}

		$opt = Options::get(); ?>
		<div class="wrap sm-suite">
			<h1 class="sm-h1">Otomatik Makale — Günlük Kota & Zamanlama</h1>
			<form method="post" class="sm-form">
				<?php wp_nonce_field('sm_suite_aw_save'); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="daily_quota">Günlük Kota (adet)</label></th>
						<td><input type="number" min="0" id="daily_quota" name="daily_quota" value="<?php echo intval($opt['autoWriter']['daily_quota']??3); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="window_start">Zaman Penceresi Başlangıç</label></th>
						<td><input type="time" id="window_start" name="window_start" value="<?php echo esc_attr($opt['autoWriter']['window_start']??'09:00'); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="window_end">Zaman Penceresi Bitiş</label></th>
						<td><input type="time" id="window_end" name="window_end" value="<?php echo esc_attr($opt['autoWriter']['window_end']??'23:00'); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="interval_seconds">İş Aralığı (saniye)</label></th>
						<td><input type="number" min="30" id="interval_seconds" name="interval_seconds" value="<?php echo intval($opt['autoWriter']['interval_seconds']??120); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="min_words">Min. Kelime Sayısı</label></th>
						<td><input type="number" min="300" id="min_words" name="min_words" value="<?php echo intval($opt['autoWriter']['min_words']??900); ?>"></td>
					</tr>
				</table>
				<p>
					<button type="submit" name="sm_suite_aw_save" class="button button-primary">Kaydet</button>
					<button type="button" class="button sm-ajax" data-action="sm_suite_auto_preview">Bugün Planı Önizle</button>
					<button type="button" class="button button-primary sm-ajax" data-action="sm_suite_run_now">Şimdi Başlat</button>
				</p>
				<div class="sm-ajax-result"></div>
			</form>
			<p class="description">Zamanlayıcılar saatlik doldurma ve 5 dakikada bir koşu ile işler. Gerçek sunucuda <code>wp cron event run</code> veya sistem cron önerilir.</p>
		</div>
		<?php
	}
}
