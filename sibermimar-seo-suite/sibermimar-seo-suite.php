<?php
/**
 * Plugin Name: SiberMimar SEO Suite (MU)
 * Description: Auto Writer, Rank Math 100 uyumlu SEO otomasyonu, görsel üretimi, kuyruk/cron, test/diagnostics, final pass link+görsel ve gelişmiş Schema + A/B başlık testi.
 * Version:     1.6.0
 * Author:      SiberMimar 'Güray Avcı'
 * License:     GPLv2 or later
 */
if ( ! defined('ABSPATH') ) { exit; }

// ---- Sabitler ----
if ( ! defined('SM_SUITE_PATH') )  define('SM_SUITE_PATH', __DIR__);
if ( ! defined('SM_SUITE_URL') )   define('SM_SUITE_URL', content_url('mu-plugins/sibermimar-seo-suite'));
if ( ! defined('SM_SUITE_VER') )   define('SM_SUITE_VER', '1.6.0');
if ( ! defined('SM_SUITE_NS') )    define('SM_SUITE_NS', 'SiberMimar\\SEOSuite');
if ( ! defined('SM_SUITE_OPTION') )define('SM_SUITE_OPTION', 'sm_suite_settings');

// ---- Notice ----
if ( ! function_exists('sm_suite_admin_notice') ) {
	function sm_suite_admin_notice( $msg, $type = 'success' ) {
		$key = 'sm_suite_notice_' . md5($msg.$type.microtime(true));
		set_transient( $key, 1, MINUTE_IN_SECONDS * 10 );
		add_action('admin_notices', function() use ($msg, $type, $key) {
			if ( ! get_transient($key) ) { return; }
			printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($type), wp_kses_post($msg));
			delete_transient($key);
		});
	}
}

// ---- Autoloader ----
require_once SM_SUITE_PATH . '/core/Support/Autoloader.php';
SiberMimar\SEOSuite\Support\Autoloader::register( SM_SUITE_PATH );

// ---- Support ----
require_once SM_SUITE_PATH . '/core/Support/Options.php';
require_once SM_SUITE_PATH . '/core/Support/Capabilities.php';
require_once SM_SUITE_PATH . '/core/Support/FeatureFlags.php';
require_once SM_SUITE_PATH . '/core/Support/Logger.php';

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\Support\Capabilities;

// ---- Admin ----
require_once SM_SUITE_PATH . '/admin/page-dashboard.php';
require_once SM_SUITE_PATH . '/admin/page-llm-settings.php';
require_once SM_SUITE_PATH . '/admin/page-auto-writer.php';
require_once SM_SUITE_PATH . '/admin/page-manual-composer.php';
require_once SM_SUITE_PATH . '/admin/page-seo-rules.php';
require_once SM_SUITE_PATH . '/admin/page-logs.php';
require_once SM_SUITE_PATH . '/admin/page-testbench.php';
require_once SM_SUITE_PATH . '/admin/meta-abtest.php';
require_once SM_SUITE_PATH . '/admin/meta-schema.php';

// ---- Grup C ----
require_once SM_SUITE_PATH . '/core/LLM/LLMClient.php';
require_once SM_SUITE_PATH . '/core/LLM/PromptTemplates.php';
require_once SM_SUITE_PATH . '/core/LLM/JSONGuard.php';
require_once SM_SUITE_PATH . '/core/Content/Composer.php';
require_once SM_SUITE_PATH . '/core/Content/PostProcessor.php';
require_once SM_SUITE_PATH . '/core/Content/SlugHelper.php';
require_once SM_SUITE_PATH . '/core/Content/TagGenerator.php';
require_once SM_SUITE_PATH . '/core/Content/LinkPlanner.php';

// ---- Grup D ----
require_once SM_SUITE_PATH . '/core/SEO/RankMathWriter.php';
require_once SM_SUITE_PATH . '/core/SEO/RankMathScorer.php';
require_once SM_SUITE_PATH . '/core/SEO/SchemaBuilder.php';
require_once SM_SUITE_PATH . '/core/SEO/Readability.php';
require_once SM_SUITE_PATH . '/core/SEO/TitleAB.php';

// ---- Grup E ----
require_once SM_SUITE_PATH . '/core/Image/ImageSEO.php';
require_once SM_SUITE_PATH . '/core/Media/MediaHelper.php';
require_once SM_SUITE_PATH . '/core/ImageProviders/StableHordeProvider.php';
require_once SM_SUITE_PATH . '/core/ImageProviders/FalFluxProvider.php';

// ---- Grup F ----
require_once SM_SUITE_PATH . '/jobs/QueueStore.php';
require_once SM_SUITE_PATH . '/jobs/JobRunner.php';
require_once SM_SUITE_PATH . '/jobs/Schedulers.php';
require_once SM_SUITE_PATH . '/jobs/CLI.php';

// ---- Bootstrap ----
add_action('plugins_loaded', function () {
	Options::ensure_defaults();
	Capabilities::maybe_apply_role_caps();
	SiberMimar\SEOSuite\Jobs\QueueStore::install();
	SiberMimar\SEOSuite\Support\Logger::install();
	SiberMimar\SEOSuite\Jobs\Schedulers::register();
});

