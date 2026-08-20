<?php
/**
 * HiFi-WP V3 chat compatibility module.
 *
 * Lifted from HiFi-WP Chat SSO 2.4.0. V3 owns the settings page and mirrors
 * options for this file.
 *
 * Chatbot and offsite AI agent flows call HiFiBots cloud services (SSO launch,
 * widget hosting, inference). The API key authenticates those server-to-server
 * requests; it is not a license that unlocks local plugin code (WP.org Guideline 6).
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

if ( ! defined( 'HIFIBOTS_SC2_VERSION' ) ) {
    define( 'HIFIBOTS_SC2_VERSION', defined( 'HIFIBOTS_V3_VERSION' ) ? HIFIBOTS_V3_VERSION : '2.4.0' );
}
if ( ! defined( 'HIFIBOTS_SC2_SSO_ENTRY_URL' ) ) {
    define( 'HIFIBOTS_SC2_SSO_ENTRY_URL', defined( 'HIFIBOTS_V3_APP_BASE' ) ? HIFIBOTS_V3_APP_BASE . '/auth/sso' : 'https://wp.hifibots.com/auth/sso' );
}
if ( ! defined( 'HIFIBOTS_SC2_WIDGET_ENTRY_URL' ) ) {
    define( 'HIFIBOTS_SC2_WIDGET_ENTRY_URL', defined( 'HIFIBOTS_V3_APP_BASE' ) ? HIFIBOTS_V3_APP_BASE . '/widget' : 'https://wp.hifibots.com/widget' );
}
if ( ! defined( 'HIFIBOTS_SC2_FLOATING_ENTRY_URL' ) ) {
    define( 'HIFIBOTS_SC2_FLOATING_ENTRY_URL', defined( 'HIFIBOTS_V3_APP_BASE' ) ? HIFIBOTS_V3_APP_BASE . '/widget-floating' : 'https://wp.hifibots.com/widget-floating' );
}
if ( ! defined( 'HIFIBOTS_SC2_APP_BASE' ) ) {
    define( 'HIFIBOTS_SC2_APP_BASE', defined( 'HIFIBOTS_V3_APP_BASE' ) ? HIFIBOTS_V3_APP_BASE : 'https://wp.hifibots.com' );
}
if ( ! defined( 'HIFIBOTS_SC2_API_BASE' ) ) {
    define( 'HIFIBOTS_SC2_API_BASE', defined( 'HIFIBOTS_V3_API_BASE' ) ? HIFIBOTS_V3_API_BASE : 'https://wordpressgpt-api-325927718367.us-central1.run.app' );
}
if ( ! defined( 'HIFIBOTS_SC2_ACCOUNT_ID' ) ) {
    define( 'HIFIBOTS_SC2_ACCOUNT_ID', 'hifibots-ai-agents' );
}

// Abuse guard for the anonymous launch-token mint (see
// hifibots_sc2_guard_token_request). Every mint spends the site owner's backend
// API quota, so the endpoint is throttled per IP. Requests carrying a valid
// nonce (i.e. that actually loaded a page on this site) get the normal budget;
// requests without one get a much smaller budget rather than a hard 403, so
// visitors on cached pages with a stale nonce still work.
if ( ! defined( 'HIFIBOTS_SC2_TOKEN_NONCE' ) ) {
    define( 'HIFIBOTS_SC2_TOKEN_NONCE', 'hifibots_sc2_token' );
}
if ( ! defined( 'HIFIBOTS_SC2_TOKEN_RATE_LIMIT' ) ) {
    define( 'HIFIBOTS_SC2_TOKEN_RATE_LIMIT', 30 );
}
if ( ! defined( 'HIFIBOTS_SC2_TOKEN_RATE_LIMIT_NO_NONCE' ) ) {
    define( 'HIFIBOTS_SC2_TOKEN_RATE_LIMIT_NO_NONCE', 5 );
}
if ( ! defined( 'HIFIBOTS_SC2_TOKEN_RATE_WINDOW' ) ) {
    define( 'HIFIBOTS_SC2_TOKEN_RATE_WINDOW', 600 ); // 10 minutes
}

// ---------------------------------------------------------------------------
// Conflict protection
// ---------------------------------------------------------------------------
function hifibots_sc2_conflict_detected() {
    return ! defined( 'HIFIBOTS_V3_MODE' ) && function_exists( 'wpgpt_v5_generate_chat_jwt' );
}

function hifibots_sc2_conflict_notice() {
    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }
    echo '<div class="notice notice-error"><p>';
    echo esc_html__(
        'HiFi-WP Chat SSO detected another active SSO/chat implementation. Keep only one SSO stack active.',
        'hifibots-ai-agents'
    );
    echo '</p></div>';
}

if ( hifibots_sc2_conflict_detected() ) {
    add_action( 'admin_notices', 'hifibots_sc2_conflict_notice' );
    return;
}

if ( ! defined( 'HIFIBOTS_V3_MODE' ) ) {
    add_action( 'admin_menu',     'hifibots_sc2_add_admin_menu' );
    add_action( 'admin_init',     'hifibots_sc2_admin_init' );
}
add_action( 'plugins_loaded', 'hifibots_sc2_load_textdomain' );
add_action( 'wp_enqueue_scripts', 'hifibots_sc2_enqueue_scripts' );
add_action( 'wp_footer',          'hifibots_sc2_inject_floating_widget', 100 );

// AJAX: logged-in and logged-out users both need on-click token generation.
add_action( 'wp_ajax_hifibots_sc2_get_token',        'hifibots_sc2_ajax_get_token' );
add_action( 'wp_ajax_nopriv_hifibots_sc2_get_token', 'hifibots_sc2_ajax_get_token' );

add_shortcode( 'hifibots_chat', 'hifibots_sc2_chat_button_shortcode' );

if ( ! defined( 'HIFIBOTS_V3_MODE' ) ) {
    register_activation_hook( __FILE__, 'hifibots_sc2_activation' );
    register_deactivation_hook( __FILE__, 'hifibots_sc2_deactivation' );
}

function hifibots_sc2_load_textdomain() {
    // Translations for plugins hosted on WordPress.org are loaded automatically
    // since WordPress 4.6, so no explicit load_plugin_textdomain() call is needed.
}

function hifibots_sc2_activation() {
    add_option( 'hifibots_sc2_options', array(
        'chat_url'                    => '',
        'offsite_enabled'             => '0',
        'api_key'                     => '',
        'site_id'                     => '',
        'floating_enabled'            => '0',
        'floating_position'           => 'bottom-right',
        'floating_accent'             => '#0073aa',
        'floating_title'              => 'Chat with us',
        'floating_greeting'           => 'Hi! 👋 Need a hand finding something?',
        'floating_greeting_delay_sec' => '10',
        'floating_hide_for_admins'    => '0',
        'floating_hide_on_paths'      => '',
        'floating_send_page_context'  => '1',
    ) );
}

function hifibots_sc2_deactivation() {
    // Keep options for non-destructive deactivation.
}

function hifibots_sc2_add_admin_menu() {
    add_options_page(
        __( 'HiFi-WP Chat', 'hifibots-ai-agents' ),
        __( 'HiFi-WP Chat', 'hifibots-ai-agents' ),
        'manage_options',
        'hifi-wp-sso-chat-v2',
        'hifibots_sc2_admin_page'
    );
}

function hifibots_sc2_admin_init() {
    register_setting( 'hifibots_sc2_settings', 'hifibots_sc2_options', array( 'sanitize_callback' => 'hifibots_sc2_sanitize_options' ) );
    add_settings_section( 'hifibots_sc2_main', __( 'Connection', 'hifibots-ai-agents' ), 'hifibots_sc2_connection_section_cb', 'hifibots_sc2_settings' );
    add_settings_field( 'api_key',      __( 'Site API Key',  'hifibots-ai-agents' ), 'hifibots_sc2_api_key_cb',      'hifibots_sc2_settings', 'hifibots_sc2_main' );
    add_settings_field( 'site_id',      __( 'Site ID',       'hifibots-ai-agents' ), 'hifibots_sc2_site_id_cb',      'hifibots_sc2_settings', 'hifibots_sc2_main' );
    add_settings_field( 'chat_url',     __( 'Chat Destination', 'hifibots-ai-agents' ), 'hifibots_sc2_chat_url_cb',     'hifibots_sc2_settings', 'hifibots_sc2_main' );

    add_settings_section(
        'hifibots_sc2_floating',
        __( 'Floating Chat Widget', 'hifibots-ai-agents' ),
        'hifibots_sc2_floating_section_cb',
        'hifibots_sc2_settings'
    );
    add_settings_field( 'floating_enabled',            __( 'Enable Floating Widget',         'hifibots-ai-agents' ), 'hifibots_sc2_floating_enabled_cb',            'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_position',           __( 'Position',                       'hifibots-ai-agents' ), 'hifibots_sc2_floating_position_cb',           'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_accent',             __( 'Accent Color',                   'hifibots-ai-agents' ), 'hifibots_sc2_floating_accent_cb',             'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_title',              __( 'Panel Title',                    'hifibots-ai-agents' ), 'hifibots_sc2_floating_title_cb',              'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_greeting',           __( 'Greeting Bubble Text',           'hifibots-ai-agents' ), 'hifibots_sc2_floating_greeting_cb',           'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_greeting_delay_sec', __( 'Greeting Delay (seconds)',       'hifibots-ai-agents' ), 'hifibots_sc2_floating_greeting_delay_cb',     'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_hide_for_admins',    __( 'Hide for Admin Users',           'hifibots-ai-agents' ), 'hifibots_sc2_floating_hide_for_admins_cb',    'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_hide_on_paths',      __( 'Hide on URL Paths',              'hifibots-ai-agents' ), 'hifibots_sc2_floating_hide_on_paths_cb',      'hifibots_sc2_settings', 'hifibots_sc2_floating' );
    add_settings_field( 'floating_send_page_context',  __( 'Send Page Context to Agent',     'hifibots-ai-agents' ), 'hifibots_sc2_floating_send_page_context_cb',  'hifibots_sc2_settings', 'hifibots_sc2_floating' );
}

function hifibots_sc2_get_option( $key, $default = '' ) {
    if ( defined( 'HIFIBOTS_V3_MODE' ) && function_exists( 'hifibots_v3_get_option' ) ) {
        return hifibots_v3_get_option( $key, $default );
    }
    $options = get_option( 'hifibots_sc2_options', array() );
    return isset( $options[ $key ] ) ? $options[ $key ] : $default;
}

/**
 * Whether the offsite shortcode / redirect launcher is turned on in settings.
 * Independent of the onsite floating widget — both may be enabled together.
 */
