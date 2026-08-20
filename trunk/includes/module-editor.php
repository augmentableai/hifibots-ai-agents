<?php
/**
 * HiFi-WP Publisher — Editor module.
 *
 * Internal module loaded by the main HiFi-WP Publisher plugin entry file.
 * Keep this file free of WordPress plugin headers so it is not listed as a separate plugin.
 *
 * Riverstep inline AI edits call HiFiBots /api/editor/ai-assist on cloud servers.
 * The API key identifies the account for that serviceware request; local editor
 * UI and settings are never locked behind a license check in this module.
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

if ( ! defined( 'HIFIBOTS_ED_VERSION' ) ) {
    define( 'HIFIBOTS_ED_VERSION', defined( 'HIFIBOTS_V3_VERSION' ) ? HIFIBOTS_V3_VERSION : '1.0.0' );
}
if ( ! defined( 'HIFIBOTS_ED_PLUGIN_DIR' ) ) {
    define( 'HIFIBOTS_ED_PLUGIN_DIR', defined( 'HIFIBOTS_V3_PLUGIN_DIR' ) ? HIFIBOTS_V3_PLUGIN_DIR : plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'HIFIBOTS_ED_PLUGIN_URL' ) ) {
    define( 'HIFIBOTS_ED_PLUGIN_URL', defined( 'HIFIBOTS_V3_PLUGIN_URL' ) ? HIFIBOTS_V3_PLUGIN_URL : plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'HIFIBOTS_ED_ACCOUNT_ID' ) ) {
    define( 'HIFIBOTS_ED_ACCOUNT_ID', 'hifi-wp' );
}
if ( ! defined( 'HIFIBOTS_ED_API_BASE' ) ) {
    define( 'HIFIBOTS_ED_API_BASE', defined( 'HIFIBOTS_V3_API_BASE' ) ? HIFIBOTS_V3_API_BASE : 'https://wordpressgpt-api-325927718367.us-central1.run.app' );
}
if ( ! defined( 'HIFIBOTS_ED_API_ENDPOINT' ) ) {
    define( 'HIFIBOTS_ED_API_ENDPOINT', HIFIBOTS_ED_API_BASE . '/api/editor/ai-assist' );
}

/**
 * Initialize the plugin
 */
add_action( 'init', 'hifibots_ed_init' );
if ( ! defined( 'HIFIBOTS_V3_MODE' ) ) {
    add_action( 'admin_menu', 'hifibots_ed_admin_menu' );
    add_action( 'admin_init', 'hifibots_ed_admin_init' );
    add_action( 'admin_enqueue_scripts', 'hifibots_ed_admin_enqueue_assets' );
}
add_action( 'rest_api_init', 'hifibots_ed_register_routes' );
add_action( 'wp_enqueue_scripts', 'hifibots_ed_enqueue_scripts' );
add_action( 'wp_enqueue_scripts', 'hifibots_v3_enqueue_block_content_styles' );
add_action( 'plugins_loaded', 'hifibots_ed_load_textdomain' );

// AJAX handlers for content saving (authenticated users only)
add_action( 'wp_ajax_hifibots_ed_save_content', 'hifibots_ed_handle_save_content' );
// New: save non-ACF post_content edits triggered from the interactive editor
add_action( 'wp_ajax_hifibots_ed_save_post_content', 'hifibots_ed_handle_save_post_content' );

/**
 * Load plugin textdomain
 */
function hifibots_ed_load_textdomain() {
    // Translations for plugins hosted on WordPress.org are loaded automatically
    // since WordPress 4.6, so no explicit load_plugin_textdomain() call is needed.
}

/**
 * Initialize plugin settings
 */
function hifibots_ed_admin_init() {
    register_setting( 'hifibots_ed_settings', 'hifibots_ed_options', array( 'sanitize_callback' => 'hifibots_ed_sanitize_options' ) );

    // Connection Settings Section
    add_settings_section(
        'hifibots_ed_general',
        __( 'Connection', 'hifibots-ai-agents' ),
        'hifibots_ed_general_section_callback',
        'hifibots_ed_settings'
    );

    add_settings_field(
        'api_key',
        __( 'Site API Key', 'hifibots-ai-agents' ),
        'hifibots_ed_api_key_callback',
        'hifibots_ed_settings',
        'hifibots_ed_general'
    );

    add_settings_field(
        'cpt_creation_mode',
        __( 'Post Type Creation Method', 'hifibots-ai-agents' ),
        'hifibots_ed_cpt_creation_mode_callback',
        'hifibots_ed_settings',
        'hifibots_ed_general'
    );

    // Riverstep Editor Section
    add_settings_section(
        'hifibots_ed_editor',
        __( 'Riverstep Inline Interactive Editor', 'hifibots-ai-agents' ),
        'hifibots_ed_editor_section_callback',
        'hifibots_ed_settings'
    );
    
    add_settings_field(
        'editor_enabled',
        __( 'Enable Riverstep Editor', 'hifibots-ai-agents' ),
        'hifibots_ed_editor_enabled_callback',
        'hifibots_ed_settings',
        'hifibots_ed_editor'
    );

    add_settings_field(
        'editor_roles',
        __( 'Allowed User Roles', 'hifibots-ai-agents' ),
        'hifibots_ed_editor_roles_callback',
        'hifibots_ed_settings',
        'hifibots_ed_editor'
    );
}

/**
 * Add admin menu
 */
function hifibots_ed_admin_menu() {
    $hook = add_options_page(
        __( 'HiFi-WP Publisher', 'hifibots-ai-agents' ),
        __( 'HiFi-WP Publisher', 'hifibots-ai-agents' ),
        'manage_options',
        'hifi-wp-publisher',
        'hifibots_ed_admin_page'
    );
    $GLOBALS['hifibots_ed_admin_hook'] = $hook;
}

/**
 * Enqueue the legacy publisher admin page styles via wp_add_inline_style()
 * instead of echoing an inline <style> tag.
 */
