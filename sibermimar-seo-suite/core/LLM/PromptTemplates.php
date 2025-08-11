<?php
/**
 * SiberMimar SEO Suite – PromptTemplates
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\LLM;

if ( ! defined('ABSPATH') ) { exit; }

final class PromptTemplates {

    /**
     * Manual Composer için "Otomatik Doldur (Önizleme)" şablonu.
     *
     * Beklenen JSON alanları:
     * - title              (string, <60 char, odak KW başta)
     * - summary            (string, 1 paragraf)
     * - body               (string, markdown, >=900 kelime)
     * - tags               (array<string>, 30-200 etiket)
     * - focus_keyword      (string)
     * - meta_title         (string, <60 char)
     * - meta_description   (string, 140-160 char)
     * - image_prompt       (string, görsel üretim için)
     * - slug               (string, kısa ve KW içerir)
     */
    public static function manual_prefill(string $topic, array $opts = []) : array {
        $focus = trim( (string)($opts['focus_keyword'] ?? '') );
        $language = 'tr-TR';

        // Model profili (Free/Pro) vb. üst katmanlar tarafından seçiliyor.
        // Burada sadece içerik yönergelerini ve JSON şemasını sağlıyoruz.

        $system = <<<SYS
Sen deneyimli bir Türkçe içerik editörü ve SEO uzmanısın.
- ÇIKTI DİLİ: Sadece Türkçe (tr-TR). İngilizce veya karışık dil kullanma.
- RANK MATH kuralları: Odak anahtar kelime başlık başında, ilk paragraf odak KW ile başlar,
  en az bir H2/H3 içinde geçer, kelime sayısı >= 900, başlık < 60 karakter, meta 140–160 karakter.
- Okunabilirlik: Kısa cümleler, aktif anlatım, H2/H3 dağılımı dengeli, TOC uyumlu başlıklar (TOC'u metne yazma).
- İç/Dış link yerleştirilmesi üst katmanda yapılacak; gövdeyi doğal referanslarla yaz.
- Markdown kullan: ##, ### başlıklar; gerekli yerde tablo/numaralı liste ekleyebilirsin.
- Tamamı özgün ve akıcı olsun; tekrar ve laf kalabalığından kaçın.
SYS;

        $constraints = [];
        if ($focus !== '') {
            $constraints[] = "- Odak anahtar kelime: \"{$focus}\". Başlığın başında ve ilk paragrafın ilk cümlesinde mutlaka geçsin.";
        } else {
            $constraints[] = "- Konudan mantıksal bir odak anahtar kelime seç ve tüm kuralları buna göre uygula.";
        }

        $constraints_str = implode("\n", $constraints);

        $user = <<<USR
KONU: "{$topic}"

GÖREV:
- Aşağıdaki alanları JSON olarak üret:
  - title: <60 karakter, odak anahtar kelime başta, güçlü/pozitif bir kelime içersin (örn. "Harika", "Kusursuz", "Güçlü")>
  - summary: Tek paragraf kısa özet.
  - body: En az 900 kelime, Markdown formatında H2/H3 başlık dağılımı dengeli, ilk paragraf odak KW ile başlasın.
  - tags: 30–200 arası alakalı etiket listesi (sadece metin, # işareti yok).
  - focus_keyword: Kullanılacak odak anahtar kelime (verildiyse onu kullan).
  - meta_title: <60 karakter, odak KW başta>.
  - meta_description: 140–160 karakter arası, tıklama çekici.
  - image_prompt: Metne uygun görsel oluşturma komutu (stil/kompozisyon dahil, telifsiz/markasız).
  - slug: Kısa, okunur, odak KW içersin; Türkçe karakterleri sadeleştir.
  
KURALLAR:
- Çıktı sadece JSON olsun, açıklama yazma.
- Dil: {$language}
{$constraints_str}
USR;

        $schema = [
            "type" => "object",
            "required" => ["title","summary","body","tags","focus_keyword","meta_title","meta_description","image_prompt","slug"],
            "properties" => [
                "title" => [
                    "type" => "string",
                    "minLength" => 10,
                    "maxLength" => 60
                ],
                "summary" => [
                    "type" => "string",
                    "minLength" => 50,
                    "maxLength" => 400
                ],
                "body" => [
                    "type" => "string",
                    "minLength" => 2000  // 900+ kelime için güvenli alt sınır
                ],
                "tags" => [
                    "type" => "array",
                    "items" => ["type" => "string", "minLength" => 2, "maxLength" => 48],
                    "minItems" => 30,
                    "maxItems" => 200,
                    "uniqueItems" => true
                ],
                "focus_keyword" => [
                    "type" => "string",
                    "minLength" => 3,
                    "maxLength" => 64
                ],
                "meta_title" => [
                    "type" => "string",
                    "minLength" => 10,
                    "maxLength" => 60
                ],
                "meta_description" => [
                    "type" => "string",
                    "minLength" => 135,
                    "maxLength" => 170
                ],
                "image_prompt" => [
                    "type" => "string",
                    "minLength" => 20
                ],
                "slug" => [
                    "type" => "string",
                    "minLength" => 3,
                    "maxLength" => 80
                ],
            ],
            "additionalProperties" => false
        ];

        return [
            'system'  => $system,
            'prompt'  => $user,
            'schema'  => $schema,
            'lang'    => $language,
        ];
    }
}
