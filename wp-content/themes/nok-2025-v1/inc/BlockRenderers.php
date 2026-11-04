<?php
// inc/BlockRenderers.php

namespace NOK2025\V1;

/**
 * BlockRenderers - Custom rendering for native WordPress blocks
 *
 * Transforms native Gutenberg block output to match theme styling patterns.
 * Currently handles:
 * - core/quote: Restructures blockquote with icon and semantic classes
 *
 * @example Initialize in Theme.php
 * $this->block_renderers = new BlockRenderers();
 * $this->block_renderers->register_hooks();
 *
 * @package NOK2025\V1
 */
class BlockRenderers {

	/**
	 * Register WordPress filter hooks
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'render_block_core/quote', [ $this, 'render_quote_block' ], 10, 2 );
		add_filter( 'render_block_core/heading', [ $this, 'render_heading_block' ], 10, 2 );
		add_filter( 'render_block_core/image', [ $this, 'handle_ghost_image' ], 10, 2 );
		add_filter( 'render_block_core/button', [ $this, 'render_button_block' ], 10, 2 );
		add_filter( 'render_block_core/buttons', [ $this, 'render_buttons_block' ], 10, 2 );

		add_filter( 'render_block', [ $this, 'expand_popup_links' ], 10, 2 );

		// Priority 11: run AFTER wpautop (priority 10) to clean up <p> tags
		// it injects inside .wp-block-buttons (caused by bare <a> tags after
		// render_button_block strips the .wp-block-button wrapper divs)
		add_filter( 'the_content', [ $this, 'clean_buttons_wpautop' ], 11 );
	}

	public function handle_ghost_image( string $block_content, array $block ): string {
		// loadHTML('') throws ValueError in PHP 8, and core renders an empty block as ''
		if ( trim( $block_content ) === '' ) {
			return $block_content;
		}

		$enable_blur = $block['attrs']['enableBlurBackground'] ?? false;

		if ( ! $enable_blur ) {
			return $block_content;
		}

		$image_id = $block['attrs']['id'] ?? 0;
		if ( ! $image_id ) {
			return $block_content;
		}

		// Get thumbnail/medium size for blur
		$blur_image = wp_get_attachment_image(
			$image_id,
			'medium',
			false,
			[ 'class' => 'nok-image-cover-blur-ghost' ]
		);

		if ( ! $blur_image ) {
			return $block_content;
		}

		$dom = new \DOMDocument();
		@$dom->loadHTML(
			mb_convert_encoding( $block_content, 'HTML-ENTITIES', 'UTF-8' ),
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);

		$figure    = $dom->getElementsByTagName( 'figure' )->item( 0 );
		$first_img = $dom->getElementsByTagName( 'img' )->item( 0 );

		if ( ! $figure || ! $first_img ) {
			return $block_content;
		}

		// Parse blur image HTML
		$blur_dom = new \DOMDocument();
		@$blur_dom->loadHTML(
			mb_convert_encoding( $blur_image, 'HTML-ENTITIES', 'UTF-8' ),
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);

		$blur_img_node = $dom->importNode( $blur_dom->documentElement, true );

		// Insert BEFORE first image
		//$first_img->parentNode->insertBefore($blur_img_node, $first_img);

		// Wrap both images in container div
		$wrapper = $dom->createElement( 'div' );
		$wrapper->setAttribute( 'class', 'nok-image-cover-blur-container' );

		// Insert wrapper before first image
		$first_img->parentNode->insertBefore( $wrapper, $first_img );

		// Move both images into wrapper
		$wrapper->appendChild( $blur_img_node );
		$wrapper->appendChild( $first_img );

		return $dom->saveHTML();
	}

	/**
	 * Transform native blockquote to themed structure
	 *
	 * Converts WordPress core quote block output to:
	 * <blockquote class="nok-quote nok-fs-4 fw-bold nok-my-2">
	 *   <div class="nok-quote__icon">SVG</div>
	 *   <p class="nok-quote__text">Content</p>
	 * </blockquote>
	 *
	 * @param string $block_content Original block HTML
	 * @param array $block Block data including attributes
	 *
	 * @return string Transformed HTML
	 */
	public function render_quote_block( string $block_content, array $block ): string {
		// loadHTML('') throws ValueError in PHP 8, and core renders an empty block as ''
		if ( trim( $block_content ) === '' ) {
			return $block_content;
		}

		$dom = new \DOMDocument();
		@$dom->loadHTML(
			mb_convert_encoding( $block_content, 'HTML-ENTITIES', 'UTF-8' ),
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);

		$blockquote = $dom->getElementsByTagName( 'blockquote' )->item( 0 );
		if ( ! $blockquote ) {
			return $block_content;
		}

		// Extract quote text and citation separately
		$text     = '';
		$citation = '';
		foreach ( $blockquote->childNodes as $node ) {
			if ( $node->nodeName === 'p' ) {
				foreach ( $node->childNodes as $child ) {
					$text .= $dom->saveHTML( $child );
				}
				$text .= ' ';
			} elseif ( $node->nodeName === 'cite' ) {
				foreach ( $node->childNodes as $child ) {
					$citation .= $dom->saveHTML( $child );
				}
			}
		}

		$text     = trim( $text );
		$citation = trim( $citation );

		// Bail if no content extracted
		if ( empty( $text ) ) {
			return $block_content;
		}

		// Get quote icon
		$icon = Assets::getIcon( 'ui_quote' );

		// Rebuild with theme structure
		$citation_html = $citation !== ''
			? sprintf( '<cite class="nok-quote__citation">%s</cite>', $citation )
			: '';

		return sprintf(
			'<blockquote class="wp-block-quote nok-quote nok-fs-5 nok-my-2"><div class="nok-quote__icon">%s</div><p class="nok-quote__text">%s</p>%s</blockquote>',
			$icon,
			$text,
			$citation_html
		);
	}

