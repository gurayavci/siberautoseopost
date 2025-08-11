<?php
/**
 * Admin Metabox: SM Suite — A/B Başlık
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

final class MetaABTest {

	public static function boot() : void {
		add_action('add_meta_boxes', [__CLASS__, 'add']);
		add_action('save_post_post', [__CLASS__, 'save'], 20, 2);
	}

	public static function add() : void {
		add_meta_box('sm_ab_title', 'SM Suite: A/B Başlık', [__CLASS__, 'render'], 'post', 'side', 'high');
	}

	public static function render( \WP_Post $post ) : void {
		wp_nonce_field('sm_ab_title_save','sm_ab_title_nonce');
		$a = get_post_meta($post->ID, 'sm_ab_title_a', true);
		$b = get_post_meta($post->ID, 'sm_ab_title_b', true);
		?>
		<p><label>Başlık A<br><input type="text" name="sm_ab_title_a" class="widefat" value="<?php echo esc_attr($a); ?>"></label></p>
		<p><label>Başlık B<br><input type="text" name="sm_ab_title_b" class="widefat" value="<?php echo esc_attr($b); ?>"></label></p>
		<p class="description">SEO Kuralları &gt; A/B Testi etkinse ön yüzde ziyaretçinin varyantına göre başlık gösterilir.</p>
		<?php
	}

	public static function save( $post_id, $post ) : void {
		if ( ! isset($_POST['sm_ab_title_nonce']) || ! wp_verify_nonce($_POST['sm_ab_title_nonce'],'sm_ab_title_save') ) return;
		if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) return;
		if ( ! current_user_can('edit_post', $post_id) ) return;

		$a = sanitize_text_field( wp_unslash($_POST['sm_ab_title_a'] ?? '') );
		$b = sanitize_text_field( wp_unslash($_POST['sm_ab_title_b'] ?? '') );
		if ( $a !== '' ) update_post_meta($post_id, 'sm_ab_title_a', $a); else delete_post_meta($post_id, 'sm_ab_title_a');
		if ( $b !== '' ) update_post_meta($post_id, 'sm_ab_title_b', $b); else delete_post_meta($post_id, 'sm_ab_title_b');
	}
}
MetaABTest::boot();
