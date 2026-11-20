<?php
/**
 * Plugin Name:       HiFiBots AI Agents
 * Plugin URI:        https://wp.hifibots.com/downloads
 * Description:       AI agents for your site - publish content, edit pages in place, and add a chatbot trained on your own content. Requires a HiFiBots account at wp.hifibots.com.
 * Version:           3.0.18
 * Requires at least: 6.2
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * Author:            Augmentable LLC
 * Author URI:        https://wp.hifibots.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hifibots-ai-agents
 */

/**
 * Serviceware connector (WordPress.org Plugin Directory Guideline 6).
 *
 * This plugin does not lock or disable local features behind a license key,
 * subscription tier, or trial period (Guideline 5). All bundled admin settings
 * and plugin code remain fully available without an API key.
 *
 * The API key and Site ID authenticate server-to-server HTTPS calls to HiFiBots
 * cloud services where AI inference, chatbot responses, content indexing (RAG),
 * editor assist, and agent publishing run. Those workloads cannot execute on the
 * WordPress host alone — the external service is required for them to operate,
 * similar to spam-check or email-delivery plugins that need a remote API account.
 *
 * Connection / entitlement checks below verify reachability and credentials for
 * the admin UI only. They do not hide settings tabs or disable local controls.
 * If the remote service rejects a request, that enforcement happens on the
 * server — not by trialware logic in this plugin.
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

define( 'HIFIBOTS_V3_VERSION', '3.0.18' );
define( 'HIFIBOTS_V3_OPTION_KEY', 'hifibots_v3_options' );
define( 'HIFIBOTS_V3_ACCOUNT_ID', 'hifi-wp' );
// Production defaults. Override in wp-config.php for local/dev testing, e.g.:
//   define( 'HIFIBOTS_V3_API_BASE', 'http://host.docker.internal:8000' );
//   define( 'HIFIBOTS_V3_APP_BASE', 'http://host.docker.internal:8000' );
if ( ! defined( 'HIFIBOTS_V3_API_BASE' ) ) {
    define( 'HIFIBOTS_V3_API_BASE', 'https://wordpressgpt-api-325927718367.us-central1.run.app' );
}
if ( ! defined( 'HIFIBOTS_V3_APP_BASE' ) ) {
    define( 'HIFIBOTS_V3_APP_BASE', 'https://wp.hifibots.com' );
}
// Public agent catalog. Every settings tab points at the agent that actually
// does the work behind it, so the plugin explains the fleet instead of leaving
// the admin screen as a bare list of switches.
define( 'HIFIBOTS_V3_AGENTS_URL', HIFIBOTS_V3_APP_BASE . '/wordpress-ai-agents' );
define( 'HIFIBOTS_V3_PLUGIN_FILE', __FILE__ );
define( 'HIFIBOTS_V3_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'HIFIBOTS_V3_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'HIFIBOTS_V3_EVENT_QUEUE_KEY', 'hifibots_v3_rag_event_queue' );
define( 'HIFIBOTS_V3_EVENT_FLUSH_HOOK', 'hifibots_v3_flush_rag_events' );
define( 'HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY', 'hifibots_v3_rag_event_flush_due_at' );
define( 'HIFIBOTS_V3_EVENT_LAST_STATUS_KEY', 'hifibots_v3_rag_event_last_status' );
// Throttle marker for the lazy connection auto-check on the settings screen.
// Holds NO data — only a "checked recently" flag with a TTL. When it expires,
// the next settings-page visit triggers ONE background refresh of connection
// status for the admin UI (does not gate or lock local plugin features).
define( 'HIFIBOTS_V3_ENTITLEMENT_CHECK_TRANSIENT', 'hifibots_v3_entitlements_checked' );
define( 'HIFIBOTS_V3_ENTITLEMENT_CHECK_TTL', 6 * HOUR_IN_SECONDS );
// Entitlement / Test Connection HTTP timeouts (seconds). Cloud Run cold starts
// can exceed the old 10–20s defaults; override in wp-config.php if needed.
if ( ! defined( 'HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_AUTO' ) ) {
    define( 'HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_AUTO', 60 );
}
if ( ! defined( 'HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_MANUAL' ) ) {
    define( 'HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_MANUAL', 90 );
}
define( 'HIFIBOTS_V3_MODE', true );

function hifibots_v3_default_options() {
    return array(
        'api_key'                         => '',
        'site_id'                         => '',
        'offsite_enabled'                 => '0',
        'chat_url'                        => '',
        'cpt_creation_mode'               => 'acf',
        'editor_enabled'                  => '0',
        'editor_roles'                    => array( 'administrator', 'editor' ),
        'affiliate_default_adapter'       => 'native',
        'click_tracking_enabled'          => '0',
        'floating_enabled'                => '0',
        'floating_position'               => 'bottom-right',
        'floating_accent'                 => '#0073aa',
        'floating_title'                  => 'Chat with us',
        'floating_greeting'               => 'Hi! Need a hand finding something?',
        'floating_greeting_delay_sec'     => '10',
        'floating_hide_for_admins'        => '0',
        'floating_hide_on_paths'          => '',
        'floating_send_page_context'      => '1',
        'rag_event_notifications'         => '1',
        'entitlements'                    => array(
            'status'     => 'unknown',
            'checked_at' => '',
            'last_error' => '',
            'data'       => array(),
        ),
    );
}

function hifibots_v3_get_options() {
    $stored = get_option( HIFIBOTS_V3_OPTION_KEY, false );
    if ( ! is_array( $stored ) ) {
        $stored = array();
    }
    $options = array_merge( hifibots_v3_default_options(), $stored );
    // Sites that already had a Chat Destination before offsite_enabled existed:
    // keep offsite on so existing shortcodes keep working.
    if ( '' !== trim( (string) ( $options['chat_url'] ?? '' ) )
        && '0' === (string) ( $options['offsite_enabled'] ?? '0' )
        && ! array_key_exists( 'offsite_enabled', $stored ) ) {
        $options['offsite_enabled'] = '1';
    }
    return $options;
}

function hifibots_v3_get_option( $key, $default = null ) {
    $options = hifibots_v3_get_options();
    if ( array_key_exists( $key, $options ) ) {
        return $options[ $key ];
    }
    return null === $default ? '' : $default;
}

function hifibots_v3_normalize_bool( $value ) {
    return ! empty( $value ) && '0' !== (string) $value ? '1' : '0';
}

function hifibots_v3_sanitize_redirect_target( $value ) {
    $value = trim( (string) $value );
    if ( '' === $value ) {
        return '';
    }
    if ( 0 === strpos( $value, '/' ) && 0 !== strpos( $value, '//' ) ) {
        return esc_url_raw( HIFIBOTS_V3_APP_BASE . $value );
    }
    return esc_url_raw( $value );
}

function hifibots_v3_import_legacy_options() {
    $defaults = hifibots_v3_default_options();

    $publisher = get_option( 'hifibots_ed_options', array() );
    $affiliate = get_option( 'hifibots_ea2_options', array() );
    $chat      = get_option( 'hifibots_sc2_options', array() );

    if ( ! is_array( $publisher ) ) {
        $publisher = array();
    }
    if ( ! is_array( $affiliate ) ) {
        $affiliate = array();
    }
    if ( ! is_array( $chat ) ) {
        $chat = array();
    }

    $options = $defaults;

    $options['api_key'] = $chat['api_key'] ?? ( $publisher['api_key'] ?? '' );
    $options['site_id'] = $chat['site_id'] ?? '';
    $options['chat_url'] = $chat['chat_url'] ?? '';
    if ( ! empty( $options['chat_url'] ) ) {
        $options['offsite_enabled'] = '1';
    }
    $options['cpt_creation_mode'] = $publisher['cpt_creation_mode'] ?? 'acf';
    $options['editor_enabled'] = isset( $publisher['editor_enabled'] ) ? hifibots_v3_normalize_bool( $publisher['editor_enabled'] ) : '0';
    $options['editor_roles'] = isset( $publisher['editor_roles'] ) ? (array) $publisher['editor_roles'] : array( 'administrator', 'editor' );
    $options['affiliate_default_adapter'] = $affiliate['default_adapter'] ?? 'native';

    foreach ( array(
        'floating_enabled',
        'floating_position',
        'floating_accent',
        'floating_title',
        'floating_greeting',
        'floating_greeting_delay_sec',
        'floating_hide_for_admins',
        'floating_hide_on_paths',
        'floating_send_page_context',
    ) as $key ) {
        if ( array_key_exists( $key, $chat ) ) {
            $options[ $key ] = $chat[ $key ];
        }
    }

    return hifibots_v3_sanitize_options( $options );
}

function hifibots_v3_sanitize_entitlements( $input ) {
    $defaults = hifibots_v3_default_options()['entitlements'];
    if ( ! is_array( $input ) ) {
        return $defaults;
    }

    $status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'unknown';
    if ( ! in_array( $status, array( 'ok', 'error', 'unknown' ), true ) ) {
        $status = 'unknown';
    }

    return array(
        'status'     => $status,
        'checked_at' => isset( $input['checked_at'] ) ? sanitize_text_field( $input['checked_at'] ) : '',
        'last_error' => isset( $input['last_error'] ) ? sanitize_text_field( $input['last_error'] ) : '',
        // Data is our own server-to-server JSON (plan/features/event_policy);
        // keep its structure intact, output is escaped at render time.
        'data'       => isset( $input['data'] ) && is_array( $input['data'] ) ? $input['data'] : array(),
    );
}

function hifibots_v3_sanitize_options( $input ) {
    $existing = hifibots_v3_get_options();
    $clean    = $existing;

    if ( ! is_array( $input ) ) {
        return $clean;
    }

    if ( array_key_exists( 'api_key', $input ) ) {
        $clean['api_key'] = sanitize_text_field( $input['api_key'] );
    }
    if ( array_key_exists( 'site_id', $input ) ) {
        $clean['site_id'] = sanitize_text_field( $input['site_id'] );
    }
    if ( array_key_exists( 'offsite_enabled', $input ) ) {
        $clean['offsite_enabled'] = hifibots_v3_normalize_bool( $input['offsite_enabled'] );
    }
    if ( array_key_exists( 'chat_url', $input ) ) {
        $clean['chat_url'] = hifibots_v3_sanitize_redirect_target( $input['chat_url'] );
    }
    if ( array_key_exists( 'cpt_creation_mode', $input ) ) {
        $mode = sanitize_key( $input['cpt_creation_mode'] );
        $clean['cpt_creation_mode'] = in_array( $mode, array( 'acf' ), true ) ? $mode : 'acf';
    }
    if ( array_key_exists( 'editor_enabled', $input ) ) {
        $clean['editor_enabled'] = hifibots_v3_normalize_bool( $input['editor_enabled'] );
    }
    if ( array_key_exists( 'editor_roles', $input ) ) {
        $requested_roles = array_map( 'sanitize_key', (array) $input['editor_roles'] );
        $all_roles       = function_exists( 'wp_roles' ) ? array_keys( wp_roles()->get_names() ) : array();
        $clean['editor_roles'] = empty( $all_roles )
            ? $requested_roles
            : array_values( array_intersect( $requested_roles, $all_roles ) );
    }
    if ( array_key_exists( 'affiliate_default_adapter', $input ) ) {
        $adapter = sanitize_key( $input['affiliate_default_adapter'] );
        $clean['affiliate_default_adapter'] = in_array( $adapter, array( 'native', 'pretty_links', 'thirsty_affiliates' ), true ) ? $adapter : 'native';
    }
    if ( array_key_exists( 'click_tracking_enabled', $input ) ) {
        $clean['click_tracking_enabled'] = hifibots_v3_normalize_bool( $input['click_tracking_enabled'] );
    }
    if ( array_key_exists( 'floating_enabled', $input ) ) {
        $clean['floating_enabled'] = hifibots_v3_normalize_bool( $input['floating_enabled'] );
    }
    if ( array_key_exists( 'floating_position', $input ) ) {
        $position = sanitize_key( $input['floating_position'] );
        $clean['floating_position'] = in_array( $position, array( 'bottom-right', 'bottom-left' ), true ) ? $position : 'bottom-right';
    }
    if ( array_key_exists( 'floating_accent', $input ) ) {
        $accent = sanitize_hex_color( $input['floating_accent'] );
        $clean['floating_accent'] = $accent ? $accent : '#0073aa';
    }
    if ( array_key_exists( 'floating_title', $input ) ) {
        $clean['floating_title'] = sanitize_text_field( $input['floating_title'] );
    }
    if ( array_key_exists( 'floating_greeting', $input ) ) {
        $clean['floating_greeting'] = sanitize_text_field( $input['floating_greeting'] );
    }
    if ( array_key_exists( 'floating_greeting_delay_sec', $input ) ) {
        $clean['floating_greeting_delay_sec'] = (string) min( 300, max( 0, absint( $input['floating_greeting_delay_sec'] ) ) );
    }
    if ( array_key_exists( 'floating_hide_for_admins', $input ) ) {
        $clean['floating_hide_for_admins'] = hifibots_v3_normalize_bool( $input['floating_hide_for_admins'] );
    }
    if ( array_key_exists( 'floating_hide_on_paths', $input ) ) {
        $clean['floating_hide_on_paths'] = sanitize_textarea_field( $input['floating_hide_on_paths'] );
    }
    if ( array_key_exists( 'floating_send_page_context', $input ) ) {
        $clean['floating_send_page_context'] = hifibots_v3_normalize_bool( $input['floating_send_page_context'] );
    }
    if ( array_key_exists( 'rag_event_notifications', $input ) ) {
        $clean['rag_event_notifications'] = hifibots_v3_normalize_bool( $input['rag_event_notifications'] );
    }

    // The settings form never submits an "entitlements" key, so a normal save
    // preserves the cached status. The Test Connection / refresh handler DOES
    // pass entitlements through update_option(), and update_option() runs this
    // sanitizer via the registered sanitize_option_{$option} filter — so we
    // must accept an explicitly provided entitlements payload here, otherwise
    // the freshly fetched status can never persist.
    if ( array_key_exists( 'entitlements', $input ) ) {
        $clean['entitlements'] = hifibots_v3_sanitize_entitlements( $input['entitlements'] );
    } else {
        $clean['entitlements'] = isset( $existing['entitlements'] ) && is_array( $existing['entitlements'] )
            ? $existing['entitlements']
            : hifibots_v3_default_options()['entitlements'];
    }

    return $clean;
}

function hifibots_v3_sync_legacy_options( $options ) {
    if ( ! is_array( $options ) ) {
        $options = hifibots_v3_get_options();
    }

    $publisher = get_option( 'hifibots_ed_options', array() );
    if ( ! is_array( $publisher ) ) {
        $publisher = array();
    }
    $publisher['account_id']        = HIFIBOTS_V3_ACCOUNT_ID;
    $publisher['api_key']           = $options['api_key'] ?? '';
    $publisher['cpt_creation_mode'] = $options['cpt_creation_mode'] ?? 'acf';
    $publisher['editor_enabled']    = $options['editor_enabled'] ?? '0';
    $publisher['editor_roles']      = isset( $options['editor_roles'] ) ? (array) $options['editor_roles'] : array( 'administrator', 'editor' );
    update_option( 'hifibots_ed_options', $publisher, false );

    update_option(
        'hifibots_ea2_options',
        array( 'default_adapter' => $options['affiliate_default_adapter'] ?? 'native' ),
        false
    );

    update_option(
        'hifibots_sc2_options',
        array(
            'chat_url'                    => $options['chat_url'] ?? '',
            'offsite_enabled'             => $options['offsite_enabled'] ?? '0',
            'api_key'                     => $options['api_key'] ?? '',
            'site_id'                     => $options['site_id'] ?? '',
            'floating_enabled'            => $options['floating_enabled'] ?? '0',
            'floating_position'           => $options['floating_position'] ?? 'bottom-right',
            'floating_accent'             => $options['floating_accent'] ?? '#0073aa',
            'floating_title'              => $options['floating_title'] ?? 'Chat with us',
            'floating_greeting'           => $options['floating_greeting'] ?? '',
            'floating_greeting_delay_sec' => $options['floating_greeting_delay_sec'] ?? '10',
            'floating_hide_for_admins'    => $options['floating_hide_for_admins'] ?? '0',
            'floating_hide_on_paths'      => $options['floating_hide_on_paths'] ?? '',
            'floating_send_page_context'  => $options['floating_send_page_context'] ?? '1',
            'rag_event_notifications'     => $options['rag_event_notifications'] ?? '1',
        ),
        false
    );
}

function hifibots_v3_on_options_updated( $old_value, $value ) {
    hifibots_v3_sync_legacy_options( is_array( $value ) ? $value : hifibots_v3_get_options() );
    // Saving the form (which may change the API key or Site ID) clears the
    // auto-check throttle so the very next settings load re-tests the new
    // credentials — giving the "enter details → Save → status appears" flow.
    delete_transient( HIFIBOTS_V3_ENTITLEMENT_CHECK_TRANSIENT );
}

add_action( 'update_option_' . HIFIBOTS_V3_OPTION_KEY, 'hifibots_v3_on_options_updated', 10, 2 );

function hifibots_v3_activate() {
    $stored = get_option( HIFIBOTS_V3_OPTION_KEY, false );
    if ( false === $stored || ! is_array( $stored ) ) {
        $options = hifibots_v3_import_legacy_options();
        update_option( HIFIBOTS_V3_OPTION_KEY, $options, false );
    } else {
        $options = array_merge( hifibots_v3_default_options(), $stored );
        update_option( HIFIBOTS_V3_OPTION_KEY, hifibots_v3_sanitize_options( $options ), false );
    }

    hifibots_v3_sync_legacy_options( hifibots_v3_get_options() );

    if ( function_exists( 'hifibots_ea2_register_rewrite_rules' ) ) {
        hifibots_ea2_register_rewrite_rules();
    }
    flush_rewrite_rules();
}

function hifibots_v3_deactivate() {
    wp_clear_scheduled_hook( HIFIBOTS_V3_EVENT_FLUSH_HOOK );
    flush_rewrite_rules();
}

register_activation_hook( __FILE__, 'hifibots_v3_activate' );
register_deactivation_hook( __FILE__, 'hifibots_v3_deactivate' );

function hifibots_v3_publisher_conflict_active() {
    return function_exists( 'hifibots_ed_init' )
        || function_exists( 'hifibots_ea2_register_routes' );
}

function hifibots_v3_chat_conflict_active() {
    return function_exists( 'hifibots_sc2_ajax_get_token' );
}

function hifibots_v3_legacy_sso_bridge_active() {
    return function_exists( 'wpgpt_v5_generate_chat_jwt' );
}

function hifibots_v3_conflicting_legacy_plugin_active() {
    return hifibots_v3_publisher_conflict_active()
        || hifibots_v3_chat_conflict_active();
}

function hifibots_v3_admin_init() {
    register_setting(
        'hifibots_v3_settings',
        HIFIBOTS_V3_OPTION_KEY,
        array( 'sanitize_callback' => 'hifibots_v3_sanitize_options' )
    );
}

function hifibots_v3_add_admin_menu() {
    $hook = add_options_page(
        __( 'HiFiBots AI Agents', 'hifibots-ai-agents' ),
        __( 'HiFiBots AI Agents', 'hifibots-ai-agents' ),
        'manage_options',
        'hifibots-ai-agents',
        'hifibots_v3_admin_page'
    );
    $GLOBALS['hifibots_v3_settings_hook'] = $hook;
}

/**
 * Enqueue admin CSS/JS for the settings screen via wp_add_inline_style /
 * wp_add_inline_script (no inline <style>/<script> tags echoed in markup).
 */