	public function render_heading_block( string $block_content, array $block ) {
		// loadHTML('') throws ValueError in PHP 8, and core renders an empty block as ''
		if ( trim( $block_content ) === '' ) {
			return $block_content;
		}

		// Use DOMDocument (you're already using it for quotes)
		$dom = new \DOMDocument();
		@$dom->loadHTML(
			mb_convert_encoding( $block_content, 'HTML-ENTITIES', 'UTF-8' ),
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);

		$heading2 = $dom->getElementsByTagName( 'h2' )->item( 0 );

		if ( $heading2 ) {
			$existing = $heading2->getAttribute( 'class' );
			$heading2->setAttribute( 'class', trim( $existing . ' nok-fs-6 nok-mb-1 nok-mt-2' ) );
		}

		$heading3 = $dom->getElementsByTagName( 'h3' )->item( 0 );

		if ( $heading3 ) {
			$existing = $heading3->getAttribute( 'class' );
			$heading3->setAttribute( 'class', trim( $existing . ' nok-fs-4 nok-mb-1' ) );
		}

		return $dom->saveHTML();
	}

	/**
	 * Render NOK button block with icon and styling
	 *
	 * Transforms core/button block to apply NOK theme classes and inject optional icon.
	 * Handles:
	 * - Style presets (nok-bg-{style})
	 * - Optional icon with color override
	 * - Icon position (before/after text)
	 * - Fill-mobile class
	 * - Duplicate icon prevention
	 * - Removes wrapper div to output clean anchor tag
	 *
	 * @param string $block_content Original block HTML
	 * @param array $block Block data including attributes
	 *
	 * @return string Transformed HTML
	 *
	 * @example Button with icon after text
	 * // Block attributes: nokIcon='ui_arrow-right-long', nokStyle='darkblue', nokIconPosition='after'
	 * // Output: <a class="nok-button nok-bg-darkblue">Text<svg>...</svg></a>
	 */
	public function render_button_block( string $block_content, array $block ): string {
		// loadHTML('') throws ValueError in PHP 8, and core renders an empty block as ''
		if ( trim( $block_content ) === '' ) {
			return $block_content;
		}

		// Extract block attributes
		$nok_icon          = $block['attrs']['nokIcon'] ?? '';
		$nok_style         = $block['attrs']['nokStyle'] ?? 'darkblue';
		$nok_bg_color      = $block['attrs']['nokBgColor'] ?? '';
		$nok_text_color    = $block['attrs']['nokTextColor'] ?? '';
		$nok_icon_color    = $block['attrs']['nokIconColor'] ?? '';
		$nok_icon_position = $block['attrs']['nokIconPosition'] ?? 'after';
		$fill_mobile       = $block['attrs']['fillMobile'] ?? false;
		$nok_popup_id      = $block['attrs']['nokPopupId'] ?? '';

		// Load HTML into DOMDocument
		$dom = new \DOMDocument();
		@$dom->loadHTML(
			mb_convert_encoding( $block_content, 'HTML-ENTITIES', 'UTF-8' ),
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);

		// Find button element (core/button renders as <a> tag inside <div>)
		$button = $dom->getElementsByTagName( 'a' )->item( 0 );

		if ( ! $button ) {
			return $block_content;
		}

		// Apply NOK button classes to anchor tag
		$existing_classes = $button->getAttribute( 'class' );

		// Remove WordPress default button classes
		$existing_classes = preg_replace( '/\bwp-block-button__link\b/', '', $existing_classes );
		$existing_classes = preg_replace( '/\bwp-element-button\b/', '', $existing_classes );

		$classes = [ 'nok-button' ];

		if ( $nok_bg_color ) {
			// New format: full class string from palette (e.g., "nok-bg-darkblue nok-text-contrast")
			$classes[] = $nok_bg_color;
		} else {
			// Legacy format: simple color name
			$classes[] = "nok-bg-{$nok_style}";
			$classes[] = 'nok-text-contrast';
		}

		// Explicit text color override (appended last to win specificity)
		if ( $nok_text_color ) {
			$classes[] = $nok_text_color;
		}

		if ( $fill_mobile ) {
			$classes[] = 'fill-mobile';
		}

		$new_classes = implode( ' ', $classes );
		$button->setAttribute( 'class', trim( "{$existing_classes} {$new_classes}" ) );

		// Handle icon injection if icon is selected
		if ( ! empty( $nok_icon ) ) {
			// Check if icon already exists (prevent duplicates)
			$existing_icons = $button->getElementsByTagName( 'svg' );
			$has_icon       = false;

			foreach ( $existing_icons as $svg ) {
				if ( $svg->getAttribute( 'class' ) && strpos( $svg->getAttribute( 'class' ), 'nok-icon' ) !== false ) {
					$has_icon = true;
					break;
				}
			}

			if ( ! $has_icon ) {
				// Get icon SVG from Assets
				// New format stores prefixed name (e.g. "ui_arrow-right", "nok_hart");
				// legacy stores unprefixed name (e.g. "arrow-right") — assume ui_ category
				$icon_name = preg_match( '/^(ui|nok|logo)_/', $nok_icon ) ? $nok_icon : 'ui_' . $nok_icon;

				// Resolve icon color class: new format stores full class (e.g., "nok-text-yellow"),
				// legacy stores simple name (e.g., "yellow")
				$icon_class = '';
				if ( $nok_icon_color ) {
					$icon_class = str_starts_with( $nok_icon_color, 'nok-text-' )
						? $nok_icon_color
						: "nok-text-{$nok_icon_color}";
				}

				$icon_svg = Assets::getIcon( $icon_name, $icon_class );

				if ( ! empty( $icon_svg ) ) {
					// Parse icon SVG into DOM
					$icon_dom = new \DOMDocument();
					@$icon_dom->loadHTML(
						mb_convert_encoding( $icon_svg, 'HTML-ENTITIES', 'UTF-8' ),
						LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
					);

					$icon_svg_element = $icon_dom->getElementsByTagName( 'svg' )->item( 0 );

					if ( $icon_svg_element ) {
						// Import icon into main document
						$icon_node = $dom->importNode( $icon_svg_element, true );

						// Insert icon at correct position
						if ( $nok_icon_position === 'before' ) {
							// Insert as first child
							if ( $button->firstChild ) {
								$button->insertBefore( $icon_node, $button->firstChild );
							} else {
								$button->appendChild( $icon_node );
							}
						} else {
							// Insert as last child (after text)
							$button->appendChild( $icon_node );
						}
					}
				}
			}
		}

		// Apply popup toggler attributes when a popup is configured
		if ( ! empty( $nok_popup_id ) ) {
			$button->setAttribute( 'href', '#' );
			foreach ( self::get_popup_toggler_attr_map( $nok_popup_id ) as $name => $value ) {
				$button->setAttribute( $name, $value );
			}
		}

		// Extract just the anchor tag (remove wrapper div)
		return $dom->saveHTML( $button );
	}

