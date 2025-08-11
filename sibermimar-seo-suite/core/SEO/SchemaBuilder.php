<?php
/**
 * SchemaBuilder: Article + FAQPage + HowTo JSON-LD
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\SEO;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Options;

final class SchemaBuilder {

	public static function render_current_post_jsonld() : string {
		global $post; if ( ! $post || $post->post_type !== 'post' ) return '';

		$graph = [];
		$graph[] = self::make_article($post);

		$opt = Options::get();

		if ( !empty($opt['schema']['enable_faq']) ) {
			$faq = get_post_meta($post->ID, 'sm_suite_faq', true);
			if ( is_array($faq) && !empty($faq) ) {
				$faqNode = self::make_faqpage($faq);
				if ( $faqNode ) $graph[] = $faqNode;
			}
		}

		if ( !empty($opt['schema']['enable_howto']) ) {
			$how = get_post_meta($post->ID, 'sm_suite_howto', true);
			if ( is_array($how) && !empty($how['name']) && !empty($how['steps']) ) {
				$howNode = self::make_howto($how);
				if ( $howNode ) $graph[] = $howNode;
			}
		}

		if ( empty($graph) ) return '';
		$ctx = [
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		];
		return '<script type="application/ld+json">'.wp_json_encode($ctx, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).'</script>';
	}

	private static function make_article( \WP_Post $post ) : array {
		$img_id = get_post_thumbnail_id($post->ID);
		$img = $img_id ? wp_get_attachment_image_src($img_id, 'full') : null;
		$author = get_the_author_meta('display_name', $post->post_author);
		return [
			'@type' => 'Article',
			'@id'   => get_permalink($post).'#article',
			'headline' => get_the_title($post),
			'datePublished' => get_the_date('c', $post),
			'dateModified'  => get_the_modified_date('c', $post),
			'author' => [
				'@type' => 'Person',
				'name'  => $author ?: get_bloginfo('name'),
			],
			'publisher' => [
				'@type' => 'Organization',
				'name'  => get_bloginfo('name'),
			],
			'mainEntityOfPage' => get_permalink($post),
			'image' => $img ? [ $img[0] ] : [],
		];
	}

	private static function make_faqpage( array $faq ) : ?array {
		$items = [];
		foreach ($faq as $row) {
			$q = trim((string)($row['q'] ?? ''));
			$a = trim((string)($row['a'] ?? ''));
			if ( $q === '' || $a === '' ) continue;
			$items[] = [
				'@type' => 'Question',
				'name'  => $q,
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => wp_kses_post($a),
				],
			];
		}
		if ( empty($items) ) return null;
		return [
			'@type' => 'FAQPage',
			'@id'   => home_url( add_query_arg([], $_SERVER['REQUEST_URI'] ?? '/') ) . '#faq',
			'mainEntity' => $items,
		];
	}

	private static function make_howto( array $how ) : ?array {
		$name = trim((string)($how['name'] ?? ''));
		$steps = is_array($how['steps'] ?? null) ? $how['steps'] : [];
		if ( $name === '' || empty($steps) ) return null;

		$stepNodes = [];
		foreach ($steps as $idx => $st) {
			$t = trim((string)($st['name'] ?? 'Adım '.($idx+1)));
			$d = trim((string)($st['text'] ?? ''));
			$stepNodes[] = [
				'@type' => 'HowToStep',
				'name'  => $t,
				'text'  => $d,
			];
		}

		return [
			'@type' => 'HowTo',
			'name'  => $name,
			'@id'   => home_url( add_query_arg([], $_SERVER['REQUEST_URI'] ?? '/') ) . '#howto',
			'step'  => $stepNodes,
		];
	}
}