function hifibots_sc2_offsite_enabled() {
    return '1' === (string) hifibots_sc2_get_option( 'offsite_enabled', '0' );
}

/**
 * Offsite launcher is configured: toggle on, destination set, credentials present.
 */
function hifibots_sc2_offsite_ready() {
    return hifibots_sc2_offsite_enabled()
        && '' !== trim( (string) hifibots_sc2_get_option( 'chat_url', '' ) )
        && '' !== trim( (string) hifibots_sc2_get_option( 'api_key', '' ) )
        && '' !== trim( (string) hifibots_sc2_get_option( 'site_id', '' ) );
}

function hifibots_sc2_sanitize_options( $options ) {
    // Account ID and API base URL are hardcoded — strip from saved options.
    unset( $options['account_id'], $options['api_base_url'] );
    if ( isset( $options['chat_url'] ) ) {
        $options['chat_url'] = hifibots_sc2_sanitize_redirect_target( $options['chat_url'] );
    }
    if ( isset( $options['api_key'] ) ) {
        $options['api_key'] = sanitize_text_field( $options['api_key'] );
    }
    if ( isset( $options['site_id'] ) ) {
        $options['site_id'] = sanitize_text_field( $options['site_id'] );
    }
    if ( isset( $options['offsite_enabled'] ) ) {
        $options['offsite_enabled'] = ! empty( $options['offsite_enabled'] ) ? '1' : '0';
    }

    // Floating widget settings.
    $options['floating_enabled']         = ! empty( $options['floating_enabled'] ) ? '1' : '0';
    $options['floating_hide_for_admins'] = ! empty( $options['floating_hide_for_admins'] ) ? '1' : '0';
    $options['floating_send_page_context'] = ! empty( $options['floating_send_page_context'] ) ? '1' : '0';

    if ( isset( $options['floating_position'] ) ) {
        $pos = sanitize_text_field( $options['floating_position'] );
        $options['floating_position'] = in_array( $pos, array( 'bottom-right', 'bottom-left' ), true ) ? $pos : 'bottom-right';
    }
    if ( isset( $options['floating_accent'] ) ) {
        $accent = sanitize_hex_color( $options['floating_accent'] );
        $options['floating_accent'] = $accent ? $accent : '#0073aa';
    }
    if ( isset( $options['floating_title'] ) ) {
        $options['floating_title'] = sanitize_text_field( $options['floating_title'] );
    }
    if ( isset( $options['floating_greeting'] ) ) {
        // Allow basic emoji + short text; strip tags for safety.
        $options['floating_greeting'] = wp_strip_all_tags( (string) $options['floating_greeting'] );
    }
    if ( isset( $options['floating_greeting_delay_sec'] ) ) {
        $delay = absint( $options['floating_greeting_delay_sec'] );
        $options['floating_greeting_delay_sec'] = (string) min( 300, $delay ); // cap at 5 minutes
    }
    if ( isset( $options['floating_hide_on_paths'] ) ) {
        // Comma- or newline-separated list of path prefixes.
        $options['floating_hide_on_paths'] = sanitize_textarea_field( $options['floating_hide_on_paths'] );
    }

    // Remove legacy fields from older plugin versions.
    unset(
        $options['chat_client_secret'], $options['chat_user_mode'], $options['chat_router'],
        $options['firebase_config'], $options['turnstile_site_key'], $options['turnstile_secret_key'],
        $options['site_api_key'], $options['affiliate_api_key'], $options['affiliate_default_adapter']
    );
    return $options;
}