	/**
	 * Apply equal-width class to buttons wrapper when enabled
	 *
	 * @param string $block_content Original block HTML
	 * @param array  $block         Block data including attributes
	 *
	 * @return string Modified HTML with nok-equal-width class if enabled
	 */
	public function render_buttons_block( string $block_content, array $block ): string {
		$equal_width = $block['attrs']['nokEqualWidth'] ?? false;

		if ( ! $equal_width ) {
			return $block_content;
		}

		// Add nok-equal-width class to the wrapper div (first occurrence only)
		return preg_replace(
			'/class="([^"]*\bwp-block-buttons\b[^"]*)"/',
			'class="$1 nok-equal-width"',
			$block_content,
			1
		);
	}

	/**
	 * Build toggler data-attribute string for a popup trigger
	 *
	 * Single source of truth for the toggler attributes that open a popup.
	 * Used by expand_popup_links() and available for close-button templates.
	 *
	 * @param string $popup_id HTML id of the popup element (e.g. 'popup-bmi-calculator')
	 *
	 * @return string HTML attribute string
	 */
	public static function get_popup_toggler_attrs( string $popup_id ): string {
		$attrs = [];

		foreach ( self::get_popup_toggler_attr_map( $popup_id ) as $name => $value ) {
			$attrs[] = $name . '="' . esc_attr( $value ) . '"';
		}

		return implode( ' ', $attrs );
	}

