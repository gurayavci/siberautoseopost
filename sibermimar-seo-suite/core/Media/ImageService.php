<?php
/**
 * SiberMimar SEO Suite – ImageService (v1.4)
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Media;

if ( ! defined('ABSPATH') ) { exit; }

$__base = dirname(__DIR__); // .../core
if ( ! class_exists('\SiberMimar\SEOSuite\Support\Options') ) {
    @require_once __DIR__ . '/../Support/Options.php';
}
if ( ! class_exists('\SiberMimar\SEOSuite\ImageProviders\StableHordeProvider') ) {
    @require_once __DIR__ . '/../ImageProviders/StableHordeProvider.php';
}

use SiberMimar\SEOSuite\Support\Options;
use SiberMimar\SEOSuite\ImageProviders\StableHordeProvider;

final class ImageService
{
    /**
     * Prompt'tan görsel üret ve eklentiye ata.
     * Dönen: ['attachment_id'=>int, 'url'=>string] | WP_Error
     */
    public static function generate_and_attach(string $prompt) {
        $provider = Options::getImageProvider('stable_horde');

        switch ($provider) {
            case 'stable_horde':
                return StableHordeProvider::generate($prompt);

            case 'fal_flux':
                return new \WP_Error('sm-im-fal-notyet', 'Fal/Flux sağlayıcısı henüz etkin değil.');

            default:
                return new \WP_Error('sm-im-disabled', 'Görsel üretim devre dışı.');
        }
    }
}