function hifibots_ed_admin_enqueue_assets( $hook ) {
    if ( empty( $GLOBALS['hifibots_ed_admin_hook'] ) || $hook !== $GLOBALS['hifibots_ed_admin_hook'] ) {
        return;
    }
    wp_register_style( 'hifibots-ed-admin', false, array(), defined( 'HIFIBOTS_ED_VERSION' ) ? HIFIBOTS_ED_VERSION : '1.0.0' );
    wp_enqueue_style( 'hifibots-ed-admin' );
    wp_add_inline_style( 'hifibots-ed-admin', '
        .hifibots-ed-admin-header { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #0073aa; }
        .hifibots-ed-admin-content { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin: 20px 0; }
        .hifibots-ed-admin-info { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin: 20px 0; }
    ' );
}

/**
 * Admin page content
 */
function hifibots_ed_admin_page() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
        
        <div class="hifibots-ed-admin-header">
            <p><strong><?php esc_html_e( 'HiFi-WP Publisher', 'hifibots-ai-agents' ); ?></strong></p>
            <p><?php esc_html_e( 'AI-powered content publishing and affiliate link management for your WordPress site.', 'hifibots-ai-agents' ); ?></p>
        </div>

        <div class="hifibots-ed-admin-content">
            <form method="post" action="options.php">
                <?php
                settings_fields( 'hifibots_ed_settings' );
                do_settings_sections( 'hifibots_ed_settings' );
                submit_button();
                ?>
            </form>
        </div>

        <div class="hifibots-ed-admin-info">
            <h2><?php esc_html_e( 'What This Plugin Does', 'hifibots-ai-agents' ); ?></h2>
            <ul>
                <li><?php esc_html_e( 'Riverstep Inline Interactive Editor — AI-powered visual content editing on the front end of your site', 'hifibots-ai-agents' ); ?></li>
                <li><?php esc_html_e( 'Automatic custom post type and field group creation', 'hifibots-ai-agents' ); ?></li>
                <li><?php esc_html_e( 'Affiliate link management with redirect tracking', 'hifibots-ai-agents' ); ?></li>
                <li><?php esc_html_e( 'Works with ACF, Pretty Links, and ThirstyAffiliates', 'hifibots-ai-agents' ); ?></li>
            </ul>
            <p><?php esc_html_e( 'Need help? Visit', 'hifibots-ai-agents' ); ?> <a href="https://wp.hifibots.com/downloads" target="_blank">wp.hifibots.com/downloads</a></p>
        </div>
    </div>
    <?php
}

// Settings section callbacks
function hifibots_ed_general_section_callback() {
    echo '<p>' . esc_html__( 'Enter your Site API Key from your HifiBots dashboard to connect this site.', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_ed_editor_section_callback() {
    echo '<p>' . esc_html__( 'Control who can use the Riverstep inline editor on the front end of your site.', 'hifibots-ai-agents' ) . '</p>';
}

// Settings field callbacks
function hifibots_ed_api_key_callback() {
    $options = get_option( 'hifibots_ed_options' );
    $value = isset( $options['api_key'] ) ? $options['api_key'] : '';
    echo '<input type="password" name="hifibots_ed_options[api_key]" value="' . esc_attr( $value ) . '" class="regular-text" autocomplete="new-password" />';
    echo '<p class="description">' . esc_html__( 'From your HifiBots dashboard (Sites → Generate API Key).', 'hifibots-ai-agents' ) . '</p>';
}

function hifibots_ed_cpt_creation_mode_callback() {
    echo '<label>';
    echo '<input type="radio" name="hifibots_ed_options[cpt_creation_mode]" value="acf" checked="checked" />';
    echo ' ' . esc_html__( 'ACF (Advanced Custom Fields)', 'hifibots-ai-agents' );
    echo '</label><br>';

    echo '<p class="description">' . esc_html__( 'Custom post types are created via ACF when the AI sets up new content types.', 'hifibots-ai-agents' ) . '</p>';
}


function hifibots_ed_editor_enabled_callback() {
    $options = get_option( 'hifibots_ed_options' );
    $value = isset( $options['editor_enabled'] ) ? $options['editor_enabled'] : 0;
    echo '<input type="checkbox" name="hifibots_ed_options[editor_enabled]" value="1" ' . checked( 1, $value, false ) . ' />';
    echo '<label>' . esc_html__( 'Enable the Riverstep inline editor on frontend', 'hifibots-ai-agents' ) . '</label>';
}

function hifibots_ed_editor_roles_callback() {
    $options = get_option( 'hifibots_ed_options' );
    $selected_roles = isset( $options['editor_roles'] ) ? (array) $options['editor_roles'] : array( 'administrator', 'editor' );
    $roles = wp_roles()->get_names();
    
    foreach ( $roles as $role_key => $role_name ) {
        $checked = in_array( $role_key, $selected_roles ) ? 'checked' : '';
        echo '<label><input type="checkbox" name="hifibots_ed_options[editor_roles][]" value="' . esc_attr( $role_key ) . '" ' . esc_attr( $checked ) . ' /> ' . esc_html( $role_name ) . '</label><br>';
    }
    
    echo '<p class="description">' . esc_html__( 'Select which user roles can use the Riverstep editor.', 'hifibots-ai-agents' ) . '</p>';
}

/**
 * Sanitize options
 */
function hifibots_ed_sanitize_options( $options ) {
    // API endpoint and account ID are hardcoded — strip from saved options.
    unset( $options['api_endpoint'], $options['site_id'] );
    $options['account_id'] = HIFIBOTS_ED_ACCOUNT_ID;
    if ( isset( $options['api_key'] ) ) {
        $options['api_key'] = sanitize_text_field( $options['api_key'] );
    }
    if ( isset( $options['cpt_creation_mode'] ) ) {
        // Whitelist against the supported creation modes.
        $mode = sanitize_key( $options['cpt_creation_mode'] );
        $options['cpt_creation_mode'] = in_array( $mode, array( 'acf' ), true ) ? $mode : 'acf';
    }
    if ( isset( $options['editor_enabled'] ) ) {
        $options['editor_enabled'] = intval( $options['editor_enabled'] );
    }
    if ( isset( $options['editor_roles'] ) ) {
        // Sanitize as role keys and keep only roles that actually exist.
        $valid_roles = array_keys( wp_roles()->get_names() );
        $clean_roles = array_map( 'sanitize_key', (array) $options['editor_roles'] );
        $options['editor_roles'] = array_values( array_intersect( $clean_roles, $valid_roles ) );
    }
    // Remove legacy firebase_mappings if present (migration cleanup)
    unset( $options['firebase_mappings'] );
    return $options;
}

/**
 * Check if user can edit with the interactive editor
 */
function hifibots_ed_user_can_edit() {
    $options = get_option( 'hifibots_ed_options' );
    $enabled = isset( $options['editor_enabled'] ) ? $options['editor_enabled'] : 0;
    
    if ( ! $enabled ) {
        return false;
    }
    
    $allowed_roles = isset( $options['editor_roles'] ) ? (array) $options['editor_roles'] : array( 'administrator', 'editor' );
    $user = wp_get_current_user();
    
    return ! empty( array_intersect( $allowed_roles, $user->roles ) );
}

/**
 * Resolve the post ID for the page currently being rendered on the front end.
 *
 * wp_enqueue_scripts runs before the loop, so get_the_ID() frequently returns 0
 * on ACF/CPT singular templates that output fields directly (not via the_content).
 * That left the Fields panel empty and pointed saves at the wrong post. Fall back
 * to the main queried object on singular views — the same source the block-wrapping
 * filter already trusts — so the editor consistently targets the viewed page.
 */
function hifibots_v3_editor_current_post_id() {
    $post_id = (int) get_the_ID();
    if ( $post_id > 0 ) {
        return $post_id;
    }
    if ( is_singular() ) {
        $queried = (int) get_queried_object_id();
        if ( $queried > 0 ) {
            return $queried;
        }
    }
    return 0;
}

/**
 * Cache-busting asset version: plugin version + the asset file's mtime.
 *
 * During active development (and beta) the plugin version often stays put across
 * many edits to the same JS/CSS file, so a version-only ?ver lets browsers and
 * CDNs serve a stale asset forever. Appending filemtime guarantees the URL
 * changes whenever the file does, while still falling back to the plain version
 * if the file is somehow unreadable.
 *
 * @param string $relative_path Path under the plugin dir, e.g. 'assets/js/foo.js'.
 * @return string Version string for wp_enqueue_*.
 */
function hifibots_v3_asset_version( $relative_path ) {
    $full = HIFIBOTS_ED_PLUGIN_DIR . ltrim( (string) $relative_path, '/' );
    $mtime = @filemtime( $full );
    if ( $mtime ) {
        return HIFIBOTS_ED_VERSION . '.' . $mtime;
    }
    return HIFIBOTS_ED_VERSION;
}

/**
 * Normalize Gutenberg group spacing inside post/article bodies on the public site.
 *
 * @see assets/css/block-content.css
 */
function hifibots_v3_enqueue_block_content_styles() {
    if ( is_admin() ) {
        return;
    }
    if ( ! is_singular() ) {
        return;
    }
    $post = get_queried_object();
    if ( ! ( $post instanceof WP_Post ) || ! function_exists( 'has_blocks' ) || ! has_blocks( $post ) ) {
        return;
    }

    wp_enqueue_style(
        'hifibots-v3-block-content',
        HIFIBOTS_V3_PLUGIN_URL . 'assets/css/block-content.css',
        array(),
        hifibots_v3_asset_version( 'assets/css/block-content.css' )
    );
}

/**
 * Enqueue frontend scripts
 */
function hifibots_ed_enqueue_scripts() {
    // Only load on frontend for users who can edit
    if ( is_admin() || ! hifibots_ed_user_can_edit() ) {
        return;
    }

    $options     = get_option( 'hifibots_ed_options' );
    $api_endpoint = HIFIBOTS_ED_API_ENDPOINT;
    $account_id   = HIFIBOTS_ED_ACCOUNT_ID;
    $api_key      = isset( $options['api_key'] ) ? $options['api_key'] : '';
    $v3_options   = function_exists( 'hifibots_v3_get_options' ) ? hifibots_v3_get_options() : array();
    $site_id      = isset( $v3_options['site_id'] ) ? $v3_options['site_id'] : '';

    // Editor won't load if API key is missing
    if ( empty( $api_key ) ) {
        return;
    }

    wp_enqueue_script( 'jquery' );

    wp_enqueue_script(
        'hifibots-ed-interactive-editor',
        HIFIBOTS_ED_PLUGIN_URL . 'assets/js/interactive-editor.js',
        array( 'jquery' ),
        hifibots_v3_asset_version( 'assets/js/interactive-editor.js' ),
        true
    );

    $current_post_id = hifibots_v3_editor_current_post_id();

    wp_localize_script( 'hifibots-ed-interactive-editor', 'hifibotsEdConfig', array(
        'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
        'nonce'       => wp_create_nonce( 'hifibots_ed_nonce' ),
        'postId'      => $current_post_id,
        'canEdit'     => $current_post_id ? current_user_can( 'edit_post', $current_post_id ) : false,
        'userId'      => get_current_user_id(),
        'currentUser' => wp_get_current_user()->user_login,
        'siteUrl'     => get_site_url(),
        'apiKey'      => $api_key,
        'siteId'      => $site_id,
        'accountId'   => $account_id,
        'apiEndpoint' => $api_endpoint,
    ) );

    // Build the ACF field map + panel data for the current post, server-side.
    // - hifibotsEdAcf: { field_name: field_type } — the allow-list/type map the
    //   editor JS expects (also powers the auto-injected wysiwyg/textarea markers).
    // - hifibotsEdACF: ordered list with labels + current values for the
    //   contextual "Fields" panel that edits every field type reliably.
    $acf_fields_map = array();
    $acf_panel      = array();
    if ( $current_post_id && function_exists( 'get_field_objects' ) ) {
        // format_value=false: the panel needs the RAW stored value to edit and
        // save back. Formatting would run acf/format_value, which is exactly
        // where hifibots_v3_wrap_editable_acf_field injects the .hifi-editable
        // wrapper for wysiwyg/textarea — that markup would otherwise leak into
        // the panel input (e.g. Care Notes showing its own <span> wrapper).
        $field_objects = get_field_objects( $current_post_id, false );
        if ( is_array( $field_objects ) ) {
            foreach ( $field_objects as $field_name => $field_object ) {
                if ( ! is_array( $field_object ) ) {
                    continue;
                }
                $field_type = isset( $field_object['type'] ) ? (string) $field_object['type'] : 'text';
                $acf_fields_map[ $field_name ] = $field_type;
                $acf_panel[] = array(
                    'name'    => $field_name,
                    'label'   => isset( $field_object['label'] ) && $field_object['label'] !== '' ? (string) $field_object['label'] : $field_name,
                    'type'    => $field_type,
                    'value'   => hifibots_v3_editor_stringify_acf_value( isset( $field_object['value'] ) ? $field_object['value'] : '' ),
                    'choices' => ( isset( $field_object['choices'] ) && is_array( $field_object['choices'] ) ) ? $field_object['choices'] : null,
                );
            }
        }
    }

    // Creates window.hifibotsEdAcf — closes the long-standing "phantom global" gap.
    wp_localize_script( 'hifibots-ed-interactive-editor', 'hifibotsEdAcf', $acf_fields_map );
    wp_localize_script( 'hifibots-ed-interactive-editor', 'hifibotsEdACF', array( 'fields' => $acf_panel ) );
}

/**
 * Normalize an ACF field value into a string the front-end panel can render
 * in a simple input/textarea. Complex types (arrays/objects from repeaters,
 * relationships, etc.) are not edited via the panel, so they collapse to an
 * empty string and are skipped client-side.
 */
function hifibots_v3_editor_stringify_acf_value( $value ) {
    if ( is_string( $value ) ) {
        return $value;
    }
    if ( is_numeric( $value ) || is_bool( $value ) ) {
        return (string) $value;
    }
    return '';
}

/**
 * Auto-inject editable markers for wysiwyg + textarea ACF fields.
 *
 * Hooks ONLY the type-specific format_value filters (never the generic one),
 * so number/text/select/url/bool values used in attributes or logic are never
 * touched. Strictly gated to real front-end page rendering for logged-in
 * editors, so visitors, REST (RAG indexer), AJAX, and cron always receive the
 * raw, unwrapped value. The wrapper is exactly the field's own formatted value,
 * guaranteeing a clean 1:1 element for safe in-place edit + save-back.
 */
function hifibots_v3_wrap_editable_acf_field( $value, $post_id, $field ) {
    if ( ! is_string( $value ) || '' === $value ) {
        return $value;
    }
    if ( is_admin()
        || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
        || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
        || ( function_exists( 'wp_doing_cron' ) ? wp_doing_cron() : ( defined( 'DOING_CRON' ) && DOING_CRON ) )
    ) {
        return $value;
    }
    if ( ! function_exists( 'hifibots_ed_user_can_edit' ) || ! hifibots_ed_user_can_edit() ) {
        return $value;
    }
    // Avoid double-wrapping if the filter somehow runs twice on a cached value.
    if ( false !== strpos( $value, 'data-hifi-acf-field' ) ) {
        return $value;
    }

    $field_name = isset( $field['name'] ) ? (string) $field['name'] : '';
    $field_type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
    if ( '' === $field_name ) {
        return $value;
    }

    // wysiwyg output contains block tags, so it must be wrapped in a block
    // element; textarea output is inline-ish and safe in a span.
    $tag = ( 'wysiwyg' === $field_type ) ? 'div' : 'span';

    return sprintf(
        '<%1$s class="hifi-editable hifi-editable-acf" data-hifi-acf-field="%2$s" data-hifi-acf-type="%3$s" data-hifi-post-id="%4$s">%5$s</%1$s>',
        $tag,
        esc_attr( $field_name ),
        esc_attr( $field_type ),
        esc_attr( (string) $post_id ),
        $value
    );
}
add_filter( 'acf/format_value/type=wysiwyg', 'hifibots_v3_wrap_editable_acf_field', 20, 3 );
add_filter( 'acf/format_value/type=textarea', 'hifibots_v3_wrap_editable_acf_field', 20, 3 );

/**
 * Shared gate: are we rendering a real front-end page for a logged-in editor?
 *
 * Mirrors the ACF wrapper's guard so public visitors, REST (RAG indexer), AJAX,
 * and cron always receive untouched output. Only logged-in users with editor
 * capability on a normal page view get the editor-only DOM markers.
 */
function hifibots_v3_is_editor_front_render() {
    if ( is_admin()
        || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
        || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
        || ( function_exists( 'wp_doing_cron' ) ? wp_doing_cron() : ( defined( 'DOING_CRON' ) && DOING_CRON ) )
    ) {
        return false;
    }
    return function_exists( 'hifibots_ed_user_can_edit' ) && hifibots_ed_user_can_edit();
}

/**
 * Editable top-level Gutenberg blocks: blockName => friendly label.
 *
 * Only "text" blocks are inline-editable on the page; every other block type
 * (images, embeds, columns, custom blocks, …) renders untouched and is left to
 * the native editor. Inline editing one of these maps cleanly back to a single
 * source block on save.
 */
function hifibots_v3_editable_block_labels() {
    return array(
        'core/paragraph' => __( 'Paragraph', 'hifibots-ai-agents' ),
        'core/heading'   => __( 'Heading', 'hifibots-ai-agents' ),
        'core/list'      => __( 'List', 'hifibots-ai-agents' ),
        'core/quote'     => __( 'Quote', 'hifibots-ai-agents' ),
    );
}

/**
 * Section container blocks: selectable as a whole AND recursed into so their
 * inner blocks are individually editable. core/group is what the HTML->blocks
 * converter emits for each <h2> section, giving the two-level edit model
 * (whole section vs. an element inside it).
 */
function hifibots_v3_section_container_names() {
    return array( 'core/group' );
}

/**
 * Inject editor markers into the FIRST opening tag of a block's rendered HTML.
 *
 * The dotted $path (e.g. "3" or "3.1") is the address the save engine uses to
 * locate exactly this block in the parsed tree. Top-level editable leaves also
 * carry the legacy data-hifi-block-index so an older cached interactive-editor.js
 * keeps working (path == index at the top level).
 */
function hifibots_v3_inject_block_marker( $html, $path, $name, $post_id, $is_section ) {
    $attrs = sprintf(
        ' data-hifi-block-path="%s" data-hifi-block-name="%s" data-hifi-post-id="%s"%s',
        esc_attr( $path ),
        esc_attr( $name ),
        esc_attr( (string) $post_id ),
        $is_section ? ' data-hifi-section="1"' : ''
    );
    if ( ! $is_section && false === strpos( (string) $path, '.' ) ) {
        $attrs .= sprintf( ' data-hifi-block-index="%s"', esc_attr( $path ) );
    }
    return preg_replace_callback(
        '/<([a-zA-Z][a-zA-Z0-9]*)/',
        function ( $m ) use ( $attrs ) {
            return '<' . $m[1] . $attrs;
        },
        $html,
        1
    );
}

/**
 * Recursively render a block to HTML, stamping editor markers:
 *   - section containers (core/group): reconstructed from innerContent so each
 *     inner block can be stamped individually; the wrapper gets a section marker.
 *   - editable leaves (paragraph/heading/list/quote): rendered + stamped by path.
 *   - everything else: rendered untouched.
 *
 * Mirrors WordPress's own serialize/render interleave: innerContent is an array
 * of literal HTML chunks with nulls marking each inner block's position.
 */
function hifibots_v3_render_and_stamp_block( $block, $path, $post_id, $labels, $containers ) {
    $name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

    if ( '' !== $name && in_array( $name, $containers, true ) ) {
        $inner_html    = '';
        $child_index   = 0;
        $inner_content = ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) )
            ? $block['innerContent'] : array();
        foreach ( $inner_content as $chunk ) {
            if ( null === $chunk ) {
                if ( isset( $block['innerBlocks'][ $child_index ] ) ) {
                    $inner_html .= hifibots_v3_render_and_stamp_block(
                        $block['innerBlocks'][ $child_index ],
                        $path . '.' . $child_index,
                        $post_id,
                        $labels,
                        $containers
                    );
                }
                $child_index++;
            } else {
                $inner_html .= $chunk;
            }
        }
        return hifibots_v3_inject_block_marker( $inner_html, $path, $name, $post_id, true );
    }

    if ( '' !== $name && isset( $labels[ $name ] ) ) {
        $html = render_block( $block );
        if ( '' !== trim( (string) $html ) ) {
            return hifibots_v3_inject_block_marker( $html, $path, $name, $post_id, false );
        }
        return $html;
    }

    return render_block( $block );
}

/**
 * Deterministically convert a flat HTML fragment into a list of core block
 * arrays (paragraph/heading/list/quote). Returns null when the fragment
 * contains anything without a clean 1:1 block mapping (div/table/img/…) —
 * callers then fall back to the plain single-leaf innerHTML replace.
 *
 * This is what lets an AI "expand this paragraph" edit save as REAL sibling
 * blocks instead of one giant paragraph blob: the edit engine splices the
 * returned blocks in place of the edited leaf. The block delimiters are
 * constructed HERE, server-side, after kses sanitization — so non-admin users
 * (whose input can never contain block comments) still get valid block markup.
 */
function hifibots_v3_html_to_block_list( $html ) {
    $html = trim( (string) $html );
    if ( '' === $html || ! class_exists( 'DOMDocument' ) ) {
        return null;
    }
    if ( false !== strpos( $html, '<!-- wp:' ) ) {
        return null; // Already block markup; never double-wrap.
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors( true );
    // Wrap in an explicit body and traverse that. We deliberately avoid
    // getElementById(), which returns null for a plain id attribute on many
    // libxml versions after loadHTML — that quirk made every structural edit
    // silently bail to the single-paragraph fallback.
    $loaded = $doc->loadHTML(
        '<?xml encoding="utf-8" ?><html><body>' . $html . '</body></html>',
        LIBXML_NOERROR | LIBXML_NOWARNING
    );
    libxml_clear_errors();
    if ( ! $loaded ) {
        return null;
    }
    $bodies = $doc->getElementsByTagName( 'body' );
    $root   = ( $bodies->length > 0 ) ? $bodies->item( 0 ) : null;
    if ( ! $root ) {
        return null;
    }

    $tag_block = array(
        'p'          => 'core/paragraph',
        'h1'         => 'core/heading',
        'h2'         => 'core/heading',
        'h3'         => 'core/heading',
        'h4'         => 'core/heading',
        'h5'         => 'core/heading',
        'h6'         => 'core/heading',
        'ul'         => 'core/list',
        'ol'         => 'core/list',
        'blockquote' => 'core/quote',
    );
    $tag_class = array(
        'h1'         => 'wp-block-heading',
        'h2'         => 'wp-block-heading',
        'h3'         => 'wp-block-heading',
        'h4'         => 'wp-block-heading',
        'h5'         => 'wp-block-heading',
        'h6'         => 'wp-block-heading',
        'ul'         => 'wp-block-list',
        'ol'         => 'wp-block-list',
        'blockquote' => 'wp-block-quote',
    );
    $inline_tags = array( 'a', 'strong', 'em', 'b', 'i', 'span', 'br', 'code', 'sub', 'sup', 'mark', 'small' );

    $blocks = array();
    $inline = '';

    $flush_inline = function () use ( &$inline, &$blocks ) {
        $text = trim( $inline );
        $inline = '';
        if ( '' !== $text ) {
            $p = '<p>' . $text . '</p>';
            $blocks[] = array(
                'blockName'    => 'core/paragraph',
                'attrs'        => array(),
                'innerBlocks'  => array(),
                'innerHTML'    => $p,
                'innerContent' => array( $p ),
            );
        }
    };

    foreach ( iterator_to_array( $root->childNodes ) as $node ) {
        if ( XML_TEXT_NODE === $node->nodeType ) {
            $inline .= $doc->saveHTML( $node );
            continue;
        }
        if ( XML_ELEMENT_NODE !== $node->nodeType ) {
            continue;
        }
        $tag = strtolower( $node->nodeName );
        if ( ! isset( $tag_block[ $tag ] ) ) {
            // Inline elements ride along with surrounding text; anything else
            // has no clean block mapping — bail to the plain-replace lane.
            if ( in_array( $tag, $inline_tags, true ) ) {
                $inline .= $doc->saveHTML( $node );
                continue;
            }
            return null;
        }
        $flush_inline();

        if ( isset( $tag_class[ $tag ] ) ) {
            $classes = trim( (string) $node->getAttribute( 'class' ) );
            if ( false === strpos( ' ' . $classes . ' ', ' ' . $tag_class[ $tag ] . ' ' ) ) {
                $node->setAttribute( 'class', trim( $classes . ' ' . $tag_class[ $tag ] ) );
            }
        }

        $attrs = array();
        if ( 'core/heading' === $tag_block[ $tag ] ) {
            $level = (int) substr( $tag, 1 );
            if ( 2 !== $level ) {
                $attrs['level'] = $level;
            }
        } elseif ( 'ol' === $tag ) {
            $attrs['ordered'] = true;
        }

        $outer = $doc->saveHTML( $node );
        $blocks[] = array(
            'blockName'    => $tag_block[ $tag ],
            'attrs'        => $attrs,
            'innerBlocks'  => array(),
            'innerHTML'    => $outer,
            'innerContent' => array( $outer ),
        );
    }
    $flush_inline();

    return count( $blocks ) ? $blocks : null;
}

/**
 * Effective heading level for structural-vs-plain comparison (default 2).
 */
function hifibots_v3_block_heading_level( $block ) {
    if ( 'core/heading' !== ( isset( $block['blockName'] ) ? $block['blockName'] : '' ) ) {
        return 0;
    }
    return isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
}

/**
 * Like hifibots_v3_html_to_block_list() but never returns null: anything without a
 * clean multi-block mapping collapses to a single paragraph. Used by RANGE
 * edits (multi-paragraph selection rewrite), where the selected sibling blocks
 * are always replaced by at least one block.
 */
function hifibots_v3_coerce_block_list( $html ) {
    $list = hifibots_v3_html_to_block_list( $html );
    if ( null !== $list ) {
        return $list;
    }
    $inner = trim( (string) $html );
    if ( '' === $inner ) {
        $inner = '&nbsp;';
    }
    $p = '<p>' . $inner . '</p>';
    return array(
        array(
            'blockName'    => 'core/paragraph',
            'attrs'        => array(),
            'innerBlocks'  => array(),
            'innerHTML'    => $p,
            'innerContent' => array( $p ),
        ),
    );
}

/**
 * Parse a dotted block path ("3", "3.1") into an int array, or null if malformed.
 */
function hifibots_v3_parse_block_path( $path_str ) {
    $path = array();
    foreach ( explode( '.', (string) $path_str ) as $seg ) {
        if ( '' === $seg || ! ctype_digit( $seg ) ) {
            return null;
        }
        $path[] = (int) $seg;
    }
    return empty( $path ) ? null : $path;
}

/**
 * Shared block-edit engine: replace exactly ONE block, addressed by dotted path
 * (e.g. "3" or "3.1"), inside a post's block tree, and return the re-serialized
 * post_content. Every other block and all source markup stay byte-for-byte
 * intact. This is the single source of truth for precise block edits — consumed
 * by the Riverstep AJAX save now, and by the agent post-update path later.
 *
 * Two lanes per edit:
 *   - PLAIN: new content is one element of the SAME type → swap the leaf's
 *     innerHTML (attrs and block identity preserved).
 *   - STRUCTURAL: new content maps to multiple blocks (or one block of a
 *     different type) → splice real sibling blocks in place of the leaf, so an
 *     AI "expand this" edit yields proper paragraphs/lists, not one blob.
 *
 * @return array ok=bool, content=string|null, error=string|null
 */
function hifibots_v3_apply_block_edit( $post_content, $path_str, $new_inner_html ) {
    return hifibots_v3_apply_block_edits( $post_content, array(
        array( 'path' => $path_str, 'content' => $new_inner_html ),
    ) );
}

/**
 * Batch form of the block-edit engine: apply N precise leaf edits against ONE
 * parsed tree and re-serialize once. Leaf replacement never changes block
 * count/order, so every path stays valid across the whole batch. Used by the
 * agent's precise-update REST endpoint; the single-edit AJAX save calls the
 * wrapper above.
 *
 * @param string $post_content Raw block post_content.
 * @param array  $edits        List of array( 'path' => string, 'content' => string ).
 * @return array ok=bool, content=string|null, error=string|null, applied=int
 */
function hifibots_v3_apply_block_edits( $post_content, $edits ) {
    if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
        return array( 'ok' => false, 'error' => 'Block functions unavailable on this site.' );
    }
    if ( empty( $edits ) || ! is_array( $edits ) ) {
        return array( 'ok' => false, 'error' => 'No edits supplied.' );
    }

    // Validate every path up front so a malformed edit fails the whole batch
    // before anything is touched. An edit is either:
    //   - single: { path, content }
    //   - range:  { path, path_end, content } — replace the contiguous run of
    //     SIBLING blocks path..path_end (same parent) with the new blocks.
    //     This is how a multi-paragraph text selection is rewritten in one shot.
    $parsed_edits = array();
    foreach ( $edits as $edit ) {
        $path_str = isset( $edit['path'] ) ? (string) $edit['path'] : '';
        $new_html = isset( $edit['content'] ) ? (string) $edit['content'] : '';
        $end_str  = '';
        if ( isset( $edit['path_end'] ) && '' !== (string) $edit['path_end'] ) {
            $end_str = (string) $edit['path_end'];
        } elseif ( isset( $edit['path_start'] ) && isset( $edit['path_end'] ) ) {
            $path_str = (string) $edit['path_start'];
            $end_str  = (string) $edit['path_end'];
        }

        $segs = hifibots_v3_parse_block_path( $path_str );
        if ( null === $segs ) {
            return array( 'ok' => false, 'error' => sprintf( 'Invalid block path "%s".', $path_str ) );
        }

        $end_segs = null;
        if ( '' !== $end_str ) {
            $end_segs = hifibots_v3_parse_block_path( $end_str );
            if ( null === $end_segs ) {
                return array( 'ok' => false, 'error' => sprintf( 'Invalid block path "%s".', $end_str ) );
            }
            // Must be siblings (identical parent) — only same-level contiguous
            // ranges can be spliced cleanly.
            if ( array_slice( $segs, 0, -1 ) !== array_slice( $end_segs, 0, -1 ) ) {
                return array( 'ok' => false, 'error' => 'Range endpoints must be sibling blocks.' );
            }
            if ( end( $end_segs ) < end( $segs ) ) {
                $tmp = $segs; $segs = $end_segs; $end_segs = $tmp; // normalize order
            }
        }

        $parsed_edits[] = array(
            'segs'     => $segs,
            'end_segs' => $end_segs,
            'path'     => $path_str,
            'content'  => $new_html,
        );
    }

    // Apply in DESCENDING start-path order: an edit can splice one slot into
    // several blocks, shifting the indices of later siblings — processing
    // bottom up keeps every remaining path in the batch valid.
    usort( $parsed_edits, function ( $a, $b ) {
        $x = $a['segs'];
        $y = $b['segs'];
        $n = max( count( $x ), count( $y ) );
        for ( $i = 0; $i < $n; $i++ ) {
            $xv = isset( $x[ $i ] ) ? $x[ $i ] : -1;
            $yv = isset( $y[ $i ] ) ? $y[ $i ] : -1;
            if ( $xv !== $yv ) {
                return ( $yv < $xv ) ? -1 : 1;
            }
        }
        return 0;
    } );

    $blocks  = parse_blocks( $post_content );
    $applied = 0;

    foreach ( $parsed_edits as $edit ) {
        $path     = $edit['segs'];
        $path_str = $edit['path'];
        $new_html = $edit['content'];
        $end_segs = $edit['end_segs'];

        // Walk references down to the array that directly holds the target
        // block, keeping a reference to the PARENT block (needed to repair its
        // innerContent placeholders after a splice).
        unset( $ref, $parent );
        $ref    =& $blocks;
        $parent = null;
        $last   = count( $path ) - 1;
        for ( $k = 0; $k < $last; $k++ ) {
            $idx = $path[ $k ];
            if ( ! isset( $ref[ $idx ]['innerBlocks'] ) || ! is_array( $ref[ $idx ]['innerBlocks'] ) ) {
                return array( 'ok' => false, 'error' => sprintf( 'Block path "%s" no longer resolves (post changed). Re-fetch and retry.', $path_str ) );
            }
            unset( $parent );
            $parent =& $ref[ $idx ];
            $ref    =& $parent['innerBlocks'];
        }

        $start_idx = $path[ $last ];

        // ── RANGE replace: path..path_end (sibling run) → new block list ─────
        if ( null !== $end_segs ) {
            $end_idx = $end_segs[ count( $end_segs ) - 1 ];
            for ( $i = $start_idx; $i <= $end_idx; $i++ ) {
                if ( ! isset( $ref[ $i ] ) || empty( $ref[ $i ]['blockName'] ) ) {
                    return array( 'ok' => false, 'error' => sprintf( 'Block range "%s" no longer matches (post changed). Re-fetch and retry.', $path_str ) );
                }
            }
            $new_blocks = hifibots_v3_coerce_block_list( $new_html );
            $removed    = $end_idx - $start_idx + 1;
            array_splice( $ref, $start_idx, $removed, $new_blocks );

            // Repair the parent's innerContent null markers for the whole range
            // (only meaningful when the parent is a container block; top-level
            // siblings serialize directly from the array).
            if ( null !== $parent && isset( $parent['innerContent'] ) && is_array( $parent['innerContent'] ) ) {
                $null_positions = array();
                foreach ( $parent['innerContent'] as $pos => $chunk ) {
                    if ( null === $chunk ) {
                        $null_positions[] = $pos;
                    }
                }
                if ( isset( $null_positions[ $start_idx ], $null_positions[ $end_idx ] ) ) {
                    $p_start = $null_positions[ $start_idx ];
                    $p_end   = $null_positions[ $end_idx ];
                    array_splice(
                        $parent['innerContent'],
                        $p_start,
                        $p_end - $p_start + 1,
                        array_fill( 0, count( $new_blocks ), null )
                    );
                }
            }

            unset( $ref, $parent );
            $applied++;
            continue;
        }

        // ── SINGLE block edit ────────────────────────────────────────────────
        $target_idx = $start_idx;
        if ( ! isset( $ref[ $target_idx ] ) || empty( $ref[ $target_idx ]['blockName'] ) ) {
            return array( 'ok' => false, 'error' => sprintf( 'Block "%s" no longer matches (post changed). Re-fetch and retry.', $path_str ) );
        }

        // STRUCTURAL vs PLAIN: if the new content maps to several blocks, or
        // to a single block of a different type/level, splice real blocks in
        // place of the leaf. Otherwise keep today's lossless innerHTML swap
        // (which preserves the block's attrs verbatim).
        $split    = hifibots_v3_html_to_block_list( $new_html );
        $is_plain = ( null === $split )
            || ( 1 === count( $split )
                && $split[0]['blockName'] === $ref[ $target_idx ]['blockName']
                && hifibots_v3_block_heading_level( $split[0] ) === hifibots_v3_block_heading_level( $ref[ $target_idx ] ) );

        if ( $is_plain ) {
            $ref[ $target_idx ]['innerHTML']    = $new_html;
            $ref[ $target_idx ]['innerContent'] = array( $new_html );
            $ref[ $target_idx ]['innerBlocks']  = array();
        } else {
            array_splice( $ref, $target_idx, 1, $split );

            // A nested splice changes the parent's child count, and
            // serialize_blocks places children via the null markers in the
            // parent's innerContent (1:1 with innerBlocks). Insert matching
            // nulls right after the edited child's marker or the extra blocks
            // would be silently dropped on serialize.
            $added = count( $split ) - 1;
            if ( $added > 0 && null !== $parent && isset( $parent['innerContent'] ) && is_array( $parent['innerContent'] ) ) {
                $seen = -1;
                foreach ( $parent['innerContent'] as $pos => $chunk ) {
                    if ( null === $chunk ) {
                        $seen++;
                        if ( $seen === $target_idx ) {
                            array_splice( $parent['innerContent'], $pos + 1, 0, array_fill( 0, $added, null ) );
                            break;
                        }
                    }
                }
            }
        }

        // Release references before the next iteration re-seats them.
        unset( $ref, $parent );
        $applied++;
    }

    return array( 'ok' => true, 'content' => serialize_blocks( $blocks ), 'applied' => $applied );
}

/**
 * Flatten a post's block tree into the editable map the agent targets: each
 * editable leaf (paragraph/heading/list/quote) and each section (core/group)
 * with its dotted path + a short text preview. Mirrors exactly what the
 * front-end stamping exposes, so a path returned here is the same path the
 * edit engine accepts.
 *
 * @return array List of array( path, name, type ('block'|'section'), preview ).
 */
function hifibots_v3_describe_blocks( $post_content ) {
    $out = array();
    if ( ! function_exists( 'parse_blocks' ) ) {
        return $out;
    }
    $labels     = hifibots_v3_editable_block_labels();
    $containers = hifibots_v3_section_container_names();

    $walk = function ( $nodes, $prefix ) use ( &$walk, $labels, $containers, &$out ) {
        foreach ( $nodes as $i => $block ) {
            $name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
            if ( '' === $name ) {
                continue;
            }
            $path = ( '' === $prefix ) ? (string) $i : $prefix . '.' . $i;

            if ( in_array( $name, $containers, true ) ) {
                $out[] = array(
                    'path'    => $path,
                    'name'    => $name,
                    'type'    => 'section',
                    'preview' => '',
                );
                if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                    $walk( $block['innerBlocks'], $path );
                }
            } elseif ( isset( $labels[ $name ] ) ) {
                $text    = trim( wp_strip_all_tags( (string) ( isset( $block['innerHTML'] ) ? $block['innerHTML'] : '' ) ) );
                $preview = ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120 ) : substr( $text, 0, 120 ) );
                $out[]   = array(
                    'path'    => $path,
                    'name'    => $name,
                    'type'    => 'block',
                    'preview' => $preview,
                );
            }
        }
    };

    $walk( parse_blocks( $post_content ), '' );
    return $out;
}

