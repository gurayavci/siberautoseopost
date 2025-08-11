<?php
/**
 * Schedulers: Günlük kota, zaman penceresi, cron ve AJAX uçları
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Jobs;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\Support\Logger;
use SiberMimar\SEOSuite\SEO\RankMathScorer;

final class Schedulers {

	public const CRON_REFILL = 'sm_suite_refill_daily_quota';
	public const CRON_TICK   = 'sm_suite_runner_tick';

	public static function register() : void {
		// 5 dakikalık aralık ekle
		add_filter('cron_schedules', function($schedules){
			if ( ! isset($schedules['five_minutes']) ) {
				$schedules['five_minutes'] = [ 'interval' => 300, 'display' => __('Every Five Minutes') ];
			}
			return $schedules;
		});

		// Cron eventleri
		if ( ! wp_next_scheduled(self::CRON_REFILL) ) { wp_schedule_event( time() + 60, 'hourly',       self::CRON_REFILL ); }
		if ( ! wp_next_scheduled(self::CRON_TICK) )   { wp_schedule_event( time() + 120,'five_minutes', self::CRON_TICK ); }

		// Cron handler'lar
		add_action(self::CRON_REFILL, [__CLASS__, 'refill_daily_quota']);
		add_action(self::CRON_TICK,   [__CLASS__, 'runner_tick']);

		// AJAX
		add_action('wp_ajax_sm_suite_auto_preview', [__CLASS__, 'ajax_preview_today']);
		add_action('wp_ajax_sm_suite_run_now',      [__CLASS__, 'ajax_run_now']);
		add_action('wp_ajax_sm_suite_llm_test',     [__CLASS__, 'ajax_llm_test']);
		add_action('wp_ajax_sm_suite_json_guard_test', [__CLASS__, 'ajax_json_guard']);
		add_action('wp_ajax_sm_suite_image_test',   [__CLASS__, 'ajax_image_test']);
		add_action('wp_ajax_sm_suite_seo_sim',      [__CLASS__, 'ajax_seo_sim']); // eski basit
		add_action('wp_ajax_sm_suite_analyze_text', [__CLASS__, 'ajax_analyze_text']); // YENİ: gerçek skor raporu
	}

	/** Günlük kota kadar “auto_writer” işini kuyruğa ekle (zaman penceresinde). */
	public static function refill_daily_quota() : void {
		$quota = max(0, intval( Options::get('autoWriter.daily_quota', 0) ));
		if ( $quota <= 0 ) return;

		$wstart = Options::get('autoWriter.window_start', '09:00');
		$wend   = Options::get('autoWriter.window_end', '23:00');
		$nowH = current_time('H:i');
		if ( ! self::within_window($nowH, $wstart, $wend) ) return;

		for ($i=0; $i<$quota; $i++) {
			$topic = 'Günlük otomatik konu #' . date('Y-m-d') . ' - ' . ($i+1);
			$id = QueueStore::add('auto_writer', ['topic'=>$topic, 'keywords'=>[]]);
			Logger::info('scheduler','queued auto topic', ['job_id'=>$id,'topic'=>$topic]);
		}
	}

	public static function runner_tick() : void {
		$interval = intval( Options::get('autoWriter.interval_seconds', 120) );
		Logger::debug('scheduler','runner tick');
		JobRunner::run_loop( 1, $interval );
	}

	private static function within_window( string $now, string $start, string $end ) : bool {
		return ($now >= $start && $now <= $end);
	}

	// ---------- AJAX ----------

	public static function ajax_preview_today() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');

		$st = QueueStore::stats_today();
		wp_send_json_success([
			'message' => sprintf('Bugün → sırada: %d • işleniyor: %d • tamamlanan: %d • hatalı: %d', $st['queued'], $st['processing'], $st['done'], $st['failed'])
		]);
	}

	public static function ajax_run_now() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');

		$res = JobRunner::run_loop( 3 );
		$okcount = 0; foreach ($res['results'] as $r){ if($r['ok']) $okcount++; }
		wp_send_json_success([
			'message' => sprintf('Çalıştırıldı: %d iş, başarılı: %d', $res['processed'], $okcount)
		]);
	}

	public static function ajax_llm_test() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');
		$prov = Options::get('llm.provider','openrouter');
		$model= Options::get('llm.model_free','openrouter/llama3.1-8b-instruct');
		$key  = $prov==='openai' ? Options::get('llm.api_key_openai','') : Options::get('llm.api_key_openrouter','');
		if ( empty($key) ) wp_send_json_error('API anahtarı eksik: '.$prov);
		wp_send_json_success(['message' => 'LLM ayarları hazır görünüyor ('.$prov.' / '.$model.').']);
	}

	public static function ajax_json_guard() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');
		wp_send_json_success(['message' => 'JSONGuard etkin: Şema onarım 3 denemeye kadar yapılır.']);
	}

	public static function ajax_image_test() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');
		$prov = Options::get('image.provider','stablehorde');
		wp_send_json_success(['message' => 'Görsel sağlayıcı: '.$prov.'. Auto Writer akışında öne görsel üretimi denenir.']);
	}

	public static function ajax_seo_sim() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');
		$txt = isset($_POST['payload']) ? wp_strip_all_tags( wp_unslash($_POST['payload']) ) : '';
		$len = strlen($txt); $score = min(100, max(10, intval($len / 5)));
		wp_send_json_success(['message' => 'Tahmini skor (heuristic): '.$score.'/100']);
	}

	/** YENİ: Gerçek Rank Math skoru + okunabilirlik raporu */
	public static function ajax_analyze_text() : void {
		check_ajax_referer('sm_suite_ajax','_ajax_nonce');
		if ( ! current_user_can('manage_options') ) wp_send_json_error('İzin yok');

		$payload = isset($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
		$focus   = sanitize_text_field( $_POST['focus_kw'] ?? '' );
		$title   = sanitize_text_field( $_POST['title']    ?? '' );

		$content = wp_kses_post( $payload );
		$meta    = wp_trim_words( wp_strip_all_tags($content), 28, '' );

		$eval = RankMathScorer::evaluate($title, $content, $focus, $meta);

		$html = '<div class="sm-report"><h3>Skor: '.$eval['score'].'/100</h3>';
		$html .= '<p><strong>Odak KW:</strong> '.esc_html($focus).'</p>';
		if ( !empty($eval['issues']) ) {
			$html .= '<ul>';
			foreach ($eval['issues'] as $iss) { $html .= '<li>'.esc_html($iss).'</li>'; }
			$html .= '</ul>';
		} else {
			$html .= '<p>Önemli bir sorun bulunmadı.</p>';
		}
		$r = $eval['readability'];
		$html .= '<p><strong>Okunabilirlik:</strong> skor '.$r['score'].' • cümle '.$r['sentences'].' • kelime '.$r['words'].' • ort. c/k '.$r['avg_wps'].'</p>';
		$html .= '</div>';

		wp_send_json_success([
			'message' => 'Analiz tamam.',
			'html'    => $html,
			'score'   => intval($eval['score']),
		]);
	}
}
