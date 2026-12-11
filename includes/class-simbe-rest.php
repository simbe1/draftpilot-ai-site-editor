<?php
/**
 * REST API + background job runner.
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Rest
 */
class Simbe_Rest {

	const NAMESPACE = 'draftpilot-ai/v1';
	const JOB_OPTION = 'simbe_ai_job';
	const LOCK_OPTION = 'simbe_ai_job_lock';
	const CRON_HOOK = 'simbe_ai_run_job';
	const LOCK_TTL = 900;

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_job' ) );
	}

	/**
	 * Register REST routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NAMESPACE,
			'/generate-site',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_generate_site' ),
				'args'                => array(
					'brief' => array(
						'required'          => true,
						'type'              => 'string',
						'maxLength'         => 2000,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/job/(?P<id>[0-9]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_job' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/add-section',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_add_section' ),
				'args'                => array(
					'page_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( __CLASS__, 'validate_page_id' ),
					),
					'prompt'  => array(
						'required'          => true,
						'type'              => 'string',
						'maxLength'         => 2000,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_pages' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/delete-all',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_pages_delete_all' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/trash',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_page_trash' ),
				'args'                => array(
					'page_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( __CLASS__, 'validate_page_id' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/nav-menu',
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_nav_menus' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/nav-menu',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => array( __CLASS__, 'api_nav_menu_build' ),
				'args'                => array(
					'name'     => array(
						'required'          => false,
						'type'              => 'string',
						'maxLength'         => 100,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'location' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'page_ids' => array(
						'required'          => true,
						'type'              => 'array',
						'items'             => array(
							'type' => 'integer',
						),
						'maxItems'          => 100,
						'sanitize_callback' => function ( $value ) {
							return array_values( array_unique( array_map( 'absint', (array) $value ) ) );
						},
					),
				),
			)
		);
	}

	/**
	 * Shared route validator: the value must be an existing page.
	 *
	 * @param mixed $value Raw param value.
	 * @return bool
	 */
	public static function validate_page_id( $value ) {
		$post = get_post( absint( $value ) );
		return $post && 'page' === $post->post_type;
	}

	/**
	 * Create a generation job and schedule the background runner.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function api_generate_site( $request ) {
		if ( ! Simbe_Settings::is_configured() ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'code'    => 'no_ai_client',
					'message' => __( 'No AI provider is connected. Install and connect one under Settings → Connectors first.', 'draftpilot-ai-site-editor' ),
					'url'     => Simbe_Admin::settings_url(),
				),
				400
			);
		}

		$brief = $request->get_param( 'brief' );

		$job = array(
			'id'       => wp_rand( 1000000, 2147483647 ),
			'user_id'  => get_current_user_id(),
			'status'   => 'queued',
			'message'  => __( 'Queued…', 'draftpilot-ai-site-editor' ),
			'progress' => 0,
			'token'    => wp_generate_password( 32, false, false ),
			'brief'    => $brief,
			'result'   => null,
		);

		// Only one generation may run at a time: a second run would duplicate
		// pages and bill the AI provider twice. The lock is claimed before the
		// job is stored so a concurrent request cannot observe a queued job that
		// nobody owns.
		if ( ! self::acquire_lock( $job['id'] ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'code'    => 'job_running',
					'message' => __( 'A generation is already running. Wait for it to finish before starting another.', 'draftpilot-ai-site-editor' ),
				),
				409
			);
		}

		update_option( self::JOB_OPTION, $job, false );

		wp_schedule_single_event( time() + 5, self::CRON_HOOK, array( $job['id'], $job['token'] ) );

		return new WP_REST_Response(
			array(
				'success' => true,
				'job_id'  => $job['id'],
				'job'     => self::job_safe( $job ),
			),
			202
		);
	}

	/**
	 * Acquire the single-runner lock for a specific job.
	 *
	 * add_option() only inserts when the row does not exist, which makes this an
	 * atomic mutex against concurrent requests. A lock older than LOCK_TTL is
	 * considered abandoned and is taken over.
	 *
	 * @param int $job_id Job that will own the lock.
	 * @return bool True when the lock is held by this job.
	 */
	private static function acquire_lock( $job_id ) {
		$now      = time();
		$acquired = array(
			'job_id' => (int) $job_id,
			'time'   => $now,
		);

		if ( add_option( self::LOCK_OPTION, $acquired, '', false ) ) {
			return true;
		}

		$existing = get_option( self::LOCK_OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array( 'time' => (int) $existing );

		if ( ! empty( $existing['time'] ) && ( $now - (int) $existing['time'] ) >= self::LOCK_TTL ) {
			update_option( self::LOCK_OPTION, $acquired, false );
			return true;
		}

		return false;
	}

	/**
	 * Release the single-runner lock, but only when this job still owns it.
	 *
	 * A stale or duplicated cron event belonging to an older job must never free
	 * the lock held by a newer one.
	 *
	 * @param int $job_id Job releasing the lock.
	 */
	private static function release_lock( $job_id ) {
		$existing = get_option( self::LOCK_OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array( 'job_id' => (int) $existing );

		if ( isset( $existing['job_id'] ) && (int) $existing['job_id'] === (int) $job_id ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * WP-Cron callback: run the queued generation.
	 *
	 * Replaces the previous logged-out admin-ajax self-request, which needed a
	 * token to be reachable by anonymous callers. Cron arguments come from the
	 * scheduled event rather than from the request, and the job token is checked
	 * so a job can only be run once.
	 *
	 * @param int    $job_id Scheduled job id.
	 * @param string $token  Job token.
	 */
	public static function run_scheduled_job( $job_id = 0, $token = '' ) {
		$job_id = (int) $job_id;
		$job    = get_option( self::JOB_OPTION, array() );

		// A mismatched record means this event is stale; the lock belongs to the
		// job that replaced it, so it is deliberately left alone.
		if ( empty( $job ) || empty( $job['id'] ) || (int) $job['id'] !== $job_id || empty( $token ) || empty( $job['token'] ) ) {
			return;
		}

		if ( ! hash_equals( (string) $job['token'], (string) $token ) ) {
			return;
		}

		// Only a queued job may start; a re-fired event must not run it twice.
		if ( 'queued' !== $job['status'] ) {
			self::release_lock( $job_id );
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Long-running background generation requires an unlimited time limit; hosts that forbid it is covered by function_exists.
			set_time_limit( 0 );
		}

		// Cron runs as no user. Generated pages are attributed to the requester and
		// the capability checks inside the pipeline must see that same user.
		$previous_user = get_current_user_id();
		if ( ! empty( $job['user_id'] ) ) {
			wp_set_current_user( (int) $job['user_id'] );
		}

		try {
			self::run_job( $job );
		} catch ( \Throwable $e ) {
			self::update_job( $job_id, 'error', $e->getMessage(), 100 );
		} finally {
			wp_set_current_user( $previous_user );
			self::release_lock( $job_id );
		}
	}

	/**
	 * Execute the job stages, updating progress as it goes.
	 *
	 * @param array $job Job record.
	 */
	private static function run_job( $job ) {
		$job_id   = (int) $job['id'];
		$author   = ! empty( $job['user_id'] ) ? (int) $job['user_id'] : get_current_user_id();
		$fallback = $author > 0 ? $author : 1;

		self::update_job( $job_id, 'running', __( 'Analyzing your brief…', 'draftpilot-ai-site-editor' ), 5 );

		$brief = Simbe_Planner::normalize_brief( $job['brief'] );
		if ( is_wp_error( $brief ) ) {
			self::update_job( $job_id, 'error', $brief->get_error_message(), 100 );
			return;
		}

		self::update_job( $job_id, 'running', __( 'Planning your pages…', 'draftpilot-ai-site-editor' ), 20 );
		$pages = Simbe_Planner::plan_pages( $brief );
		if ( is_wp_error( $pages ) ) {
			self::update_job( $job_id, 'error', $pages->get_error_message(), 100 );
			return;
		}

		self::update_job( $job_id, 'running', __( 'Designing your site…', 'draftpilot-ai-site-editor' ), 35 );
		$design = Simbe_Frontend::pick_design( $brief['business_name'] );
		Simbe_Frontend::save_design( $design );

		$created  = array();
		$home_id  = 0;
		$total    = count( $pages );
		$base     = Simbe_Settings::get_setting( 'site_slug', '' );
		$prefix   = sanitize_title( $base ) ? sanitize_title( $base ) : sanitize_title( get_bloginfo( 'name' ) );
		$last_err = null;

		foreach ( $pages as $index => $page ) {
			$progress = 40 + (int) round( ( $index / max( 1, $total ) ) * 50 );
			/* translators: %s: page title. */
			self::update_job( $job_id, 'running', sprintf( __( 'Writing page: %s…', 'draftpilot-ai-site-editor' ), $page['title'] ), $progress );

			$blocks = Simbe_Generator::generate_page_blocks( $brief, $page, $design );
			if ( is_wp_error( $blocks ) ) {
				$last_err = $blocks;
				$blocks   = array();
			}
			$content = Simbe_Registry::serialize_blocks( $blocks );

			$post_name = $page['slug'];
			if ( $index > 0 && $prefix ) {
				$post_name = $prefix . '-' . $page['slug'];
			}

			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $page['title'],
					'post_content' => $content,
					'post_name'    => $post_name,
					'post_author'  => $fallback,
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				$last_err = $page_id;
				continue;
			}
			update_post_meta( $page_id, '_simbe_ai_generated', '1' );
			update_post_meta( $page_id, '_simbe_ai_summary', $page['description'] );
			$created[] = $page_id;
			if ( 0 === $index ) {
				$home_id = $page_id;
			}
		}

		if ( empty( $created ) ) {
			$msg = $last_err ? $last_err->get_error_message() : __( 'No pages could be created.', 'draftpilot-ai-site-editor' );
			self::update_job( $job_id, 'error', $msg, 100 );
			return;
		}

		self::update_job( $job_id, 'running', __( 'Setting up navigation…', 'draftpilot-ai-site-editor' ), 92 );
		Simbe_Generator::build_menu_public( $created, $home_id );

		update_option(
			'simbe_ai_last_site',
			array(
				'brief'  => $job['brief'],
				'pages'  => $created,
				'date'   => current_time( 'mysql' ),
				'design' => $design['palette'],
			)
		);

		self::update_job( $job_id, 'done', __( 'Done! Your pages are ready as drafts.', 'draftpilot-ai-site-editor' ), 100, array( 'pages' => $created ) );
	}

	/**
	 * Update the stored job, preserving fields that are not part of the update.
	 *
	 * The token is dropped as soon as the job leaves the queue, so a scheduled
	 * event can never be replayed.
	 *
	 * @param int    $id       Job id.
	 * @param string $status   Status.
	 * @param string $message  Message.
	 * @param int    $progress Progress 0-100.
	 * @param mixed  $result   Result payload.
	 */
	private static function update_job( $id, $status, $message, $progress, $result = null ) {
		$current = get_option( self::JOB_OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		$job = array_merge(
			$current,
			array(
				'id'       => (int) $id,
				'status'   => $status,
				'message'  => $message,
				'progress' => (int) $progress,
				'result'   => $result,
			)
		);

		if ( 'queued' !== $status ) {
			unset( $job['token'] );
		}

		update_option( self::JOB_OPTION, $job, false );
	}

	/**
	 * GET job status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function api_job( $request ) {
		$job_id = (int) $request->get_param( 'id' );
		$job    = get_option( self::JOB_OPTION, array() );

		if ( empty( $job ) || (int) $job['id'] !== $job_id ) {
			return new WP_REST_Response( array( 'job' => self::job_safe( array() ) ) );
		}

		return new WP_REST_Response( array( 'job' => self::job_safe( $job ) ) );
	}

	/**
	 * POST add-section: generate blocks and append to a page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function api_add_section( $request ) {
		$page_id = (int) $request->get_param( 'page_id' );
		$prompt  = $request->get_param( 'prompt' );

		$result = Simbe_Generator::add_section( $page_id, $prompt );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => $result->get_error_message() ),
				400
			);
		}
		return new WP_REST_Response(
			array(
				'success' => true,
				'blocks'  => $result['blocks'],
				'url'     => admin_url( 'post.php?post=' . $page_id . '&action=edit' ),
			)
		);
	}

	/**
	 * GET generated pages.
	 *
	 * @return \WP_REST_Response
	 */
	public static function api_pages() {
		// phpcs:disable WordPress.DB.SlowDBQuery -- The _simbe_ai_generated flag is only set on pages created by this plugin, so the meta lookup is bounded and uses the standard postmeta index.
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => 50,
				'post_status'    => 'any',
				'meta_key'       => '_simbe_ai_generated',
				'meta_value'     => '1',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery

		$pages = array();
		foreach ( $posts as $post ) {
			$pages[] = array(
				'id'       => $post->ID,
				'title'    => $post->post_title,
				'slug'     => $post->post_name,
				'status'   => $post->post_status,
				'edit_url' => get_edit_post_link( $post->ID, 'raw' ),
				'view_url' => get_permalink( $post->ID ),
			);
		}
		return new WP_REST_Response( array( 'pages' => $pages ) );
	}

	/**
	 * POST delete all generated pages (permanently) and clean up related
	 * nav menu items.
	 *
	 * @return \WP_REST_Response
	 */
	public static function api_pages_delete_all() {
		// phpcs:disable WordPress.DB.SlowDBQuery -- The _simbe_ai_generated flag is only set on pages created by this plugin, so the meta lookup is bounded and uses the standard postmeta index.
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_simbe_ai_generated',
				'meta_value'     => '1',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery

		$deleted = 0;
		foreach ( $posts as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$deleted++;
			}
		}

		if ( $posts ) {
			$ids = array_map( 'absint', (array) $posts );
			foreach ( (array) wp_get_nav_menus() as $menu ) {
				foreach ( (array) wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'any' ) ) as $item ) {
					if ( 'post_type' === $item->type && in_array( (int) $item->object_id, $ids, true ) ) {
						wp_delete_post( (int) $item->ID, true );
					}
				}
			}
		}

		delete_option( 'simbe_ai_last_site' );

		return new WP_REST_Response(
			array(
				'success' => true,
				'deleted' => $deleted,
				/* translators: %d: number of generated pages deleted. */
				'message' => sprintf( _n( '%d generated page deleted.', '%d generated pages deleted.', $deleted, 'draftpilot-ai-site-editor' ), $deleted ),
			)
		);
	}

	/**
	 * POST move a single page to trash.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function api_page_trash( $request ) {
		$page_id = (int) $request->get_param( 'page_id' );
		$post    = get_post( $page_id );

		if ( ! $post || 'page' !== $post->post_type ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Page not found.', 'draftpilot-ai-site-editor' ) ),
				404
			);
		}

		if ( 'trash' === $post->post_status ) {
			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Page already in trash.', 'draftpilot-ai-site-editor' ),
				)
			);
		}

		if ( ! wp_trash_post( $page_id ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Could not trash the page.', 'draftpilot-ai-site-editor' ) ),
				500
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Page moved to trash.', 'draftpilot-ai-site-editor' ),
			)
		);
	}

	/**
	 * GET existing nav menus.
	 *
	 * @return \WP_REST_Response
	 */
	public static function api_nav_menus() {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		$menus     = array();
		foreach ( (array) wp_get_nav_menus() as $menu ) {
			$count = count( (array) wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'any' ) ) );
			$used  = array_keys( $locations, $menu->term_id, true );
			$menus[] = array(
				'id'       => $menu->term_id,
				'name'     => $menu->name,
				'count'    => $count,
				'used_in'  => $used,
				'edit_url' => admin_url( 'nav-menus.php?action=edit&menu=' . $menu->term_id ),
			);
		}
		return new WP_REST_Response( array( 'menus' => $menus ) );
	}

	/**
	 * POST build/update a nav menu from the chosen pages.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function api_nav_menu_build( $request ) {
		$name      = $request->get_param( 'name' );
		$location  = $request->get_param( 'location' );
		$page_ids  = (array) $request->get_param( 'page_ids' );

		if ( empty( $name ) ) {
			$name = __( 'DraftPilot Site', 'draftpilot-ai-site-editor' );
		}

		$menu_id = Simbe_Generator::build_menu( $page_ids, $name, $location );
		if ( is_wp_error( $menu_id ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => $menu_id->get_error_message() ),
				400
			);
		}

		return new WP_REST_Response(
			array(
				'success'  => true,
				'menu_id'  => $menu_id,
				'edit_url' => admin_url( 'nav-menus.php?action=edit&menu=' . $menu_id ),
			)
		);
	}

	/**
	 * Strip sensitive fields before sending a job to the client.
	 *
	 * @param array $job Job record.
	 * @return array
	 */
	private static function job_safe( $job ) {
		if ( empty( $job ) ) {
			return array( 'status' => 'none', 'message' => __( 'No job yet.', 'draftpilot-ai-site-editor' ), 'progress' => 0, 'result' => null );
		}
		unset( $job['token'] );
		return $job;
	}
}
