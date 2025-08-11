<?php
/**
 * QueueStore: Kuyruk veritabanı ve işlemleri
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Jobs;
if ( ! defined('ABSPATH') ) { exit; }

use wpdb;

final class QueueStore {

	public const TABLE = 'sm_suite_queue';
	public const STATUS_QUEUED     = 'queued';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_DONE       = 'done';
	public const STATUS_FAILED     = 'failed';
	public const STATUS_CANCELLED  = 'cancelled';

	public static function table_name() : string {
		global $wpdb; return $wpdb->prefix . self::TABLE;
	}

	public static function install() : void {
		global $wpdb;
		$table = self::table_name();
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			type VARCHAR(32) NOT NULL,
			payload LONGTEXT NULL,
			status VARCHAR(16) NOT NULL DEFAULT 'queued',
			attempts INT NOT NULL DEFAULT 0,
			post_id BIGINT UNSIGNED NULL,
			last_error TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			locked_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY locked_at (locked_at)
		) {$charset};";
		dbDelta($sql);
	}

	public static function add( string $type, array $payload ) : int {
		global $wpdb;
		$table = self::table_name();
		$res = $wpdb->insert($table, [
			'type'       => $type,
			'payload'    => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
			'status'     => self::STATUS_QUEUED,
			'attempts'   => 0,
			'created_at' => current_time('mysql'),
			'updated_at' => current_time('mysql'),
			'locked_at'  => null,
		], [ '%s','%s','%s','%d','%s','%s','%s' ]);
		return $res ? intval($wpdb->insert_id) : 0;
	}

	/** at-least-once claim. $lock_ttl: saniye */
	public static function claim_next( int $lock_ttl = 300 ) : ?array {
		global $wpdb; $table = self::table_name();
		$now = current_time('mysql');

		// Stale lock'ları geri al (heartbeat)
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$table}
			 SET status=%s, locked_at=NULL
			 WHERE status=%s AND locked_at IS NOT NULL AND locked_at < DATE_SUB(%s, INTERVAL %d SECOND)",
			self::STATUS_QUEUED, self::STATUS_PROCESSING, $now, $lock_ttl
		));

		// Bir kayıt seç ve kilitle
		$row = $wpdb->get_row( "SELECT * FROM {$table} WHERE status='".esc_sql(self::STATUS_QUEUED)."' ORDER BY id ASC LIMIT 1", ARRAY_A );
		if ( ! $row ) return null;

		$ok = $wpdb->update($table, [
			'status'    => self::STATUS_PROCESSING,
			'locked_at' => $now,
			'updated_at'=> $now,
		], [ 'id' => $row['id'] ], [ '%s','%s','%s' ], [ '%d' ]);

		if ( ! $ok ) return null;

		// Payload decode
		$row['payload'] = is_string($row['payload']) && $row['payload'] !== '' ? json_decode($row['payload'], true) : [];
		return $row;
	}

	public static function heartbeat( int $id ) : void {
		global $wpdb; $table = self::table_name();
		$wpdb->update($table, [
			'locked_at' => current_time('mysql'),
			'updated_at'=> current_time('mysql'),
		], [ 'id'=>$id ], [ '%s','%s' ], [ '%d' ]);
	}

	public static function done( int $id, ?int $post_id = null ) : void {
		global $wpdb; $table = self::table_name();
		$wpdb->update($table, [
			'status'    => self::STATUS_DONE,
			'post_id'   => $post_id,
			'updated_at'=> current_time('mysql'),
			'locked_at' => null,
		], [ 'id'=>$id ], [ '%s','%d','%s','%s' ], [ '%d' ]);
	}

	public static function fail( int $id, string $error ) : void {
		global $wpdb; $table = self::table_name();
		$wpdb->update($table, [
			'status'     => self::STATUS_FAILED,
			'last_error' => mb_substr($error, 0, 2000),
			'updated_at' => current_time('mysql'),
			'locked_at'  => null,
		], [ 'id'=>$id ], [ '%s','%s','%s','%s' ], [ '%d' ]);
	}

	public static function retry( int $id, string $error ) : void {
		global $wpdb; $table = self::table_name();
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET status=%s, attempts=attempts+1, last_error=%s, updated_at=%s, locked_at=NULL WHERE id=%d",
			self::STATUS_QUEUED, mb_substr($error,0,2000), current_time('mysql'), $id
		));
	}

	public static function stats_today() : array {
		global $wpdb; $table = self::table_name();
		$today = gmdate('Y-m-d 00:00:00');
		$q = $wpdb->get_row( $wpdb->prepare("
			SELECT
				SUM(status=%s) AS queued,
				SUM(status=%s) AS processing,
				SUM(status=%s) AS done,
				SUM(status=%s) AS failed
			FROM {$table}
			WHERE created_at >= %s
		", self::STATUS_QUEUED, self::STATUS_PROCESSING, self::STATUS_DONE, self::STATUS_FAILED, $today), ARRAY_A);
		foreach (['queued','processing','done','failed'] as $k){ if(!isset($q[$k])) $q[$k]=0; else $q[$k]=intval($q[$k]); }
		return $q;
	}
}
