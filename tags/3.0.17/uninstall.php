<?php
/**
 * HiFiBots AI Agents uninstall handler.
 *
 * Removes every option, transient, and scheduled event the plugin creates.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    die;
}

delete_option( 'hifibots_v3_options' );
delete_option( 'hifibots_ed_options' );
delete_option( 'hifibots_ed_cpts' );
delete_option( 'hifibots_ea2_options' );
delete_option( 'hifibots_sc2_options' );
delete_option( 'hifibots_ea2_link_registry' );
delete_option( 'hifibots_ea2_rewrite_version' );
delete_option( 'hifibots_v3_rag_event_queue' );
delete_option( 'hifibots_v3_rag_event_flush_due_at' );
delete_option( 'hifibots_v3_rag_event_last_status' );

delete_transient( 'hifibots_v3_entitlements_checked' );

wp_clear_scheduled_hook( 'hifibots_v3_flush_rag_events' );