function hifibots_v3_admin_enqueue_assets( $hook ) {
    if ( empty( $GLOBALS['hifibots_v3_settings_hook'] ) || $hook !== $GLOBALS['hifibots_v3_settings_hook'] ) {
        return;
    }

    wp_register_style( 'hifibots-v3-admin', false, array(), HIFIBOTS_V3_VERSION );
    wp_enqueue_style( 'hifibots-v3-admin' );
    wp_add_inline_style( 'hifibots-v3-admin', hifibots_v3_admin_inline_css() );

    wp_register_script( 'hifibots-v3-admin', false, array(), HIFIBOTS_V3_VERSION, true );
    wp_enqueue_script( 'hifibots-v3-admin' );
    wp_add_inline_script( 'hifibots-v3-admin', hifibots_v3_admin_inline_js() );
}

/**
 * Admin settings screen styles, returned as a string for wp_add_inline_style().
 */
function hifibots_v3_admin_inline_css() {
    return '
        .hifibots-v3-brand { align-items: flex-end; background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #1d4ed8; display: flex; justify-content: space-between; gap: 24px; margin: 20px 0 16px; max-width: 1120px; padding: 18px 20px; }
        .hifibots-v3-brand h1 { color: #111827; font-size: 28px; line-height: 1.2; margin: 0 0 6px; }
        .hifibots-v3-brand p { color: #4b5563; font-size: 14px; margin: 0; max-width: 720px; }
        .hifibots-v3-brand p.hifibots-v3-brand-links { font-size: 13px; margin-top: 8px; }
        .hifibots-v3-brand-byline { color: #1d4ed8; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; white-space: nowrap; }
        .hifibots-v3-tabs { margin-top: 16px; }
        .hifibots-v3-tab-summary { background: #f8fafc; border: 1px solid #dcdcde; margin: 16px 0; max-width: 1120px; padding: 14px 18px; }
        .hifibots-v3-tab-summary h2 { color: #111827; font-size: 18px; line-height: 1.35; margin: 0 0 6px; }
        .hifibots-v3-tab-summary p { color: #4b5563; font-size: 14px; margin: 0; max-width: 900px; }
        .hifibots-v3-tab-summary p.hifibots-v3-tab-links { font-size: 13px; margin-top: 8px; }
        .hifibots-v3-status { background: #fff; border: 1px solid #dcdcde; border-left: 4px solid #2271b1; margin: 16px 0; padding: 12px 16px; max-width: 900px; }
        .hifibots-v3-rag-events h2 { font-size: 16px; margin: 0 0 10px; }
        .hifibots-v3-rag-events dl { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 8px 16px; margin: 0 0 14px; }
        .hifibots-v3-rag-events dt { font-weight: 700; }
        .hifibots-v3-rag-events dd { margin: 0; overflow-wrap: anywhere; }
        .hifibots-v3-test-pill { border-radius: 999px; display: inline-block; font-size: 12px; font-weight: 700; line-height: 1; padding: 5px 9px; }
        .hifibots-v3-test-pill.is-ok { background: #ecfdf3; color: #067647; }
        .hifibots-v3-test-pill.is-error { background: #fef3f2; color: #b42318; }
        .hifibots-v3-test-pill.is-unknown { background: #f2f4f7; color: #344054; }
        .hifibots-v3-admin code { background: #f0f0f1; padding: 2px 5px; }
        @media (max-width: 782px) {
            .hifibots-v3-brand { align-items: flex-start; flex-direction: column; }
            .hifibots-v3-brand-byline { white-space: normal; }
        }
    ';
}

/**
 * Chatbot tab toggle JS, returned as a string for wp_add_inline_script().
 * Reveals the AI Agent Destination only when the offsite AI agent is enabled.
 * The field still submits its saved value while hidden, so toggling never
 * discards configuration. No-ops on tabs where the elements are absent.
 */
function hifibots_v3_admin_inline_js() {
    return '( function () {'
        . 'var cb = document.querySelector( \'input[type="checkbox"][name$="[offsite_enabled]"]\' );'
        . 'var rows = document.querySelectorAll( "tr.hifibots-aiagent-row" );'
        . 'if ( ! cb || ! rows.length ) { return; }'
        . 'function sync() { rows.forEach( function ( row ) { row.style.display = cb.checked ? "" : "none"; } ); }'
        . 'cb.addEventListener( "change", sync );'
        . 'sync();'
        . '} )();';
}

function hifibots_v3_load_textdomain() {
    // Translations for plugins hosted on WordPress.org are loaded automatically
    // since WordPress 4.6, so no explicit load_plugin_textdomain() call is needed.
}

add_action( 'admin_init', 'hifibots_v3_admin_init' );
add_action( 'admin_menu', 'hifibots_v3_add_admin_menu' );
add_action( 'admin_enqueue_scripts', 'hifibots_v3_admin_enqueue_assets' );

/**
 * Adds "Settings" and "Agents" quick links next to Activate/Deactivate on the
 * Plugins page — one to configure, one to see what the fleet actually does.
 */
function hifibots_v3_plugin_action_links( $links ) {
    $agents_link   = '<a href="' . esc_url( HIFIBOTS_V3_AGENTS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Agents', 'hifibots-ai-agents' ) . '</a>';
    $settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=hifibots-ai-agents' ) ) . '">' . esc_html__( 'Settings', 'hifibots-ai-agents' ) . '</a>';
    array_unshift( $links, $agents_link );
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( HIFIBOTS_V3_PLUGIN_FILE ), 'hifibots_v3_plugin_action_links' );

/**
 * Adds documentation links to the plugin's row on the Plugins page.
 */
function hifibots_v3_plugin_row_meta( $links, $file ) {
    if ( plugin_basename( HIFIBOTS_V3_PLUGIN_FILE ) !== $file ) {
        return $links;
    }
    $links[] = '<a href="' . esc_url( HIFIBOTS_V3_APP_BASE . '/how-it-works' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'How it works', 'hifibots-ai-agents' ) . '</a>';
    $links[] = '<a href="' . esc_url( HIFIBOTS_V3_AGENTS_URL . '/demos' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Agent demos', 'hifibots-ai-agents' ) . '</a>';
    return $links;
}
add_filter( 'plugin_row_meta', 'hifibots_v3_plugin_row_meta', 10, 2 );
add_action( 'plugins_loaded', 'hifibots_v3_load_textdomain' );

function hifibots_v3_admin_notices() {
    if (
        ! current_user_can( 'activate_plugins' )
        || (
            ( ! defined( 'HIFIBOTS_V3_LEGACY_CONFLICT_ACTIVE' ) || ! HIFIBOTS_V3_LEGACY_CONFLICT_ACTIVE )
            && ( ! defined( 'HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE' ) || ! HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE )
        )
    ) {
        return;
    }
    $messages = array();
    if ( defined( 'HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE' ) && HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE ) {
        $messages[] = __( 'HiFi-WP V3 detected an older publisher/Riverstep runtime. V3 will leave that runtime alone, but can still load chat if no old chat plugin is active.', 'hifibots-ai-agents' );
    }
    if ( defined( 'HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE' ) && HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE ) {
        $messages[] = __( 'HiFi-WP V3 detected an older chat/SSO runtime. Deactivate the old chat/SSO plugin before using the V3 onsite chatbot.', 'hifibots-ai-agents' );
    }
    if ( defined( 'HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE' ) && HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE ) {
        $messages[] = __( 'HiFi-WP V3 detected an older WordPressGPT SSO helper, but it is not blocking the V3 onsite chatbot.', 'hifibots-ai-agents' );
    }
    if ( empty( $messages ) ) {
        $messages[] = __( 'HiFi-WP V3 detected an older HiFi-WP runtime. Deactivate duplicate runtimes if frontend features do not appear.', 'hifibots-ai-agents' );
    }
    echo '<div class="notice notice-warning"><p>';
    echo esc_html( implode( ' ', $messages ) );
    echo '</p></div>';
}

add_action( 'admin_notices', 'hifibots_v3_admin_notices' );

/**
 * Verify the saved API key / Site ID against the HiFiBots backend (Test Connection
 * and lazy auto-check on the settings screen).
 *
 * Result is stored for the Connection status pill only — it does not lock, hide,
 * or disable any plugin settings or local code paths (WP.org serviceware pattern).
 * Cloud AI features simply cannot run without valid credentials; that enforcement
 * happens on HiFiBots servers when those services are invoked, not here.
 *
 * Stored status is only overwritten on success/failure — never cleared on a timer.
 *
 * @param int  $timeout           Request timeout in seconds.
 * @param bool $preserve_on_error When true, keep the last ok status on transport/HTTP failure.
 * @return string Result code: 'ok' | 'missing_key' | 'error'.
 */
function hifibots_v3_fetch_and_store_entitlements( $timeout = null, $preserve_on_error = false ) {
    if ( null === $timeout ) {
        $timeout = HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_MANUAL;
    }
    $options = hifibots_v3_get_options();
    $previous = isset( $options['entitlements'] ) && is_array( $options['entitlements'] )
        ? $options['entitlements']
        : array();

    if ( empty( $options['api_key'] ) ) {
        $options['entitlements'] = array(
            'status'     => 'error',
            'checked_at' => current_time( 'mysql', true ),
            'last_error' => 'missing_api_key',
            'data'       => array(),
        );
        update_option( HIFIBOTS_V3_OPTION_KEY, $options, false );
        return 'missing_key';
    }

    $headers = array(
        'X-HifiBots-Key' => $options['api_key'],
        'Accept'         => 'application/json',
    );
    if ( ! empty( $options['site_id'] ) ) {
        $headers['X-HifiBots-Site-ID'] = $options['site_id'];
    }

    $response = wp_remote_get(
        HIFIBOTS_V3_API_BASE . '/api/wordpress/plugin-entitlements',
        array(
            'timeout' => (int) $timeout,
            'headers' => $headers,
        )
    );

    if ( is_wp_error( $response ) ) {
        if ( $preserve_on_error && 'ok' === ( $previous['status'] ?? '' ) ) {
            return 'error';
        }
        $options['entitlements'] = array(
            'status'     => 'error',
            'checked_at' => current_time( 'mysql', true ),
            'last_error' => $response->get_error_message(),
            'data'       => array(),
        );
        update_option( HIFIBOTS_V3_OPTION_KEY, $options, false );
        return 'error';
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( 200 !== $code || ! is_array( $body ) ) {
        if ( $preserve_on_error && 'ok' === ( $previous['status'] ?? '' ) ) {
            return 'error';
        }
        $options['entitlements'] = array(
            'status'     => 'error',
            'checked_at' => current_time( 'mysql', true ),
            'last_error' => 'HTTP ' . (int) $code,
            'data'       => array(),
        );
        update_option( HIFIBOTS_V3_OPTION_KEY, $options, false );
        return 'error';
    }

    $options['entitlements'] = array(
        'status'     => 'ok',
        'checked_at' => current_time( 'mysql', true ),
        'last_error' => '',
        'data'       => $body,
    );
    update_option( HIFIBOTS_V3_OPTION_KEY, $options, false );
    return 'ok';
}

/**
 * Lazy auto-check: when an admin opens the settings screen with API key + Site ID
 * saved, quietly verify the connection at most once per TTL (transient-guarded).
 * Updates the Connection status pill only — does not lock local settings (Guideline 6).
 */
function hifibots_v3_maybe_auto_refresh_entitlements() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $options = hifibots_v3_get_options();
    if ( empty( $options['api_key'] ) || empty( $options['site_id'] ) ) {
        return;
    }
    if ( get_transient( HIFIBOTS_V3_ENTITLEMENT_CHECK_TRANSIENT ) ) {
        return;
    }
    // Mark BEFORE the call so a slow/failing backend can't trigger a refetch on
    // every reload within the window.
    set_transient( HIFIBOTS_V3_ENTITLEMENT_CHECK_TRANSIENT, 1, HIFIBOTS_V3_ENTITLEMENT_CHECK_TTL );
    hifibots_v3_fetch_and_store_entitlements( HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_AUTO, true );
}

function hifibots_v3_admin_refresh_entitlements() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage HiFi-WP settings.', 'hifibots-ai-agents' ) );
    }
    check_admin_referer( 'hifibots_v3_refresh_entitlements' );

    $result = hifibots_v3_fetch_and_store_entitlements( HIFIBOTS_V3_ENTITLEMENT_TIMEOUT_MANUAL );
    // A manual test counts as a fresh check — arm the throttle so the lazy
    // auto-check doesn't immediately fire again on the redirect.
    set_transient( HIFIBOTS_V3_ENTITLEMENT_CHECK_TRANSIENT, 1, HIFIBOTS_V3_ENTITLEMENT_CHECK_TTL );

    // $result is one of: ok | error | missing_key — pass it straight through.
    wp_safe_redirect( add_query_arg( array( 'page' => 'hifibots-ai-agents', 'tab' => 'connection', 'hifibots_entitlements' => $result ), admin_url( 'options-general.php' ) ) );
    exit;
}

add_action( 'admin_post_hifibots_v3_refresh_entitlements', 'hifibots_v3_admin_refresh_entitlements' );

function hifibots_v3_rag_event_policy() {
    $entitlements = hifibots_v3_entitlement_data();
    $data         = isset( $entitlements['data'] ) && is_array( $entitlements['data'] ) ? $entitlements['data'] : array();
    $policy       = isset( $data['event_policy'] ) && is_array( $data['event_policy'] ) ? $data['event_policy'] : array();
    return $policy;
}

function hifibots_v3_get_rag_event_status() {
    $status = get_option( HIFIBOTS_V3_EVENT_LAST_STATUS_KEY, array() );
    return is_array( $status ) ? $status : array();
}

function hifibots_v3_set_rag_event_status( $status ) {
    if ( ! is_array( $status ) ) {
        $status = array( 'message' => (string) $status );
    }
    $status['updated_at'] = gmdate( 'c' );
    update_option( HIFIBOTS_V3_EVENT_LAST_STATUS_KEY, $status, false );
}

function hifibots_v3_rag_events_enabled_cached() {
    $options = hifibots_v3_get_options();
    // Content sync to the HiFiBots indexing service runs whenever the site is
    // connected (API key + Site ID present). The external service decides what
    // it accepts; the plugin does not lock this behind any plan.
    if ( empty( $options['api_key'] ) || empty( $options['site_id'] ) ) {
        return false;
    }
    return true;
}

function hifibots_v3_watched_post_types() {
    $policy = hifibots_v3_rag_event_policy();
    if ( empty( $policy['watched_post_types'] ) || ! is_array( $policy['watched_post_types'] ) ) {
        return array();
    }
    return array_values( array_filter( array_map( 'sanitize_key', $policy['watched_post_types'] ) ) );
}

function hifibots_v3_selected_rag_taxonomy_filters() {
    $policy     = hifibots_v3_rag_event_policy();
    $taxonomies = isset( $policy['selected_taxonomies'] ) && is_array( $policy['selected_taxonomies'] )
        ? $policy['selected_taxonomies']
        : array();
    $filters    = array();

    foreach ( $taxonomies as $tax ) {
        if ( ! is_array( $tax ) ) {
            continue;
        }
        $slug = isset( $tax['taxonomy'] ) ? sanitize_key( $tax['taxonomy'] ) : '';
        if ( '' === $slug ) {
            continue;
        }
        $ids = array();
        foreach ( (array) ( $tax['terms'] ?? array() ) as $term ) {
            if ( is_array( $term ) && isset( $term['id'] ) ) {
                $id = (int) $term['id'];
            } else {
                $id = (int) $term;
            }
            if ( $id > 0 ) {
                $ids[] = $id;
            }
        }
        if ( ! empty( $ids ) ) {
            $filters[ $slug ] = array_values( array_unique( $ids ) );
        }
    }

    return $filters;
}

function hifibots_v3_post_matches_rag_taxonomy_scope( $post_id, $post_type ) {
    $filters = hifibots_v3_selected_rag_taxonomy_filters();
    if ( empty( $filters ) ) {
        return false;
    }

    $post_type = sanitize_key( $post_type );
    foreach ( $filters as $taxonomy => $wanted_ids ) {
        if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
            continue;
        }
        $assigned = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
        if ( is_wp_error( $assigned ) ) {
            continue;
        }
        if ( array_intersect( array_map( 'intval', (array) $assigned ), $wanted_ids ) ) {
            return true;
        }
    }

    return false;
}

function hifibots_v3_post_touches_watched_taxonomy( $post_type ) {
    $filters = hifibots_v3_selected_rag_taxonomy_filters();
    if ( empty( $filters ) ) {
        return false;
    }

    $post_type = sanitize_key( $post_type );
    foreach ( array_keys( $filters ) as $taxonomy ) {
        if ( taxonomy_exists( $taxonomy ) && is_object_in_taxonomy( $post_type, $taxonomy ) ) {
            return true;
        }
    }

    return false;
}

function hifibots_v3_is_ignored_event_post_type( $post_type ) {
    $ignored = array(
        'attachment',
        'revision',
        'nav_menu_item',
        'custom_css',
        'customize_changeset',
        'oembed_cache',
        'user_request',
        'wp_block',
        'wp_template',
        'wp_template_part',
        'wp_navigation',
        'wp_global_styles',
        'wp_font_family',
        'wp_font_face',
    );
    return in_array( $post_type, $ignored, true ) || 0 === strpos( $post_type, 'wp_' );
}

function hifibots_v3_should_queue_rag_post_event( $post_id, $post, $event_type = 'post_updated' ) {
    if ( ! hifibots_v3_rag_events_enabled_cached() ) {
        return false;
    }
    if ( ! $post || empty( $post->post_type ) ) {
        return false;
    }
    if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
        return false;
    }

    $post_type  = sanitize_key( $post->post_type );
    $event_type = sanitize_key( $event_type );
    if ( hifibots_v3_is_ignored_event_post_type( $post_type ) ) {
        return false;
    }

    $watched = hifibots_v3_watched_post_types();
    if ( in_array( $post_type, $watched, true ) ) {
        return true;
    }

    $taxonomy_filters = hifibots_v3_selected_rag_taxonomy_filters();
    if ( ! empty( $taxonomy_filters ) ) {
        if ( 'post_terms_updated' === $event_type && hifibots_v3_post_touches_watched_taxonomy( $post_type ) ) {
            return true;
        }
        if ( hifibots_v3_post_matches_rag_taxonomy_scope( $post_id, $post_type ) ) {
            return true;
        }
    }

    if ( ! empty( $watched ) ) {
        return false;
    }

    return true;
}

function hifibots_v3_collect_post_taxonomies( $post_id, $post_type ) {
    $taxonomies = get_object_taxonomies( $post_type );
    if ( empty( $taxonomies ) || ! is_array( $taxonomies ) ) {
        return array();
    }
    $result = array();
    foreach ( $taxonomies as $taxonomy ) {
        $term_ids = wp_get_object_terms(
            $post_id,
            $taxonomy,
            array( 'fields' => 'ids' )
        );
        if ( is_wp_error( $term_ids ) ) {
            continue;
        }
        $result[ $taxonomy ] = array_map( 'intval', (array) $term_ids );
    }
    return $result;
}

function hifibots_v3_queue_rag_post_event( $post_id, $event_type = 'post_updated', $post = null ) {
    $post_id = absint( $post_id );
    if ( ! $post_id ) {
        return;
    }
    if ( null === $post ) {
        $post = get_post( $post_id );
    }
    if ( ! hifibots_v3_should_queue_rag_post_event( $post_id, $post, $event_type ) ) {
        return;
    }

    $post_type = sanitize_key( $post->post_type );
    $event_key = $post_type . ':' . $post_id;
    $queue     = get_option( HIFIBOTS_V3_EVENT_QUEUE_KEY, array() );
    if ( ! is_array( $queue ) ) {
        $queue = array();
    }

    $queue[ $event_key ] = array(
        'event_key'  => $event_key,
        'event_type' => sanitize_key( $event_type ),
        'post_id'    => $post_id,
        'post_type'  => $post_type,
        'status'     => sanitize_key( $post->post_status ),
        'modified'   => get_post_modified_time( 'Y-m-d\TH:i:s', true, $post_id ),
        'taxonomies' => hifibots_v3_collect_post_taxonomies( $post_id, $post_type ),
        'queued_at'  => gmdate( 'c' ),
    );

    if ( count( $queue ) > 200 ) {
        $queue = array_slice( $queue, -200, null, true );
    }
    update_option( HIFIBOTS_V3_EVENT_QUEUE_KEY, $queue, false );
    hifibots_v3_set_rag_event_status(
        array(
            'state'            => 'queued',
            'message'          => __( 'Queued locally; waiting for the next chatbot update sync.', 'hifibots-ai-agents' ),
            'event_count'      => count( $queue ),
            'last_event_key'   => $event_key,
            'last_event_type'  => sanitize_key( $event_type ),
            'last_post_type'   => $post_type,
            'last_post_status' => sanitize_key( $post->post_status ),
        )
    );
    hifibots_v3_schedule_rag_event_flush( 60 );
}

function hifibots_v3_schedule_rag_event_flush( $delay = 60 ) {
    $existing = wp_next_scheduled( HIFIBOTS_V3_EVENT_FLUSH_HOOK );
    if ( $existing ) {
        update_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY, (int) $existing, false );
        return;
    }

    $due       = time() + max( 15, absint( $delay ) );
    $scheduled = wp_schedule_single_event( $due, HIFIBOTS_V3_EVENT_FLUSH_HOOK );
    update_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY, (int) $due, false );

    if ( false === $scheduled ) {
        hifibots_v3_set_rag_event_status(
            array(
                'state'   => 'schedule_failed',
                'message' => __( 'WordPress could not schedule the chatbot update sync.', 'hifibots-ai-agents' ),
            )
        );
    }
}

function hifibots_v3_capture_save_post_event( $post_id, $post, $update ) {
    hifibots_v3_queue_rag_post_event( $post_id, $update ? 'post_updated' : 'post_created', $post );
}

function hifibots_v3_capture_transition_event( $new_status, $old_status, $post ) {
    if ( ! $post || $new_status === $old_status ) {
        return;
    }
    hifibots_v3_queue_rag_post_event( $post->ID, 'transition_post_status', $post );
}

function hifibots_v3_capture_trashed_post_event( $post_id ) {
    $post = get_post( $post_id );
    hifibots_v3_queue_rag_post_event( $post_id, 'post_trashed', $post );
}

function hifibots_v3_capture_deleted_post_event( $post_id, $post = null ) {
    if ( null === $post ) {
        $post = get_post( $post_id );
    }
    hifibots_v3_queue_rag_post_event( $post_id, 'post_deleted', $post );
}

function hifibots_v3_capture_set_object_terms_event( $object_id ) {
    $post = get_post( $object_id );
    if ( $post ) {
        hifibots_v3_queue_rag_post_event( $object_id, 'post_terms_updated', $post );
    }
}

function hifibots_v3_capture_acf_save_post_event( $post_id ) {
    if ( ! is_numeric( $post_id ) ) {
        return;
    }
    $post = get_post( absint( $post_id ) );
    if ( $post ) {
        hifibots_v3_queue_rag_post_event( $post->ID, 'acf_post_updated', $post );
    }
}

function hifibots_v3_flush_rag_events() {
    $queue = get_option( HIFIBOTS_V3_EVENT_QUEUE_KEY, array() );
    if ( empty( $queue ) || ! is_array( $queue ) ) {
        delete_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY );
        hifibots_v3_set_rag_event_status(
            array(
                'state'       => 'empty',
                'message'     => __( 'No pending chatbot updates to send.', 'hifibots-ai-agents' ),
                'event_count' => 0,
            )
        );
        return;
    }

    if ( ! hifibots_v3_rag_events_enabled_cached() ) {
        delete_option( HIFIBOTS_V3_EVENT_QUEUE_KEY );
        delete_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY );
        hifibots_v3_set_rag_event_status(
            array(
                'state'       => 'cleared_disabled',
                'message'     => __( 'Pending chatbot updates were cleared because cached entitlement or plugin settings do not allow sync.', 'hifibots-ai-agents' ),
                'event_count' => count( $queue ),
            )
        );
        return;
    }

    $options = hifibots_v3_get_options();
    $events  = array_values( $queue );
    $payload = array(
        'site_id'        => $options['site_id'],
        'plugin_version' => HIFIBOTS_V3_VERSION,
        'events'         => $events,
    );

    $response = wp_remote_post(
        HIFIBOTS_V3_API_BASE . '/api/wordpress/rag-events',
        array(
            'timeout' => 5,
            'headers' => array(
                'X-HifiBots-Key'     => $options['api_key'],
                'X-HifiBots-Site-ID' => $options['site_id'],
                'Content-Type'       => 'application/json',
                'Accept'             => 'application/json',
            ),
            'body'    => wp_json_encode( $payload ),
        )
    );

    if ( is_wp_error( $response ) ) {
        hifibots_v3_set_rag_event_status(
            array(
                'state'       => 'transport_error',
                'message'     => $response->get_error_message(),
                'event_count' => count( $queue ),
            )
        );
        hifibots_v3_schedule_rag_event_flush( 300 );
        return;
    }

    $code          = (int) wp_remote_retrieve_response_code( $response );
    $response_body = json_decode( wp_remote_retrieve_body( $response ), true );
    $response_data = is_array( $response_body ) ? $response_body : array();
    if ( $code >= 200 && $code < 300 ) {
        delete_option( HIFIBOTS_V3_EVENT_QUEUE_KEY );
        delete_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY );
        hifibots_v3_set_rag_event_status(
            array(
                'state'            => 'sent',
                'message'          => __( 'Chatbot updates sent to the HiFiBots backend.', 'hifibots-ai-agents' ),
                'http_code'        => $code,
                'event_count'      => count( $queue ),
                'accepted'         => $response_data['accepted'] ?? null,
                'ignored'          => $response_data['ignored'] ?? null,
                'backend_queued'   => $response_data['queued'] ?? null,
                'backend_reason'   => $response_data['reason'] ?? '',
                'backend_request'  => isset( $response_data['request']['request_id'] ) ? $response_data['request']['request_id'] : '',
                'plugin_version'   => HIFIBOTS_V3_VERSION,
            )
        );
        return;
    }

    if ( in_array( $code, array( 401, 402, 403, 404 ), true ) ) {
        delete_option( HIFIBOTS_V3_EVENT_QUEUE_KEY );
        delete_option( HIFIBOTS_V3_EVENT_FLUSH_DUE_KEY );
        hifibots_v3_set_rag_event_status(
            array(
                'state'          => 'blocked',
                'message'        => __( 'The backend rejected the chatbot update batch and the local queue was cleared.', 'hifibots-ai-agents' ),
                'http_code'      => $code,
                'event_count'    => count( $queue ),
                'backend_reason' => $response_data['reason'] ?? '',
            )
        );
        return;
    }

    hifibots_v3_set_rag_event_status(
        array(
            'state'          => 'retrying',
            'message'        => __( 'The backend did not accept the chatbot update batch yet; HiFi-WP will retry.', 'hifibots-ai-agents' ),
            'http_code'      => $code,
            'event_count'    => count( $queue ),
            'backend_reason' => $response_data['reason'] ?? '',
        )
    );
    hifibots_v3_schedule_rag_event_flush( 300 );
}

function hifibots_v3_admin_flush_rag_events_now() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage HiFi-WP settings.', 'hifibots-ai-agents' ) );
    }
    check_admin_referer( 'hifibots_v3_flush_rag_events' );
    hifibots_v3_flush_rag_events();
    wp_safe_redirect( add_query_arg( array( 'page' => 'hifibots-ai-agents', 'tab' => 'chat', 'hifibots_rag_flush' => '1' ), admin_url( 'options-general.php' ) ) );
    exit;
}

add_action( 'admin_post_hifibots_v3_flush_rag_events', 'hifibots_v3_admin_flush_rag_events_now' );

add_action( 'save_post', 'hifibots_v3_capture_save_post_event', 20, 3 );
add_action( 'transition_post_status', 'hifibots_v3_capture_transition_event', 20, 3 );
add_action( 'trashed_post', 'hifibots_v3_capture_trashed_post_event', 20, 1 );
add_action( 'before_delete_post', 'hifibots_v3_capture_deleted_post_event', 20, 2 );
add_action( 'deleted_post', 'hifibots_v3_capture_deleted_post_event', 20, 2 );
add_action( 'set_object_terms', 'hifibots_v3_capture_set_object_terms_event', 20, 1 );
add_action( 'acf/save_post', 'hifibots_v3_capture_acf_save_post_event', 20, 1 );
add_action( HIFIBOTS_V3_EVENT_FLUSH_HOOK, 'hifibots_v3_flush_rag_events' );

function hifibots_v3_entitlement_data() {
    $entitlements = hifibots_v3_get_option( 'entitlements', array() );
    return is_array( $entitlements ) ? $entitlements : array();
}

function hifibots_v3_feature_available( $feature ) {
    // All plugin features are always available locally. Features that rely on
    // the HiFiBots external service simply require a working account + API key
    // to function; entitlement is enforced server-side by that service, never
    // by locking or disabling controls inside this plugin.
    unset( $feature );
    return true;
}

function hifibots_v3_disabled_attr_for_feature( $feature ) {
    // No control is ever disabled by the plugin. Retained so existing render
    // helpers can pass a feature hint without changing every call site.
    unset( $feature );
    return '';
}

function hifibots_v3_disabled_note( $feature ) {
    // No plan/subscription notes are rendered; nothing is locked locally.
    unset( $feature );
}

function hifibots_v3_admin_tabs() {
    return array(
        'connection' => __( 'Connection Settings', 'hifibots-ai-agents' ),
        'publisher'  => __( 'Custom Post Type Plugin', 'hifibots-ai-agents' ),
        'editor'     => __( 'Riverstep Inline Editor', 'hifibots-ai-agents' ),
        'chat'       => __( 'Chatbot & AI Agent', 'hifibots-ai-agents' ),
    );
}

function hifibots_v3_current_admin_tab() {
    $tabs = hifibots_v3_admin_tabs();
    // Read-only tab selector for rendering the active settings tab; no state is
    // changed here, so a nonce is not required.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
    return isset( $tabs[ $tab ] ) ? $tab : 'connection';
}

function hifibots_v3_render_tabs( $active ) {
    echo '<nav class="nav-tab-wrapper hifibots-v3-tabs">';
    foreach ( hifibots_v3_admin_tabs() as $tab => $label ) {
        $class = $active === $tab ? ' nav-tab-active' : '';
        $url   = add_query_arg( array( 'page' => 'hifibots-ai-agents', 'tab' => $tab ), admin_url( 'options-general.php' ) );
        echo '<a class="nav-tab' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
    }
    echo '</nav>';
}

function hifibots_v3_admin_tab_summaries() {
    $agents = HIFIBOTS_V3_AGENTS_URL;

    return array(
        'connection' => array(
            'title' => __( 'Connect once, then let the backend enforce access.', 'hifibots-ai-agents' ),
            'body'  => __( 'Use the HiFiBots API key to identify the user/account and the Site ID to identify this WordPress site in the backend. One connection unlocks the whole agent fleet — publishing, content structure, inline editing, the chatbot, SEO, and monetization.', 'hifibots-ai-agents' ),
            'links' => array(
                array( 'label' => __( 'Browse the agent catalog', 'hifibots-ai-agents' ), 'url' => $agents ),
                array( 'label' => __( 'Watch the agents work', 'hifibots-ai-agents' ), 'url' => $agents . '/demos' ),
            ),
        ),
        'publisher' => array(
            'title' => __( 'How new content types get created on your site.', 'hifibots-ai-agents' ),
            'body'  => __( 'When the assistant needs a new content type (WordPress calls these "custom post types"), it builds one for you automatically. Just tell it which plugin you use to manage post types so it sets them up the right way. The CPT & ACF Creator agent does this from a plain-English description — no field-builder dashboard required.', 'hifibots-ai-agents' ),
            'links' => array(
                array( 'label' => __( 'CPT & ACF Creator agent', 'hifibots-ai-agents' ), 'url' => $agents . '/content-planning-and-structure/integrated_cpt_acf_creator' ),
                array( 'label' => __( 'Quick Poster agent', 'hifibots-ai-agents' ), 'url' => $agents . '/content-creation-and-editing/quick_poster_agent' ),
            ),
        ),
        'editor' => array(
            'title' => __( 'Riverstep inline editing.', 'hifibots-ai-agents' ),
            'body'  => __( 'Enable the frontend editing layer for trusted logged-in roles while backend editor permissions remain enforced by HiFiBots. Select any block on a live page, say what to change, and the Inline Editor agent rewrites it in place without breaking your layout.', 'hifibots-ai-agents' ),
            'links' => array(
                array( 'label' => __( 'Inline Editor agent', 'hifibots-ai-agents' ), 'url' => $agents . '/content-creation-and-editing/riverstep_inline_editor' ),
                array( 'label' => __( 'Brand Voice agent', 'hifibots-ai-agents' ), 'url' => $agents . '/content-planning-and-structure/brand_voice_agent' ),
            ),
        ),
        'chat' => array(
            'title' => __( 'Onsite chatbot and AI agent.', 'hifibots-ai-agents' ),
            'body'  => __( 'Enable either or both. The chatbot adds a bubble on your pages. The AI agent sends visitors to your hosted app via the [hifibots_chat] shortcode — set a destination path like /ai-assistant when the AI agent is on. Answers come from your own indexed content, and conversations can hand off to a live human.', 'hifibots-ai-agents' ),
            'links' => array(
                array( 'label' => __( 'Chatbot & Live Assistant agent', 'hifibots-ai-agents' ), 'url' => $agents . '/rag-chatbots/wordpress_rag_chatbot' ),
                array( 'label' => __( 'CTA, Affiliates & Monetization agent', 'hifibots-ai-agents' ), 'url' => $agents . '/content-monetization/cta_affiliates_and_monetization_agent' ),
            ),
        ),
    );
}

function hifibots_v3_render_admin_header() {
    echo '<div class="hifibots-v3-brand">';
    echo '<div>';
    echo '<h1>' . esc_html__( 'HiFiBots AI Agents', 'hifibots-ai-agents' ) . '</h1>';
    echo '<p>' . esc_html__( 'A fleet of specialist agents for WordPress: publish content, build your content structure, edit pages in place, answer visitors from your own site, and route your affiliate links.', 'hifibots-ai-agents' ) . '</p>';
    echo '<p class="hifibots-v3-brand-links">';
    printf(
        '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
        esc_url( HIFIBOTS_V3_AGENTS_URL ),
        esc_html__( 'Meet the agents', 'hifibots-ai-agents' )
    );
    echo ' &middot; ';
    printf(
        '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
        esc_url( HIFIBOTS_V3_APP_BASE . '/how-it-works' ),
        esc_html__( 'How it works', 'hifibots-ai-agents' )
    );
    echo ' &middot; ';
    printf(
        '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
        esc_url( HIFIBOTS_V3_APP_BASE . '/pricing-plans' ),
        esc_html__( 'Plans', 'hifibots-ai-agents' )
    );
    echo '</p>';
    echo '</div>';
    echo '<div class="hifibots-v3-brand-byline">' . esc_html__( 'Augmentable LLC', 'hifibots-ai-agents' ) . '</div>';
    echo '</div>';
}

function hifibots_v3_render_tab_summary( $tab ) {
    $summaries = hifibots_v3_admin_tab_summaries();
    if ( empty( $summaries[ $tab ] ) ) {
        return;
    }
    echo '<div class="hifibots-v3-tab-summary">';
    echo '<h2>' . esc_html( $summaries[ $tab ]['title'] ) . '</h2>';
    echo '<p>' . esc_html( $summaries[ $tab ]['body'] ) . '</p>';
    if ( ! empty( $summaries[ $tab ]['links'] ) ) {
        echo '<p class="hifibots-v3-tab-links">';
        $first = true;
        foreach ( $summaries[ $tab ]['links'] as $link ) {
            if ( ! $first ) {
                echo ' &middot; ';
            }
            $first = false;
            printf(
                '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
                esc_url( $link['url'] ),
                esc_html( $link['label'] )
            );
        }
        echo '</p>';
    }
    echo '</div>';
}

function hifibots_v3_render_text_field( $key, $label, $description = '', $type = 'text', $feature = '', $row_class = '' ) {
    $value    = hifibots_v3_get_option( $key, '' );
    $disabled = $feature ? hifibots_v3_disabled_attr_for_feature( $feature ) : '';
    // Stop browser password managers from autofilling these settings with the
    // site's WordPress login credentials: 'new-password' on the API key field
    // (a type=password input) and 'off' on the plain text fields. Without this,
    // browsers drop the saved WP password into the key field and the WP username
    // into the preceding text field, which would overwrite real values on save.
    $autocomplete = ( 'password' === $type ) ? 'new-password' : 'off';
    echo '<tr' . ( $row_class ? ' class="' . esc_attr( $row_class ) . '"' : '' ) . '>';
    echo '<th scope="row"><label for="hifibots_v3_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
    echo '<td>';
    echo '<input id="hifibots_v3_' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" class="regular-text" autocomplete="' . esc_attr( $autocomplete ) . '" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . esc_attr( $disabled ) . ' />';
    if ( $description ) {
        echo '<p class="description">' . esc_html( $description ) . '</p>';
    }
    if ( $feature ) {
        hifibots_v3_disabled_note( $feature );
    }
    echo '</td>';
    echo '</tr>';
}

function hifibots_v3_render_checkbox_field( $key, $label, $description = '', $feature = '', $row_class = '', $inline_label = null ) {
    $value    = hifibots_v3_get_option( $key, '0' );
    $disabled = $feature ? hifibots_v3_disabled_attr_for_feature( $feature ) : '';
    $inline   = null === $inline_label ? $label : $inline_label;
    echo '<tr' . ( $row_class ? ' class="' . esc_attr( $row_class ) . '"' : '' ) . '>';
    echo '<th scope="row">' . esc_html( $label ) . '</th>';
    echo '<td>';
    if ( '' === $disabled ) {
        echo '<input type="hidden" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[' . esc_attr( $key ) . ']" value="0" />';
    }
    echo '<label><input type="checkbox" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[' . esc_attr( $key ) . ']" value="1" ' . checked( '1', (string) $value, false ) . esc_attr( $disabled ) . ' />';
    if ( '' !== $inline ) {
        echo ' ' . esc_html( $inline );
    }
    echo '</label>';
    if ( $description ) {
        echo '<p class="description">' . esc_html( $description ) . '</p>';
    }
    if ( $feature ) {
        hifibots_v3_disabled_note( $feature );
    }
    echo '</td>';
    echo '</tr>';
}

function hifibots_v3_render_select_field( $key, $label, $choices, $description = '', $feature = '', $row_class = '' ) {
    $value    = hifibots_v3_get_option( $key, '' );
    $disabled = $feature ? hifibots_v3_disabled_attr_for_feature( $feature ) : '';
    echo '<tr' . ( $row_class ? ' class="' . esc_attr( $row_class ) . '"' : '' ) . '>';
    echo '<th scope="row"><label for="hifibots_v3_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
    echo '<td>';
    echo '<select id="hifibots_v3_' . esc_attr( $key ) . '" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[' . esc_attr( $key ) . ']"' . esc_attr( $disabled ) . '>';
    foreach ( $choices as $choice_value => $choice_label ) {
        echo '<option value="' . esc_attr( $choice_value ) . '" ' . selected( $value, $choice_value, false ) . '>' . esc_html( $choice_label ) . '</option>';
    }
    echo '</select>';
    if ( $description ) {
        echo '<p class="description">' . esc_html( $description ) . '</p>';
    }
    if ( $feature ) {
        hifibots_v3_disabled_note( $feature );
    }
    echo '</td>';
    echo '</tr>';
}

function hifibots_v3_render_textarea_field( $key, $label, $description = '', $feature = '', $row_class = '' ) {
    $value    = hifibots_v3_get_option( $key, '' );
    $disabled = $feature ? hifibots_v3_disabled_attr_for_feature( $feature ) : '';
    echo '<tr' . ( $row_class ? ' class="' . esc_attr( $row_class ) . '"' : '' ) . '>';
    echo '<th scope="row"><label for="hifibots_v3_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th>';
    echo '<td>';
    echo '<textarea id="hifibots_v3_' . esc_attr( $key ) . '" rows="4" class="large-text code" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[' . esc_attr( $key ) . ']"' . esc_attr( $disabled ) . '>' . esc_textarea( $value ) . '</textarea>';
    if ( $description ) {
        echo '<p class="description">' . esc_html( $description ) . '</p>';
    }
    if ( $feature ) {
        hifibots_v3_disabled_note( $feature );
    }
    echo '</td>';
    echo '</tr>';
}

function hifibots_v3_render_roles_field() {
    $disabled       = hifibots_v3_disabled_attr_for_feature( 'editor' );
    $selected_roles = (array) hifibots_v3_get_option( 'editor_roles', array( 'administrator', 'editor' ) );
    $roles          = wp_roles()->get_names();

    echo '<tr>';
    echo '<th scope="row">' . esc_html__( 'Allowed User Roles', 'hifibots-ai-agents' ) . '</th>';
    echo '<td>';
    foreach ( $roles as $role_key => $role_name ) {
        echo '<label><input type="checkbox" name="' . esc_attr( HIFIBOTS_V3_OPTION_KEY ) . '[editor_roles][]" value="' . esc_attr( $role_key ) . '" ' . checked( in_array( $role_key, $selected_roles, true ), true, false ) . esc_attr( $disabled ) . ' /> ' . esc_html( $role_name ) . '</label><br />';
    }
    echo '<p class="description">' . esc_html__( 'Roles that can use the Riverstep inline editor on the frontend.', 'hifibots-ai-agents' ) . '</p>';
    hifibots_v3_disabled_note( 'editor' );
    echo '</td>';
    echo '</tr>';
}

function hifibots_v3_render_connection_status() {
    $options      = hifibots_v3_get_options();
    $entitlements = hifibots_v3_entitlement_data();
    $status       = $entitlements['status'] ?? 'unknown';
    $checked_at   = $entitlements['checked_at'] ?? '';
    $last_error   = $entitlements['last_error'] ?? '';
    $data         = isset( $entitlements['data'] ) && is_array( $entitlements['data'] ) ? $entitlements['data'] : array();
    $plan         = isset( $data['plan'] ) && is_array( $data['plan'] ) ? $data['plan'] : array();

    if ( 'ok' === $status ) {
        $status_label = __( 'Connected', 'hifibots-ai-agents' );
        $status_class = 'is-ok';
    } elseif ( 'error' === $status ) {
        $status_label = __( 'Failed', 'hifibots-ai-agents' );
        $status_class = 'is-error';
    } else {
        $status_label = __( 'Not tested yet', 'hifibots-ai-agents' );
        $status_class = 'is-unknown';
    }

    echo '<div class="hifibots-v3-status">';
    echo '<p><strong>' . esc_html__( 'Connection', 'hifibots-ai-agents' ) . ':</strong> ';
    echo empty( $options['api_key'] ) ? esc_html__( 'API key missing', 'hifibots-ai-agents' ) : esc_html__( 'API key configured', 'hifibots-ai-agents' );
    echo '</p>';
    echo '<p><strong>' . esc_html__( 'Site Context', 'hifibots-ai-agents' ) . ':</strong> ';
    echo empty( $options['site_id'] )
        ? esc_html__( 'Site ID missing. Required for the chatbot, AI agent, content indexing, and backend site configuration.', 'hifibots-ai-agents' )
        : esc_html__( 'Site ID configured. This plugin is tied to a backend WordPress site record.', 'hifibots-ai-agents' );
    echo '</p>';
    echo '<p><strong>' . esc_html__( 'Test Result', 'hifibots-ai-agents' ) . ':</strong> ';
    echo '<span class="hifibots-v3-test-pill ' . esc_attr( $status_class ) . '">' . esc_html( $status_label ) . '</span>';
    if ( $checked_at ) {
        /* translators: %s: a dynamic value inserted at runtime */
        echo ' ' . esc_html( sprintf( __( '(checked %s UTC)', 'hifibots-ai-agents' ), $checked_at ) );
    }
    if ( $last_error ) {
        echo ' - ' . esc_html( $last_error );
    }
    echo '</p>';
    if ( ! empty( $plan ) ) {
        $plan_name = $plan['name'] ?? $plan['plan_id'] ?? '';
        if ( $plan_name ) {
            echo '<p><strong>' . esc_html__( 'Account', 'hifibots-ai-agents' ) . ':</strong> ' . esc_html( $plan_name ) . '</p>';
        }
    }
    $refresh_url = wp_nonce_url(
        add_query_arg( array( 'action' => 'hifibots_v3_refresh_entitlements' ), admin_url( 'admin-post.php' ) ),
        'hifibots_v3_refresh_entitlements'
    );
    echo '<p><a class="button button-secondary" href="' . esc_url( $refresh_url ) . '">' . esc_html__( 'Test Connection', 'hifibots-ai-agents' ) . '</a></p>';
    echo '<p class="description">' . esc_html__( 'After you save your API key and Site ID, the connection is checked automatically and re-checked periodically — you do not have to click anything to start using the plugin. Use Test Connection to re-check right now.', 'hifibots-ai-agents' ) . '</p>';
    echo '<p class="description">';
    echo esc_html__( 'This plugin sends data to HiFi-WP services when features are enabled.', 'hifibots-ai-agents' );
    echo ' <a href="https://wp.hifibots.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy policy', 'hifibots-ai-agents' ) . '</a>';
    echo ' · ';
    echo '<a href="https://wp.hifibots.com/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of service', 'hifibots-ai-agents' ) . '</a>';
    echo '</p>';
    echo '</div>';
}

function hifibots_v3_render_settings_for_tab( $tab ) {
    echo '<table class="form-table" role="presentation">';

    if ( 'connection' === $tab ) {
        hifibots_v3_render_text_field( 'api_key', __( 'HiFi-WP API Key', 'hifibots-ai-agents' ), __( 'User-level API key from wp.hifibots.com (begins with hifi_). Authenticates backend calls for your HiFi-WP account.', 'hifibots-ai-agents' ), 'password' );
        hifibots_v3_render_text_field( 'site_id', __( 'Site ID', 'hifibots-ai-agents' ), __( 'Required WordPress site identifier from your HiFi-WP dashboard. Used for the chatbot, AI agent, content indexing, and site configuration.', 'hifibots-ai-agents' ) );
        hifibots_v3_render_checkbox_field(
            'click_tracking_enabled',
            __( 'Outbound Click Analytics', 'hifibots-ai-agents' ),
            __( 'Optional and OFF by default. When enabled, anonymous clicks on outbound monetization links are sent to HiFi-WP so you can see link performance. Only your public Site ID is sent — never your API key. Leave this off if you do not want any visitor click data sent.', 'hifibots-ai-agents' ),
            '',
            '',
            __( 'Enable outbound click analytics (sends anonymous click data to HiFi-WP)', 'hifibots-ai-agents' )
        );
        echo '<tr><th scope="row">' . esc_html__( 'AI Agent Shortcode', 'hifibots-ai-agents' ) . '</th><td><code>[hifibots_chat]</code><p class="description">' . esc_html__( 'Paste into any page to add an AI agent launcher button.', 'hifibots-ai-agents' ) . '</p></td></tr>';
        echo '<tr><th scope="row">' . esc_html__( 'Health Check URL', 'hifibots-ai-agents' ) . '</th><td><code>' . esc_html( home_url( '/wp-json/hifi-wp/v1/ping' ) ) . '</code><p class="description">' . esc_html__( 'Lets the HiFiBots backend confirm it can reach this site.', 'hifibots-ai-agents' ) . '</p></td></tr>';
    } elseif ( 'publisher' === $tab ) {
        hifibots_v3_render_select_field(
            'cpt_creation_mode',
            __( 'Which plugin do you use to create post types?', 'hifibots-ai-agents' ),
            array(
                'acf' => __( 'ACF (Pro / Free)', 'hifibots-ai-agents' ),
            ),
            __( 'The assistant uses ACF (Advanced Custom Fields) whenever it needs to add a new content type to your site.', 'hifibots-ai-agents' ),
            'cpt_acf'
        );
    } elseif ( 'editor' === $tab ) {
        hifibots_v3_render_checkbox_field( 'editor_enabled', __( 'Enable Riverstep Editor', 'hifibots-ai-agents' ), __( 'Loads the inline editor for allowed logged-in users.', 'hifibots-ai-agents' ), 'editor' );
        hifibots_v3_render_roles_field();
    } elseif ( 'chat' === $tab ) {
        // Both modes up top so the choice is obvious; the AI agent destination
        // appears right under its toggle. Page context + instant content sync
        // are always-on built-in behaviour, so they are not exposed as options.
        hifibots_v3_render_checkbox_field( 'floating_enabled', __( 'Enable Onsite Chatbot', 'hifibots-ai-agents' ), __( 'Shows a chatbot bubble on your public pages. Requires your API key and Site ID.', 'hifibots-ai-agents' ), 'floating_widget', '', '' );
        hifibots_v3_render_checkbox_field( 'offsite_enabled', __( 'Enable Offsite Chatbot / AI Agent', 'hifibots-ai-agents' ), __( 'Adds the [hifibots_chat] shortcode launcher that sends visitors to your hosted AI agent. Can run alongside the onsite chatbot.', 'hifibots-ai-agents' ), '', '', '' );
        hifibots_v3_render_text_field( 'chat_url', __( 'AI Agent Destination', 'hifibots-ai-agents' ), __( 'App path or URL where the hosted AI agent opens, e.g. /ai-assistant.', 'hifibots-ai-agents' ), 'text', '', 'hifibots-aiagent-row' );

        hifibots_v3_render_select_field(
            'floating_position',
            __( 'Chatbot Position', 'hifibots-ai-agents' ),
            array(
                'bottom-right' => __( 'Bottom Right', 'hifibots-ai-agents' ),
                'bottom-left'  => __( 'Bottom Left', 'hifibots-ai-agents' ),
            ),
            '',
            'floating_widget'
        );
        hifibots_v3_render_text_field( 'floating_accent', __( 'Chatbot Accent Color', 'hifibots-ai-agents' ), __( 'Hex color for the chatbot bubble and panel header.', 'hifibots-ai-agents' ), 'text', 'floating_widget' );
        hifibots_v3_render_text_field( 'floating_title', __( 'Chatbot Panel Title', 'hifibots-ai-agents' ), '', 'text', 'floating_widget' );
        hifibots_v3_render_text_field( 'floating_greeting', __( 'Chatbot Greeting', 'hifibots-ai-agents' ), __( 'Leave blank to disable the greeting.', 'hifibots-ai-agents' ), 'text', 'floating_widget' );
        hifibots_v3_render_text_field( 'floating_greeting_delay_sec', __( 'Greeting Delay (seconds)', 'hifibots-ai-agents' ), __( '0 disables automatic greeting display.', 'hifibots-ai-agents' ), 'number', 'floating_widget' );
        hifibots_v3_render_checkbox_field( 'floating_hide_for_admins', __( 'Hide Chatbot for Admins', 'hifibots-ai-agents' ), '', 'floating_widget', '', '' );
        hifibots_v3_render_textarea_field( 'floating_hide_on_paths', __( 'Hide Chatbot on URL Paths', 'hifibots-ai-agents' ), __( 'One path prefix per line, such as /checkout or /cart.', 'hifibots-ai-agents' ), 'floating_widget' );
    }

    echo '</table>';
}

/**
 * Map a taxonomy slug to a human-friendly label for the chatbot panel.
 * Prefers the taxonomy's registered plural label (e.g. "Categories", "Tags"),
 * with sensible names for the WordPress core slugs as a fallback.
 */
function hifibots_v3_resolve_rag_term_label( $taxonomy, $term ) {
    $taxonomy = sanitize_key( $taxonomy );
    if ( is_array( $term ) ) {
        if ( ! empty( $term['name'] ) ) {
            return (string) $term['name'];
        }
        $term_id = isset( $term['id'] ) ? (int) $term['id'] : 0;
    } else {
        $term_id = (int) $term;
    }

    if ( $term_id > 0 && taxonomy_exists( $taxonomy ) ) {
        $resolved = get_term( $term_id, $taxonomy );
        if ( $resolved && ! is_wp_error( $resolved ) && ! empty( $resolved->name ) ) {
            return (string) $resolved->name;
        }
        return '#' . $term_id;
    }

    return '';
}

function hifibots_v3_format_selected_taxonomy_scope_lines( $taxonomies ) {
    if ( empty( $taxonomies ) || ! is_array( $taxonomies ) ) {
        return array();
    }

    $lines = array();
    foreach ( $taxonomies as $tax ) {
        if ( is_array( $tax ) ) {
            $slug  = isset( $tax['taxonomy'] ) ? sanitize_key( $tax['taxonomy'] ) : '';
            $terms = isset( $tax['terms'] ) && is_array( $tax['terms'] ) ? $tax['terms'] : array();
        } else {
            $slug  = sanitize_key( (string) $tax );
            $terms = array();
        }
        if ( '' === $slug ) {
            continue;
        }

        $labels = array();
        foreach ( $terms as $term ) {
            $label = hifibots_v3_resolve_rag_term_label( $slug, $term );
            if ( '' !== $label ) {
                $labels[] = $label;
            }
        }
        $labels = array_values( array_unique( $labels ) );
        $label  = hifibots_v3_friendly_taxonomy_label( $slug );
        if ( ! empty( $labels ) ) {
            $lines[] = sprintf( '%s: %s', $label, implode( ', ', $labels ) );
        } elseif ( ! empty( $terms ) ) {
            $lines[] = sprintf( '%s (%d)', $label, count( $terms ) );
        } else {
            $lines[] = $label;
        }
    }

    return $lines;
}

function hifibots_v3_friendly_taxonomy_label( $slug ) {
    $slug = (string) $slug;
    if ( function_exists( 'get_taxonomy' ) ) {
        $taxonomy = get_taxonomy( $slug );
        if ( $taxonomy && isset( $taxonomy->labels->name ) && '' !== $taxonomy->labels->name ) {
            return $taxonomy->labels->name;
        }
    }
    $known = array(
        'category'    => __( 'Categories', 'hifibots-ai-agents' ),
        'post_tag'    => __( 'Tags', 'hifibots-ai-agents' ),
        'post_format' => __( 'Formats', 'hifibots-ai-agents' ),
    );
    return isset( $known[ $slug ] ) ? $known[ $slug ] : $slug;
}

function hifibots_v3_render_rag_event_diagnostics() {
    $queue       = get_option( HIFIBOTS_V3_EVENT_QUEUE_KEY, array() );
    $queue_count = is_array( $queue ) ? count( $queue ) : 0;
    $enabled     = hifibots_v3_rag_events_enabled_cached();
    $watched     = hifibots_v3_watched_post_types();
    $policy      = hifibots_v3_rag_event_policy();
    $taxonomies  = isset( $policy['selected_taxonomies'] ) && is_array( $policy['selected_taxonomies'] ) ? $policy['selected_taxonomies'] : array();

    // Read-only summary of what the backend has approved for indexing on this
    // site — the result of the cached entitlement/scope check, not full diags.
    echo '<div class="hifibots-v3-status hifibots-v3-rag-events">';
    echo '<h2>' . esc_html__( 'What the chatbot learns from', 'hifibots-ai-agents' ) . '</h2>';
    echo '<dl>';
    echo '<dt>' . esc_html__( 'Instant Chatbot Updates', 'hifibots-ai-agents' ) . '</dt><dd>' . esc_html( $enabled ? __( 'On', 'hifibots-ai-agents' ) : __( 'Off', 'hifibots-ai-agents' ) ) . '</dd>';
    echo '<dt>' . esc_html__( 'Post Types', 'hifibots-ai-agents' ) . '</dt><dd><code>' . esc_html( ! empty( $watched ) ? implode( ', ', $watched ) : __( 'all allowed post types', 'hifibots-ai-agents' ) ) . '</code></dd>';
    $tax_lines = hifibots_v3_format_selected_taxonomy_scope_lines( $taxonomies );
    if ( ! empty( $tax_lines ) ) {
        echo '<dt>' . esc_html__( 'Categories & Tags', 'hifibots-ai-agents' ) . '</dt><dd>';
        echo esc_html( implode( '; ', $tax_lines ) );
        echo '</dd>';
    }
    echo '<dt>' . esc_html__( 'Pending Chatbot Updates', 'hifibots-ai-agents' ) . '</dt><dd>' . esc_html( (string) $queue_count ) . '</dd>';
    echo '</dl>';

    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'hifibots_v3_flush_rag_events' );
    echo '<input type="hidden" name="action" value="hifibots_v3_flush_rag_events" />';
    submit_button( __( 'Send Pending Chatbot Updates Now', 'hifibots-ai-agents' ), 'secondary', 'submit', false );
    echo '</form>';
    if ( ! $enabled ) {
        $refresh_url = wp_nonce_url(
            add_query_arg( array( 'action' => 'hifibots_v3_refresh_entitlements' ), admin_url( 'admin-post.php' ) ),
            'hifibots_v3_refresh_entitlements'
        );
        echo '<p><a class="button button-secondary" href="' . esc_url( $refresh_url ) . '">' . esc_html__( 'Refresh', 'hifibots-ai-agents' ) . '</a></p>';
    }
    echo '</div>';
}

