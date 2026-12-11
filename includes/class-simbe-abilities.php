<?php
/**
 * Abilities API integration for DraftPilot AI Site Editor.
 *
 * Exposes the plugin's AI planning and page-authoring features to the WordPress
 * Abilities API (WordPress 6.9+) so agents and tooling can call them with
 * validated input and output schemas.
 *
 * @package DraftPilot_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Abilities
 */
class Simbe_Abilities {

	/**
	 * Ability namespace.
	 */
	const NAMESPACE = 'draftpilot-ai';

	/**
	 * Ability category slug.
	 */
	const CATEGORY = 'site-authoring';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the ability category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Site Authoring', 'draftpilot-ai-site-editor' ),
				'description' => __( 'Abilities that plan and write WordPress page content with AI.', 'draftpilot-ai-site-editor' ),
			)
		);
	}

	/**
	 * Register the plugin abilities.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			self::NAMESPACE . '/plan-site',
			array(
				'label'               => __( 'Plan Site Pages', 'draftpilot-ai-site-editor' ),
				'description'         => __( 'Turns a plain-language business brief into a normalized brief and a page plan. Does not create any content.', 'draftpilot-ai-site-editor' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'brief' => array(
							'type'        => 'string',
							'description' => __( 'Plain-language description of the business, its services, and its audience.', 'draftpilot-ai-site-editor' ),
							'minLength'   => 10,
							'maxLength'   => 2000,
						),
					),
					'required'             => array( 'brief' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'brief' => array(
							'type'                 => 'object',
							'description'          => __( 'The normalized brief.', 'draftpilot-ai-site-editor' ),
							'properties'           => array(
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
							'additionalProperties' => false,
						),
						'pages' => array(
							'type'        => 'array',
							'description' => __( 'The planned pages, in order.', 'draftpilot-ai-site-editor' ),
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'title'       => array( 'type' => 'string' ),
									'slug'        => array( 'type' => 'string' ),
									'description' => array( 'type' => 'string' ),
									'sections'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
								),
								'required'             => array( 'title', 'slug' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'brief', 'pages' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'execute_plan_site' ),
				'permission_callback' => array( __CLASS__, 'can_plan_site' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
					'public'       => false,
				),
			)
		);

		wp_register_ability(
			self::NAMESPACE . '/add-section',
			array(
				'label'               => __( 'Add Page Section', 'draftpilot-ai-site-editor' ),
				'description'         => __( 'Generates one new section with AI and appends it to an existing page. The page is modified in place.', 'draftpilot-ai-site-editor' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'page_id' => array(
							'type'        => 'integer',
							'description' => __( 'ID of the page to append to.', 'draftpilot-ai-site-editor' ),
							'minimum'     => 1,
						),
						'prompt'  => array(
							'type'        => 'string',
							'description' => __( 'What the new section should say or do.', 'draftpilot-ai-site-editor' ),
							'minLength'   => 3,
							'maxLength'   => 2000,
						),
					),
					'required'             => array( 'page_id', 'prompt' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'page_id'  => array( 'type' => 'integer' ),
						'blocks'   => array( 'type' => 'integer' ),
						'edit_url' => array( 'type' => 'string' ),
					),
					'required'             => array( 'page_id', 'blocks' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'execute_add_section' ),
				'permission_callback' => array( __CLASS__, 'can_add_section' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
					'public'       => false,
				),
			)
		);
	}

	/**
	 * Permission check for the plan-site ability.
	 *
	 * @param mixed $input Ability input.
	 * @return bool|\WP_Error
	 */
	public static function can_plan_site( $input = array() ) {
		$input = is_array( $input ) ? $input : array();

		if ( ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error(
				'simbe_ability_forbidden',
				__( 'You are not allowed to plan pages on this site.', 'draftpilot-ai-site-editor' )
			);
		}

		return self::check_ai();
	}

	/**
	 * Permission check for the add-section ability.
	 *
	 * @param mixed $input Ability input.
	 * @return bool|\WP_Error
	 */
	public static function can_add_section( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$page_id = isset( $input['page_id'] ) ? absint( $input['page_id'] ) : 0;
		$post    = $page_id ? get_post( $page_id ) : null;

		if ( ! $post || 'page' !== $post->post_type ) {
			return new WP_Error(
				'simbe_ability_no_page',
				__( 'Page not found.', 'draftpilot-ai-site-editor' )
			);
		}

		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			return new WP_Error(
				'simbe_ability_forbidden',
				__( 'You are not allowed to edit that page.', 'draftpilot-ai-site-editor' )
			);
		}

		return self::check_ai();
	}

	/**
	 * Shared guard: a provider must be connected.
	 *
	 * @return bool|\WP_Error
	 */
	private static function check_ai() {
		if ( ! Simbe_Settings::is_configured() ) {
			return new WP_Error(
				'simbe_ability_no_provider',
				__( 'No AI provider is connected. Connect one under Settings → Connectors.', 'draftpilot-ai-site-editor' )
			);
		}

		return true;
	}

	/**
	 * Execute the plan-site ability.
	 *
	 * @param mixed $input Ability input.
	 * @return array|\WP_Error
	 */
	public static function execute_plan_site( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$brief = isset( $input['brief'] ) ? $input['brief'] : '';

		$normalized = Simbe_Planner::normalize_brief( is_string( $brief ) ? $brief : '' );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		$pages = Simbe_Planner::plan_pages( $normalized );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		$planned = array();
		foreach ( $pages as $page ) {
			$planned[] = array(
				'title'       => isset( $page['title'] ) ? (string) $page['title'] : '',
				'slug'        => isset( $page['slug'] ) ? (string) $page['slug'] : '',
				'description' => isset( $page['description'] ) ? (string) $page['description'] : '',
				'sections'    => isset( $page['sections'] ) ? array_values( array_map( 'strval', (array) $page['sections'] ) ) : array(),
			);
		}

		return array(
			'brief' => $normalized,
			'pages' => $planned,
		);
	}

	/**
	 * Execute the add-section ability.
	 *
	 * @param mixed $input Ability input.
	 * @return array|\WP_Error
	 */
	public static function execute_add_section( $input = array() ) {
		$input   = is_array( $input ) ? $input : array();
		$page_id = isset( $input['page_id'] ) ? absint( $input['page_id'] ) : 0;
		$prompt  = isset( $input['prompt'] ) && is_string( $input['prompt'] ) ? $input['prompt'] : '';

		$result = Simbe_Generator::add_section( $page_id, $prompt );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'page_id'  => $page_id,
			'blocks'   => isset( $result['blocks'] ) ? (int) $result['blocks'] : 0,
			'edit_url' => get_edit_post_link( $page_id, 'raw' ) ? get_edit_post_link( $page_id, 'raw' ) : '',
		);
	}
}
