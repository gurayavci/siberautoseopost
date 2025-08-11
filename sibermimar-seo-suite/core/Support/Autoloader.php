<?php
/**
 * PSR-4 Autoloader
 * Author: SiberMimar 'Güray Avcı'
 */

namespace SiberMimar\SEOSuite\Support;

if ( ! defined('ABSPATH') ) { exit; }

final class Autoloader {

	/** @var string  */
	private static $baseDir;

	/**
	 * Register the autoloader
	 */
	public static function register( string $baseDir ) : void {
		self::$baseDir = rtrim($baseDir, '/\\');
		spl_autoload_register([ __CLASS__, 'autoload' ]);
	}

	/**
	 * PSR-4 style autoload
	 */
	private static function autoload( string $class ) : void {
		$prefix = 'SiberMimar\\SEOSuite\\';
		$len    = strlen($prefix);

		if (strncmp($prefix, $class, $len) !== 0) {
			return;
		}

		$relative = substr($class, $len);
		$relative = str_replace('\\', DIRECTORY_SEPARATOR, $relative);
		$file     = self::$baseDir . DIRECTORY_SEPARATOR . $relative . '.php';

		if ( file_exists($file) ) {
			require_once $file;
		}
	}
}