function hifibots_v3_admin_page() {
    // Lazy, transient-throttled entitlement refresh so Test Connection is
    // optional — runs before we render the status pill below.
    hifibots_v3_maybe_auto_refresh_entitlements();

    $tab = hifibots_v3_current_admin_tab();
    echo '<div class="wrap hifibots-v3-admin">';
    hifibots_v3_render_admin_header();
    hifibots_v3_render_tabs( $tab );
    hifibots_v3_render_tab_summary( $tab );
    echo '<form method="post" action="options.php">';
    settings_fields( 'hifibots_v3_settings' );
    hifibots_v3_render_settings_for_tab( $tab );
    submit_button();
    echo '</form>';
    // Consolidated Connection flow: the status + Test Connection sit
    // directly under the key/Site ID fields and Save button, so the user
    // reads it top-to-bottom as "enter details → Save → Test/confirm".
    if ( 'connection' === $tab ) {
        hifibots_v3_render_connection_status();
    }
    if ( 'chat' === $tab ) {
        hifibots_v3_render_rag_event_diagnostics();
    }
    echo '</div>';
}

if ( ! defined( 'HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE' ) ) {
    define( 'HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE', hifibots_v3_publisher_conflict_active() );
}

if ( ! defined( 'HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE' ) ) {
    define( 'HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE', hifibots_v3_chat_conflict_active() );
}

