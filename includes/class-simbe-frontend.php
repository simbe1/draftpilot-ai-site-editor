<?php
/**
 * Frontend: design tokens, fonts and designer block styles.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Frontend
 */
class Simbe_Frontend {

	const DESIGN_OPTION = 'simbe_ai_design';

	/**
	 * Palette presets (contrast-checked) and font pairs.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'ocean'  => array(
				'primary'  => '#0f766e',
				'accent'   => '#0ea5e9',
				'bg'       => '#f8fafc',
				'surface'  => '#ffffff',
				'text'     => '#0f172a',
				'muted'    => '#64748b',
			),
			'ember'  => array(
				'primary'  => '#c2410c',
				'accent'   => '#ea580c',
				'bg'       => '#fff7ed',
				'surface'  => '#ffffff',
				'text'     => '#431407',
				'muted'    => '#9a3412',
			),
			'forest' => array(
				'primary'  => '#166534',
				'accent'   => '#16a34a',
				'bg'       => '#f0fdf4',
				'surface'  => '#ffffff',
				'text'     => '#052e16',
				'muted'    => '#166534',
			),
			'violet' => array(
				'primary'  => '#6d28d9',
				'accent'   => '#8b5cf6',
				'bg'       => '#f5f3ff',
				'surface'  => '#ffffff',
				'text'     => '#2e1065',
				'muted'    => '#6d28d9',
			),
			'rose'   => array(
				'primary'  => '#be123c',
				'accent'   => '#f43f5e',
				'bg'       => '#fff1f2',
				'surface'  => '#ffffff',
				'text'     => '#4c0519',
				'muted'    => '#9f1239',
			),
			'slate'  => array(
				'primary'  => '#1d4ed8',
				'accent'   => '#3b82f6',
				'bg'       => '#f8fafc',
				'surface'  => '#ffffff',
				'text'     => '#0f172a',
				'muted'    => '#64748b',
			),
		);
	}

	/**
	 * Font pairs (label => heading, body).
	 *
	 * @return array
	 */
	public static function font_pairs() {
		return array(
			'Inter / Inter'                      => array( 'Inter', 'Inter' ),
			'Poppins / Inter'                    => array( 'Poppins', 'Inter' ),
			'Playfair Display / Source Sans 3'   => array( 'Playfair Display', 'Source Sans 3' ),
			'Space Grotesk / Inter'              => array( 'Space Grotesk', 'Inter' ),
			'Manrope / Manrope'                  => array( 'Manrope', 'Manrope' ),
			'DM Serif Display / DM Sans'         => array( 'DM Serif Display', 'DM Sans' ),
		);
	}

	/**
	 * Default design tokens.
	 *
	 * @return array
	 */
	public static function design_defaults() {
		$fonts = self::font_pairs();
		$keys  = array_keys( $fonts );
		$pair  = $fonts[ $keys[0] ];

		return array(
			'palette'  => 'ocean',
			'colors'   => self::presets()['ocean'],
			'heading'  => $pair[0],
			'body'     => $pair[1],
			'radius'   => '12px',
		);
	}

	/**
	 * Ensure design option exists.
	 */
	public static function ensure_design() {
		if ( false === get_option( self::DESIGN_OPTION ) ) {
			add_option( self::DESIGN_OPTION, self::design_defaults() );
		}
	}

	/**
	 * Get design tokens.
	 *
	 * @return array
	 */
	public static function design() {
		$saved = get_option( self::DESIGN_OPTION, array() );
		return wp_parse_args( (array) $saved, self::design_defaults() );
	}

	/**
	 * Pick a palette + font pair deterministically from a string.
	 *
	 * @param string $seed Seed string (e.g. business name).
	 * @return array
	 */
	public static function pick_design( $seed = '' ) {
		$seed    = $seed ? $seed : uniqid( '', true );
		$palettes = array_keys( self::presets() );
		$palette  = $palettes[ abs( crc32( $seed ) ) % count( $palettes ) ];

		$fonts  = self::font_pairs();
		$keys   = array_keys( $fonts );
		$pair   = $fonts[ $keys[ abs( crc32( $seed . ':f' ) ) % count( $keys ) ] ];

		$radius = array( '6px', '10px', '12px', '16px' );
		$r      = $radius[ abs( crc32( $seed . ':r' ) ) % count( $radius ) ];

		return array(
			'palette' => $palette,
			'colors'  => self::presets()[ $palette ],
			'heading' => $pair[0],
			'body'    => $pair[1],
			'radius'  => $r,
		);
	}

