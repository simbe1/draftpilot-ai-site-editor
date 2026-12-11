<?php
/**
 * AI planning: brief normalization and page planning.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Planner
 */
class Simbe_Planner {

	const BRIEF_SCHEMA = '{"business_name":"","industry":"","services":[""],"audience":"","tone":"","about":"","contact":{"email":"","phone":"","address":""}}';

	/**
	 * JSON schema for the core AI Client when normalizing a brief.
	 *
	 * @return array
	 */
	public static function brief_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'business_name' => array( 'type' => 'string' ),
				'industry'      => array( 'type' => 'string' ),
				'services'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'audience'      => array( 'type' => 'string' ),
				'tone'          => array( 'type' => 'string' ),
				'about'         => array( 'type' => 'string' ),
				'contact'       => array(
					'type'       => 'object',
					'properties' => array(
						'email'   => array( 'type' => 'string' ),
						'phone'   => array( 'type' => 'string' ),
						'address' => array( 'type' => 'string' ),
					),
				),
			),
		);
	}

	/**
	 * JSON schema for the core AI Client when planning pages.
	 *
	 * @return array
	 */
	public static function pages_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'pages' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'title'       => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
							'sections'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						),
					),
				),
			),
		);
	}

	/**
	 * Normalize a free-text brief into structured fields.
	 *
	 * @param string $brief Raw brief.
	 * @return array|\WP_Error
	 */
	public static function normalize_brief( $brief ) {
		$brief = trim( wp_strip_all_tags( (string) $brief ) );
		if ( '' === $brief ) {
			return new WP_Error( 'simbe_empty_brief', __( 'Please describe your business first.', 'draftpilot-ai-site-editor' ) );
		}

		$system = self::system_prompt();
		$user   = "Normalize this brief into a JSON object with exactly this shape:\n" . self::BRIEF_SCHEMA . "\n\n"
			. "Rules:\n- business_name: a clean business name (infer if missing)\n- industry: one short category word (e.g. plumber, restaurant, photographer, saas)\n"
			. "- services: list 3-6 specific services\n- audience: who they serve\n- tone: one of friendly, professional, playful, luxury, modern\n"
			. "- about: 1-2 sentences describing the business\n- contact: fill email/phone/address if present, else empty strings\n"
			. "Return ONLY the JSON object, no extra text.\n\nBrief:\n" . $brief;

		$result = Simbe_AI::chat_json( $system, $user, self::brief_schema(), 0.2 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$json = is_array( $result ) ? $result : null;
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'simbe_bad_json', __( 'AI returned unparsable JSON for the brief.', 'draftpilot-ai-site-editor' ) );
		}

		return array(
			'business_name' => isset( $json['business_name'] ) ? sanitize_text_field( $json['business_name'] ) : '',
			'industry'      => isset( $json['industry'] ) ? sanitize_text_field( $json['industry'] ) : '',
			'services'      => self::string_list( isset( $json['services'] ) ? $json['services'] : array() ),
			'audience'      => isset( $json['audience'] ) ? sanitize_text_field( $json['audience'] ) : '',
			'tone'          => isset( $json['tone'] ) ? sanitize_text_field( $json['tone'] ) : 'modern',
			'about'         => isset( $json['about'] ) ? sanitize_text_field( $json['about'] ) : '',
			'contact'       => array(
				'email'   => isset( $json['contact']['email'] ) ? sanitize_email( $json['contact']['email'] ) : '',
				'phone'   => isset( $json['contact']['phone'] ) ? sanitize_text_field( $json['contact']['phone'] ) : '',
				'address' => isset( $json['contact']['address'] ) ? sanitize_text_field( $json['contact']['address'] ) : '',
			),
		);
	}

	/**
	 * Decide the page set from a normalized brief.
	 *
	 * @param array $brief Normalized brief.
	 * @return array|\WP_Error List of pages.
	 */
	public static function plan_pages( $brief ) {
		$system = self::system_prompt();
		$user   = "Plan the website pages for this business. Return JSON:\n"
			. '{"pages":[{"title":"Home","description":"one sentence on what this page covers","sections":["hero","about","features"]}]}' . "\n\n"
			. "Rules:\n- 3 to 6 pages, always start with Home\n- 'sections' hints: choose from hero, features, pricing, testimonials, faq, cta, stats, contact, about, services\n"
			. "- Keep the home page comprehensive; secondary pages focused (e.g. Services lists services with descriptions)\n"
			. "- descriptions must be specific to the business\n- Return ONLY the JSON.\n\nBusiness:\n"
			. wp_json_encode( $brief, JSON_UNESCAPED_UNICODE );

		$result = Simbe_AI::chat_json( $system, $user, self::pages_schema(), 0.5 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$json = is_array( $result ) ? $result : null;
		if ( ! is_array( $json ) || empty( $json['pages'] ) || ! is_array( $json['pages'] ) ) {
			return new WP_Error( 'simbe_bad_json', __( 'AI returned an invalid page plan.', 'draftpilot-ai-site-editor' ) );
		}

		$pages = array();
		$slugs = array();
		foreach ( $json['pages'] as $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			$title = isset( $page['title'] ) ? sanitize_text_field( $page['title'] ) : '';
			if ( ! $title ) {
				continue;
			}
			$slug = sanitize_title( $title );
			if ( in_array( $slug, $slugs, true ) ) {
				continue;
			}
			$slugs[] = $slug;
			$pages[] = array(
				'title'       => $title,
				'slug'        => $slug,
				'description' => isset( $page['description'] ) ? sanitize_text_field( $page['description'] ) : '',
				'sections'    => self::string_list( isset( $page['sections'] ) ? $page['sections'] : array(), 10 ),
			);
		}

		if ( empty( $pages ) ) {
			return new WP_Error( 'simbe_no_pages', __( 'AI produced no usable pages.', 'draftpilot-ai-site-editor' ) );
		}

		return $pages;
	}

	/**
	 * System prompt shared by planning calls.
	 *
	 * @return string
	 */
	private static function system_prompt() {
		return 'You are the planning engine of DraftPilot AI, a website builder for small businesses. '
			. 'You convert business descriptions into clean, specific website content plans. '
			. 'Always respond with valid JSON. Never invent contact details, prices, statistics or claims that are not in the brief. '
			. 'Use concrete, believable copy. No markdown, no commentary.';
	}

	/**
	 * Sanitize a list of strings.
	 *
	 * @param mixed $list List.
	 * @param int   $max  Max items.
	 * @return string[]
	 */
	private static function string_list( $list, $max = 8 ) {
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $list, 0, $max ) as $item ) {
			$item = trim( sanitize_text_field( (string) $item ) );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}
}
