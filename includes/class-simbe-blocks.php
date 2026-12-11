<?php
/**
 * Registers the designer blocks with WordPress.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Blocks
 */
class Simbe_Blocks {

	/**
	 * Block definitions (name => attributes).
	 *
	 * @return array
	 */
	public static function definitions() {
		$text  = array( 'type' => 'string', 'default' => '' );
		$items = function ( $item_fields ) {
			$props = array();
			foreach ( $item_fields as $key => $type ) {
				$props[ $key ] = array( 'type' => $type );
			}
			return array(
				'type'     => 'array',
				'default'  => array(),
				'items'    => array( 'type' => 'object', 'properties' => $props ),
			);
		};

		return array(
			'simbe/hero' => array(
				'title'      => __( 'Hero', 'draftpilot-ai-site-editor' ),
				'icon'       => 'format-image',
				'attributes' => array(
					'eyebrow' => $text,
					'title'   => $text,
					'subtitle' => $text,
					'primary_label' => $text,
					'primary_url'   => $text,
					'secondary_label' => $text,
					'secondary_url'   => $text,
					'align'     => array( 'type' => 'string', 'default' => 'center' ),
					'background' => array( 'type' => 'string', 'default' => 'light' ),
				),
			),
			'simbe/features' => array(
				'title'      => __( 'Features', 'draftpilot-ai-site-editor' ),
				'icon'       => 'grid-view',
				'attributes' => array(
					'title'   => $text,
					'subtitle' => $text,
					'columns' => $items( array( 'icon' => 'string', 'title' => 'string', 'text' => 'string' ) ),
				),
			),
			'simbe/pricing' => array(
				'title'      => __( 'Pricing', 'draftpilot-ai-site-editor' ),
				'icon'       => 'money-alt',
				'attributes' => array(
					'title'   => $text,
					'subtitle' => $text,
					'plans'   => $items( array( 'name' => 'string', 'price' => 'string', 'period' => 'string', 'features' => 'array', 'cta' => 'string', 'cta_url' => 'string', 'featured' => 'boolean' ) ),
				),
			),
			'simbe/testimonials' => array(
				'title'      => __( 'Testimonials', 'draftpilot-ai-site-editor' ),
				'icon'       => 'format-quote',
				'attributes' => array(
					'title' => $text,
					'items' => $items( array( 'quote' => 'string', 'name' => 'string', 'role' => 'string' ) ),
				),
			),
			'simbe/faq' => array(
				'title'      => __( 'FAQ', 'draftpilot-ai-site-editor' ),
				'icon'       => 'editor-help',
				'attributes' => array(
					'title' => $text,
					'items' => $items( array( 'question' => 'string', 'answer' => 'string' ) ),
				),
			),
			'simbe/cta' => array(
				'title'      => __( 'Call to Action', 'draftpilot-ai-site-editor' ),
				'icon'       => 'megaphone',
				'attributes' => array(
					'title'        => $text,
					'text'         => $text,
					'button_label' => $text,
					'button_url'   => $text,
					'background'   => array( 'type' => 'string', 'default' => 'accent' ),
				),
			),
			'simbe/stats' => array(
				'title'      => __( 'Stats', 'draftpilot-ai-site-editor' ),
				'icon'       => 'chart-bar',
				'attributes' => array(
					'title' => $text,
					'items' => $items( array( 'value' => 'string', 'label' => 'string' ) ),
				),
			),
			'simbe/contact' => array(
				'title'      => __( 'Contact', 'draftpilot-ai-site-editor' ),
				'icon'       => 'email',
				'attributes' => array(
					'title'        => $text,
					'text'         => $text,
					'email'        => $text,
					'phone'        => $text,
					'address'      => $text,
					'button_label' => $text,
				),
			),
		);
	}

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ), 10, 2 );
	}

	/**
	 * Register a DraftPilot AI block category.
	 *
	 * @param array   $categories Existing categories.
	 * @param \WP_Post $post       Post object.
	 * @return array
	 */
	public static function category( $categories, $post ) {
		$categories[] = array(
			'slug'  => 'simbe-ai',
			'title' => __( 'DraftPilot AI', 'draftpilot-ai-site-editor' ),
			'icon'  => null,
		);
		return $categories;
	}

	/**
	 * Register all designer blocks.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		foreach ( self::definitions() as $name => $def ) {
			register_block_type(
				$name,
				array(
					'api_version'     => 3,
					'title'           => $def['title'],
					'icon'            => $def['icon'],
					'category'        => 'simbe-ai',
					'keywords'        => array( 'simbe', 'ai' ),
					'attributes'      => $def['attributes'],
					'supports'        => array(
						'html'          => false,
						'align'         => false,
						'color'         => false,
					),
					'render_callback' => array( 'Simbe_Render', 'render' ),
				)
			);
		}
	}
}
