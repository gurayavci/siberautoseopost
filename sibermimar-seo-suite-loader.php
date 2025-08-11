<?php
/**
 * MU Loader: SiberMimar SEO Suite (v1.0)
 * Author:  SiberMimar 'Güray Avcı'
 */

if ( ! defined('ABSPATH') ) { exit; }

if ( ! defined('SM_SUITE_MU_LOADER') ) {
	define('SM_SUITE_MU_LOADER', __FILE__);
}

// ---- Gereksinimler ----
$sm_suite_min_php = '8.0';
$sm_suite_min_wp  = '6.2';

// Admin notice'ı kalıcı tutmamak için transient kullan
function sm_suite_mu_admin_notice_once( $msg, $type = 'error' ) {
	$key = 'sm_suite_mu_notice_' . md5($msg.$type);
	if ( get_transient( $key ) ) { return; }
	set_transient( $key, 1, HOUR_IN_SECONDS );
	add_action('admin_notices', function() use ($msg, $type, $key) {
		if ( ! get_transient($key) ) { return; }
		printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($type), wp_kses_post($msg));
		delete_transient($key);
	});
}

// PHP sürüm kontrolü
if ( version_compare(PHP_VERSION, $sm_suite_min_php, '<') ) {
	sm_suite_mu_admin_notice_once(
		sprintf('SiberMimar SEO Suite çalışmadı: PHP %s veya üstü gerekli. Sunucu: %s', esc_html($sm_suite_min_php), esc_html(PHP_VERSION))
	);
	return;
}

// WordPress sürüm kontrolü
global $wp_version;
if ( isset($wp_version) && version_compare($wp_version, $sm_suite_min_wp, '<') ) {
	sm_suite_mu_admin_notice_once(
		sprintf('SiberMimar SEO Suite çalışmadı: WordPress %s veya üstü gerekli. Mevcut: %s', esc_html($sm_suite_min_wp), esc_html($wp_version))
	);
	return;
}

// Ana dizin sabitleri
if ( ! defined('SM_SUITE_DIR') ) {
	define('SM_SUITE_DIR', WP_CONTENT_DIR . '/mu-plugins/sibermimar-seo-suite');
}
if ( ! defined('SM_SUITE_FILE') ) {
	define('SM_SUITE_FILE', SM_SUITE_DIR . '/sibermimar-seo-suite.php');
}

// Ana eklentiyi yükle
if ( file_exists( SM_SUITE_FILE ) ) {
	require_once SM_SUITE_FILE;
} else {
	sm_suite_mu_admin_notice_once(
		'SiberMimar SEO Suite yüklenemedi: Ana klasör bulunamadı (<code>mu-plugins/sibermimar-seo-suite/</code>).'
	);
}