/**
 * Per-block targeting for the body lane (Gutenberg posts).
 *
 * On the singular view of a block post, parse the post's blocks and stamp each
 * editable top-level text block's root element with:
 *   - data-hifi-block-index : the block's ABSOLUTE position in parse_blocks(),
 *                             the stable key the save handler uses to replace
 *                             exactly that block.
 *   - data-hifi-block-name  : the core block name (for a friendly label).
 *
 * We render the blocks ourselves at priority 8 (before core do_blocks at 9), so
 * do_blocks then no-ops because the delimiters are already consumed — output is
 * otherwise identical to WordPress's normal pipeline, just with editor markers.
 *
 * Classic (non-block) posts return unchanged here and fall back to whole-body
 * editing client-side.
 */
function hifibots_v3_wrap_editable_blocks( $content ) {
    if ( ! hifibots_v3_is_editor_front_render() ) {
        return $content;
    }
    // Only the main queried post on a singular view — never excerpts, related
    // posts, widgets, or secondary loops (which would mis-number the indices).
    if ( ! is_singular() || get_the_ID() !== get_queried_object_id() ) {
        return $content;
    }
    if ( ! function_exists( 'has_blocks' ) || ! function_exists( 'parse_blocks' )
        || ! function_exists( 'render_block' ) ) {
        return $content;
    }

    // Parse the QUERIED post's raw content (not the filtered $content) so the
    // block indices we stamp are byte-identical to what the save handler parses
    // from get_post()->post_content. This stays correct even if another filter
    // ran before us at a lower priority.
    $queried = get_queried_object();
    if ( ! ( $queried instanceof WP_Post ) ) {
        return $content;
    }
    $source = (string) $queried->post_content;

    // Paginated posts (<!--nextpage-->) render one chunk at a time, so absolute
    // indices would not line up — fall back to whole-body editing for those.
    if ( ! has_blocks( $source ) || false !== strpos( $source, '<!--nextpage-->' ) ) {
        return $content;
    }

    $blocks     = parse_blocks( $source );
    $labels     = hifibots_v3_editable_block_labels();
    $containers = hifibots_v3_section_container_names();
    $post_id    = (string) get_the_ID();
    $rendered   = '';

    // Recursively render + stamp so editable blocks INSIDE core/group sections
    // get markers too (the converter now wraps each <h2> section in a group).
    foreach ( $blocks as $i => $block ) {
        $rendered .= hifibots_v3_render_and_stamp_block( $block, (string) $i, $post_id, $labels, $containers );
    }

    return $rendered;
}
add_filter( 'the_content', 'hifibots_v3_wrap_editable_blocks', 8 );