// ---- Menüler ----
add_action('admin_menu', function () {
	if ( ! current_user_can('manage_options') ) { return; }
	add_menu_page('SiberMimar SEO Suite','SEO Suite','manage_options','sm-suite',['SiberMimar\\SEOSuite\\Admin\\DashboardPage','render'],'dashicons-analytics',58);
	add_submenu_page('sm-suite','LLM Ayarları','LLM Ayarları','manage_options','sm-suite-llm',['SiberMimar\\SEOSuite\\Admin\\LLMSettingsPage','render']);
	add_submenu_page('sm-suite','Otomatik Makale','Auto Writer','manage_options','sm-suite-auto-writer',['SiberMimar\\SEOSuite\\Admin\\AutoWriterPage','render']);
	add_submenu_page('sm-suite','Manuel Makale','Manual Composer','sm_suite_use_manual','sm-suite-manual',['SiberMimar\\SEOSuite\\Admin\\ManualComposerPage','render']);
	add_submenu_page('sm-suite','SEO Kuralları','SEO Kuralları','manage_options','sm-suite-seo-rules',['SiberMimar\\SEOSuite\\Admin\\SEORulesPage','render']);
	add_submenu_page('sm-suite','Test & Tanılama','Test & Tanılama','manage_options','sm-suite-testbench',['SiberMimar\\SEOSuite\\Admin\\TestBenchPage','render']);
	add_submenu_page('sm-suite','Loglar','Loglar','sm_suite_view_logs','sm-suite-logs',['SiberMimar\\SEOSuite\\Admin\\LogsPage','render']);
}, 20);

// ---- Admin assets ----
add_action('admin_enqueue_scripts', function($hook){
	if ( strpos($hook, 'sm-suite') !== false ) {
		wp_register_style('sm-suite-admin', SM_SUITE_URL . '/assets/admin.css', [], SM_SUITE_VER);
		wp_enqueue_style('sm-suite-admin');
		wp_register_script('sm-suite-admin', SM_SUITE_URL . '/assets/admin.js', ['jquery'], SM_SUITE_VER, true);
		wp_localize_script('sm-suite-admin', 'SM_SUITE_AJAX', [
			'url'   => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('sm_suite_ajax'),
		]);
		wp_enqueue_script('sm-suite-admin');
	}
});

// ---- HTTP uyarısı ----
add_action('admin_init', function () {
	$http_blocked = ! function_exists('wp_remote_post');
	if ( $http_blocked ) {
		sm_suite_admin_notice('Sunucuda <code>wp_remote_post</code> kullanılamıyor. Dış API özellikleri (LLM/Görsel) çalışmayabilir.', 'warning');
	}
});

// ---- Kaydetme sonrası akışlar ----
add_action('save_post_post', function($post_id, $post, $update){
	if ( wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ) return;
	if ( ! current_user_can('edit_post', $post_id) ) return;

	$enforce = Options::get('seo.enforce_rankmath_100', true);
	if ( ! $enforce ) return;

	$title     = get_the_title($post_id);
	$content   = $post->post_content;
	$focus_kw  = get_post_meta($post_id, 'rank_math_focus_keyword', true);
	$meta_desc = get_post_meta($post_id, 'rank_math_description', true);

	if ( empty($focus_kw) ) {
		$focus_kw = sanitize_text_field( wp_trim_words( $title, 3, '' ) );
		update_post_meta($post_id, 'rank_math_focus_keyword', $focus_kw);
	}
	if ( empty($meta_desc) ) {
		$meta_desc = wp_trim_words( wp_strip_all_tags($content), 24, '' );
		update_post_meta($post_id, 'rank_math_description', $meta_desc);
	}

	SiberMimar\SEOSuite\SEO\RankMathScorer::auto_fix_post($post_id, [
		'title'      => $title,
		'content'    => $content,
		'focus_kw'   => $focus_kw,
		'meta_desc'  => $meta_desc,
	]);
}, 10, 3);

add_action('save_post_post', function($post_id, $post, $update){
	if ( wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ) return;
	if ( ! current_user_can('edit_post', $post_id) ) return;

	$focus_kw = (string) get_post_meta($post_id, 'rank_math_focus_keyword', true);
	$new_content = \SiberMimar\SEOSuite\Content\LinkPlanner::finalize_post($post_id, $focus_kw);
	$new_content = \SiberMimar\SEOSuite\Content\PostProcessor::final_pass_images_and_attrs($post_id, $new_content, $focus_kw);

	if ( is_string($new_content) && $new_content !== $post->post_content ) {
		wp_update_post([ 'ID'=>$post_id, 'post_content'=>$new_content ]);
	}
}, 15, 3);

// ---- JSON-LD Schema (Article + FAQ/HowTo) ----
add_action('wp_head', function(){
	if ( is_singular('post') ) {
		echo SiberMimar\SEOSuite\SEO\SchemaBuilder::render_current_post_jsonld();
	}
}, 30);

// ---- Başlık A/B testi (frontend) ----
SiberMimar\SEOSuite\SEO\TitleAB::boot();
