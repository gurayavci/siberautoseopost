<?php
/**
 * JobRunner: Kuyruk işleyici (at-least-once, heartbeat, retry/backoff)
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Jobs;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\Support\Logger;
use SiberMimar\SEOSuite\Content\Composer;
use SiberMimar\SEOSuite\SEO\RankMathWriter;
use SiberMimar\SEOSuite\SEO\RankMathScorer;
use SiberMimar\SEOSuite\Media\MediaHelper;

final class JobRunner {

	public static function run_loop( int $limit = 10, int $interval_seconds = null ) : array {
		$opt = Options::get();
		$interval = $interval_seconds ?? intval($opt['autoWriter']['interval_seconds'] ?? 120);
		$processed = 0; $results = [];

		Logger::info('runner', 'run_loop start', ['limit'=>$limit,'interval'=>$interval]);

		for ( $i=0; $i<$limit; $i++ ) {
			$job = QueueStore::claim_next( max(180, $interval * 2) );
			if ( ! $job ) { Logger::debug('runner','no job to claim'); break; }

			$start = microtime(true);
			Logger::info('runner','processing job', ['id'=>$job['id'], 'type'=>$job['type']]);

			$out = self::process_job($job);
			$duration = round( microtime(true) - $start, 2 );

			if ( $out['ok'] ) Logger::info('runner','job ok', ['id'=>$job['id'],'duration'=>$duration]);
			else Logger::warn('runner','job fail', ['id'=>$job['id'],'msg'=>$out['message']]);

			$results[] = [
				'id' => intval($job['id']),
				'type' => $job['type'],
				'ok' => $out['ok'],
				'message' => $out['message'],
				'duration_sec' => $duration
			];
			$processed++;

			if ( $i < $limit-1 ) { sleep( max(0, intval($interval)) ); }
		}

		Logger::info('runner', 'run_loop end', ['processed'=>$processed]);
		return [ 'processed'=>$processed, 'results'=>$results ];
	}

	private static function process_job( array $job ) : array {
		try {
			$type = $job['type'];
			$payload = is_array($job['payload']) ? $job['payload'] : [];
			QueueStore::heartbeat( intval($job['id']) );

			if ( $type === 'auto_writer' ) {
				return self::do_auto_writer($job, $payload);
			}
			if ( $type === 'manual_composer' ) {
				return self::do_manual_composer($job, $payload);
			}

			QueueStore::fail( intval($job['id']), 'Bilinmeyen iş türü: '.$type );
			return [ 'ok'=>false, 'message'=>'Bilinmeyen iş' ];

		} catch (\Throwable $e) {
			QueueStore::retry( intval($job['id']), 'İstisna: '.$e->getMessage() );
			Logger::error('runner','exception during job', ['id'=>$job['id'], 'error'=>$e->getMessage()]);
			return [ 'ok'=>false, 'message'=>'İstisna: '.$e->getMessage() ];
		}
	}

	private static function do_auto_writer( array $job, array $p ) : array {
		$topic    = (string)($p['topic'] ?? '');
		$keywords = is_array($p['keywords'] ?? null) ? $p['keywords'] : [];
		$minw     = intval( Options::get('autoWriter.min_words', 900) );

		$built = Composer::build_from_topic($topic, $keywords, $minw);
		if ( ! $built['ok'] ) {
			QueueStore::retry( intval($job['id']), 'Composer hata: '.$built['error'] );
			Logger::warn('auto_writer','composer fail', ['id'=>$job['id'],'error'=>$built['error']]);
			return [ 'ok'=>false, 'message'=>'Composer hata: '.$built['error'] ];
		}

		$data = $built['data'];

		$post_id = wp_insert_post([
			'post_title'   => $data['title'],
			'post_content' => $data['content'],
			'post_status'  => 'draft',
			'post_type'    => 'post',
		], true);

		if ( is_wp_error($post_id) ) {
			QueueStore::retry( intval($job['id']), 'wp_insert_post: '.$post_id->get_error_message() );
			Logger::warn('auto_writer','insert fail', ['id'=>$job['id'],'error'=>$post_id->get_error_message()]);
			return [ 'ok'=>false, 'message'=>'wp_insert_post hata' ];
		}

		if ( ! empty($data['tags']) ) { wp_set_post_tags($post_id, $data['tags'], false); }

		RankMathWriter::apply_meta($post_id, [
			'title'            => $data['title'],
			'meta_description' => $data['meta_description'],
			'focus_keyword'    => $data['focus_keyword'],
		]);

		if ( \SiberMimar\SEOSuite\Support\Options::get('seo.require_image', true) ) {
			$img = MediaHelper::generate_and_import(
				'Blog yazısı için uyumlu, gerçekçi illüstrasyon: '.$topic,
				$data['focus_keyword'],
				[ 'timeout' => 60 ]
			);
			if ( $img['ok'] ?? false ) {
				MediaHelper::set_featured($post_id, intval($img['attachment_id']));
				Logger::info('auto_writer','image attached', ['post_id'=>$post_id,'attachment_id'=>$img['attachment_id']??0]);
			} else {
				Logger::warn('auto_writer','image failed', ['post_id'=>$post_id,'error'=>$img['error']??'']);
			}
		}

		RankMathScorer::auto_fix_post($post_id, [
			'title'     => $data['title'],
			'content'   => get_post_field('post_content', $post_id),
			'focus_kw'  => $data['focus_keyword'],
			'meta_desc' => $data['meta_description'],
		]);

		QueueStore::done( intval($job['id']), intval($post_id) );
		Logger::info('auto_writer','post created', ['post_id'=>$post_id, 'job_id'=>$job['id']]);

		return [ 'ok'=>true, 'message'=>'Oluşturuldu: post_id='.$post_id ];
	}

	private static function do_manual_composer( array $job, array $p ) : array {
		$title = (string)($p['title'] ?? '');
		$content = (string)($p['content'] ?? '');
		$status = in_array(($p['status'] ?? 'draft'), ['draft','publish'], true) ? $p['status'] : 'draft';

		$post_id = wp_insert_post([
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => $status,
			'post_type'    => 'post',
		], true);

		if ( is_wp_error($post_id) ) {
			QueueStore::retry( intval($job['id']), 'wp_insert_post: '.$post_id->get_error_message() );
			Logger::warn('manual','insert fail', ['id'=>$job['id'],'error'=>$post_id->get_error_message()]);
			return [ 'ok'=>false, 'message'=>'wp_insert_post hata' ];
		}

		if ( ! empty($p['tags']) && is_array($p['tags']) ) { wp_set_post_tags($post_id, $p['tags'], false); }

		RankMathWriter::apply_meta($post_id, [
			'title'            => $title,
			'meta_description' => (string)($p['meta_desc'] ?? ''),
			'focus_keyword'    => (string)($p['focus_kw'] ?? ''),
		]);

		RankMathScorer::auto_fix_post($post_id, [
			'title'     => $title,
			'content'   => $content,
			'focus_kw'  => (string)($p['focus_kw'] ?? ''),
			'meta_desc' => (string)($p['meta_desc'] ?? ''),
		]);

		QueueStore::done( intval($job['id']), intval($post_id) );
		Logger::info('manual','post created', ['post_id'=>$post_id, 'job_id'=>$job['id']]);

		return [ 'ok'=>true, 'message'=>'Manual kaydedildi: post_id='.$post_id ];
	}
}