/**
 * Handle AJAX content saving
 */
function hifibots_ed_handle_save_content() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'hifibots_ed_nonce' ) ) {
        wp_send_json_error( 'Invalid nonce' );
        return;
    }
    
    $post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
    $content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
    
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( 'Insufficient permissions' );
        return;
    }
    
    $acf_field = isset( $_POST['acf_field'] ) ? sanitize_text_field( wp_unslash( $_POST['acf_field'] ) ) : '';
    
    if ( empty( $acf_field ) ) {
        wp_send_json_error( 'Missing ACF field name' );
        return;
    }
    
    if ( ! function_exists( 'update_field' ) ) {
        wp_send_json_error( 'ACF not available' );
        return;
    }
    
    $result = update_field( $acf_field, $content, $post_id );
    
    if ( $result ) {
        wp_send_json_success( 'Content updated' );
    } else {
        wp_send_json_error( 'Update failed' );
    }
}

/**
 * Handle AJAX saving of non-ACF post_content edits
 * This is used by the InteractivePageEditor when target_type === 'post_content'.
 */
function hifibots_ed_handle_save_post_content() {
    $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'hifibots_ed_nonce' ) ) {
        wp_send_json_error( 'Invalid nonce' );
        return;
    }

    $post_id = isset( $_POST['post_id'] ) ? intval( wp_unslash( $_POST['post_id'] ) ) : 0;
    if ( ! $post_id ) {
        wp_send_json_error( 'Missing or invalid post ID' );
        return;
    }

    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( 'Insufficient permissions' );
        return;
    }

    if ( ! isset( $_POST['content'] ) ) {
        wp_send_json_error( 'Missing content' );
        return;
    }

    $content = wp_kses_post( wp_unslash( $_POST['content'] ) );

    // Per-block lossless path: the editor sends a dotted block PATH (e.g. "3" or
    // "3.1" for a block nested inside a core/group section). The shared engine
    // replaces ONLY that single block in the raw post_content and re-serializes,
    // so every other block and all source markup (block comments, shortcodes,
    // attributes, sibling sections) stay byte-for-byte intact. A legacy
    // block_index (flat top-level integer) is still accepted as a path.
    $block_path = '';
    if ( isset( $_POST['block_path'] ) && '' !== $_POST['block_path'] ) {
        $block_path = sanitize_text_field( wp_unslash( $_POST['block_path'] ) );
    } elseif ( isset( $_POST['block_index'] ) && '' !== $_POST['block_index'] ) {
        $block_path = (string) intval( $_POST['block_index'] );
    }

    // Optional range end: a multi-paragraph text selection sends both
    // block_path (first selected block) and block_path_end (last), and the
    // engine replaces that whole contiguous sibling run with the new blocks.
    $block_path_end = '';
    if ( isset( $_POST['block_path_end'] ) && '' !== $_POST['block_path_end'] ) {
        $block_path_end = sanitize_text_field( wp_unslash( $_POST['block_path_end'] ) );
    }

    if ( '' !== $block_path ) {
        $post = get_post( $post_id );

        if ( $post && function_exists( 'has_blocks' ) && has_blocks( $post->post_content ) ) {
            if ( '' !== $block_path_end && $block_path_end !== $block_path ) {
                $result = hifibots_v3_apply_block_edits(
                    $post->post_content,
                    array( array( 'path' => $block_path, 'path_end' => $block_path_end, 'content' => $content ) )
                );
            } else {
                $result = hifibots_v3_apply_block_edit( $post->post_content, $block_path, $content );
            }

            if ( empty( $result['ok'] ) ) {
                wp_send_json_error( isset( $result['error'] ) ? $result['error'] : 'Block edit failed.' );
                return;
            }

            $update_result = wp_update_post(
                array(
                    'ID'           => $post_id,
                    'post_content' => $result['content'],
                ),
                true
            );

            if ( is_wp_error( $update_result ) ) {
                wp_send_json_error( $update_result->get_error_message() );
                return;
            }

            wp_send_json_success( 'Block updated' );
            return;
        }
        // Has a path but not a block post — fall through to the guardrail
        // below rather than overwriting the whole post_content.
    }

    // SAFE-LANE GUARDRAIL: refuse to overwrite the entire post_content from a
    // rendered DOM payload. That markup is the OUTPUT of the_content filters
    // (social share rows, related posts, ads, TOC, affiliate disclaimers, …),
    // so persisting it back double-bakes injected content and corrupts the post
    // on every save. Only the per-block path above (which replaces exactly one
    // source block by index) is allowed to write post_content. Classic /
    // page-builder posts are edited in the WordPress editor instead.
    wp_send_json_error(
        __( 'This content can only be edited in the WordPress editor. Inline editing on this page is limited to individual blocks or fields.', 'hifibots-ai-agents' )
    );
}

