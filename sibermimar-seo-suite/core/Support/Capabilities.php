<?php
/**
 * Capability map for roles
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Support;

if ( ! defined('ABSPATH') ) { exit; }

final class Capabilities {

	/**
	 * Suite özel capability listesi.
	 * İnce taneli izinler: sadece manage_options'a mahkum kalmayalım.
	 */
	public static function capability_map() : array {
		return [
			'sm_suite_view'         => [ 'administrator' ],
			'sm_suite_manage'       => [ 'administrator' ],
			'sm_suite_run_jobs'     => [ 'administrator', 'editor' ],
			'sm_suite_view_logs'    => [ 'administrator', 'editor' ],
			'sm_suite_use_manual'   => [ 'administrator', 'editor', 'author' ],
			'sm_suite_settings'     => [ 'administrator' ],
		];
	}

	public static function maybe_apply_role_caps() : void {
		$applied = Options::get('_meta.caps_applied', false);
		if ( $applied ) { return; }

		$map = self::capability_map();
		foreach ( $map as $cap => $roles ) {
			foreach ( $roles as $role_slug ) {
				$role = get_role( $role_slug );
				if ( $role && ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
		Options::set('_meta.caps_applied', true);
	}
}
