<?php
/**
 * Plugin settings.
 *
 * @package DraftPilot_AI
 */

defined( 'ABSPATH' ) || exit;

class Simbe_Settings {

	const OPTION = 'simbe_ai_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'temperature' => '0.7',
			'site_slug'   => '',
		);
	}

	/**
	 * Load current settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get_setting( $key, $default = '' ) {
		$settings = self::get_all();
		return isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $default;
	}

	/**
	 * Ensure the option exists.
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION ) ) {
			update_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Save and sanitize settings submitted from the admin form.
	 *
	 * @param array $data Unslashed settings data.
	 */
	public static function save( $data ) {
		$current = self::get_all();

		$current['temperature'] = isset( $data['temperature'] ) ? sanitize_text_field( $data['temperature'] ) : '0.7';
		$current['temperature'] = is_numeric( $current['temperature'] ) && $current['temperature'] >= 0 && $current['temperature'] <= 2 ? $current['temperature'] : '0.7';

		$current['site_slug'] = isset( $data['site_slug'] ) ? sanitize_title( $data['site_slug'] ) : '';

		update_option( self::OPTION, $current );

		// Provider state lives in core, so the cached availability check may be
		// stale after any settings interaction. Refreshing is cheap.
		Simbe_AI::flush_configured_cache();
	}

	/**
	 * Whether the core AI Client is available and a provider is connected.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return Simbe_AI::is_configured();
	}

	/**
	 * Localized settings shared by the admin dashboard.
	 *
	 * @return array
	 */
	public static function localization() {
		return array(
			'temperature'  => self::get_setting( 'temperature', '0.7' ),
			'siteSlug'     => self::get_setting( 'site_slug', '' ),
			'isConfigured' => self::is_configured(),
			'aiVersion'    => defined( 'DRAFTPILOT_AI_VERSION' ) ? DRAFTPILOT_AI_VERSION : '',
		);
	}
}