/**
 * Initialize the plugin
 */
function hifibots_ed_init() {
    // Set default options on first activation - NO FALLBACK ACCOUNT_ID
    $options = get_option( 'hifibots_ed_options' );
    if ( false === $options ) {
        $default_options = array(
            'account_id'        => HIFIBOTS_ED_ACCOUNT_ID,
            'api_key'           => '',
            'cpt_creation_mode' => 'acf',
            'editor_enabled'    => 1,
            'editor_roles'      => array( 'administrator', 'editor' ),
        );
        update_option( 'hifibots_ed_options', $default_options );
    } else {
        $dirty = false;
        if ( ( $options['account_id'] ?? '' ) !== HIFIBOTS_ED_ACCOUNT_ID ) {
            $options['account_id'] = HIFIBOTS_ED_ACCOUNT_ID;
            $dirty = true;
        }
        // Strip legacy keys
        foreach ( array( 'api_endpoint', 'site_id' ) as $legacy_key ) {
            if ( isset( $options[ $legacy_key ] ) ) {
                unset( $options[ $legacy_key ] );
                $dirty = true;
            }
        }
        if ( $dirty ) {
            update_option( 'hifibots_ed_options', $options );
        }
    }
}

/**
 * Register REST API routes
 */
function hifibots_ed_register_routes() {
    // Register CPT endpoint
    register_rest_route( 'hifi-wp/v1', '/cpt/register', array(
        'methods' => 'POST',
        'callback' => 'hifibots_ed_create_cpt',
        'permission_callback' => 'hifibots_ed_permission_callback',
        'args' => array(
            'cpt_slug' => array(
                'required' => true,
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => function( $param, $request, $key ) {
                    return is_string( $param ) && ! empty( $param );
                }
            ),
            'label' => array(
                'required' => true,
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'singular_label' => array(
                'required' => false,
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'description' => array(
                'required' => false,
                'sanitize_callback' => 'sanitize_textarea_field',
            ),
            'hierarchical' => array(
                'required' => false,
                'type' => 'boolean',
                'default' => false,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ),
        )
    ) );

    // List CPTs endpoint
    register_rest_route( 'hifi-wp/v1', '/cpt/list', array(
        'methods' => 'GET',
        'callback' => 'hifibots_ed_list_cpts',
        'permission_callback' => 'hifibots_ed_permission_callback'
    ) );

    // Register ACF endpoint
    register_rest_route( 'hifi-wp/v1', '/acf/register', array(
        'methods' => 'POST',
        'callback' => 'hifibots_ed_create_acf_fields',
        'permission_callback' => 'hifibots_ed_permission_callback',
        'args' => array(
            'cpt_slug' => array(
                'required' => true,
                'sanitize_callback' => 'sanitize_key',
            ),
        )
    ) );

    // Get ACF definitions endpoint
    register_rest_route( 'hifi-wp/v1', '/acf/definitions', array(
        'methods' => 'GET',
        'callback' => 'hifibots_ed_get_acf_definitions',
        'permission_callback' => 'hifibots_ed_permission_callback'
    ) );

    register_rest_route( 'hifi-wp/v1', '/acf/definitions/(?P<cpt_slug>[a-zA-Z0-9_-]+)', array(
        'methods' => 'GET',
        'callback' => 'hifibots_ed_get_acf_definitions_for_cpt',
        'permission_callback' => 'hifibots_ed_permission_callback',
        'args' => array(
            'cpt_slug' => array(
                'sanitize_callback' => 'sanitize_key',
            ),
        )
    ) );

    // Get ACF VALUES for a single post. This is the plugin-owned, toggle-
    // independent path for RAG indexing: it returns every ACF field value via
    // get_fields() regardless of whether the field group has "Show in REST API"
    // enabled, so the harvester never has to depend on ACF native REST exposure
    // or the third-party "ACF to REST API" (acf/v3) plugin.
    register_rest_route( 'hifi-wp/v1', '/acf/values/(?P<post_id>\d+)', array(
        'methods' => 'GET',
        'callback' => 'hifibots_ed_get_acf_values',
        'permission_callback' => 'hifibots_ed_permission_callback',
        'args' => array(
            'post_id' => array(
                'sanitize_callback' => 'absint',
                'validate_callback' => function( $param ) {
                    return is_numeric( $param ) && (int) $param > 0;
                },
            ),
        )
    ) );

    // Block map for a post: the editable leaves + sections with their dotted
    // paths and text previews, so the agent can pick exactly which block to
    // edit. Same paths the edit engine and front-end stamping use.
    register_rest_route( 'hifi-wp/v1', '/blocks/(?P<post_id>\d+)', array(
        'methods'             => 'GET',
        'callback'            => 'hifibots_ed_rest_get_blocks',
        'permission_callback' => 'hifibots_ed_block_edit_permission',
        'args'                => array(
            'post_id' => array(
                'sanitize_callback' => 'absint',
                'validate_callback' => function( $param ) {
                    return is_numeric( $param ) && (int) $param > 0;
                },
            ),
        ),
    ) );

    // Precise block edit: replace one or more leaf blocks (addressed by path)
    // in place, leaving every other block byte-for-byte intact. This is the
    // agent-facing twin of the Riverstep AJAX save — both call the same engine.
    register_rest_route( 'hifi-wp/v1', '/blocks/(?P<post_id>\d+)/edit', array(
        'methods'             => 'POST',
        'callback'            => 'hifibots_ed_rest_edit_blocks',
        'permission_callback' => 'hifibots_ed_block_edit_permission',
        'args'                => array(
            'post_id' => array(
                'sanitize_callback' => 'absint',
                'validate_callback' => function( $param ) {
                    return is_numeric( $param ) && (int) $param > 0;
                },
            ),
        ),
    ) );
}

/**
 * Permission for the block endpoints: the authenticated user (Application
 * Password) must be able to edit the specific target post. Falls back to a
 * generic edit_posts check when no valid post_id is in the route.
 */
function hifibots_ed_block_edit_permission( $request ) {
    $post_id = (int) $request->get_param( 'post_id' );
    if ( $post_id > 0 ) {
        return current_user_can( 'edit_post', $post_id );
    }
    return current_user_can( 'edit_posts' );
}

/**
 * GET /hifi-wp/v1/blocks/{post_id} — return the editable block map.
 */
function hifibots_ed_rest_get_blocks( $request ) {
    $post_id = (int) $request->get_param( 'post_id' );
    $post    = get_post( $post_id );

    if ( ! $post ) {
        return new WP_Error( 'invalid_post', __( 'Invalid or unknown post ID.', 'hifibots-ai-agents' ), array( 'status' => 404 ) );
    }
    if ( ! function_exists( 'has_blocks' ) || ! has_blocks( $post->post_content ) ) {
        return rest_ensure_response( array(
            'success'    => true,
            'post_id'    => $post_id,
            'has_blocks' => false,
            'blocks'     => array(),
            'message'    => 'Post is not block content; precise block edits are unavailable.',
        ) );
    }

    return rest_ensure_response( array(
        'success'    => true,
        'post_id'    => $post_id,
        'has_blocks' => true,
        'blocks'     => hifibots_v3_describe_blocks( $post->post_content ),
    ) );
}

/**
 * POST /hifi-wp/v1/blocks/{post_id}/edit — apply precise leaf edits.
 *
 * Body: { "edits": [ { "path": "3.1", "content": "<p>new…</p>" }, … ] }
 * (a single { "path", "content" } is also accepted).
 */
function hifibots_ed_rest_edit_blocks( $request ) {
    $post_id = (int) $request->get_param( 'post_id' );
    $post    = get_post( $post_id );

    if ( ! $post ) {
        return new WP_Error( 'invalid_post', __( 'Invalid or unknown post ID.', 'hifibots-ai-agents' ), array( 'status' => 404 ) );
    }
    if ( ! function_exists( 'has_blocks' ) || ! has_blocks( $post->post_content ) ) {
        return new WP_Error( 'not_block_content', __( 'Post is not block content; precise block edits are unavailable.', 'hifibots-ai-agents' ), array( 'status' => 409 ) );
    }

    $edits = $request->get_param( 'edits' );
    if ( ! is_array( $edits ) || empty( $edits ) ) {
        // Allow a single top-level { path, content } shorthand.
        $single_path = $request->get_param( 'path' );
        if ( null !== $single_path ) {
            $edits = array( array( 'path' => $single_path, 'content' => $request->get_param( 'content' ) ) );
        }
    }
    if ( ! is_array( $edits ) || empty( $edits ) ) {
        return new WP_Error( 'no_edits', __( 'Provide an "edits" array of { path, content }.', 'hifibots-ai-agents' ), array( 'status' => 400 ) );
    }

    // Sanitize each edit: path is dotted digits; content goes through the same
    // kses lane as the front-end save (block-delimiter comments are NOT accepted
    // here — these are leaf innerHTML replacements only).
    $clean = array();
    foreach ( $edits as $edit ) {
        if ( ! is_array( $edit ) || ! isset( $edit['path'] ) ) {
            return new WP_Error( 'bad_edit', __( 'Each edit needs a "path".', 'hifibots-ai-agents' ), array( 'status' => 400 ) );
        }
        $clean[] = array(
            'path'    => sanitize_text_field( (string) $edit['path'] ),
            'content' => isset( $edit['content'] ) ? wp_kses_post( (string) $edit['content'] ) : '',
        );
    }

    $result = hifibots_v3_apply_block_edits( $post->post_content, $clean );
    if ( empty( $result['ok'] ) ) {
        return new WP_Error( 'edit_failed', isset( $result['error'] ) ? $result['error'] : 'Block edit failed.', array( 'status' => 409 ) );
    }

    $update = wp_update_post( array( 'ID' => $post_id, 'post_content' => $result['content'] ), true );
    if ( is_wp_error( $update ) ) {
        return new WP_Error( 'update_failed', $update->get_error_message(), array( 'status' => 500 ) );
    }

    return rest_ensure_response( array(
        'success' => true,
        'post_id' => $post_id,
        'applied' => isset( $result['applied'] ) ? (int) $result['applied'] : 0,
        'blocks'  => hifibots_v3_describe_blocks( $result['content'] ),
    ) );
}

/**
 * Return all ACF field values for a single post.
 *
 * Uses get_fields() so repeater/group/relationship fields are returned in their
 * formatted structure. Returns an empty acf object (not an error) when the post
 * simply has no ACF data, so callers can treat "no ACF" and "success" uniformly.
 */
function hifibots_ed_get_acf_values( $request ) {
    $post_id = (int) $request->get_param( 'post_id' );

    if ( $post_id <= 0 || ! get_post( $post_id ) ) {
        return new WP_Error(
            'invalid_post',
            __( 'Invalid or unknown post ID.', 'hifibots-ai-agents' ),
            array( 'status' => 404 )
        );
    }

    if ( ! function_exists( 'get_fields' ) ) {
        return new WP_Error(
            'acf_missing',
            __( 'Advanced Custom Fields is not active on this site.', 'hifibots-ai-agents' ),
            array( 'status' => 501 )
        );
    }

    $fields = get_fields( $post_id );
    if ( ! is_array( $fields ) ) {
        $fields = array();
    }

    return rest_ensure_response( array(
        'success' => true,
        'post_id' => $post_id,
        'acf'     => $fields,
    ) );
}

/**
 * Permission callback for REST endpoints
 */
function hifibots_ed_permission_callback( $request ) {
    return current_user_can( 'manage_options' );
}

/**
 * Create Custom Post Type.
 *
 * Preferred path registers the CPT inside ACF's own store via
 * acf_update_post_type() so it appears in and is managed from the
 * ACF -> Post Types dashboard (available in ACF free 6.1+). If ACF is not
 * present at all, falls back to a self-contained native registration so CPT
 * creation still works on sites without ACF.
 */
function hifibots_ed_create_cpt( $request ) {
    $cpt_slug = $request->get_param( 'cpt_slug' );
    $label = $request->get_param( 'label' );
    $singular_label = $request->get_param( 'singular_label' ) ?: $label;
    $description = $request->get_param( 'description' ) ?: '';
    // Hierarchical post types support post_parent, which is what lets a nested
    // knowledge base keep its tree when it is mirrored in (parent/child posts,
    // the same model documentation plugins use). WordPress SILENTLY IGNORES the
    // `parent` field on a flat post type, so without this a nested source
    // collapses into a flat list of siblings and every step still reports
    // success. Defaults to false so existing callers are unaffected.
    $hierarchical = (bool) $request->get_param( 'hierarchical' );

    if ( post_type_exists( $cpt_slug ) ) {
        return new WP_Error(
            'cpt_exists',
            /* translators: %s: a dynamic value inserted at runtime */
            sprintf( __( 'Custom post type "%s" already exists.', 'hifibots-ai-agents' ), $cpt_slug ),
            array( 'status' => 409 )
        );
    }

    if ( function_exists( 'acf_update_post_type' ) ) {
        return hifibots_ed_create_cpt_via_acf( $cpt_slug, $label, $singular_label, $description, $hierarchical );
    }

    return hifibots_ed_create_cpt_native( $cpt_slug, $label, $singular_label, $description, $hierarchical );
}

/**
 * Build the shared WordPress labels array for a CPT.
 */
function hifibots_ed_cpt_labels( $label, $singular_label ) {
    return array(
        'name' => $label,
        'singular_name' => $singular_label,
        'menu_name' => $label,
        /* translators: %s: a dynamic value inserted at runtime */
        'all_items' => sprintf( __( 'All %s', 'hifibots-ai-agents' ), $label ),
        'add_new' => __( 'Add New', 'hifibots-ai-agents' ),
        /* translators: %s: a dynamic value inserted at runtime */
        'add_new_item' => sprintf( __( 'Add New %s', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'edit_item' => sprintf( __( 'Edit %s', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'new_item' => sprintf( __( 'New %s', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'view_item' => sprintf( __( 'View %s', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'view_items' => sprintf( __( 'View %s', 'hifibots-ai-agents' ), $label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'search_items' => sprintf( __( 'Search %s', 'hifibots-ai-agents' ), $label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'not_found' => sprintf( __( 'No %s found', 'hifibots-ai-agents' ), strtolower( $label ) ),
        /* translators: %s: a dynamic value inserted at runtime */
        'not_found_in_trash' => sprintf( __( 'No %s found in Trash', 'hifibots-ai-agents' ), strtolower( $label ) ),
        /* translators: %s: a dynamic value inserted at runtime */
        'parent_item_colon' => sprintf( __( 'Parent %s:', 'hifibots-ai-agents' ), $singular_label ),
        'featured_image' => __( 'Featured Image', 'hifibots-ai-agents' ),
        'set_featured_image' => __( 'Set featured image', 'hifibots-ai-agents' ),
        'remove_featured_image' => __( 'Remove featured image', 'hifibots-ai-agents' ),
        'use_featured_image' => __( 'Use as featured image', 'hifibots-ai-agents' ),
        /* translators: %s: a dynamic value inserted at runtime */
        'archives' => sprintf( __( '%s Archives', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'insert_into_item' => sprintf( __( 'Insert into %s', 'hifibots-ai-agents' ), strtolower( $singular_label ) ),
        /* translators: %s: a dynamic value inserted at runtime */
        'uploaded_to_this_item' => sprintf( __( 'Uploaded to this %s', 'hifibots-ai-agents' ), strtolower( $singular_label ) ),
        /* translators: %s: a dynamic value inserted at runtime */
        'filter_items_list' => sprintf( __( 'Filter %s list', 'hifibots-ai-agents' ), strtolower( $label ) ),
        /* translators: %s: a dynamic value inserted at runtime */
        'items_list_navigation' => sprintf( __( '%s list navigation', 'hifibots-ai-agents' ), $label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'items_list' => sprintf( __( '%s list', 'hifibots-ai-agents' ), $label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'attributes' => sprintf( __( '%s Attributes', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'item_published' => sprintf( __( '%s published.', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'item_published_privately' => sprintf( __( '%s published privately.', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'item_reverted_to_draft' => sprintf( __( '%s reverted to draft.', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'item_scheduled' => sprintf( __( '%s scheduled.', 'hifibots-ai-agents' ), $singular_label ),
        /* translators: %s: a dynamic value inserted at runtime */
        'item_updated' => sprintf( __( '%s updated.', 'hifibots-ai-agents' ), $singular_label ),
    );
}

/**
 * Create CPT inside ACF's own store so it shows in ACF -> Post Types.
 *
 * Uses acf_update_post_type() (ACF free 6.1+), which persists the post type as
 * an 'acf-post-type' entry that ACF registers on every init and exposes in its
 * dashboard for the site owner to manage.
 */
function hifibots_ed_create_cpt_via_acf( $cpt_slug, $label, $singular_label, $description, $hierarchical = false ) {
    $hierarchical = (bool) $hierarchical;
    // 'page-attributes' is what surfaces the Parent selector in the editor;
    // without it a hierarchical type is only nestable via the API, not the UI.
    $acf_supports = array( 'title', 'editor', 'thumbnail' );
    if ( $hierarchical ) {
        $acf_supports[] = 'page-attributes';
    }

    // ACF-internal post type data structure (matches what the ACF -> Post Types
    // UI saves), so the CPT is a first-class, editable ACF post type.
    $acf_post_type = array(
        'ID' => 0,
        'key' => $cpt_slug,
        'title' => $label,
        'menu_order' => 0,
        'active' => true,
        'post_type' => $cpt_slug,
        'singular_label' => $singular_label,
        'plural_label' => $label,
        'description' => $description,
        'public' => 1,
        'publicly_queryable' => 1,
        'show_ui' => 1,
        'show_in_menu' => 1,
        'show_in_nav_menus' => 1,
        'show_in_admin_bar' => 1,
        'show_in_rest' => 1,
        'rest_base' => $cpt_slug,
        'rest_controller_class' => '',
        'rest_namespace' => 'wp/v2',
        'has_archive' => 1,
        'has_archive_slug' => '',
        'exclude_from_search' => 0,
        'capability_type' => 'post',
        'hierarchical' => $hierarchical ? 1 : 0,
        'can_export' => 1,
        'delete_with_user' => 0,
        'supports' => $acf_supports,
        'taxonomies' => array(),
        'rewrite' => 1,
        'rewrite_slug' => $cpt_slug,
        'rewrite_withfront' => 1,
        'query_var' => 1,
        'query_var_slug' => $cpt_slug,
        'menu_position' => '',
        'menu_icon' => 'dashicons-admin-post',
        'labels' => hifibots_ed_cpt_labels( $label, $singular_label ),
    );

    $result = acf_update_post_type( $acf_post_type );

    if ( ! $result || is_wp_error( $result ) ) {
        return new WP_Error(
            'acf_cpt_failed',
            /* translators: %s: a dynamic value inserted at runtime */
            sprintf( __( 'Failed to create CPT via ACF: %s', 'hifibots-ai-agents' ),
                is_wp_error( $result ) ? $result->get_error_message() : __( 'Unknown error', 'hifibots-ai-agents' ) ),
            array( 'status' => 500 )
        );
    }

    flush_rewrite_rules( false );

    return array(
        'success' => true,
        /* translators: %s: a dynamic value inserted at runtime */
        'message' => sprintf( __( 'Custom post type "%s" created successfully via ACF.', 'hifibots-ai-agents' ), $cpt_slug ),
        'cpt_slug' => $cpt_slug,
        'method' => 'acf',
        'acf_post_id' => isset( $result['ID'] ) ? $result['ID'] : 0,
    );
}

/**
 * Fallback CPT creation for sites without ACF.
 *
 * Persists the definition in the plugin's own (prefixed) option and registers
 * it natively so the post type survives future requests.
 */
function hifibots_ed_create_cpt_native( $cpt_slug, $label, $singular_label, $description, $hierarchical = false ) {
    $stored = get_option( 'hifibots_ed_cpts', array() );
    if ( ! is_array( $stored ) ) {
        $stored = array();
    }
    $stored[ $cpt_slug ] = array(
        'label' => $label,
        'singular_label' => $singular_label,
        'description' => $description,
        'hierarchical' => (bool) $hierarchical,
    );
    update_option( 'hifibots_ed_cpts', $stored, false );

    hifibots_ed_register_stored_cpt( $cpt_slug, $stored[ $cpt_slug ] );
    flush_rewrite_rules( false );

    return array(
        'success' => true,
        /* translators: %s: a dynamic value inserted at runtime */
        'message' => sprintf( __( 'Custom post type "%s" created successfully.', 'hifibots-ai-agents' ), $cpt_slug ),
        'cpt_slug' => $cpt_slug,
        'method' => 'native',
    );
}

/**
 * Register a single stored (native fallback) CPT with WordPress.
 */
function hifibots_ed_register_stored_cpt( $cpt_slug, $data ) {
    $label = isset( $data['label'] ) ? $data['label'] : $cpt_slug;
    $singular_label = isset( $data['singular_label'] ) ? $data['singular_label'] : $label;
    $hierarchical = ! empty( $data['hierarchical'] );

    // 'page-attributes' is what exposes the Parent selector in the editor, and
    // WordPress only honours post_parent on a hierarchical type — both are
    // required for a nested knowledge base to keep its tree.
    $supports = array( 'title', 'editor', 'thumbnail' );
    if ( $hierarchical ) {
        $supports[] = 'page-attributes';
    }

    register_post_type( $cpt_slug, array(
        'labels' => hifibots_ed_cpt_labels( $label, $singular_label ),
        'description' => isset( $data['description'] ) ? $data['description'] : '',
        'public' => true,
        'hierarchical' => $hierarchical,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => true,
        'show_in_rest' => true,
        'rest_base' => $cpt_slug,
        'has_archive' => true,
        'supports' => $supports,
        'rewrite' => array( 'slug' => $cpt_slug, 'hierarchical' => $hierarchical ),
    ) );
}

/**
 * Re-register all natively-stored CPTs on each request so they persist.
 */
function hifibots_ed_register_all_stored_cpts() {
    $stored = get_option( 'hifibots_ed_cpts', array() );
    if ( ! is_array( $stored ) ) {
        return;
    }
    foreach ( $stored as $cpt_slug => $data ) {
        if ( ! post_type_exists( $cpt_slug ) ) {
            hifibots_ed_register_stored_cpt( $cpt_slug, is_array( $data ) ? $data : array() );
        }
    }
}
add_action( 'init', 'hifibots_ed_register_all_stored_cpts' );

/**
 * List Custom Post Types
 */
function hifibots_ed_list_cpts( $request ) {
    $post_types = get_post_types( array( 
        'public' => true,
        '_builtin' => false 
    ), 'objects' );

    $custom_cpts = array();
    foreach ( $post_types as $cpt ) {
        $custom_cpts[] = array(
            'slug' => $cpt->name,
            'label' => $cpt->label,
            'singular_label' => $cpt->labels->singular_name,
            'description' => $cpt->description,
            'supports' => get_all_post_type_supports( $cpt->name ),
        );
    }

    return array(
        'success' => true,
        /* translators: %s: a dynamic value inserted at runtime */
        'message' => sprintf( __( 'Found %d custom post types.', 'hifibots-ai-agents' ), count( $custom_cpts ) ),
        'cpts' => $custom_cpts
    );
}

/**
 * Create ACF Field Group for CPT
 */
function hifibots_ed_create_acf_fields( $request ) {
    if ( ! function_exists( 'acf_import_field_group' ) ) {
        return new WP_Error( 
            'acf_missing', 
            __( 'Advanced Custom Fields plugin is not active.', 'hifibots-ai-agents' ), 
            array( 'status' => 500 ) 
        );
    }

    $cpt_slug = $request->get_param( 'cpt_slug' );
    $fields_data = $request->get_param( 'fields' ) ?: array();

    if ( ! post_type_exists( $cpt_slug ) ) {
        return new WP_Error( 'cpt_not_found', 'Custom post type does not exist.', array( 'status' => 404 ) );
    }

    $post_type_obj = get_post_type_object( $cpt_slug );
    $title = $post_type_obj ? $post_type_obj->labels->name . ' Fields' : ucfirst( $cpt_slug ) . ' Fields';

    // Create the field group
    $field_group = array(
        'key' => 'group_' . $cpt_slug . '_' . uniqid(),
        'title' => $title,
        'fields' => array(), // Will be populated below
        'location' => array(
            array(
                array(
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => $cpt_slug,
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'hide_on_screen' => '',
        'active' => true,
        /* translators: %s: a dynamic value inserted at runtime */
        'description' => sprintf( __( 'Custom fields for %s post type', 'hifibots-ai-agents' ), $cpt_slug ),
    );

    // Process fields from the request
    $prepared_fields = hifibots_ed_prepare_acf_fields( $fields_data );
    $field_group['fields'] = $prepared_fields;

    // Import the field group — persists to the database (not just in-memory).
    $result = acf_import_field_group( $field_group );

    if ( ! $result ) {
        return new WP_Error( 
            'acf_import_failed', 
            __( 'Failed to create ACF field group.', 'hifibots-ai-agents' ), 
            array( 'status' => 500 ) 
        );
    }

    return array(
        'success'         => true,
        /* translators: 1: ACF field group title, 2: custom post type slug */
        'message'         => sprintf( __( 'ACF field group "%1$s" created successfully for CPT "%2$s".', 'hifibots-ai-agents' ), $title, $cpt_slug ),
        'field_group_id'  => $result['ID'],
        'field_group_key' => $result['key'],
        'cpt_slug'        => $cpt_slug,
        'fields_count'    => count( $prepared_fields ),
    );
}

/**
 * Prepare ACF fields from request data
 */
function hifibots_ed_prepare_acf_fields( $fields_data ) {
    if ( empty( $fields_data ) || ! is_array( $fields_data ) ) {
        return array();
    }
    
    $prepared_fields = array();
    
    foreach ( $fields_data as $field ) {
        if ( ! is_array( $field ) || empty( $field['name'] ) || empty( $field['type'] ) ) {
            continue;
        }
        
        $field_key = 'field_' . uniqid();
        $prepared_field = array(
            'key' => $field_key,
            'label' => $field['label'] ?? ucwords( str_replace( '_', ' ', $field['name'] ) ),
            'name' => sanitize_key( $field['name'] ),
            'type' => sanitize_text_field( $field['type'] ),
            'instructions' => $field['instructions'] ?? '',
            'required' => $field['required'] ?? false,
            'conditional_logic' => 0,
            'wrapper' => array(
                'width' => '',
                'class' => '',
                'id' => '',
            ),
            'default_value' => $field['default_value'] ?? '',
        );
        
        // Add type-specific properties
        switch ( $field['type'] ) {
            case 'text':
            case 'textarea':
                $prepared_field['maxlength'] = $field['maxlength'] ?? null;
                $prepared_field['placeholder'] = $field['placeholder'] ?? '';
                break;
                
            case 'number':
                $prepared_field['min'] = $field['min'] ?? null;
                $prepared_field['max'] = $field['max'] ?? null;
                $prepared_field['step'] = $field['step'] ?? null;
                $prepared_field['placeholder'] = $field['placeholder'] ?? '';
                break;
                
            case 'select':
            case 'checkbox':
            case 'radio':
                $prepared_field['choices'] = $field['choices'] ?? array();
                $prepared_field['allow_null'] = (bool) ( $field['allow_null'] ?? false );
                $prepared_field['multiple'] = (bool) ( $field['multiple'] ?? false );
                break;
                
            case 'true_false':
                $prepared_field['ui'] = (bool) ( $field['ui'] ?? false );
                break;
                
            case 'date_picker':
                $prepared_field['display_format'] = $field['display_format'] ?? 'd/m/Y';
                $prepared_field['return_format'] = $field['return_format'] ?? 'd/m/Y';
                $prepared_field['first_day'] = $field['first_day'] ?? 1;
                break;
                
            case 'image':
            case 'file':
                $prepared_field['return_format'] = $field['return_format'] ?? 'array';
                $prepared_field['preview_size'] = $field['preview_size'] ?? 'medium';
                $prepared_field['library'] = $field['library'] ?? 'all';
                break;
        }
        
        $prepared_fields[] = $prepared_field;
    }
    
    return $prepared_fields;
}

/**
 * Get all ACF field group definitions
 */
function hifibots_ed_get_acf_definitions( $request ) {
    if ( ! function_exists( 'acf_get_field_groups' ) ) {
        return new WP_Error( 
            'acf_missing', 
            __( 'Advanced Custom Fields plugin is not active.', 'hifibots-ai-agents' ), 
            array( 'status' => 500 ) 
        );
    }
    
    $field_groups = acf_get_field_groups();
    $formatted_groups = array();
    
    foreach ( $field_groups as $group ) {
        $group_fields = acf_get_fields( $group['key'] );
        $formatted_fields = array();
        
        if ( $group_fields ) {
            foreach ( $group_fields as $field ) {
                $formatted_fields[] = hifibots_ed_format_acf_field( $field );
            }
        }
        
        $formatted_groups[] = array(
            'group_key' => $group['key'],
            'title' => $group['title'],
            'fields' => $formatted_fields,
            'location' => $group['location'] ?? array()
        );
    }
    
    return array(
        'success' => true,
        /* translators: %s: a dynamic value inserted at runtime */
        'message' => sprintf( __( 'Found %d ACF field groups.', 'hifibots-ai-agents' ), count( $formatted_groups ) ),
        'field_groups' => $formatted_groups
    );
}

/**
 * Get ACF definitions for specific CPT
 */
function hifibots_ed_get_acf_definitions_for_cpt( $request ) {
    if ( ! function_exists( 'acf_get_field_groups' ) ) {
        return new WP_Error( 
            'acf_missing', 
            __( 'Advanced Custom Fields plugin is not active.', 'hifibots-ai-agents' ), 
            array( 'status' => 500 ) 
        );
    }
    
    $cpt_slug = $request->get_param( 'cpt_slug' );
    
    // Get field groups for this CPT
    $field_groups = acf_get_field_groups( array( 'post_type' => $cpt_slug ) );
    $formatted_groups = array();
    
    foreach ( $field_groups as $group ) {
        $group_fields = acf_get_fields( $group['key'] );
        $formatted_fields = array();
        
        if ( $group_fields ) {
            foreach ( $group_fields as $field ) {
                $formatted_fields[] = hifibots_ed_format_acf_field( $field );
            }
        }
        
        $formatted_groups[] = array(
            'group_key' => $group['key'],
            'title' => $group['title'],
            'fields' => $formatted_fields,
        );
    }
    
    return array(
        'success' => true,
        'cpt_slug' => $cpt_slug,
        'field_groups' => $formatted_groups
    );
}

/**
 * Format ACF field for API response
 */
function hifibots_ed_format_acf_field( $field ) {
    $formatted = array(
        'key' => $field['key'],
        'label' => $field['label'],
        'name' => $field['name'],
        'type' => $field['type'],
        'instructions' => $field['instructions'] ?? '',
        'required' => $field['required'] ?? false,
        'default_value' => $field['default_value'] ?? '',
    );
    
    // Add type-specific properties
    switch ( $field['type'] ) {
        case 'text':
        case 'textarea':
            $formatted['maxlength'] = $field['maxlength'] ?? null;
            $formatted['placeholder'] = $field['placeholder'] ?? '';
            break;
            
        case 'number':
            $formatted['min'] = $field['min'] ?? null;
            $formatted['max'] = $field['max'] ?? null;
            $formatted['step'] = $field['step'] ?? null;
            $formatted['placeholder'] = $field['placeholder'] ?? '';
            break;
            
        case 'select':
        case 'checkbox':
        case 'radio':
            $formatted['choices'] = $field['choices'] ?? array();
            $formatted['default_value'] = $field['default_value'] ?? '';
            $formatted['allow_null'] = $field['allow_null'] ?? 0;
            $formatted['multiple'] = $field['multiple'] ?? 0;
            $formatted['ui'] = $field['ui'] ?? 0;
            break;
            
        case 'true_false':
            $formatted['default_value'] = $field['default_value'] ?? 0;
            $formatted['ui'] = $field['ui'] ?? 1;
            break;
            
        case 'date_picker':
            $formatted['display_format'] = $field['display_format'] ?? 'd/m/Y';
            $formatted['return_format'] = $field['return_format'] ?? 'd/m/Y';
            $formatted['first_day'] = $field['first_day'] ?? 1;
            break;
            
        case 'image':
            $formatted['return_format'] = $field['return_format'] ?? 'array';
            $formatted['preview_size'] = $field['preview_size'] ?? 'medium';
            $formatted['library'] = $field['library'] ?? 'all';
            break;
    }
    
    return $formatted;
}

?>