if ( ! defined( 'HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE' ) ) {
    define( 'HIFIBOTS_V3_LEGACY_SSO_BRIDGE_ACTIVE', hifibots_v3_legacy_sso_bridge_active() );
}

if ( ! defined( 'HIFIBOTS_V3_LEGACY_CONFLICT_ACTIVE' ) ) {
    define( 'HIFIBOTS_V3_LEGACY_CONFLICT_ACTIVE', HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE || HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE );
}

if ( ! HIFIBOTS_V3_PUBLISHER_CONFLICT_ACTIVE ) {
    require_once HIFIBOTS_V3_PLUGIN_DIR . 'includes/module-publisher.php';
}

if ( ! HIFIBOTS_V3_CHAT_CONFLICT_ACTIVE ) {
    require_once HIFIBOTS_V3_PLUGIN_DIR . 'includes/module-chat.php';
}

// Monetization click analytics (front-end beacon). Independent of the
// publisher/chat runtimes and harmless to load alongside legacy plugins, so it
// is never gated by the conflict guards above.
require_once HIFIBOTS_V3_PLUGIN_DIR . 'includes/module-analytics.php';
require_once HIFIBOTS_V3_PLUGIN_DIR . 'includes/module-cta-forms.php';

// Knowledge-base rendering (tree / breadcrumbs / child index shortcodes).
// Loaded unconditionally alongside the other front-end modules: it registers
// shortcodes only, touches no options, and renders nothing unless a shortcode
// is actually present on the page.
require_once HIFIBOTS_V3_PLUGIN_DIR . 'includes/module-kb.php';
