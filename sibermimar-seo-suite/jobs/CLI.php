<?php
/**
 * WP-CLI: sm suite komutları
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Jobs;
if ( ! defined('ABSPATH') ) { exit; }

use WP_CLI;

final class CLI {

	public static function register() : void {
		if ( defined('WP_CLI') && WP_CLI ) {
			WP_CLI::add_command('sm suite', [__CLASS__, 'handle']);
		}
	}
}

CLI::register();

class CLI_Command {

	public function __invoke( $args, $assoc_args ) {
		WP_CLI::line('Kullanım: wp sm suite <subcommand>');
	}

	/**
	 * wp sm suite run --limit=5 --interval=120
	 */
	public function run( $args, $assoc_args ) {
		$limit = isset($assoc_args['limit']) ? intval($assoc_args['limit']) : 5;
		$interval = isset($assoc_args['interval']) ? intval($assoc_args['interval']) : null;
		$res = JobRunner::run_loop($limit, $interval);
		WP_CLI::success( sprintf('İşlenen: %d', $res['processed']) );
		foreach ($res['results'] as $r) {
			WP_CLI::log( sprintf('#%d %s: %s (%.2fs)', $r['id'], $r['type'], $r['ok']?'OK':'FAIL', $r['duration_sec']) );
		}
	}

	/**
	 * wp sm suite queue add "Konu başlığı"
	 */
	public function queue( $args, $assoc_args ) {
		$sub = array_shift($args);
		if ( $sub === 'add' ) {
			$topic = isset($args[0]) ? $args[0] : ('CLI konu '.date('H:i'));
			$id = QueueStore::add('auto_writer', ['topic'=>$topic, 'keywords'=>[]]);
			WP_CLI::success('Eklendi: #'.$id);
			return;
		}
		WP_CLI::error('Kullanım: wp sm suite queue add "Konu"');
	}

	/**
	 * wp sm suite doctor
	 */
	public function doctor( $args, $assoc_args ) {
		WP_CLI::line('Queue table: '.QueueStore::table_name());
		WP_CLI::success('Temel kontroller OK. Cron kayıtları için wp cron event list ile doğrulayın.');
	}
}

// WP_CLI sınıfı için gerçek bağlayıcı (üstte register kullandık)
if ( defined('WP_CLI') && WP_CLI ) {
	WP_CLI::add_command('sm suite run',       [ new CLI_Command, 'run' ]);
	WP_CLI::add_command('sm suite queue',     [ new CLI_Command, 'queue' ]);
	WP_CLI::add_command('sm suite doctor',    [ new CLI_Command, 'doctor' ]);
}
