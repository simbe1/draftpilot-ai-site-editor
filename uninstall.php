<?php
/**
 * Uninstall routine for DraftPilot AI Site Editor.
 *
 * @package Simbe_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'simbe_ai_settings' );
delete_option( 'simbe_ai_design' );
delete_option( 'simbe_ai_job' );
delete_option( 'simbe_ai_job_lock' );
delete_option( 'simbe_ai_last_site' );
delete_transient( 'simbe_ai_configured' );

wp_clear_scheduled_hook( 'simbe_ai_run_job' );

delete_metadata( 'post', null, '_simbe_ai_generated', '', true );
delete_metadata( 'post', null, '_simbe_ai_summary', '', true );
