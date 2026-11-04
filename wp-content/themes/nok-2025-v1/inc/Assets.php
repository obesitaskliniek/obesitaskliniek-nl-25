<?php
namespace NOK2025\V1;

/**
 * Assets - SVG icon management with filesystem and legacy fallback
 *
 * Provides centralized icon management:
 * - Loads SVG icons from filesystem with caching
 * - Supports prefixed naming convention (ui_, nok_)
 * - Injects CSS classes and attributes into SVG elements
 * - Falls back to legacy inline icons during transition
 *
 * @example Basic icon usage
 * echo Assets::getIcon('ui_arrow-right', 'text-primary');
 *
 * @example Icon with custom attributes
 * echo Assets::getIcon('nok_calendar', 'icon-lg', ['width' => '32', 'height' => '32']);
 *
 * @example Get icons by category for admin UI
 * $uiIcons = Assets::getIconsByCategory('ui');
 * foreach ($uiIcons as $name => $svg) {
 *     echo "<div>$name: $svg</div>";
 * }
 *
 * @package NOK2025\V1
 */
class Assets {
	/** @var string Transient cache key for icons */
	private const CACHE_KEY = 'nok_icons_cache';

	/** @var int Cache duration in seconds (1 hour) */
	private const CACHE_DURATION = HOUR_IN_SECONDS;

	/** @var array<string, string> Legacy icons during transition */
	private array $legacyIcons = [
		'star'               => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="nok-icon %s" viewBox="0 0 16 16"><path d="M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z"/> </svg>',
		// ... rest of legacy icons
	];

	/** @var array<string, string>|null Cached filesystem icons (instance level) */
	private static ?array $iconCache = null;

	/** @var string Icons directory path */
	private static string $iconsPath;

	/** @var bool Whether instance has been initialized */
	private static bool $initialized = false;

	public function __construct() {
		if ( ! self::$initialized ) {
			self::$iconsPath = get_template_directory() . '/assets/icons/';
			self::$initialized = true;
		}
	}

	/**
	 * Get inline SVG icon with optional attributes
	 *
	 * @param string $name Icon name WITH prefix (e.g., 'ui_arrow-right', 'nok_calendar')
	 * @param string $class CSS classes to apply
	 * @param array $attrs Additional SVG attributes ['width' => '24', 'height' => '24']
	 * @return string Inline SVG or empty string if not found
	 */
	public static function getIcon(string $name, string $class = '', array $attrs = []): string {
		$instance = new self();

		// Initialize cache on first call
		if (self::$iconCache === null) {
			self::$iconCache = $instance->loadIconsFromFilesystem();
		}

		// Attempt filesystem lookup
		$svg = self::$iconCache[$name] ?? null;

		// Fallback to legacy if not found
		if ($svg === null) {
			$svg = $instance->legacyIcons[$name] ?? '';
			if ($svg && $class) {
				return sprintf($svg, $class);
			}
			return $svg;
		}

		// Inject attributes into filesystem SVG
		return $instance->injectSvgAttributes($svg, $class, $attrs);
	}

	/**
	 * Get icon by category
	 *
	 * @param string $category 'ui' or 'nok'
	 * @return array<string, string> Icon name (without prefix) => SVG content
	 */
	public static function getIconsByCategory(string $category): array {
		$instance = new self();

		if (self::$iconCache === null) {
			self::$iconCache = $instance->loadIconsFromFilesystem();
		}

		$prefix = strtolower($category) . '_';
		$results = [];

		foreach (self::$iconCache as $name => $svg) {
			if (str_starts_with($name, $prefix)) {
				// Return without prefix for convenience
				$results[substr($name, strlen($prefix))] = $svg;
			}
		}

		return $results;
	}