/**
 * Resolve a chat destination (full URL or app-relative path) to an absolute URL
 * on the hosted chat app. Used by the "app" launcher, which redirects the
 * browser straight to the client's configured app surface (the route name is
 * client-defined via the Chat Destination setting — never hardcoded here).
 */
function hifibots_sc2_resolve_app_url( $target ) {
    $target = trim( (string) $target );
    if ( '' === $target ) {
        return '';
    }
    if ( 0 === strpos( $target, 'http://' ) || 0 === strpos( $target, 'https://' ) ) {
        return $target;
    }
    return rtrim( HIFIBOTS_SC2_APP_BASE, '/' ) . '/' . ltrim( $target, '/' );
}

/**
 * Chat redirect target can be a full URL or an app-relative path like /blogcomposer.
 */
function hifibots_sc2_sanitize_redirect_target( $value ) {
    $value = is_string( $value ) ? trim( $value ) : '';
    if ( '' === $value ) {
        return '';
    }

    // Allow app-relative paths for same-origin routing on the chat app.
    if ( '/' === substr( $value, 0, 1 ) ) {
        return '/' . ltrim( sanitize_text_field( $value ), '/' );
    }

    return esc_url_raw( $value );
}

function hifibots_sc2_connection_section_cb() {
    echo '<p>' . esc_html__( 'Enter your Site API Key and Site ID from your HifiBots dashboard to connect this site.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_chat_url_cb() {
    $value = hifibots_sc2_get_option( 'chat_url', '' );
    echo '<input type="text" name="hifibots_sc2_options[chat_url]" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="/ai-assistant or https://wp.hifibots.com/ai-assistant" />';
    echo '<p class="description">' . esc_html__( 'Where the [hifibots_chat] shortcode sends visitors. Use an app path such as /ai-assistant.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_api_key_cb() {
    $value = hifibots_sc2_get_option( 'api_key', '' );
    echo '<input type="password" name="hifibots_sc2_options[api_key]" value="' . esc_attr( $value ) . '" class="regular-text" autocomplete="new-password" />';
    echo '<p class="description">' . esc_html__( 'From your HifiBots profile (Sites &rarr; Generate API Key). One key works for all your WordPress sites.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_site_id_cb() {
    $value = hifibots_sc2_get_option( 'site_id', '' );
    echo '<input type="text" name="hifibots_sc2_options[site_id]" value="' . esc_attr( $value ) . '" class="regular-text" />';
    echo '<p class="description">' . esc_html__( 'Your WordPress site identifier from HifiBots (Sites &rarr; WordPress Sites).', 'hifibots-ai-agents' ) . '</p>';
}

// ---------------------------------------------------------------------------
// Floating widget setting callbacks
// ---------------------------------------------------------------------------

function hifibots_sc2_floating_section_cb() {
    echo '<p>' . esc_html__( 'Optional always-on bubble launcher in the corner of every page on this site. Uses the same Site API Key and Site ID as the shortcode launchers — no extra credentials needed.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_floating_enabled_cb() {
    $value = hifibots_sc2_get_option( 'floating_enabled', '0' );
    echo '<label><input type="checkbox" name="hifibots_sc2_options[floating_enabled]" value="1" ' . checked( $value, '1', false ) . ' /> ';
    echo esc_html__( 'Show a floating chat bubble on every page of this site.', 'hifibots-ai-agents' ) . '</label>';
}

function hifibots_sc2_floating_position_cb() {
    $value = hifibots_sc2_get_option( 'floating_position', 'bottom-right' );
    echo '<select name="hifibots_sc2_options[floating_position]">';
    echo '<option value="bottom-right" ' . selected( $value, 'bottom-right', false ) . '>' . esc_html__( 'Bottom Right', 'hifibots-ai-agents' ) . '</option>';
    echo '<option value="bottom-left" '  . selected( $value, 'bottom-left',  false ) . '>' . esc_html__( 'Bottom Left',  'hifibots-ai-agents' ) . '</option>';
    echo '</select>';
}

function hifibots_sc2_floating_accent_cb() {
    $value = hifibots_sc2_get_option( 'floating_accent', '#0073aa' );
    echo '<input type="text" name="hifibots_sc2_options[floating_accent]" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="#0073aa" maxlength="7" />';
    echo '<p class="description">' . esc_html__( 'Hex color for the bubble + panel header (e.g. #0073aa).', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_floating_title_cb() {
    $value = hifibots_sc2_get_option( 'floating_title', 'Chat with us' );
    echo '<input type="text" name="hifibots_sc2_options[floating_title]" value="' . esc_attr( $value ) . '" class="regular-text" />';
}

function hifibots_sc2_floating_greeting_cb() {
    $value = hifibots_sc2_get_option( 'floating_greeting', 'Hi! 👋 Need a hand finding something?' );
    echo '<input type="text" name="hifibots_sc2_options[floating_greeting]" value="' . esc_attr( $value ) . '" class="regular-text" />';
    echo '<p class="description">' . esc_html__( 'Auto-shown next to the bubble after the delay below. Leave blank to disable.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_floating_greeting_delay_cb() {
    $value = hifibots_sc2_get_option( 'floating_greeting_delay_sec', '10' );
    echo '<input type="number" name="hifibots_sc2_options[floating_greeting_delay_sec]" value="' . esc_attr( $value ) . '" class="small-text" min="0" max="300" /> ';
    echo esc_html__( 'seconds (0 = never auto-show)', 'hifibots-ai-agents' );
}

function hifibots_sc2_floating_hide_for_admins_cb() {
    $value = hifibots_sc2_get_option( 'floating_hide_for_admins', '0' );
    echo '<label><input type="checkbox" name="hifibots_sc2_options[floating_hide_for_admins]" value="1" ' . checked( $value, '1', false ) . ' /> ';
    echo esc_html__( 'Hide the bubble for users with manage_options capability.', 'hifibots-ai-agents' ) . '</label>';
}

function hifibots_sc2_floating_hide_on_paths_cb() {
    $value = hifibots_sc2_get_option( 'floating_hide_on_paths', '' );
    echo '<textarea name="hifibots_sc2_options[floating_hide_on_paths]" rows="3" cols="40" class="large-text code" placeholder="/checkout&#10;/cart&#10;/my-account">' . esc_textarea( $value ) . '</textarea>';
    echo '<p class="description">' . esc_html__( 'One path prefix per line. The bubble is hidden when the current URL path starts with any of these.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_sc2_floating_send_page_context_cb() {
    $value = hifibots_sc2_get_option( 'floating_send_page_context', '1' );
    echo '<label><input type="checkbox" name="hifibots_sc2_options[floating_send_page_context]" value="1" ' . checked( $value, '1', false ) . ' /> ';
    echo esc_html__( 'Send current page URL and title to the agent (helps the assistant answer in-context).', 'hifibots-ai-agents' ) . '</label>';
}

function hifibots_sc2_admin_page() {
    echo '<div class="wrap">';
    echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
    echo '<div style="background:#f8f9fa;padding:15px 20px;border-radius:8px;margin:20px 0;border-left:4px solid #0073aa;">';
    echo '<p><strong>' . esc_html__( 'HiFi-WP Chat', 'hifibots-ai-agents' ) . '</strong></p>';
    echo '<p>' . esc_html__( 'AI-powered chat launcher for your WordPress site. Connects visitors to your HifiBots chatbot.', 'hifibots-ai-agents' ) . '</p>';
    echo '</div>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'hifibots_sc2_settings' );
    do_settings_sections( 'hifibots_sc2_settings' );
    submit_button();
    echo '</form></div>';
}

// ---------------------------------------------------------------------------
// Frontend script + AJAX token endpoint
// ---------------------------------------------------------------------------

function hifibots_sc2_enqueue_scripts() {
    wp_enqueue_script(
        'hifibots-sc2-launcher',
        ( defined( 'HIFIBOTS_V3_PLUGIN_URL' ) ? HIFIBOTS_V3_PLUGIN_URL : plugin_dir_url( __FILE__ ) ) . 'assets/js/chat-launcher.js',
        array(),
        HIFIBOTS_SC2_VERSION,
        true  // load in footer
    );
    wp_localize_script( 'hifibots-sc2-launcher', 'hifibotsSC2', array(
        'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
        'nonce'     => wp_create_nonce( HIFIBOTS_SC2_TOKEN_NONCE ),
        'errorText' => __( 'Could not launch chat. Please try again.', 'hifibots-ai-agents' ),
    ) );

    // Floating widget assets — only enqueue when feature is enabled and the
    // visitor is in the allowed-paths set.
    if ( ! hifibots_sc2_floating_should_render() ) {
        return;
    }

    wp_enqueue_style(
        'hifibots-sc2-floating',
        ( defined( 'HIFIBOTS_V3_PLUGIN_URL' ) ? HIFIBOTS_V3_PLUGIN_URL : plugin_dir_url( __FILE__ ) ) . 'assets/css/floating-widget.css',
        array(),
        HIFIBOTS_SC2_VERSION
    );
    wp_enqueue_script(
        'hifibots-sc2-floating',
        ( defined( 'HIFIBOTS_V3_PLUGIN_URL' ) ? HIFIBOTS_V3_PLUGIN_URL : plugin_dir_url( __FILE__ ) ) . 'assets/js/floating-widget.js',
        array( 'hifibots-sc2-launcher' ),
        HIFIBOTS_SC2_VERSION,
        true
    );

    // Attach the widget config to the script itself so it is guaranteed to be
    // defined before floating-widget.js runs. (Injecting it via wp_footer at a
    // later priority would print AFTER the script and the widget would bail.)
    wp_localize_script( 'hifibots-sc2-floating', 'hifibotsSC2Floating', hifibots_sc2_floating_config() );
}

/**
 * Builds the floating widget runtime config. Safe to call during
 * wp_enqueue_scripts — the main query is already resolved at that point.
 */
function hifibots_sc2_floating_config() {
    return array(
        'nonce'            => wp_create_nonce( HIFIBOTS_SC2_TOKEN_NONCE ),
        'position'         => hifibots_sc2_get_option( 'floating_position', 'bottom-right' ),
        'accent'           => hifibots_sc2_get_option( 'floating_accent',   '#0073aa' ),
        'title'            => hifibots_sc2_get_option( 'floating_title',    'Chat with us' ),
        'greeting'         => hifibots_sc2_get_option( 'floating_greeting', '' ),
        'greetingDelaySec' => (int) hifibots_sc2_get_option( 'floating_greeting_delay_sec', '10' ),
        // Page context is built-in always-on behaviour (no user toggle).
        'sendPageContext'  => true,
        'pageContext'      => array(
            'url'      => is_singular() ? get_permalink() : ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) : home_url() ),
            'title'    => is_singular() ? get_the_title() : wp_get_document_title(),
            'siteName' => get_bloginfo( 'name' ),
        ),
    );
}

/**
 * AJAX handler: mint a fresh SSO launch URL on button click (public + admin).
 *
 * Calls HiFiBots cloud via hifibots_sc2_get_launch_token(); no local license check.
 * Open to all visitors — the API key stays server-side; the browser only receives
 * a one-time redirect URL to the hosted AI agent (serviceware, Guideline 6).
 */
/**
 * Abuse guard for the anonymous token mint.
 *
 * This endpoint is `nopriv` by necessity — anonymous visitors are the whole
 * point of the chat widget — and every call spends the SITE OWNER's backend API
 * key quota. It previously had no nonce, no throttle and no captcha, so a bot
 * could loop it and burn the owner's quota for free.
 *
 * Two cheap layers, no external dependency:
 *   1. a nonce, so the caller must have loaded a real page from this site
 *      (stops naive off-site scripted loops; a scraper can still harvest one);
 *   2. a per-IP transient counter, which is what actually bounds the damage.
 *
 * Deliberately NOT a hard block on nonce failure alone — WP nonces are tied to
 * the 12/24h tick and to the user session, so a cached page served to an
 * anonymous visitor can legitimately carry a stale nonce. A bad nonce therefore
 * falls back to the stricter rate limit rather than a 403, which keeps real
 * visitors on cached pages working while still bounding abuse.
 *
 * @return true|WP_Error
 */
function hifibots_sc2_guard_token_request() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    $nonce_ok = $nonce && wp_verify_nonce( $nonce, HIFIBOTS_SC2_TOKEN_NONCE );

    $ip = isset( $_SERVER['REMOTE_ADDR'] )
        ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
        : 'unknown';
    $key = 'hifibots_tok_' . md5( $ip );

    $limit  = (int) apply_filters(
        'hifibots_token_rate_limit',
        $nonce_ok ? HIFIBOTS_SC2_TOKEN_RATE_LIMIT : HIFIBOTS_SC2_TOKEN_RATE_LIMIT_NO_NONCE
    );
    $window = (int) apply_filters( 'hifibots_token_rate_window', HIFIBOTS_SC2_TOKEN_RATE_WINDOW );

    $count = (int) get_transient( $key );
    if ( $count >= $limit ) {
        return new WP_Error(
            'rate_limited',
            __( 'Too many chat requests. Please wait a moment and try again.', 'hifibots-ai-agents' )
        );
    }
    // Re-set the whole transient (WP has no atomic increment); the window is a
    // sliding-ish reset, which is fine for abuse bounding.
    set_transient( $key, $count + 1, $window );

    return true;
}

function hifibots_sc2_ajax_get_token() {
    $guard = hifibots_sc2_guard_token_request();
    if ( is_wp_error( $guard ) ) {
        wp_send_json_error( array( 'message' => $guard->get_error_message() ), 429 );
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- verified in hifibots_sc2_guard_token_request()
    $mode = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : 'app';
    $redirect_target = hifibots_sc2_get_option( 'chat_url', '' );
    $api_key         = hifibots_sc2_get_option( 'api_key', '' );
    $site_id         = hifibots_sc2_get_option( 'site_id', '' );
    $account_id      = HIFIBOTS_SC2_ACCOUNT_ID;

    if ( empty( $api_key ) || empty( $site_id ) ) {
        wp_send_json_error( array( 'message' => 'Plugin not fully configured.' ) );
        return;
    }
    if ( 'floating' !== $mode && ! hifibots_sc2_offsite_ready() ) {
        wp_send_json_error( array( 'message' => 'AI agent is disabled or missing a destination.' ) );
        return;
    }

    // The full-page app surface uses the "app" orchestrator mode on the backend;
    // every other launcher uses the "widget" mode.
    $surface = ( 'app' === $mode ) ? 'app' : 'widget';

    // Call backend — backend decides whether user is allowed. No WP session check here.
    $launch_token = hifibots_sc2_get_launch_token( $surface );
    if ( ! $launch_token ) {
        wp_send_json_error( array( 'message' => hifibots_sc2_last_launch_error() ) );
        return;
    }

    if ( 'floating' === $mode ) {
        $entrypoint = HIFIBOTS_SC2_FLOATING_ENTRY_URL;
    } elseif ( 'widget' === $mode ) {
        $entrypoint = HIFIBOTS_SC2_WIDGET_ENTRY_URL;
    } elseif ( 'app' === $mode ) {
        // Land directly on the client's configured app surface (route name lives
        // in the Chat Destination setting), which self-handshakes the token.
        $entrypoint = hifibots_sc2_resolve_app_url( $redirect_target );
    } else {
        $entrypoint = HIFIBOTS_SC2_SSO_ENTRY_URL;
    }

    $query = array( 'token' => $launch_token );
    // Floating widget and the self-handshaking app surface render the token in
    // place — no /auth/sso redirect_uri hop. Only the legacy "redirect" mode
    // bounces through /auth/sso to the configured chat destination.
    if ( ! in_array( $mode, array( 'floating', 'app' ), true ) && ! empty( $redirect_target ) ) {
        $query['redirect_uri'] = $redirect_target;
    }
    $url = add_query_arg( $query, $entrypoint );

    wp_send_json_success( array( 'url' => $url ) );
}

// Stores last human-readable error from launch call for passing back to JS.
$hifibots_sc2_last_launch_error = '';

function hifibots_sc2_last_launch_error() {
    global $hifibots_sc2_last_launch_error;
    return $hifibots_sc2_last_launch_error ?: __( 'Could not launch chat. Please try again.', 'hifibots-ai-agents' );
}

/**
 * External serviceware call: POST /api/sso/launch on the HiFiBots backend.
 *
 * Issues a short-lived launch token so visitors can open the hosted chatbot /
 * AI agent. AI session setup and inference run on HiFiBots servers, not in
 * WordPress PHP. The API key is the service credential (like a Mailchimp or
 * Akismet API key), not a license that enables local trialware features.
 *
 * @param string $surface Which hosted surface is being launched: "widget"
 *                        (onsite floating bubble) or "app" (the full-page app
 *                        surface configured in Chat Destination). Selects the
 *                        per-site orchestrator mode on the backend; router is
 *                        unaffected.
 * @return string|false Launch token, or false on failure.
 */
function hifibots_sc2_get_launch_token( $surface = 'widget' ) {
    global $hifibots_sc2_last_launch_error;
    $account_id = HIFIBOTS_SC2_ACCOUNT_ID;
    $api_key    = hifibots_sc2_get_option( 'api_key', '' );
    $site_id    = hifibots_sc2_get_option( 'site_id', '' );

    if ( empty( $api_key ) || empty( $site_id ) ) {
        return false;
    }

    $api_base = HIFIBOTS_SC2_API_BASE;
    $surface  = ( 'app' === $surface ) ? 'app' : 'widget';

    $body = array( 'surface' => $surface );
    if ( is_user_logged_in() ) {
        $current_user          = wp_get_current_user();
        $body['wp_user_id']    = $current_user->ID;
        $body['wp_user_email'] = strtolower( trim( $current_user->user_email ) );
    }

    $headers = array(
        'Content-Type'        => 'application/json',
        'X-HifiBots-Key'      => $api_key,
    );
    if ( ! empty( $site_id ) ) {
        $headers['X-HifiBots-Site-ID'] = $site_id;
    }

    $response = wp_remote_post(
        $api_base . '/api/sso/launch',
        array(
            'timeout' => 60,
            'headers' => $headers,
            'body'    => wp_json_encode( (object) $body ),
        )
    );

    if ( is_wp_error( $response ) ) {
        $hifibots_sc2_last_launch_error = $response->get_error_message();
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'HiFi-WP Chat SSO: launch request failed — URL was [' . $api_base . '/api/sso/launch] — error: ' . $hifibots_sc2_last_launch_error );
        }
        return false;
    }

    $code = wp_remote_retrieve_response_code( $response );
    if ( 200 !== (int) $code ) {
        $body_raw  = wp_remote_retrieve_body( $response );
        $body_arr  = json_decode( $body_raw, true );
        $detail    = isset( $body_arr['detail'] ) ? $body_arr['detail'] : null;
        // detail can be a string (FastAPI HTTPException) or array (Pydantic validation errors).
        if ( is_array( $detail ) ) {
            $hifibots_sc2_last_launch_error = __( 'Request validation error. Check plugin configuration.', 'hifibots-ai-agents' );
        } elseif ( is_string( $detail ) && ! empty( $detail ) ) {
            $hifibots_sc2_last_launch_error = $detail;
        } else {
            $hifibots_sc2_last_launch_error = __( 'Could not launch chat. Please try again.', 'hifibots-ai-agents' );
        }
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'HiFi-WP Chat SSO: launch returned HTTP ' . $code . ' — raw body: ' . $body_raw );
        }
        return false;
    }

    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    return isset( $data['launch_token'] ) ? $data['launch_token'] : false;
}

function hifibots_sc2_get_chat_url( $mode = 'app' ) {
    $redirect_target = hifibots_sc2_get_option( 'chat_url', '' );
    if ( 'floating' !== $mode && ! hifibots_sc2_offsite_ready() ) {
        return false;
    }

    $surface      = ( 'app' === $mode ) ? 'app' : 'widget';
    $launch_token = hifibots_sc2_get_launch_token( $surface );
    if ( ! $launch_token ) {
        return false;
    }

    if ( 'floating' === $mode ) {
        $entrypoint = HIFIBOTS_SC2_FLOATING_ENTRY_URL;
    } elseif ( 'widget' === $mode ) {
        $entrypoint = HIFIBOTS_SC2_WIDGET_ENTRY_URL;
    } elseif ( 'app' === $mode ) {
        $entrypoint = hifibots_sc2_resolve_app_url( $redirect_target );
    } else {
        $entrypoint = HIFIBOTS_SC2_SSO_ENTRY_URL;
    }

    $query = array( 'token' => $launch_token );
    if ( ! in_array( $mode, array( 'floating', 'app' ), true ) && ! empty( $redirect_target ) ) {
        $query['redirect_uri'] = $redirect_target;
    }

    $url = add_query_arg( $query, $entrypoint );
    return esc_url_raw( $url );
}

// ---------------------------------------------------------------------------
// Floating widget — sitewide bubble injected via wp_footer
// ---------------------------------------------------------------------------

/**
 * Decides whether to render the floating widget on the current request.
 * Centralized so enqueue + footer-injector agree.
 */
function hifibots_sc2_floating_should_render() {
    return '' === hifibots_sc2_floating_block_reason();
}

/**
 * Returns a human-readable reason the floating widget is suppressed on the
 * current request, or an empty string when it should render. Used both by the
 * render gate and by the admin-only diagnostic comment in the footer.
 */
function hifibots_sc2_floating_block_reason() {
    if ( is_admin() ) {
        return 'admin screen request (not a public page)';
    }
    if ( '1' !== hifibots_sc2_get_option( 'floating_enabled', '0' ) ) {
        return 'floating_enabled is OFF — enable "Enable Onsite Chatbot" on the Chatbot & AI Agent tab';
    }
    if ( '' === trim( (string) hifibots_sc2_get_option( 'api_key', '' ) ) ) {
        return 'API Key is empty on the Connection tab';
    }
    if ( '' === trim( (string) hifibots_sc2_get_option( 'site_id', '' ) ) ) {
        return 'Site ID is empty on the Connection tab';
    }
    if ( '1' === hifibots_sc2_get_option( 'floating_hide_for_admins', '0' ) && current_user_can( 'manage_options' ) ) {
        return 'hidden for admins ("Hide for Admin Users" is ON and you are logged in as an admin) — log out / use an incognito window, or turn that option OFF';
    }

    // Path exclusions — match against the request's path component only.
    $hide_paths_raw = trim( (string) hifibots_sc2_get_option( 'floating_hide_on_paths', '' ) );
    if ( '' !== $hide_paths_raw ) {
        $current_path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
        $current_path = is_string( $current_path ) ? $current_path : '/';
        $hide_paths   = preg_split( '/[\r\n,]+/', $hide_paths_raw );
        foreach ( $hide_paths as $prefix ) {
            $prefix = trim( $prefix );
            if ( '' === $prefix ) {
                continue;
            }
            if ( 0 === strpos( $current_path, $prefix ) ) {
                return 'current URL path matches a "Hide on URL Paths" entry (' . $prefix . ')';
            }
        }
    }

    return '';
}

/**
 * Emits the floating widget root + inline config in the page footer.
 * Actual launching of the iframe happens client-side once the visitor clicks.
 */
function hifibots_sc2_inject_floating_widget() {
    $block_reason = hifibots_sc2_floating_block_reason();
    if ( '' !== $block_reason ) {
        // Surface the exact reason to logged-in admins so a missing bubble is
        // never a silent mystery. Visitors see nothing.
        if ( ! is_admin() && current_user_can( 'manage_options' ) ) {
            echo "\n<!-- HiFi-WP floating chat widget not shown: " . esc_html( $block_reason ) . " -->\n";
        }
        return;
    }

    // Config is provided via wp_localize_script on the 'hifibots-sc2-floating'
    // handle (see hifibots_sc2_enqueue_scripts) so it is defined before the script
    // runs. Here we only need the mount point; floating-widget.js also creates
    // this node defensively if it is missing.
    echo '<div id="hifi-floating-root" data-hifi-floating></div>' . "\n";
}

function hifibots_sc2_chat_button_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'mode'          => 'app',
        'text'          => 'Launch Chat',
        'width'         => '100%',
        'height'        => '650px',
        'require_login' => 'no',
    ), $atts );

    // Hard gate: require login at WP level when requested.
    if ( 'yes' === $atts['require_login'] && ! is_user_logged_in() ) {
        return '<p><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Please log in to access chat.', 'hifibots-ai-agents' ) . '</a></p>';
    }

    // Quick config check — no backend call here.
    $mode            = sanitize_key( $atts['mode'] );
    $redirect_target = hifibots_sc2_get_option( 'chat_url', '' );
    $api_key         = hifibots_sc2_get_option( 'api_key', '' );
    $site_id         = hifibots_sc2_get_option( 'site_id', '' );

    if ( empty( $api_key ) || empty( $site_id ) || ( 'floating' !== $mode && ! hifibots_sc2_offsite_ready() ) ) {
        if ( current_user_can( 'manage_options' ) ) {
            return '<p>' . esc_html__( 'HiFi-WP: enable the AI Agent, set API Key, Site ID, and an AI agent destination (e.g. /ai-assistant) in Settings → Chatbot & AI Agent.', 'hifibots-ai-agents' ) . '</p>';
        }
        return ''; // hide silently for regular visitors
    }

    $text = esc_html( $atts['text'] );

    if ( 'widget' === $mode ) {
        // Widget iframe: pre-render via AJAX is not straightforward;
        // use a placeholder div that the JS will swap for an iframe after obtaining the token.
        return '<div class="hifibots-chat-btn" data-mode="widget" data-width="' . esc_attr( $atts['width'] ) . '" data-height="' . esc_attr( $atts['height'] ) . '" style="cursor:pointer;border:1px solid #ddd;border-radius:8px;padding:2rem;text-align:center;">'
            . esc_html__( 'Loading chat...', 'hifibots-ai-agents' )
            . '</div>';
    }

    // Redirect/default mode: plain button, token fetched on click via AJAX.
    return '<button type="button" class="hifibots-chat-btn" data-mode="' . esc_attr( $mode ) . '" style="display:inline-block;background:#0073aa;color:#fff;padding:12px 20px;border-radius:8px;border:none;cursor:pointer;font-size:1rem;">'
        . $text
        . '</button>';
}

