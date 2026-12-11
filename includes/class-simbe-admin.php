<?php
/**
 * Admin pages: tabbed dashboard (generate / pages / nav menu / settings).
 *
 * @package Simbe_AI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Simbe_Admin
 */
class Simbe_Admin {

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'canvas_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'admin_post_draftpilot_ai_save_settings', array( __CLASS__, 'save_settings' ) );
	}

	/**
	 * URL of the settings page (a submenu under Settings).
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'options-general.php?page=draftpilot-ai-settings' );
	}

	/**
	 * Register admin menus (under Settings).
	 */
	public static function menu() {
		add_options_page(
			__( 'DraftPilot AI', 'draftpilot-ai-site-editor' ),
			__( 'DraftPilot AI', 'draftpilot-ai-site-editor' ),
			'manage_options',
			'draftpilot-ai',
			array( __CLASS__, 'render_page' )
		);
		add_options_page(
			__( 'DraftPilot AI Settings', 'draftpilot-ai-site-editor' ),
			__( 'DraftPilot AI Settings', 'draftpilot-ai-site-editor' ),
			'manage_options',
			'draftpilot-ai-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Standalone settings page (submenu) — header + tabs + content.
	 */
	public static function render_settings_page() {
		echo '<div class="simbe-wrap">';
		self::header();
		self::tabs_bar( 'settings' );
		self::render_settings();
		echo '</div>';
	}

	/**
	 * Enqueue dashboard assets.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_draftpilot-ai' !== $hook && 'settings_page_draftpilot-ai-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'draftpilot-ai-admin', DRAFTPILOT_AI_URL . 'assets/admin/dashboard.css', array(), DRAFTPILOT_AI_VERSION );
		wp_enqueue_script( 'draftpilot-ai-admin', DRAFTPILOT_AI_URL . 'assets/admin/dashboard.js', array( 'wp-api-fetch', 'wp-i18n' ), DRAFTPILOT_AI_VERSION, true );
		wp_set_script_translations( 'draftpilot-ai-admin', 'draftpilot-ai-site-editor', DRAFTPILOT_AI_DIR . 'languages' );

		$job = get_option( 'simbe_ai_job', array() );
		if ( is_array( $job ) ) {
			unset( $job['token'] );
		}
		wp_localize_script(
			'draftpilot-ai-admin',
			'draftPilotAi',
			array(
				'job'      => $job,
				'pagesUrl' => admin_url( 'edit.php?post_type=page' ),
			)
		);
	}

	/**
	 * Whether the current admin screen is a post/page block editor.
	 *
	 * The "Add section" sidebar is only useful where a page is being edited, and
	 * PluginSidebar has no target in the site or template editors.
	 *
	 * @return bool
	 */
	private static function is_post_editor_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() && 'post' === $screen->base;
	}

	/**
	 * Enqueue the designer block preview styles for the editor canvas.
	 *
	 * Registered on enqueue_block_assets so WordPress prints them into the
	 * iframed post editor canvas. Skipped on the front end, where the blocks are
	 * styled by designer-blocks.css instead.
	 */
	public static function canvas_assets() {
		if ( ! is_admin() || ! self::is_post_editor_screen() ) {
			return;
		}

		wp_enqueue_style( 'draftpilot-ai-canvas', DRAFTPILOT_AI_URL . 'assets/editor/canvas.css', array(), DRAFTPILOT_AI_VERSION );
	}

	/**
	 * Enqueue block editor assets.
	 */
	public static function editor_assets() {
		if ( ! self::is_post_editor_screen() || ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		$deps = array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-api-fetch' );

		wp_enqueue_script( 'draftpilot-ai-blocks', DRAFTPILOT_AI_URL . 'assets/editor/blocks.js', $deps, DRAFTPILOT_AI_VERSION, true );
		wp_enqueue_script( 'draftpilot-ai-panel', DRAFTPILOT_AI_URL . 'assets/editor/panel.js', $deps, DRAFTPILOT_AI_VERSION, true );
		wp_enqueue_style( 'draftpilot-ai-editor', DRAFTPILOT_AI_URL . 'assets/editor/editor.css', array(), DRAFTPILOT_AI_VERSION );
		wp_set_script_translations( 'draftpilot-ai-blocks', 'draftpilot-ai-site-editor', DRAFTPILOT_AI_DIR . 'languages' );
		wp_set_script_translations( 'draftpilot-ai-panel', 'draftpilot-ai-site-editor', DRAFTPILOT_AI_DIR . 'languages' );

		wp_localize_script(
			'draftpilot-ai-panel',
			'draftPilotAiEditor',
			array(
				'isConfigured' => Simbe_Settings::is_configured(),
				'settingsUrl'  => self::settings_url(),
			)
		);
	}

	/**
	 * Save settings form handler.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'draftpilot-ai-site-editor' ) );
		}
		check_admin_referer( 'draftpilot_ai_settings' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is validated and sanitized in Simbe_Settings::save().
		$input = isset( $_POST['simbe'] ) && is_array( $_POST['simbe'] ) ? (array) wp_unslash( $_POST['simbe'] ) : array();
		Simbe_Settings::save( $input );

		$to = add_query_arg( array( 'page' => 'draftpilot-ai-settings', 'saved' => '1' ), admin_url( 'options-general.php' ) );
		wp_safe_redirect( $to );
		exit;
	}

	/**
	 * Allowed tabs on the main page.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'generate' => array(
				'label' => __( 'Generate site', 'draftpilot-ai-site-editor' ),
				'icon'  => 'dashicons-edit-page',
			),
			'pages'    => array(
				'label' => __( 'Pages', 'draftpilot-ai-site-editor' ),
				'icon'  => 'dashicons-admin-page',
			),
			'menu'     => array(
				'label' => __( 'Nav menu', 'draftpilot-ai-site-editor' ),
				'icon'  => 'dashicons-menu',
			),
			'privacy'  => array(
				'label' => __( 'Privacy', 'draftpilot-ai-site-editor' ),
				'icon'  => 'dashicons-shield',
			),
			'settings' => array(
				'label' => __( 'Settings', 'draftpilot-ai-site-editor' ),
				'icon'  => 'dashicons-admin-generic',
			),
		);
	}

	/**
	 * Branded page header.
	 */
	private static function header() {
		?>
		<div class="simbe-header">
			<div class="simbe-logo"><span class="dashicons dashicons-superhero"></span></div>
			<div class="simbe-header-text">
				<h1><?php esc_html_e( 'DraftPilot AI', 'draftpilot-ai-site-editor' ); ?> <span><?php esc_html_e( 'Site Editor', 'draftpilot-ai-site-editor' ); ?></span></h1>
				<p><?php esc_html_e( 'Generate a full website from one sentence, then edit every page with drag &amp; drop in the block editor.', 'draftpilot-ai-site-editor' ); ?></p>
			</div>
			<span class="simbe-version">v<?php echo esc_html( DRAFTPILOT_AI_VERSION ); ?></span>
		</div>
		<?php
	}

	/**
	 * Tab navigation.
	 *
	 * @param string $active Active tab key.
	 */
	private static function tabs_bar( $active ) {
		echo '<nav class="simbe-tabs">';
		foreach ( self::tabs() as $key => $tab ) {
			$url   = 'settings' === $key ? admin_url( 'options-general.php?page=draftpilot-ai-settings' ) : admin_url( 'options-general.php?page=draftpilot-ai&tab=' . $key );
			$class = 'simbe-tab';
			if ( $key === $active ) {
				$class .= ' active';
			}
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">';
			echo '<span class="dashicons ' . esc_attr( $tab['icon'] ) . '"></span>';
			echo esc_html( $tab['label'] );
			echo '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Main page dispatcher.
	 */
	public static function render_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation parameter, whitelisted against the tab registry below.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'generate';
		if ( ! in_array( $tab, array_keys( self::tabs() ), true ) ) {
			$tab = 'generate';
		}

		echo '<div class="simbe-wrap">';
		self::header();
		self::tabs_bar( $tab );

		if ( 'pages' === $tab ) {
			self::render_pages_tab();
		} elseif ( 'menu' === $tab ) {
			self::render_nav_menu_tab();
		} elseif ( 'privacy' === $tab ) {
			self::render_privacy_tab();
		} elseif ( 'settings' === $tab ) {
			self::render_settings();
		} else {
			self::render_generate_tab();
		}
		echo '</div>';
	}

	/**
	 * "Generate site" tab.
	 */
	public static function render_generate_tab() {
		$configured = Simbe_Settings::is_configured();
		$last       = get_option( 'simbe_ai_last_site', array() );
		?>
		<div class="simbe-dashboard">
			<div class="simbe-card simbe-card-generate">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Generate a website', 'draftpilot-ai-site-editor' ); ?></h2>
					<span class="simbe-badge simbe-badge-ai">AI</span>
				</div>

				<?php if ( ! $configured ) : ?>
					<div class="simbe-notice simbe-notice-warning">
						<span class="dashicons dashicons-warning"></span>
						<div>
							<strong><?php esc_html_e( 'Connect an AI provider to start generating.', 'draftpilot-ai-site-editor' ); ?></strong>
							<p><?php esc_html_e( 'DraftPilot AI uses the WordPress core AI Client. Install an AI provider plugin (for example OpenAI, Google, or Anthropic) and connect it under Settings → Connectors.', 'draftpilot-ai-site-editor' ); ?></p>
						</div>
						<a class="simbe-btn simbe-btn-primary" href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Open Settings', 'draftpilot-ai-site-editor' ); ?></a>
					</div>
				<?php endif; ?>

				<p class="simbe-hint">
					<?php esc_html_e( 'Describe your business in 1–2 sentences. AI plans the pages, writes the copy, and creates them as drafts — then you edit everything with drag-and-drop.', 'draftpilot-ai-site-editor' ); ?>
				</p>

				<label class="simbe-label" for="simbe-brief"><?php esc_html_e( 'Describe your business', 'draftpilot-ai-site-editor' ); ?></label>
				<textarea id="simbe-brief" class="simbe-brief" rows="4"
					placeholder="<?php esc_attr_e( 'Example: A family-run plumbing company in Austin offering repairs, installation and 24/7 emergency service…', 'draftpilot-ai-site-editor' ); ?>"></textarea>

				<div class="simbe-actions">
					<button type="button" id="simbe-generate" class="simbe-btn simbe-btn-primary simbe-btn-lg" <?php disabled( ! $configured ); ?>>
						<span class="dashicons dashicons-wand"></span>
						<?php esc_html_e( 'Generate site', 'draftpilot-ai-site-editor' ); ?>
					</button>
					<span id="simbe-status" class="simbe-status"></span>
				</div>

				<div id="simbe-progress-wrap" class="simbe-progress-wrap" hidden>
					<div class="simbe-progress"><div id="simbe-progress-bar" class="simbe-progress-bar"></div></div>
					<p id="simbe-progress-message" class="simbe-progress-message"></p>
				</div>

				<?php if ( ! empty( $last['pages'] ) ) : ?>
					<div class="simbe-last-gen">
						<span class="dashicons dashicons-yes-alt"></span>
						<div>
							<strong><?php esc_html_e( 'Last generation', 'draftpilot-ai-site-editor' ); ?></strong>
							<p>
								<?php
								esc_html_e( 'Generated on ', 'draftpilot-ai-site-editor' );
								echo esc_html( $last['date'] );
								esc_html_e( ' — ', 'draftpilot-ai-site-editor' );
								/* translators: %d: number of pages. */
								printf( esc_html__( '%d pages', 'draftpilot-ai-site-editor' ), count( $last['pages'] ) );
								?>
							</p>
						</div>
						<a class="simbe-btn simbe-btn-secondary" href="<?php echo esc_url( admin_url( 'options-general.php?page=draftpilot-ai&tab=menu' ) ); ?>"><?php esc_html_e( 'Build menu', 'draftpilot-ai-site-editor' ); ?></a>
					</div>
				<?php endif; ?>
			</div>

			<div class="simbe-card simbe-card-pages">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Your generated pages', 'draftpilot-ai-site-editor' ); ?></h2>
					<span class="simbe-card-head-actions">
						<a class="simbe-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'All pages', 'draftpilot-ai-site-editor' ); ?> &rarr;</a>
						<button type="button" id="simbe-delete-pages" class="simbe-btn simbe-btn-small simbe-btn-danger">
							<span class="dashicons dashicons-trash"></span>
							<?php esc_html_e( 'Delete all generated pages', 'draftpilot-ai-site-editor' ); ?>
						</button>
					</span>
				</div>
				<div id="simbe-pages" class="simbe-pages"><p class="simbe-hint"><?php esc_html_e( 'Loading…', 'draftpilot-ai-site-editor' ); ?></p></div>
			</div>
		</div>
		<?php
	}

	/**
	 * "Pages" tab.
	 */
	public static function render_pages_tab() {
		$pages = self::get_generated_pages();
		?>
		<div class="simbe-card">
			<div class="simbe-card-head">
				<h2><?php esc_html_e( 'Generated pages', 'draftpilot-ai-site-editor' ); ?></h2>
				<a class="simbe-btn simbe-btn-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Open page manager', 'draftpilot-ai-site-editor' ); ?></a>
			</div>

			<?php if ( empty( $pages ) ) : ?>
				<div class="simbe-empty">
					<span class="dashicons dashicons-admin-page"></span>
					<p><strong><?php esc_html_e( 'No generated pages yet.', 'draftpilot-ai-site-editor' ); ?></strong></p>
					<p><?php esc_html_e( 'Describe your business on the Generate tab and DraftPilot AI will build your first pages.', 'draftpilot-ai-site-editor' ); ?></p>
					<a class="simbe-btn simbe-btn-primary" href="<?php echo esc_url( admin_url( 'options-general.php?page=draftpilot-ai&tab=generate' ) ); ?>"><?php esc_html_e( 'Generate your site', 'draftpilot-ai-site-editor' ); ?></a>
				</div>
			<?php else : ?>
				<div class="simbe-table">
					<div class="simbe-table-row simbe-table-head">
						<span><?php esc_html_e( 'Page', 'draftpilot-ai-site-editor' ); ?></span>
						<span><?php esc_html_e( 'Status', 'draftpilot-ai-site-editor' ); ?></span>
						<span><?php esc_html_e( 'Actions', 'draftpilot-ai-site-editor' ); ?></span>
					</div>
					<?php foreach ( $pages as $page ) : ?>
						<div class="simbe-table-row">
							<span class="simbe-page-title"><?php echo esc_html( $page['title'] ); ?><em>/<?php echo esc_html( $page['slug'] ); ?></em></span>
							<span><span class="simbe-status-badge simbe-status-<?php echo esc_attr( $page['status'] ); ?>"><?php echo esc_html( $page['status'] ); ?></span></span>
							<span class="simbe-row-actions">
								<a class="simbe-btn simbe-btn-small simbe-btn-secondary" href="<?php echo esc_url( $page['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'draftpilot-ai-site-editor' ); ?></a>
								<a class="simbe-btn simbe-btn-small simbe-btn-ghost" href="<?php echo esc_url( $page['view_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'draftpilot-ai-site-editor' ); ?></a>
								<button type="button" class="simbe-btn simbe-btn-small simbe-btn-danger simbe-trash-page" data-page-id="<?php echo esc_attr( $page['id'] ); ?>">
									<span class="dashicons dashicons-trash"></span>
									<?php esc_html_e( 'Trash', 'draftpilot-ai-site-editor' ); ?>
								</button>
							</span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * "Nav menu" tab.
	 */
	public static function render_nav_menu_tab() {
		$generated = self::get_generated_pages();
		$other     = self::get_other_pages();
		$locations = get_registered_nav_menus();
		$current   = get_theme_mod( 'nav_menu_locations', array() );
		?>
		<div class="simbe-dashboard simbe-menu-layout">
			<div class="simbe-card">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Build navigation menu', 'draftpilot-ai-site-editor' ); ?></h2>
					<span class="simbe-badge simbe-badge-menu">Menu</span>
				</div>

				<p class="simbe-hint">
					<?php esc_html_e( 'Pick the pages you want in your menu, choose a theme location, and DraftPilot AI will create or update a WordPress nav menu for you.', 'draftpilot-ai-site-editor' ); ?>
				</p>

				<form id="simbe-menu-form">
					<div class="simbe-field">
						<label class="simbe-label" for="simbe-menu-name"><?php esc_html_e( 'Menu name', 'draftpilot-ai-site-editor' ); ?></label>
						<input type="text" id="simbe-menu-name" class="simbe-input" value="DraftPilot Site" />
					</div>

					<div class="simbe-field">
						<label class="simbe-label" for="simbe-menu-location"><?php esc_html_e( 'Display location', 'draftpilot-ai-site-editor' ); ?></label>
						<select id="simbe-menu-location" class="simbe-input">
							<option value=""><?php esc_html_e( 'Auto — first free location', 'draftpilot-ai-site-editor' ); ?></option>
							<?php foreach ( $locations as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( isset( $current[ $slug ] ) && $current[ $slug ], true, false ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( empty( $locations ) ) : ?>
							<p class="simbe-field-note"><?php esc_html_e( 'Your active theme has not registered any menu locations.', 'draftpilot-ai-site-editor' ); ?></p>
						<?php endif; ?>
					</div>

					<div class="simbe-menu-pages">
						<div class="simbe-field">
							<div class="simbe-check-head">
								<strong><?php esc_html_e( 'Generated pages', 'draftpilot-ai-site-editor' ); ?></strong>
								<span class="simbe-check-tools"><a href="#" data-simbe-check="generated" data-check="1"><?php esc_html_e( 'Select all', 'draftpilot-ai-site-editor' ); ?></a> &middot; <a href="#" data-simbe-check="generated" data-check="0"><?php esc_html_e( 'None', 'draftpilot-ai-site-editor' ); ?></a></span>
							</div>
							<?php if ( empty( $generated ) ) : ?>
								<p class="simbe-field-note"><?php esc_html_e( 'No generated pages yet — create some first.', 'draftpilot-ai-site-editor' ); ?></p>
							<?php else : ?>
								<div class="simbe-checks">
									<?php foreach ( $generated as $page ) : ?>
										<label class="simbe-check"><input type="checkbox" value="<?php echo esc_attr( $page['id'] ); ?>" data-simbe-check="generated" checked /> <?php echo esc_html( $page['title'] ); ?></label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>

						<div class="simbe-field">
							<div class="simbe-check-head">
								<strong><?php esc_html_e( 'Other published pages', 'draftpilot-ai-site-editor' ); ?></strong>
								<span class="simbe-check-tools"><a href="#" data-simbe-check="other" data-check="1"><?php esc_html_e( 'Select all', 'draftpilot-ai-site-editor' ); ?></a> &middot; <a href="#" data-simbe-check="other" data-check="0"><?php esc_html_e( 'None', 'draftpilot-ai-site-editor' ); ?></a></span>
							</div>
							<?php if ( empty( $other ) ) : ?>
								<p class="simbe-field-note"><?php esc_html_e( 'No other published pages.', 'draftpilot-ai-site-editor' ); ?></p>
							<?php else : ?>
								<div class="simbe-checks">
									<?php foreach ( $other as $page ) : ?>
										<label class="simbe-check"><input type="checkbox" value="<?php echo esc_attr( $page['id'] ); ?>" data-simbe-check="other" /> <?php echo esc_html( $page['title'] ); ?></label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<div class="simbe-actions">
						<button type="submit" id="simbe-menu-build" class="simbe-btn simbe-btn-primary">
							<span class="dashicons dashicons-menu"></span>
							<?php esc_html_e( 'Create / update menu', 'draftpilot-ai-site-editor' ); ?>
						</button>
						<span id="simbe-menu-result" class="simbe-status"></span>
					</div>
				</form>
			</div>

			<div class="simbe-card simbe-card-side">
				<div class="simbe-card-head"><h2><?php esc_html_e( 'Your menus', 'draftpilot-ai-site-editor' ); ?></h2></div>
				<div id="simbe-menu-list" class="simbe-menu-list"><p class="simbe-hint"><?php esc_html_e( 'Loading…', 'draftpilot-ai-site-editor' ); ?></p></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Settings page (also the Settings tab).
	 */
	public static function render_settings() {
		$s          = Simbe_Settings::get_all();
		$configured = Simbe_Settings::is_configured();
		?>
		<div class="simbe-card">
			<div class="simbe-card-head">
				<h2><?php esc_html_e( 'Settings', 'draftpilot-ai-site-editor' ); ?></h2>
				<span class="simbe-badge simbe-badge-settings">Settings</span>
			</div>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag that only shows the "Settings saved" notice.
			if ( isset( $_GET['saved'] ) ) :
			?>
				<div class="simbe-notice simbe-notice-success">
					<span class="dashicons dashicons-yes-alt"></span>
					<div><strong><?php esc_html_e( 'Settings saved.', 'draftpilot-ai-site-editor' ); ?></strong></div>
				</div>
			<?php endif; ?>

			<?php if ( $configured ) : ?>
				<div class="simbe-notice simbe-notice-success">
					<span class="dashicons dashicons-yes-alt"></span>
					<div><strong><?php esc_html_e( 'An AI provider is connected.', 'draftpilot-ai-site-editor' ); ?></strong></div>
				</div>
			<?php else : ?>
				<div class="simbe-notice simbe-notice-warning">
					<span class="dashicons dashicons-warning"></span>
					<div>
						<strong><?php esc_html_e( 'No AI provider is connected yet.', 'draftpilot-ai-site-editor' ); ?></strong>
						<p><?php esc_html_e( 'This plugin uses the WordPress core AI Client (WordPress 7.0+). Install an AI provider plugin and connect it under Settings → Connectors — the core AI Client manages models, API keys, and billing for you.', 'draftpilot-ai-site-editor' ); ?></p>
					</div>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="draftpilot_ai_save_settings" />
				<?php wp_nonce_field( 'draftpilot_ai_settings' ); ?>

				<table class="form-table simbe-form" role="presentation">
					<tr>
						<th scope="row"><label for="simbe-temperature"><?php esc_html_e( 'Creativity (temperature)', 'draftpilot-ai-site-editor' ); ?></label></th>
						<td>
							<input type="number" step="0.1" min="0" max="2" id="simbe-temperature" name="simbe[temperature]" class="small-text" value="<?php echo esc_attr( $s['temperature'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Lower is more predictable, higher is more creative. Default 0.7.', 'draftpilot-ai-site-editor' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="simbe-site-slug"><?php esc_html_e( 'Site slug (optional)', 'draftpilot-ai-site-editor' ); ?></label></th>
						<td>
							<input type="text" id="simbe-site-slug" name="simbe[site_slug]" class="regular-text" value="<?php echo esc_attr( $s['site_slug'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Prefix for generated page slugs, e.g. "acme" creates acme-home, acme-services. Leave empty to use the site name.', 'draftpilot-ai-site-editor' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="submit simbe-submit">
					<button type="submit" class="simbe-btn simbe-btn-primary simbe-btn-lg">
						<span class="dashicons dashicons-saved"></span>
						<?php esc_html_e( 'Save settings', 'draftpilot-ai-site-editor' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * "Privacy" tab: Terms of Service, Privacy Policy, and data providers.
	 */
	public static function render_privacy_tab() {
		?>
		<div class="simbe-dashboard simbe-privacy">
			<div class="simbe-card">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Terms of Service', 'draftpilot-ai-site-editor' ); ?></h2>
				</div>
				<div class="simbe-prose">
					<p><?php esc_html_e( 'DraftPilot AI Site Editor is provided as-is, without warranty of any kind. You are responsible for the content you generate and publish on your site, including ensuring you have the right to use the business information you provide.', 'draftpilot-ai-site-editor' ); ?></p>
					<p><?php esc_html_e( 'The plugin sends your brief to the AI provider you connect. You must comply with that provider\'s terms of service and acceptable use policy. DraftPilot AI is not affiliated with OpenAI, Google, Anthropic, or any third-party AI provider.', 'draftpilot-ai-site-editor' ); ?></p>
					<p><?php esc_html_e( 'The plugin does not charge for use. API usage by the provider you connect may have costs; you are responsible for any fees your chosen provider charges.', 'draftpilot-ai-site-editor' ); ?></p>
				</div>
			</div>

			<div class="simbe-card">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Privacy Policy', 'draftpilot-ai-site-editor' ); ?></h2>
				</div>
				<div class="simbe-prose">
					<p><strong><?php esc_html_e( 'What the plugin stores on your server', 'draftpilot-ai-site-editor' ); ?></strong></p>
					<ul>
						<li><?php esc_html_e( 'Plugin settings (such as creativity level and site slug), stored in the wp_options table.', 'draftpilot-ai-site-editor' ); ?></li>
						<li><?php esc_html_e( 'Generated pages and a record of the last generation, stored as regular WordPress content and options.', 'draftpilot-ai-site-editor' ); ?></li>
					</ul>
					<p><strong><?php esc_html_e( 'What is transmitted', 'draftpilot-ai-site-editor' ); ?></strong></p>
					<p><?php esc_html_e( 'When you generate a site or add a section, the business brief, your site name and description, and the resulting copy are sent to the AI provider you connect under Settings → Connectors. No data is sent to the plugin author.', 'draftpilot-ai-site-editor' ); ?></p>
					<p><strong><?php esc_html_e( 'Cookies and analytics', 'draftpilot-ai-site-editor' ); ?></strong></p>
					<p><?php esc_html_e( 'The plugin sets no cookies and includes no analytics or tracking. The WordPress REST API nonce used by the admin interface is a standard WordPress cookie-based mechanism.', 'draftpilot-ai-site-editor' ); ?></p>
					<p><strong><?php esc_html_e( 'Data retention', 'draftpilot-ai-site-editor' ); ?></strong></p>
					<p><?php esc_html_e( 'Stored data is removed when you delete it (including the "Delete all drafts" button) or when you uninstall the plugin. Data sent to a third-party AI provider is handled according to that provider\'s own retention policy.', 'draftpilot-ai-site-editor' ); ?></p>
				</div>
			</div>

			<div class="simbe-card">
				<div class="simbe-card-head">
					<h2><?php esc_html_e( 'Data Providers', 'draftpilot-ai-site-editor' ); ?></h2>
				</div>
				<div class="simbe-prose">
					<p><?php esc_html_e( 'Content is sent only to the AI provider connected under Settings → Connectors using the WordPress core AI Client:', 'draftpilot-ai-site-editor' ); ?></p>
					<ul>
						<li>
							<strong><?php esc_html_e( 'Connected provider', 'draftpilot-ai-site-editor' ); ?></strong>
							<?php esc_html_e( ' — whichever provider plugin you install and connect (for example OpenAI, Google, or Anthropic). The provider you connect receives the content described above and handles it according to its own privacy policy and terms of service.', 'draftpilot-ai-site-editor' ); ?>
						</li>
					</ul>
					<p><?php esc_html_e( 'The plugin never sells or shares your data, and does not transmit anything to the plugin author.', 'draftpilot-ai-site-editor' ); ?></p>
					<p><?php esc_html_e( 'Google Fonts: pages that contain a DraftPilot block load their font stylesheet from fonts.googleapis.com, which receives the visitor\'s IP address and browser user agent. To avoid that request, use the simbe_ai_fonts_url filter to return an empty string and serve the fonts from your own site.', 'draftpilot-ai-site-editor' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Generated pages (meta-tagged), newest first.
	 *
	 * @return array
	 */
	private static function get_generated_pages() {
		// phpcs:disable WordPress.DB.SlowDBQuery -- The _simbe_ai_generated flag is only set on pages created by this plugin, so the meta lookup is bounded and uses the standard postmeta index.
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => 100,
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
		return $pages;
	}

	/**
	 * Published pages that were not generated by Simbe.
	 *
	 * @return array
	 */
	private static function get_other_pages() {
		// phpcs:disable WordPress.DB.SlowDBQuery -- One-time lookup of pages without the DraftPilot flag for the menu picker; bounded to published pages.
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => 100,
				'post_status'    => 'publish',
				'meta_query'     => array(
					array(
						'key'     => '_simbe_ai_generated',
						'compare' => 'NOT EXISTS',
					),
				),
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery

		$pages = array();
		foreach ( $posts as $post ) {
			$pages[] = array(
				'id'    => $post->ID,
				'title' => $post->post_title,
				'slug'  => $post->post_name,
			);
		}
		return $pages;
	}
}