	/**
	 * Save design tokens.
	 *
	 * @param array $design Design array.
	 */
	public static function save_design( $design ) {
		$defaults = self::design_defaults();
		$clean    = array(
			'palette' => isset( $design['palette'] ) ? sanitize_key( $design['palette'] ) : $defaults['palette'],
			'colors'  => array(),
			'heading' => isset( $design['heading'] ) ? sanitize_text_field( $design['heading'] ) : $defaults['heading'],
			'body'    => isset( $design['body'] ) ? sanitize_text_field( $design['body'] ) : $defaults['body'],
			'radius'  => isset( $design['radius'] ) ? sanitize_text_field( $design['radius'] ) : $defaults['radius'],
		);
		$raw      = isset( $design['colors'] ) && is_array( $design['colors'] ) ? $design['colors'] : $defaults['colors'];
		foreach ( $defaults['colors'] as $key => $fallback ) {
			$value     = isset( $raw[ $key ] ) ? $raw[ $key ] : $fallback;
			$sanitized = sanitize_hex_color( $value );
			$clean['colors'][ $key ] = $sanitized ? $sanitized : $fallback;
		}
		update_option( self::DESIGN_OPTION, $clean );
	}

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue frontend assets + tokens.
	 */
	public static function enqueue() {
		// Only load when one of the designer blocks is present on the page.
		if ( ! self::has_designer_blocks() ) {
			return;
		}

		$design = self::design();

		wp_enqueue_style(
			'simbe-ai-blocks',
			DRAFTPILOT_AI_URL . 'assets/designer-blocks.css',
			array(),
			DRAFTPILOT_AI_VERSION
		);

		$font_families = array_unique( array( $design['heading'], $design['body'] ) );
		$families      = array_map(
			function ( $f ) {
				return str_replace( ' ', '+', $f ) . ':400,600,700,800';
			},
			$font_families
		);

		/**
		 * Filters the Google Fonts stylesheet URL.
		 *
		 * Return an empty string to stop loading remote fonts, for example to
		 * serve the fonts from the site itself.
		 *
		 * @param string $url    Google Fonts URL.
		 * @param array  $design Current design tokens.
		 */
		$fonts_url = (string) apply_filters(
			'simbe_ai_fonts_url',
			'https://fonts.googleapis.com/css2?family=' . implode( '&family=', $families ) . '&display=swap',
			$design
		);

		if ( '' !== $fonts_url ) {
			wp_enqueue_style( 'simbe-ai-fonts', $fonts_url, array(), DRAFTPILOT_AI_VERSION );
		}

		$css = ':root{' . self::tokens_css( $design ) . '}'
			. "body{font-family:var(--sb-font-body);color:var(--sb-color-text);background:var(--sb-color-bg);}"
			. 'h1,h2,h3,h4,h5,h6{font-family:var(--sb-font-heading);}';
		wp_add_inline_style( 'simbe-ai-blocks', $css );
	}

	/**
	 * Whether the current post uses any DraftPilot designer block.
	 *
	 * @return bool
	 */
	private static function has_designer_blocks() {
		foreach ( Simbe_Registry::designer_allowed() as $name ) {
			if ( has_block( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * CSS custom property string for a design.
	 *
	 * @param array $design Design.
	 * @return string
	 */
	public static function tokens_css( $design ) {
		$defaults = self::design_defaults();
		$c        = isset( $design['colors'] ) ? $design['colors'] : array();
		$c        = wp_parse_args( (array) $c, $defaults['colors'] );
		foreach ( array_keys( $defaults['colors'] ) as $key ) {
			$hex          = sanitize_hex_color( $c[ $key ] );
			$c[ $key ]    = $hex ? $hex : $defaults['colors'][ $key ];
		}

		$heading = self::allowed_font( isset( $design['heading'] ) ? $design['heading'] : '', $defaults['heading'] );
		$body    = self::allowed_font( isset( $design['body'] ) ? $design['body'] : '', $defaults['body'] );
		$radius  = self::allowed_radius( isset( $design['radius'] ) ? $design['radius'] : '', $defaults['radius'] );

		return sprintf(
			'--sb-color-primary:%s;--sb-color-accent:%s;--sb-color-bg:%s;--sb-color-surface:%s;--sb-color-text:%s;--sb-color-muted:%s;--sb-font-heading:"%s",system-ui,sans-serif;--sb-font-body:"%s",system-ui,sans-serif;--sb-radius:%s;',
			$c['primary'],
			$c['accent'],
			$c['bg'],
			$c['surface'],
			$c['text'],
			$c['muted'],
			$heading,
			$body,
			$radius
		);
	}

	/**
	 * Validate a font name against the allowed font pairs.
	 *
	 * @param string $name     Candidate font name.
	 * @param string $fallback Fallback font.
	 * @return string
	 */
	private static function allowed_font( $name, $fallback ) {
		$allowed = array();
		foreach ( self::font_pairs() as $pair ) {
			$allowed = array_merge( $allowed, $pair );
		}
		$name = (string) $name;
		return in_array( $name, $allowed, true ) ? $name : $fallback;
	}

	/**
	 * Validate a corner radius against the allowed values.
	 *
	 * @param string $radius   Candidate radius.
	 * @param string $fallback Fallback radius.
	 * @return string
	 */
	private static function allowed_radius( $radius, $fallback ) {
		$allowed = array( '6px', '10px', '12px', '16px' );
		return in_array( (string) $radius, $allowed, true ) ? (string) $radius : $fallback;
	}
}
