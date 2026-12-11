<?php
/**
 * Generation pipeline: brief -> pages -> blocks -> WP pages.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Generator
 */
class Simbe_Generator {

	/**
	 * Ensure design defaults exist.
	 */
	public static function ensure_design_defaults() {
		Simbe_Frontend::ensure_design();
	}

	/**
	 * Run the whole generation. Returns array of created page IDs.
	 *
	 * @param string $brief     Raw brief.
	 * @param string $base_slug Base slug for generated pages ('' = bloginfo).
	 * @return array|\WP_Error
	 */
	public static function generate_site( $brief, $base_slug = '' ) {
		$brief_obj = Simbe_Planner::normalize_brief( $brief );
		if ( is_wp_error( $brief_obj ) ) {
			return $brief_obj;
		}

		$pages = Simbe_Planner::plan_pages( $brief_obj );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		$design = Simbe_Frontend::pick_design( $brief_obj['business_name'] );
		Simbe_Frontend::save_design( $design );

		$created = array();
		$home_id = 0;

		foreach ( $pages as $index => $page ) {
			$blocks = self::generate_page_blocks( $brief_obj, $page, $design );
			if ( is_wp_error( $blocks ) ) {
				// Keep going with other pages; report first error later.
				$blocks = array();
			}
			$content = Simbe_Registry::serialize_blocks( $blocks );

			$post = array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $page['title'],
				'post_content' => $content,
				'post_name'    => $page['slug'],
			);

			// Prepend generated pages with the site slug so user sites don't clash.
			$prefix = self::prefix( $base_slug );
			if ( $index > 0 && $prefix ) {
				$post['post_name'] = $prefix . '-' . $page['slug'];
			}

			$page_id = wp_insert_post( $post, true );
			if ( is_wp_error( $page_id ) ) {
				continue;
			}
			update_post_meta( $page_id, '_simbe_ai_generated', '1' );
			if ( isset( $page['description'] ) && $page['description'] ) {
				update_post_meta( $page_id, '_simbe_ai_summary', $page['description'] );
			}

			$created[] = $page_id;
			if ( 0 === $index ) {
				$home_id = $page_id;
			}
		}

		if ( empty( $created ) ) {
			return new WP_Error( 'simbe_no_pages_created', __( 'No pages could be created.', 'draftpilot-ai-site-editor' ) );
		}

		// Wire up the menu + front page.
		self::build_menu_public( $created, $home_id );
		update_option( 'simbe_ai_last_site', array(
			'brief'   => $brief,
			'pages'   => $created,
			'date'    => current_time( 'mysql' ),
			'design'  => $design['palette'],
		) );

