<?php
/**
 * Admin Metabox: SM Suite — FAQ & HowTo Schema
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

final class MetaSchemaBox {

	public static function boot() : void {
		add_action('add_meta_boxes', [__CLASS__, 'add']);
		add_action('save_post_post', [__CLASS__, 'save'], 20, 2);
	}

	public static function add() : void {
		add_meta_box('sm_schema_faq',   'SM Suite: FAQ & HowTo', [__CLASS__, 'render'], 'post', 'normal', 'default');
	}

	public static function render( \WP_Post $post ) : void {
		wp_nonce_field('sm_schema_box_save','sm_schema_box_nonce');
		$faq  = get_post_meta($post->ID, 'sm_suite_faq', true);
		$how  = get_post_meta($post->ID, 'sm_suite_howto', true);
		?>
		<p class="description">Basit düzen: Sorular &amp; Cevaplar ekleyin ya da HowTo adımlarını tanımlayın. (SEO Kuralları &gt; Schema’da etkin olmalı)</p>

		<h4>FAQ</h4>
		<div id="sm-faq-wrap">
			<?php
			$faq = is_array($faq) ? $faq : [];
			if (empty($faq)) $faq = [['q'=>'','a'=>'']];
			foreach ($faq as $i => $row): ?>
				<div class="sm-faq-row" style="margin-bottom:8px;border:1px solid #ddd;padding:8px;border-radius:6px;">
					<p><input type="text" name="sm_faq[q][]" value="<?php echo esc_attr($row['q'] ?? ''); ?>" class="widefat" placeholder="Soru"></p>
					<p><textarea name="sm_faq[a][]" rows="3" class="widefat" placeholder="Cevap (HTML destekler)"><?php echo esc_textarea($row['a'] ?? ''); ?></textarea></p>
				</div>
			<?php endforeach; ?>
		</div>
		<p><button type="button" class="button" onclick="(function(){var c=document.getElementById('sm-faq-wrap');var d=c.querySelector('.sm-faq-row');c.appendChild(d.cloneNode(true));})();">Soru ekle</button></p>

		<hr>
		<h4>HowTo</h4>
		<p><label>HowTo Başlığı <input type="text" name="sm_howto[name]" class="regular-text" value="<?php echo esc_attr($how['name'] ?? ''); ?>"></label></p>
		<div id="sm-howto-wrap">
			<?php
			$steps = (is_array($how) && !empty($how['steps'])) ? $how['steps'] : [['name'=>'','text'=>'']];
			foreach ($steps as $st): ?>
				<div class="sm-howto-row" style="margin-bottom:8px;border:1px dashed #bbb;padding:8px;border-radius:6px;">
					<p><input type="text" name="sm_howto[steps][name][]" value="<?php echo esc_attr($st['name'] ?? ''); ?>" class="widefat" placeholder="Adım adı"></p>
					<p><textarea name="sm_howto[steps][text][]" rows="3" class="widefat" placeholder="Adım açıklaması"><?php echo esc_textarea($st['text'] ?? ''); ?></textarea></p>
				</div>
			<?php endforeach; ?>
		</div>
		<p><button type="button" class="button" onclick="(function(){var c=document.getElementById('sm-howto-wrap');var s=c.querySelector('.sm-howto-row');c.appendChild(s.cloneNode(true));})();">Adım ekle</button></p>

		<?php
	}

	public static function save( $post_id, $post ) : void {
		if ( ! isset($_POST['sm_schema_box_nonce']) || ! wp_verify_nonce($_POST['sm_schema_box_nonce'], 'sm_schema_box_save') ) return;
		if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) return;
		if ( ! current_user_can('edit_post', $post_id) ) return;

		// FAQ
		$faq = [];
		if ( isset($_POST['sm_faq']['q'], $_POST['sm_faq']['a']) && is_array($_POST['sm_faq']['q']) ) {
			$qs = array_map('sanitize_text_field', array_map('wp_unslash', $_POST['sm_faq']['q']));
			$as = array_map('wp_kses_post', array_map('wp_unslash', $_POST['sm_faq']['a']));
			$len = min(count($qs), count($as));
			for ($i=0;$i<$len;$i++) {
				$q = trim($qs[$i] ?? ''); $a = trim($as[$i] ?? '');
				if ($q !== '' && $a !== '') $faq[] = ['q'=>$q,'a'=>$a];
			}
		}
		if ( ! empty($faq) ) update_post_meta($post_id, 'sm_suite_faq', $faq);
		else delete_post_meta($post_id, 'sm_suite_faq');

		// HowTo
		$how = [];
		if ( isset($_POST['sm_howto']['name']) ) {
			$name = sanitize_text_field( wp_unslash($_POST['sm_howto']['name']) );
			$how['name'] = $name;
			$steps = [];
			$sn = $_POST['sm_howto']['steps']['name'] ?? [];
			$st = $_POST['sm_howto']['steps']['text'] ?? [];
			if ( is_array($sn) && is_array($st) ) {
				$n = min(count($sn), count($st));
				for ($i=0;$i<$n;$i++){
					$nm = sanitize_text_field( wp_unslash($sn[$i]) );
					$tx = wp_kses_post( wp_unslash($st[$i]) );
					if ($nm !== '' || $tx !== '') $steps[] = ['name'=>$nm,'text'=>$tx];
				}
			}
			if ( ! empty($steps) ) $how['steps'] = $steps;
		}
		if ( ! empty($how['name']) && ! empty($how['steps']) ) update_post_meta($post_id, 'sm_suite_howto', $how);
		else delete_post_meta($post_id, 'sm_suite_howto');
	}
}
MetaSchemaBox::boot();
