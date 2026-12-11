<?php
/**
 * Plugin Name:       DraftPilot AI Site Editor
 * Description:       Generate and edit WordPress pages with AI. Uses the WordPress core AI Client with any provider you connect under Settings → Connectors.
 * Version:           1.5.0
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Simbe1
 * Author URI:        https://profiles.wordpress.org/simbe1/
 * Donate link:       https://paypal.me/HBesim
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       draftpilot-ai-site-editor
 * Domain Path:       /languages
 * Update URI:        https://wordpress.org/plugins/draftpilot-ai-site-editor/
 *
 * @package DraftPilot_AI
 */

defined( 'ABSPATH' ) || exit;

define( 'DRAFTPILOT_AI_VERSION', '1.5.0' );
define( 'DRAFTPILOT_AI_FILE', __FILE__ );
define( 'DRAFTPILOT_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'DRAFTPILOT_AI_URL', plugin_dir_url( __FILE__ ) );

require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-settings.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-ai.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-registry.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-render.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-blocks.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-frontend.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-planner.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-generator.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-rest.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-abilities.php';
require_once DRAFTPILOT_AI_DIR . 'includes/class-simbe-admin.php';

/**
 * Bootstrap everything.
 */
function draftpilot_ai_init() {
	Simbe_Blocks::init();
	Simbe_Frontend::init();
	Simbe_Admin::init();
	Simbe_Rest::init();
	Simbe_Abilities::init();
}
add_action( 'plugins_loaded', 'draftpilot_ai_init' );

/**
 * Activation: create the design tokens option with sensible defaults.
 */
function draftpilot_ai_activate() {
	Simbe_Settings::ensure_defaults();
	Simbe_Generator::ensure_design_defaults();
}
register_activation_hook( __FILE__, 'draftpilot_ai_activate' );

/**
 * Settings link on the plugins page.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function draftpilot_ai_action_links( $links ) {
	$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=draftpilot-ai' ) ) . '">' . esc_html__( 'Dashboard', 'draftpilot-ai-site-editor' ) . '</a>';
	$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=draftpilot-ai-settings' ) ) . '">' . esc_html__( 'Settings', 'draftpilot-ai-site-editor' ) . '</a>';
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'draftpilot_ai_action_links' );