	/**
	 * Build popup toggler attributes as a DOM-friendly map.
	 *
	 * @param string $popup_id HTML id of the popup element (e.g. 'popup-bmi-calculator')
	 *
	 * @return array<string, string> Attribute name/value pairs
	 */
	private static function get_popup_toggler_attr_map( string $popup_id ): array {
		return [
			'data-toggles-class'           => 'popup-open',
			'data-class-target'            => 'nok-top-navigation',
			'data-toggle-event'            => 'click',
			'data-toggles-attribute'       => 'data-state',
			'data-toggles-attribute-value' => 'open',
			'data-attribute-target'        => '#' . $popup_id,
		];
	}

	/**
	 * Convert editor popup link spans to frontend anchor tags with toggler attributes
	 *
	 * The editor stores popup links as:
	 *   <span class="nok-popup-link" data-popup="popup-id">text</span>
	 *
	 * This filter converts them to functional anchor tags:
	 *   <a href="#" class="nok-popup-link" data-toggles-class="..." ...>text</a>
	 *
	 * Uses <span> in the editor to avoid collision with core's link format (which owns <a>).
	 *
	 * @param string $block_content Rendered block HTML
	 * @param array  $block         Block data
	 *
	 * @return string Modified HTML with popup links expanded
	 */
	public function expand_popup_links( string $block_content, array $block ): string {
		if ( strpos( $block_content, 'nok-popup-link' ) === false ) {
			return $block_content;
		}

		return preg_replace_callback(
			'/<span\s([^>]*\bnok-popup-link\b[^>]*)>(.*?)<\/span>/is',
			function ( $matches ) {
				$attrs_str = $matches[1];
				$text      = $matches[2];

				if ( ! preg_match( '/data-popup="([^"]+)"/', $attrs_str, $popup_match ) ) {
					return $matches[0];
				}

				$popup_id = $popup_match[1];
				$attrs    = self::get_popup_toggler_attrs( $popup_id );

				return '<a href="#" class="nok-popup-link" ' . $attrs . '>' . $text . '</a>';
			},
			$block_content
		);
	}

	/**
	 * Strip wpautop <p> tags from inside .wp-block-buttons containers
	 *
	 * Because render_button_block() strips .wp-block-button wrapper divs,
	 * wpautop sees bare <a> tags and injects orphaned <p>/<\/p> around them.
	 * Called from the_content (priority 11) and FieldContext::content().
	 *
	 * @param string $content Post content HTML
	 *
	 * @return string Content with <p> tags removed from buttons containers
	 */
	public static function clean_buttons_wpautop( string $content ): string {
		return preg_replace_callback(
			'/(<div\b[^>]*\bwp-block-buttons\b[^>]*>)(.*?)(<\/div>)/s',
			function ( $matches ) {
				return $matches[1] . preg_replace( '/<\/?p(?:\s[^>]*)?>/', '', $matches[2] ) . $matches[3];
			},
			$content
		);
	}

}
