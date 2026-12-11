<?php
/**
 * AI transport for DraftPilot AI Site Editor.
 *
 * Wraps the WordPress core AI Client (wp_ai_client_prompt()) introduced in
 * WordPress 7.0. Provider credentials are managed by core Settings → Connectors.
 *
 * @package DraftPilot_AI
 */

defined( 'ABSPATH' ) || exit;

class Simbe_AI {

	/**
	 * Transient key caching the provider availability check.
	 */
	const CONFIGURED_TRANSIENT = 'simbe_ai_configured';

	/**
	 * How long an availability result is cached, in seconds.
	 */
	const CONFIGURED_TTL = 300;

	/**
	 * Whether the core AI Client is available and a provider is connected.
	 *
	 * The check performs provider I/O, so the answer is cached briefly to keep
	 * it off every admin and editor page load.
	 *
	 * @param bool $force Bypass the cache.
	 * @return bool
	 */
	public static function is_configured( $force = false ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}

		if ( ! $force ) {
			$cached = get_transient( self::CONFIGURED_TRANSIENT );
			if ( false !== $cached ) {
				return 'yes' === $cached;
			}
		}

		try {
			$supported = wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			$supported = false;
		}

		$supported = (bool) $supported;
		set_transient( self::CONFIGURED_TRANSIENT, $supported ? 'yes' : 'no', self::CONFIGURED_TTL );

		return $supported;
	}

	/**
	 * Clear the cached provider availability result.
	 */
	public static function flush_configured_cache() {
		delete_transient( self::CONFIGURED_TRANSIENT );
	}

	/**
	 * Send a prompt to the AI provider through the core AI Client.
	 *
	 * @param string $system System prompt.
	 * @param string $user   User prompt.
	 * @param array  $opts   Optional. temperature and/or schema.
	 * @return string|WP_Error JSON string when a schema is supplied, otherwise raw text.
	 */
	public static function chat( $system, $user, $opts = array() ) {
		$temperature = isset( $opts['temperature'] ) ? $opts['temperature'] : Simbe_Settings::get_setting( 'temperature', '0.7' );

		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error(
				'simbe_ai_unavailable',
				__( 'This plugin requires WordPress 7.0+ with the core AI Client.', 'draftpilot-ai-site-editor' )
			);
		}

		try {
			$builder = wp_ai_client_prompt();

			if ( ! $builder->is_supported_for_text_generation() ) {
				return new WP_Error(
					'simbe_ai_unconfigured',
					__( 'No AI provider is connected. Connect one under Settings → Connectors.', 'draftpilot-ai-site-editor' )
				);
			}

			if ( ! empty( $system ) ) {
				$builder->using_system_instruction( $system );
			}

			if ( is_numeric( $temperature ) ) {
				$builder->using_temperature( (float) $temperature );
			}

			if ( isset( $opts['schema'] ) && is_array( $opts['schema'] ) ) {
				$builder->as_json_response( $opts['schema'] );
			}

			$builder->with_text( $user );

			return $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'simbe_ai_client_error', $e->getMessage() );
		}
	}

	/**
	 * Run a JSON-mode prompt and decode the result.
	 *
	 * @param string $system      System prompt.
	 * @param string $user        User prompt.
	 * @param array  $schema      JSON schema for structured output.
	 * @param float  $temperature Optional. Response temperature.
	 * @return array|WP_Error Decoded array, or WP_Error on failure.
	 */
	public static function chat_json( $system, $user, $schema, $temperature = 0.7 ) {
		$result = self::chat(
			$system,
			$user,
			array(
				'temperature' => $temperature,
				'schema'      => $schema,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! is_string( $result ) || '' === trim( $result ) ) {
			return new WP_Error( 'simbe_ai_empty', __( 'The AI returned an empty response. Please try again.', 'draftpilot-ai-site-editor' ) );
		}

		$decoded = self::parse_json( $result );
		if ( is_null( $decoded ) ) {
			return new WP_Error( 'simbe_ai_invalid_json', __( 'The AI response could not be parsed. Please try again.', 'draftpilot-ai-site-editor' ) );
		}

		return $decoded;
	}

	/**
	 * Tolerant JSON parser for assistant output.
	 *
	 * @param string $raw Raw text.
	 * @return mixed|null
	 */
	public static function parse_json( $raw ) {
		$candidates = array( $raw );

		if ( preg_match( '/\{.*\}/s', $raw, $m ) ) {
			$candidates[] = $m[0];
		}
		if ( preg_match( '/\[.*\]/s', $raw, $m ) ) {
			$candidates[] = $m[0];
		}

		$search  = array( '“', '”', '‘', '’' );
		$replace = array( '"', '"', "'", "'" );

		foreach ( $candidates as $candidate ) {
			$data = json_decode( str_replace( $search, $replace, $candidate ), true );
			if ( is_array( $data ) || is_object( $data ) ) {
				return $data;
			}
		}

		return null;
	}
}