		return $created;
	}

	/**
	 * Generate the blocks for one page.
	 *
	 * @param array $brief  Normalized brief.
	 * @param array $page   Page plan entry.
	 * @param array $design Design tokens.
	 * @return array|\WP_Error Validated blocks.
	 */
	public static function generate_page_blocks( $brief, $page, $design = array() ) {
		if ( empty( $design ) ) {
			$design = Simbe_Frontend::design();
		}

		$style_header = self::style_header( $design );
		$registry     = self::registry_guide();

		$system = 'You are the page designer of DraftPilot AI. You build clean, modern, trustworthy small-business pages '
			. 'by emitting validated block JSON. ' . $registry;
		$user   = $style_header . "\n\n"
			. "Build this page:\nTitle: {$page['title']}\nFocus: {$page['description']}\nSuggested sections: " . implode( ', ', $page['sections'] ) . "\n\n"
			. "Business:\n" . wp_json_encode( $brief, JSON_UNESCAPED_UNICODE ) . "\n\n"
			. "Return an array of blocks. Pick 4-8 blocks. Use simbe/hero first, then a mix of simbe/features, simbe/pricing, simbe/testimonials, simbe/faq, simbe/stats, simbe/cta, simbe/contact and core/heading, core/paragraph, core/buttons as needed. "
			. "Never use a block type outside the allowed list. Never invent prices, phone numbers, emails, ratings or years. "
			. "Write copy that sounds like a real local business. Return ONLY the JSON array.";

		$result = Simbe_AI::chat_json( $system, $user, self::blocks_schema(), 0.7 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$json = is_array( $result ) ? $result : null;
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'simbe_bad_json', __( 'AI returned invalid JSON for page content.', 'draftpilot-ai-site-editor' ) );
		}

		// Some models wrap the array in an object despite the schema.
		if ( isset( $json['blocks'] ) && is_array( $json['blocks'] ) ) {
			$json = $json['blocks'];
		}

		$blocks = Simbe_Registry::validate_blocks( $json );

		// One retry with feedback if nothing survived validation.
		if ( empty( $blocks ) ) {
			$system = 'Your previous output was rejected. It must be a JSON array of blocks using ONLY these types: ' . Simbe_Registry::allowed_human()
				. '. Each block: {"block":"type","attrs":{...}}. Text values must be strings.';
			$user   = "Try again. Return the blocks array for:\n{$page['title']} — {$page['description']}";

			$retry = Simbe_AI::chat_json( $system, $user, self::blocks_schema(), 0.4 );
			if ( ! is_wp_error( $retry ) ) {
				$json = is_array( $retry ) ? $retry : null;
				if ( isset( $json['blocks'] ) && is_array( $json['blocks'] ) ) {
					$json = $json['blocks'];
				}
				$blocks = Simbe_Registry::validate_blocks( $json );
			}
		}

		return $blocks;
	}

	/**
	 * JSON schema for the core AI Client when generating blocks.
	 *
	 * @return array
	 */
	public static function blocks_schema() {
		return array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'block' => array( 'type' => 'string' ),
					'attrs' => array( 'type' => 'object' ),
				),
				'required' => array( 'block' ),
			),
		);
	}

	/**
	 * Compact style header restated on every section call.
	 *
	 * @param array $design Design tokens.
	 * @return string
	 */
	public static function style_header( $design ) {
		$c = isset( $design['colors'] ) ? $design['colors'] : array();
		$c = wp_parse_args( (array) $c, Simbe_Frontend::design_defaults()['colors'] );
		return "Design system (keep every section consistent):\n"
			. "- Palette: primary {$c['primary']}, accent {$c['accent']}, background {$c['bg']}, surface {$c['surface']}, text {$c['text']}\n"
			. "- Headings: {$design['heading']} | Body: {$design['body']} | Corner radius: {$design['radius']}\n"
			. "- Style: modern, generous whitespace, high contrast, mobile-first. Buttons use primary/accent. Alternate section backgrounds (light, accent, dark) naturally.";
	}

	/**
	 * The block registry contract shown to the model.
	 *
	 * @return string
	 */
	private static function registry_guide() {
		$designer = array();
		foreach ( Simbe_Registry::designer_fields( 'simbe/features' ) as $k => $v ) {
			$designer[] = $k;
		}

		return "BLOCK CONTRACT (strict):\n"
			. '- Allowed block types: ' . Simbe_Registry::allowed_human() . ".\n"
			. '- Format: {"block":"<type>","attrs":{...}}\n'
			. "- Designer blocks:\n"
			. "  simbe/hero attrs: eyebrow, title, subtitle, primary_label, primary_url, secondary_label, secondary_url, align (center|left), background (light|accent|dark)\n"
			. "  simbe/features attrs: title, subtitle, columns[{icon,title,text}]\n"
			. "  simbe/pricing attrs: title, subtitle, plans[{name,price,period,features[{\"item\":\"\"}],cta,cta_url,featured}]\n"
			. "  simbe/testimonials attrs: title, items[{quote,name,role}]\n"
			. "  simbe/faq attrs: title, items[{question,answer}]\n"
			. "  simbe/cta attrs: title, text, button_label, button_url, background\n"
			. "  simbe/stats attrs: title, items[{value,label}]\n"
			. "  simbe/contact attrs: title, text, email, phone, address, button_label\n"
			. "- Core blocks: core/heading {content,level(2-4),align}, core/paragraph {content,align}, core/buttons {items:[{text,url}]}, core/quote {value,citation}, core/spacer {height}, core/separator {}\n"
			. '- Text values are plain strings. Keep every string concise (under 40 words).';
	}

	/**
	 * Site slug prefix for generated pages.
	 *
	 * @param string $base_slug Base slug.
	 * @return string
	 */
	private static function prefix( $base_slug ) {
		$base_slug = sanitize_title( $base_slug );
		if ( $base_slug ) {
			return $base_slug;
		}
		return sanitize_title( get_bloginfo( 'name' ) );
	}

	/**
	 * Create or reuse a menu pointing at the given pages and optionally assign a location.
	 *
	 * Every page ID is verified to be an existing page the current user may edit,
	 * and the location must be a menu location registered by the active theme.
	 *
	 * @param array  $page_ids  Page IDs.
	 * @param string $menu_name Menu name.
	 * @param string $location  Theme location slug ('' = do not assign).
	 * @return int|\WP_Error Menu term ID.
	 */
	public static function build_menu( $page_ids, $menu_name = 'DraftPilot Site', $location = '' ) {
		$page_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $page_ids ) ) ) );

		if ( empty( $page_ids ) ) {
			return new WP_Error( 'simbe_menu_no_pages', __( 'Select at least one page for the menu.', 'draftpilot-ai-site-editor' ) );
		}

		$verified = array();
		foreach ( $page_ids as $pid ) {
			$post = get_post( $pid );
			if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
				return new WP_Error(
					'simbe_menu_invalid_page',
					/* translators: %d: post ID. */
					sprintf( __( 'Page %d is not available for the menu.', 'draftpilot-ai-site-editor' ), $pid )
				);
			}
			if ( ! current_user_can( 'edit_post', $pid ) ) {
				return new WP_Error(
					'simbe_menu_forbidden_page',
					/* translators: %d: post ID. */
					sprintf( __( 'You are not allowed to use page %d in a menu.', 'draftpilot-ai-site-editor' ), $pid )
				);
			}
			$verified[] = (int) $pid;
		}
		$page_ids = $verified;

		$location = is_string( $location ) ? sanitize_key( $location ) : '';
		if ( $location && ! array_key_exists( $location, get_registered_nav_menus() ) ) {
			return new WP_Error(
				'simbe_menu_invalid_location',
				__( 'That menu location is not registered by the active theme.', 'draftpilot-ai-site-editor' )
			);
		}

		$menu = wp_get_nav_menu_object( $menu_name );
		if ( ! $menu ) {
			$menu_id = wp_create_nav_menu( $menu_name );
			if ( is_wp_error( $menu_id ) ) {
				return $menu_id;
			}
			$menu = wp_get_nav_menu_object( $menu_id );
		}
		if ( ! $menu ) {
			return new WP_Error( 'simbe_menu_failed', __( 'Could not create the menu.', 'draftpilot-ai-site-editor' ) );
		}

		$menu_id = (int) $menu->term_id;
		$existing = wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) );
		$known    = array();
		foreach ( (array) $existing as $item ) {
			$known[] = (int) $item->object_id;
		}

		foreach ( $page_ids as $pid ) {
			if ( in_array( (int) $pid, $known, true ) ) {
				continue;
			}
			wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-object-id'   => $pid,
					'menu-item-object'      => 'page',
					'menu-item-type'        => 'post_type',
					'menu-item-status'      => 'publish',
				)
			);
		}

		if ( $location ) {
			$nav                = get_theme_mod( 'nav_menu_locations', array() );
			$nav[ $location ]   = $menu_id;
			set_theme_mod( 'nav_menu_locations', $nav );
		}

		return $menu_id;
	}

	/**
	 * Create or reuse a menu pointing at the generated pages and assign a free
	 * location. An existing menu assignment is never replaced. Sets the front
	 * page when the site does not already use one.
	 *
	 * @param array $page_ids Page IDs.
	 * @param int   $home_id  Home page ID.
	 */
	public static function build_menu_public( $page_ids, $home_id ) {
		if ( ! $page_ids ) {
			return;
		}
		$locations = get_registered_nav_menus();
		$nav       = get_theme_mod( 'nav_menu_locations', array() );
		$location  = '';

		foreach ( array_keys( $locations ) as $key ) {
			if ( empty( $nav[ $key ] ) ) {
				$location = $key;
				break;
			}
		}

		$menu_id = self::build_menu( $page_ids, 'DraftPilot Site', $location );
		if ( is_wp_error( $menu_id ) ) {
			return;
		}

		if ( $home_id && 'page' !== get_option( 'show_on_front' ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home_id );
		}
	}

	/**
	 * Append newly generated blocks to an existing page.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $prompt  What to add.
	 * @return array|\WP_Error
	 */
	public static function add_section( $page_id, $prompt ) {
		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type ) {
			return new WP_Error( 'simbe_no_page', __( 'Page not found.', 'draftpilot-ai-site-editor' ) );
		}

		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			return new WP_Error(
				'simbe_page_forbidden',
				__( 'You are not allowed to edit that page.', 'draftpilot-ai-site-editor' )
			);
		}

		$brief = array(
			'business_name' => get_bloginfo( 'name' ),
			'about'         => get_bloginfo( 'description' ),
		);
		$design = Simbe_Frontend::design();

		$system = 'You add one focused section to a page. ' . self::registry_guide();
		$user   = self::style_header( $design ) . "\n\n"
			. "Add a section to the page \"{$page->post_title}\".\n"
			. "Instruction: {$prompt}\n\n"
			. "Return a JSON array with exactly 1 block (2 max if it needs a heading + content). Only use allowed block types. Return ONLY the JSON array.";

		$result = Simbe_AI::chat_json( $system, $user, self::blocks_schema(), 0.7 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$json = is_array( $result ) ? $result : null;
		if ( isset( $json['blocks'] ) && is_array( $json['blocks'] ) ) {
			$json = $json['blocks'];
		}
		$blocks = Simbe_Registry::validate_blocks( $json );
		if ( empty( $blocks ) ) {
			return new WP_Error( 'simbe_bad_json', __( 'AI produced no usable section.', 'draftpilot-ai-site-editor' ) );
		}

		$content = (string) get_post_field( 'post_content', $page_id );
		if ( '' !== $content && "\n" !== substr( $content, -1 ) ) {
			$content .= "\n";
		}
		$content .= Simbe_Registry::serialize_blocks( $blocks );

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => $content,
			)
		);

		return array( 'blocks' => count( $blocks ) );
	}
}
