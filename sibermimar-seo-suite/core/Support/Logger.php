<?php
/**
 * Logger: Basit DB tabanlı log sistemi
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Support;
if ( ! defined('ABSPATH') ) { exit; }

final class Logger {

	public const TABLE = 'sm_suite_logs';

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
			timestamp DATETIME NOT NULL,
			level VARCHAR(10) NOT NULL,
			channel VARCHAR(32) NOT NULL,
			message TEXT NOT NULL,
			context LONGTEXT NULL,
			ref_id BIGINT NULL,
			PRIMARY KEY (id),
			KEY level (level),
			KEY channel (channel),
			KEY timestamp (timestamp)
		) {$charset};";
		dbDelta($sql);
	}

	public static function log( string $level, string $channel, string $message, array $context = [], ?int $ref_id = null ) : void {
		global $wpdb;
		$wpdb->insert( self::table_name(), [
			'timestamp' => current_time('mysql'),
			'level'     => substr($level,0,10),
			'channel'   => substr($channel,0,32),
			'message'   => $message,
			'context'   => $context ? wp_json_encode($context, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null,
			'ref_id'    => $ref_id,
		], [ '%s','%s','%s','%s','%s','%d' ] );
	}

	public static function info( string $channel, string $message, array $context = [], ?int $ref_id = null ) : void {
		self::log('info', $channel, $message, $context, $ref_id);
	}
	public static function warn( string $channel, string $message, array $context = [], ?int $ref_id = null ) : void {
		self::log('warn', $channel, $message, $context, $ref_id);
	}
	public static function error( string $channel, string $message, array $context = [], ?int $ref_id = null ) : void {
		self::log('error', $channel, $message, $context, $ref_id);
	}
	public static function debug( string $channel, string $message, array $context = [], ?int $ref_id = null ) : void {
		self::log('debug', $channel, $message, $context, $ref_id);
	}

	public static function query( array $args = [] ) : array {
		global $wpdb; $table = self::table_name();
		$page   = max(1, intval($args['page'] ?? 1));
		$pp     = max(10, min(100, intval($args['per_page'] ?? 25)));
		$offset = ($page-1) * $pp;

		$where = '1=1';
		$params = [];

		if ( ! empty($args['level']) ) {
			$where .= ' AND level = %s'; $params[] = $args['level'];
		}
		if ( ! empty($args['channel']) ) {
			$where .= ' AND channel = %s'; $params[] = $args['channel'];
		}
		if ( ! empty($args['q']) ) {
			$q = '%' . $wpdb->esc_like( $args['q'] ) . '%';
			$where .= ' AND (message LIKE %s OR context LIKE %s)'; $params[] = $q; $params[] = $q;
		}

		$total = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}", ...$params) );

		$rows = $wpdb->get_results( $wpdb->prepare("
			SELECT * FROM {$table}
			WHERE {$where}
			ORDER BY id DESC
			LIMIT %d OFFSET %d
		", ...array_merge($params, [ $pp, $offset ])), ARRAY_A );

		return [ 'total'=>$total, 'page'=>$page, 'per_page'=>$pp, 'rows'=>$rows ];
	}

	public static function purge( int $days = 30 ) : int {
		global $wpdb; $table = self::table_name();
		$cut = gmdate('Y-m-d H:i:s', time() - $days*DAY_IN_SECONDS);
		return (int) $wpdb->query( $wpdb->prepare("DELETE FROM {$table} WHERE timestamp < %s", $cut) );
	}
}
