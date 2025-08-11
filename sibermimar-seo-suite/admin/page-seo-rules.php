<?php
/**
 * Admin: SEO Kuralları (nofollow anahtarı + A/B + Schema ayarları)
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class SEORulesPage {

	private static function st($v){ return sanitize_text_field($v); }

	public static function render() : void {
		if ( ! current_user_can('manage_options') ) { return; }

		// KAYDET
		if ( isset($_POST['sm_suite_seo_rules_save']) ) {
			check_admin_referer('sm_suite_seo_rules_save');

			Options::set('links.external_nofollow', isset($_POST['external_nofollow']) ? 1 : 0);
			Options::set('seo.enforce_rankmath_100', isset($_POST['enforce_rankmath_100']) ? 1 : 0);
			Options::set('seo.require_image', isset($_POST['require_image']) ? 1 : 0);

			Options::set('schema.enable_faq', isset($_POST['schema_enable_faq']) ? 1 : 0);
			Options::set('schema.enable_howto', isset($_POST['schema_enable_howto']) ? 1 : 0);

			Options::set('ab.enabled', isset($_POST['ab_enabled']) ? 1 : 0);
			Options::set('ab.method', in_array($_POST['ab_method'] ?? 'cookie', ['cookie','day'], true) ? $_POST['ab_method'] : 'cookie');
			Options::set('ab.cookie_days', max(1, (int)($_POST['ab_cookie_days'] ?? 14)));

			\sm_suite_admin_notice('SEO kuralları kaydedildi.', 'success');
		}

		$opt = Options::get();
		?>
		<div class="wrap sm-suite">
			<h1 class="sm-h1">SEO Kuralları</h1>

			<form method="post" class="sm-form">
				<?php wp_nonce_field('sm_suite_seo_rules_save'); ?>

				<h2>Bağlantılar</h2>
				<table class="form-table">
					<tr>
						<th scope="row">Dış linklere nofollow</th>
						<td>
							<label>
								<input type="checkbox" name="external_nofollow" value="1" <?php checked(!empty($opt['links']['external_nofollow'])); ?>>
								<code>rel="nofollow noopener noreferrer"</code> uygula (önerilir)
							</label>
						</td>
					</tr>
				</table>

				<h2>Genel Zorunluluklar</h2>
				<table class="form-table">
					<tr>
						<th scope="row">Kaydetme sonrası Rank Math 100 onarımı</th>
						<td><label><input type="checkbox" name="enforce_rankmath_100" value="1" <?php checked(!empty($opt['seo']['enforce_rankmath_100'])); ?>> Etkin</label></td>
					</tr>
					<tr>
						<th scope="row">Öne görsel zorunlu</th>
						<td><label><input type="checkbox" name="require_image" value="1" <?php checked(!empty($opt['seo']['require_image'])); ?>> Görsel yoksa üret/ata</label></td>
					</tr>
				</table>

				<h2>Schema.org</h2>
				<table class="form-table">
					<tr>
						<th scope="row">FAQPage</th>
						<td><label><input type="checkbox" name="schema_enable_faq" value="1" <?php checked(!empty($opt['schema']['enable_faq'])); ?>> Etkin</label></td>
					</tr>
					<tr>
						<th scope="row">HowTo</th>
						<td><label><input type="checkbox" name="schema_enable_howto" value="1" <?php checked(!empty($opt['schema']['enable_howto'])); ?>> Etkin</label></td>
					</tr>
				</table>

				<h2>A/B Başlık Testi</h2>
				<table class="form-table">
					<tr>
						<th scope="row">A/B Testi</th>
						<td><label><input type="checkbox" name="ab_enabled" value="1" <?php checked(!empty($opt['ab']['enabled'])); ?>> Etkin</label></td>
					</tr>
					<tr>
						<th scope="row">Tahsis yöntemi</th>
						<td>
							<select name="ab_method">
								<option value="cookie" <?php selected(($opt['ab']['method']??'cookie'),'cookie'); ?>>Çerez (50/50 kalıcı)</option>
								<option value="day"    <?php selected(($opt['ab']['method']??''),'day'); ?>>Güne göre (tek gün A/B değişir)</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">Çerez süresi (gün)</th>
						<td><input type="number" name="ab_cookie_days" min="1" value="<?php echo intval($opt['ab']['cookie_days'] ?? 14); ?>"></td>
					</tr>
				</table>

				<p><button class="button button-primary" name="sm_suite_seo_rules_save" value="1">Kaydet</button></p>
			</form>

			<div class="sm-card">
				<h2>İpucu</h2>
				<p>A/B başlık testi için yazı düzenlerken <strong>“SM Suite: A/B Başlık”</strong> meta kutusundan A ve B varyantlarını girin. Schema için <strong>“SM Suite: FAQ & HowTo”</strong> kutusunu kullanın.</p>
			</div>
		</div>
		<?php
	}
}