	/**
	 * Load all icons from filesystem with transient caching
	 *
	 * Uses a two-level cache:
	 * 1. Static instance cache (same request)
	 * 2. WordPress transient (across requests, production only)
	 *
	 * Cache key includes max mtime of all icon files for automatic invalidation.
	 *
	 * @return array<string, string> Icon name => SVG content
	 */
	private function loadIconsFromFilesystem(): array {
		if ( ! is_dir( self::$iconsPath ) ) {
			return [];
		}

		$files = glob( self::$iconsPath . '*.svg' );
		if ( empty( $files ) ) {
			return [];
		}

		// Calculate cache key based on latest file modification time
		$max_mtime = 0;
		foreach ( $files as $filepath ) {
			$mtime = filemtime( $filepath );
			if ( $mtime > $max_mtime ) {
				$max_mtime = $mtime;
			}
		}
		$cache_key = self::CACHE_KEY . '_' . $max_mtime;

		// Try transient cache first (production only)
		$use_transient_cache = defined( 'SITE_LIVE' ) && SITE_LIVE;
		if ( $use_transient_cache ) {
			$cached = get_transient( $cache_key );
			if ( $cached !== false && is_array( $cached ) ) {
				return $cached;
			}
		}

		// Load icons from filesystem
		$icons = [];
		foreach ( $files as $filepath ) {
			$filename = basename( $filepath, '.svg' );
			$icons[ $filename ] = file_get_contents( $filepath );
		}

		// Store in transient cache (production only)
		if ( $use_transient_cache && ! empty( $icons ) ) {
			set_transient( $cache_key, $icons, self::CACHE_DURATION );

			// Clean up old cache entries
			$this->cleanupOldCacheKeys( $cache_key );
		}

		return $icons;
	}

	/**
	 * Cleanup old transient cache keys
	 *
	 * @param string $current_key Current valid cache key to preserve
	 */
	private function cleanupOldCacheKeys( string $current_key ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name != %s AND option_name != %s",
				$wpdb->esc_like( '_transient_' . self::CACHE_KEY . '_' ) . '%',
				'_transient_' . $current_key,
				'_transient_timeout_' . $current_key
			)
		);
	}

	/**
	 * Inject class and attributes into SVG
	 *
	 * @param string $svg Raw SVG content
	 * @param string $class CSS classes to add
	 * @param array<string, string> $attrs Additional attributes
	 * @return string Modified SVG with injected attributes
	 */
	private function injectSvgAttributes(string $svg, string $class, array $attrs): string {
		// loadXML('') throws ValueError in PHP 8
		if (trim($svg) === '') {
			return $svg;
		}

		$dom = new \DOMDocument();
		@$dom->loadXML($svg);

		$svgElement = $dom->getElementsByTagName('svg')->item(0);
		if (!$svgElement) {
			return $svg;
		}

		// Inject class
		if ($class) {
			$existing = $svgElement->getAttribute('class');
			$svgElement->setAttribute('class', trim("$existing nok-icon $class"));
		} else {
			$svgElement->setAttribute('class', 'nok-icon');
		}

		// Icons are decorative by default — mark as hidden from assistive technology.
		// Callers can override by passing ['aria-hidden' => 'false'] in $attrs.
		if ( ! array_key_exists( 'aria-hidden', $attrs ) ) {
			$svgElement->setAttribute( 'aria-hidden', 'true' );
		}

		// Inject additional attributes
		foreach ($attrs as $key => $value) {
			$svgElement->setAttribute($key, $value);
		}

		return $dom->saveXML($svgElement);
	}

	/**
	 * Clear icon cache (useful for development)
	 *
	 * Clears both the static instance cache and all transient caches.
	 */
	public static function clearCache(): void {
		// Clear static cache
		self::$iconCache = null;

		// Clear all transient caches
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'%' . $wpdb->esc_like( self::CACHE_KEY ) . '%'
			)
		);
	}

	/**
	 * Get all available icons grouped by category
	 *
	 * @return array<string, array<string, string>> ['ui' => ['name' => 'svg'], 'nok' => ['name' => 'svg']]
	 */
	public static function getIconsForAdmin(): array {
		$instance = new self();

		if (!is_dir(self::$iconsPath)) {
			return [];
		}

		$icons = ['ui' => [], 'nok' => [], 'logo' => []];

		foreach (glob(self::$iconsPath . '*.svg') as $filepath) {
			$filename = basename($filepath, '.svg');
			$svg = file_get_contents($filepath);

			// Determine category from prefix
			if (str_starts_with($filename, 'ui_')) {
				$icons['ui'][$filename] = $svg;
			} elseif (str_starts_with($filename, 'nok_')) {
				$icons['nok'][$filename] = $svg;
			} elseif (str_starts_with($filename, 'logo_')) {
				$icons['logo'][$filename] = $svg;
			}
		}

		return $icons;
	}
}