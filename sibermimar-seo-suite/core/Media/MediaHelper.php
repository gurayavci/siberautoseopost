<?php
/**
 * MediaHelper: Görsel üretimi, kütüphaneye ekleme, WebP, içerik içine yerleştirme + Final Pass yardımcıları
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Media;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\Image\ImageSEO;
use SiberMimar\SEOSuite\ImageProviders\StableHordeProvider;
use SiberMimar\SEOSuite\ImageProviders\FalFluxProvider;

final class MediaHelper {

	/**
	 * Prompt'tan görsel üret, medya kütüphanesine ekle, SEO meta set et.
	 * @return array { ok:bool, attachment_id?:int, url?:string, error?:string }
	 */
	public static function generate_and_import( string $prompt_tr, string $focus_kw, array $opts = [] ) : array {
		$imgProv = Options::get('image.provider', 'stablehorde');
		$add_webp= (bool) Options::get('image.add_webp', true);

		// 1) Görsel üretimi
		$gen = self::generate_bytes($imgProv, $prompt_tr, $opts);
		if ( ! $gen['ok'] ) {
			return [ 'ok'=>false, 'error'=>$gen['error'] ?? 'Görsel üretim hatası' ];
		}

		// 2) Geçici dosya
		$tmp = wp_tempnam( 'sm-image-' . time() );
		if ( ! $tmp ) return [ 'ok'=>false, 'error'=>'Geçici dosya oluşturulamadı' ];
		file_put_contents($tmp, $gen['bytes']);

		// 3) EXIF temizliği
		ImageSEO::strip_exif_by_rewrite($tmp);

		// 4) Dosya adı
		$filename_base = ImageSEO::make_filename($focus_kw, 'ai-illu');
		$ext = self::ext_from_mime($gen['mime'] ?? 'image/png');
		$filename = $filename_base . '.' . $ext;

		// 5) Medya kütüphanesi
		$upload = wp_upload_bits( $filename, null, file_get_contents($tmp) );
		if ( ! empty($upload['error']) ) {
			return [ 'ok'=>false, 'error'=>'Yükleme hatası: '.$upload['error'] ];
		}

		$filetype = wp_check_filetype( $upload['file'], null );
		$attachment = [
			'post_mime_type' => $filetype['type'],
			'post_title'     => sanitize_text_field( $filename_base ),
			'post_content'   => '',
			'post_status'    => 'inherit'
		];
		$attach_id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( is_wp_error($attach_id) ) {
			return [ 'ok'=>false, 'error'=>'Attachment oluşturulamadı: '.$attach_id->get_error_message() ];
		}

		require_once ABSPATH.'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		// 6) SEO meta (alt/title/caption)
		$meta = ImageSEO::build_meta($focus_kw, $prompt_tr);
		update_post_meta($attach_id, '_wp_attachment_image_alt', $meta['alt']);
		wp_update_post([
			'ID' => $attach_id,
			'post_title' => $meta['title'],
			'post_excerpt' => $meta['caption'],
			'post_content' => $meta['description'],
		]);

		// 7) WebP varyant
		if ( $add_webp ) {
			self::maybe_generate_webp_variant($attach_id, $upload['file']);
		}

		return [ 'ok'=>true, 'attachment_id'=>$attach_id, 'url'=> wp_get_attachment_url($attach_id) ];
	}

	/** Mevcut öne görseli önceler; yoksa üretir; attachment_id döner. */
	public static function ensure_post_featured( int $post_id, string $focus_kw, string $prompt_hint = '' ) : array {
		$thumb_id = get_post_thumbnail_id($post_id);
		if ( $thumb_id ) {
			return [ 'ok'=>true, 'attachment_id'=>intval($thumb_id), 'existed'=>true, 'url'=>wp_get_attachment_url($thumb_id) ];
		}
		$prompt = $prompt_hint !== '' ? $prompt_hint : ('Blog yazısı için uyumlu, gerçekçi illüstrasyon: '.get_the_title($post_id));
		$gen = self::generate_and_import($prompt, $focus_kw, [ 'timeout' => 60 ]);
		if ( ! ($gen['ok'] ?? false) ) return $gen;
		self::set_featured($post_id, intval($gen['attachment_id']));
		return [ 'ok'=>true, 'attachment_id'=>intval($gen['attachment_id']), 'existed'=>false, 'url'=>$gen['url'] ?? '' ];
	}

	/** İçerikteki <!--SM_IMAGE:placeholder--> bloklarını gerçek <figure> ile değiştir. */
	public static function inject_image_placeholders( int $post_id, string $content, string $focus_kw ) : string {
		if ( strpos($content, 'SM_IMAGE:placeholder') === false ) return $content;

		$img = self::ensure_post_featured($post_id, $focus_kw);
		if ( ! ($img['ok'] ?? false) ) {
			// üretilemediyse yer tutucuyu temizle
			return preg_replace('/<!--\s*SM_IMAGE:placeholder\s*-->/', '', $content);
		}

		$figure = self::render_figure_html( intval($img['attachment_id']), 'center' );
		return preg_replace('/<!--\s*SM_IMAGE:placeholder\s*-->/', addslashes($figure), $content);
	}

	/** Öne çıkarılmış ata. */
	public static function set_featured( int $post_id, int $attachment_id ) : bool {
		return (bool) set_post_thumbnail( $post_id, $attachment_id );
	}

	/** İçeriğe <figure> HTML. */
	public static function render_figure_html( int $attachment_id, string $align = 'center' ) : string {
		$src = wp_get_attachment_image_src($attachment_id, 'large');
		if ( ! $src ) return '';
		$alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
		$caption = get_post_field('post_excerpt', $attachment_id);
		$style = 'text-align:' . esc_attr($align) . ';';
		$img = sprintf('<img src="%s" alt="%s" title="%s" loading="lazy">', esc_url($src[0]), esc_attr($alt), esc_attr(get_the_title($attachment_id)));
		$html = '<figure class="sm-image" style="'.$style.'">'.$img;
		if ( $caption ) $html .= '<figcaption>'.esc_html($caption).'</figcaption>';
		$html .= '</figure>';
		return $html;
	}

	// ---------- İç yardımcılar ----------

	private static function generate_bytes( string $provider, string $prompt_tr, array $opts ) : array {
		$prompt = self::normalize_prompt_tr($prompt_tr);

		if ( $provider === 'flux' ) {
			$res = FalFluxProvider::generate($prompt, $opts);
			if ( $res['ok'] ) return $res;
		}
		// Stable Horde default
		$res = StableHordeProvider::generate($prompt, $opts);
		if ( $res['ok'] ) return $res;

		// Fallback: şeffaf 1x1
		$fallback = self::placeholder_png('Görsel üretilemedi');
		return [ 'ok'=>true, 'bytes'=>$fallback['bytes'], 'mime'=>'image/png' ];
	}

	private static function normalize_prompt_tr( string $p ) : string {
		$p = trim($p);
		if ( $p === '' ) $p = 'Profesyonel ürün fotoğrafı, stüdyo ışık, yüksek detay, derinlik, gerçekçi, 4k';
		return $p;
	}

	private static function ext_from_mime( string $mime ) : string {
		return match ($mime) {
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/jpeg','image/jpg' => 'jpg',
			default => 'png'
		};
	}

	private static function maybe_generate_webp_variant( int $attach_id, string $file_path ) : void {
		$editor = wp_get_image_editor( $file_path );
		if ( is_wp_error($editor) ) return;
		$editor->set_quality(90);
		$saved = $editor->save( null, 'image/webp' );
		if ( is_wp_error($saved) || empty($saved['path']) ) return;

		$meta = wp_get_attachment_metadata( $attach_id );
		if ( ! is_array($meta) ) $meta = [];
		$meta['sizes']['webp_full'] = [
			'file'      => basename($saved['path']),
			'width'     => $saved['width'] ?? 0,
			'height'    => $saved['height'] ?? 0,
			'mime-type' => 'image/webp',
		];
		wp_update_attachment_metadata( $attach_id, $meta );
	}

	private static function placeholder_png( string $text ) : array {
		$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAr8B1cJ1bC0AAAAASUVORK5CYII=');
		return [ 'bytes'=>$png, 'mime'=>'image/png' ];
	}
}
