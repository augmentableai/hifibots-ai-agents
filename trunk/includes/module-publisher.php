<?php
/**
 * HiFi-WP V3 publisher compatibility module.
 *
 * Lifted from HiFi-WP Publisher 3.1.1. Keep public routes/function names
 * stable; V3 owns the admin settings screen and mirrors options for this file.
 *
 * Affiliate /go redirects and REST helpers are local WordPress functionality.
 * Backend agents may call these routes when publishing; no license gate here.
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

if ( ! defined( 'HIFIBOTS_EA2_VERSION' ) ) {
    define( 'HIFIBOTS_EA2_VERSION', defined( 'HIFIBOTS_V3_VERSION' ) ? HIFIBOTS_V3_VERSION : '3.1.1' );
}

// ---------------------------------------------------------------------------
// Editor module load
// ---------------------------------------------------------------------------
$hifibots_ea2_editor_file = plugin_dir_path( __FILE__ ) . 'module-editor.php';
if ( file_exists( $hifibots_ea2_editor_file ) ) {
    require_once $hifibots_ea2_editor_file;
} else {
    add_action(
        'admin_notices',
        function () {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }
            echo '<div class="notice notice-warning"><p>';
            echo esc_html__( 'HiFi-WP Publisher: editor module file is missing. Affiliate features will still work, but editor features are disabled.', 'hifibots-ai-agents' );
            echo '</p></div>';
        }
    );
}

// ---------------------------------------------------------------------------
// Affiliate module (local prefixed copy)
// ---------------------------------------------------------------------------
if ( ! defined( 'HIFIBOTS_V3_MODE' ) ) {
    add_action( 'admin_init', 'hifibots_ea2_admin_init' );
}
add_action( 'rest_api_init', 'hifibots_ea2_register_routes' );
add_action( 'init', 'hifibots_ea2_register_rewrite_rules' );
add_action( 'init', 'hifibots_ea2_maybe_flush_go_rewrite', 99 );
// Priority 1 so /go/ redirects win over WP's canonical redirect / 404 handling.
add_action( 'template_redirect', 'hifibots_ea2_handle_go_redirect', 1 );
add_filter( 'query_vars', 'hifibots_ea2_add_query_vars' );

function hifibots_ea2_admin_init() {
    register_setting(
        'hifibots_ea2_settings_group',
        'hifibots_ea2_options',
        array( 'sanitize_callback' => 'hifibots_ea2_sanitize_options' )
    );

    add_settings_section(
        'hifibots_ea2_main',
        __( 'Affiliate Links', 'hifibots-ai-agents' ),
        null,
        'hifibots_ed_settings'
    );

    add_settings_field(
        'hifibots_ea2_default_adapter',
        __( 'Default Link Adapter', 'hifibots-ai-agents' ),
        'hifibots_ea2_default_adapter_field_cb',
        'hifibots_ed_settings',
        'hifibots_ea2_main'
    );
}

function hifibots_ea2_sanitize_options( $input ) {
    $clean = array();
    $adapter = sanitize_key( $input['default_adapter'] ?? 'native' );
    $clean['default_adapter'] = in_array( $adapter, array( 'native', 'pretty_links', 'thirsty_affiliates' ), true )
        ? $adapter
        : 'native';
    return $clean;
}

function hifibots_ea2_default_adapter_field_cb() {
    $opts = get_option( 'hifibots_ea2_options', array() );
    $current = $opts['default_adapter'] ?? 'native';
    $options = array(
        'native'             => __( 'Native WordPress redirect', 'hifibots-ai-agents' ),
        'pretty_links'       => __( 'Pretty Links', 'hifibots-ai-agents' ),
        'thirsty_affiliates' => __( 'ThirstyAffiliates', 'hifibots-ai-agents' ),
    );
    foreach ( $options as $val => $label ) {
        $checked = ( (string) $current === (string) $val ) ? 'checked' : '';
        echo "<label><input type='radio' name='hifibots_ea2_options[default_adapter]' value='" . esc_attr( $val ) . "' " . esc_attr( $checked ) . " /> " . esc_html( $label ) . "</label><br />";
    }
}

function hifibots_ea2_register_routes() {
    register_rest_route(
        'hifi-wp/v1',
        '/affiliate/create-link',
        array(
            'methods'             => 'POST',
            'callback'            => 'hifibots_ea2_create_link_callback',
            'permission_callback' => 'hifibots_ea2_api_key_permission_callback',
            'args'                => array(
                'slug' => array(
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_title',
                ),
                'destination_url' => array(
                    'required'          => true,
                    'sanitize_callback' => 'esc_url_raw',
                ),
                'title' => array(
                    'required'          => false,
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'adapter' => array(
                    'required'          => false,
                    'default'           => 'native',
                    'sanitize_callback' => 'sanitize_key',
                ),
            ),
        )
    );

    // Public capability ping (no auth) so the backend can detect plugin presence + version.
    register_rest_route(
        'hifi-wp/v1',
        '/ping',
        array(
            'methods'             => 'GET',
            'callback'            => 'hifibots_ea2_ping_callback',
            'permission_callback' => '__return_true',
        )
    );

    // Media sideload (recommended path): WP downloads the image from a remote URL
    // server-side and inserts it into the media library. Bypasses our backend's
    // upload size limits and dodges client-side body-size restrictions.
    register_rest_route(
        'hifi-wp/v1',
        '/media/sideload',
        array(
            'methods'             => 'POST',
            'callback'            => 'hifibots_ea2_media_sideload_callback',
            'permission_callback' => 'hifibots_ea2_api_key_permission_callback',
            'args'                => array(
                'source_url' => array(
                    'required'          => true,
                    'sanitize_callback' => 'esc_url_raw',
                ),
                'filename' => array(
                    'required'          => false,
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_file_name',
                ),
                'alt_text' => array(
                    'required'          => false,
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'post_id' => array(
                    'required'          => false,
                    'default'           => 0,
                    'sanitize_callback' => 'absint',
                ),
            ),
        )
    );

    // Direct multipart upload with MIME whitelist + content-sniff bypass.
    // Use this when GCS public URL is unavailable or the host blocks remote downloads
    // from /media/sideload. Requires the file in the multipart body.
    register_rest_route(
        'hifi-wp/v1',
        '/media/upload',
        array(
            'methods'             => 'POST',
            'callback'            => 'hifibots_ea2_media_upload_callback',
            'permission_callback' => 'hifibots_ea2_api_key_permission_callback',
        )
    );
}

/**
 * Which on-site affiliate adapters this site can actually serve. The HiFiBots
 * UI uses these to only offer adapters that are installed; 'native' is always
 * available because it's built into this plugin. Reported as capability flags
 * ('affiliate_pretty_links', 'affiliate_thirsty_affiliates') so the existing
 * flat capabilities list stays backward-compatible.
 */
function hifibots_ea2_affiliate_adapter_caps() {
    $caps = array( 'affiliate_native' );
    if ( class_exists( 'PrliLink' ) ) {
        $caps[] = 'affiliate_pretty_links';
    }
    if ( class_exists( 'ThirstyAffiliates' ) || defined( 'TA_VERSION' ) ) {
        $caps[] = 'affiliate_thirsty_affiliates';
    }
    return $caps;
}

function hifibots_ea2_ping_callback( WP_REST_Request $request ) {
    if ( defined( 'HIFIBOTS_V3_MODE' ) ) {
        return rest_ensure_response( array(
            'plugin'       => 'hifi-wp',
            'version'      => HIFIBOTS_EA2_VERSION,
            'wp_version'   => get_bloginfo( 'version' ),
            'capabilities' => array_merge( array(
                'core',
                'publisher',
                'editor',
                'affiliate',
                'media_sideload',
                'media_upload_unrestricted',
                'cpt_acf',
                'acf_values',
                'chat_launch',
                'floating_widget',
                'rag_page_context',
            ), hifibots_ea2_affiliate_adapter_caps() ),
            'site_url'     => home_url( '/' ),
        ) );
    }

    $capabilities = array( 'affiliate', 'media_sideload', 'media_upload_unrestricted' );
    if ( function_exists( 'hifibots_ea2_editor_active' ) || file_exists( plugin_dir_path( __FILE__ ) . 'hifi-wp-editor.php' ) ) {
        $capabilities[] = 'editor';
    }
    $capabilities = array_merge( $capabilities, hifibots_ea2_affiliate_adapter_caps() );
    return rest_ensure_response( array(
        'plugin'        => 'hifi-wp-publisher',
        'version'       => HIFIBOTS_EA2_VERSION,
        'wp_version'    => get_bloginfo( 'version' ),
        'capabilities'  => $capabilities,
        'site_url'      => home_url( '/' ),
    ) );
}

/**
 * Restore WordPress core image MIME defaults for a single request.
 *
 * Some managed and shared hosts ship locked-down `upload_mimes` filters that
 * strip standard PNG/JPEG/WebP types from the whitelist, causing legitimate
 * image uploads to fail with 415 / `disallowed_mime_type`. This helper:
 *
 * 1. Re-adds ONLY the image MIME types already present in WordPress core's
 *    `wp_get_mime_types()` defaults (PNG, JPEG, GIF, WebP, AVIF). It does
 *    NOT introduce any non-standard or executable types.
 * 2. For `wp_check_filetype_and_ext`, only overrides the result when WP's
 *    own filename-based check (`wp_check_filetype`) already accepts the
 *    extension. This preserves WP's filename validation; we never silently
 *    approve a file WP itself rejects on filename grounds.
 * 3. Removes both filters in a `finally` block so the relaxation is strictly
 *    scoped to the current admin-authenticated request.
 *
 * Only invoked from REST routes guarded by `manage_options`, so a non-admin
 * cannot trigger it.
 */
function hifibots_ea2_with_relaxed_uploads( $callback ) {
    $core_image_types = array(
        'png'           => 'image/png',
        'jpg|jpeg|jpe'  => 'image/jpeg',
        'gif'           => 'image/gif',
        'webp'          => 'image/webp',
        'avif'          => 'image/avif',
    );
    $allowed_extensions = array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif' );

    $allow_mimes = function ( $mimes ) use ( $core_image_types ) {
        foreach ( $core_image_types as $pattern => $type ) {
            if ( ! isset( $mimes[ $pattern ] ) ) {
                $mimes[ $pattern ] = $type;
            }
        }
        return $mimes;
    };
    $allow_filetype = function ( $data, $file, $filename, $mimes, $real_mime = '' ) use ( $allowed_extensions ) {
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, $allowed_extensions, true ) ) {
            return $data;
        }
        // Run WP's own filename check first; only override when WP itself
        // accepts the filename. This preserves filename-level validation
        // and only fixes hosts that strip image MIMEs from `upload_mimes`.
        $wp_check = wp_check_filetype( $filename, $mimes );
        if ( empty( $wp_check['ext'] ) || empty( $wp_check['type'] ) ) {
            return $data;
        }
        return array(
            'ext'             => $wp_check['ext'],
            'type'            => $wp_check['type'],
            'proper_filename' => $filename,
        );
    };
    add_filter( 'upload_mimes', $allow_mimes, 99 );
    add_filter( 'wp_check_filetype_and_ext', $allow_filetype, 99, 5 );
    try {
        return call_user_func( $callback );
    } finally {
        remove_filter( 'upload_mimes', $allow_mimes, 99 );
        remove_filter( 'wp_check_filetype_and_ext', $allow_filetype, 99 );
    }
}

function hifibots_ea2_media_sideload_callback( WP_REST_Request $request ) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $source_url = $request->get_param( 'source_url' );
    $filename   = $request->get_param( 'filename' );
    $alt_text   = $request->get_param( 'alt_text' );
    $post_id    = (int) $request->get_param( 'post_id' );

    if ( empty( $source_url ) ) {
        return new WP_Error( 'missing_source_url', 'source_url is required.', array( 'status' => 400 ) );
    }

    // Validate the remote URL: only http(s), no internal/loopback abuse, and
    // pass WP's own URL validator (which respects `http_request_host_is_external`).
    $scheme = strtolower( (string) wp_parse_url( $source_url, PHP_URL_SCHEME ) );
    if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
        return new WP_Error( 'invalid_source_url_scheme', 'source_url must use http or https.', array( 'status' => 400 ) );
    }
    $validated = wp_http_validate_url( $source_url );
    if ( ! $validated ) {
        return new WP_Error( 'invalid_source_url', 'source_url failed validation.', array( 'status' => 400 ) );
    }

    $result = hifibots_ea2_with_relaxed_uploads( function () use ( $validated, $filename, $post_id ) {
        // Download remote file to temp.
        $tmp = download_url( $validated, 60 );
        if ( is_wp_error( $tmp ) ) {
            return $tmp;
        }
        $resolved_filename = $filename;
        if ( empty( $resolved_filename ) ) {
            $path_part = wp_parse_url( $validated, PHP_URL_PATH );
            $resolved_filename = $path_part ? basename( $path_part ) : 'sideload-' . wp_generate_password( 8, false ) . '.png';
        }
        $file_array = array(
            'name'     => $resolved_filename,
            'tmp_name' => $tmp,
        );
        $attach_id = media_handle_sideload( $file_array, $post_id );
        if ( is_wp_error( $attach_id ) ) {
            wp_delete_file( $tmp );
            return $attach_id;
        }
        return $attach_id;
    } );

    if ( is_wp_error( $result ) ) {
        return $result;
    }

    if ( ! empty( $alt_text ) ) {
        update_post_meta( $result, '_wp_attachment_image_alt', $alt_text );
    }

    return rest_ensure_response( array(
        'success'    => true,
        'media_id'   => (int) $result,
        'source_url' => wp_get_attachment_url( $result ),
        'mime_type'  => get_post_mime_type( $result ),
    ) );
}

function hifibots_ea2_media_upload_callback( WP_REST_Request $request ) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $files = $request->get_file_params();
    if ( empty( $files['file'] ) ) {
        return new WP_Error( 'missing_file', 'Multipart file field "file" is required.', array( 'status' => 400 ) );
    }
    $alt_text = sanitize_text_field( $request->get_param( 'alt_text' ) ?? '' );
    $post_id  = (int) ( $request->get_param( 'post_id' ) ?? 0 );

    $upload_overrides = array( 'test_form' => false );

    $result = hifibots_ea2_with_relaxed_uploads( function () use ( $files, $upload_overrides, $post_id ) {
        $movefile = wp_handle_upload( $files['file'], $upload_overrides );
        if ( isset( $movefile['error'] ) ) {
            return new WP_Error( 'upload_failed', $movefile['error'], array( 'status' => 422 ) );
        }
        $attach_id = wp_insert_attachment(
            array(
                'guid'           => $movefile['url'],
                'post_mime_type' => $movefile['type'],
                'post_title'     => sanitize_file_name( pathinfo( $movefile['file'], PATHINFO_FILENAME ) ),
                'post_content'   => '',
                'post_status'    => 'inherit',
            ),
            $movefile['file'],
            $post_id
        );
        if ( is_wp_error( $attach_id ) || empty( $attach_id ) ) {
            return $attach_id ?: new WP_Error( 'attach_failed', 'wp_insert_attachment returned 0', array( 'status' => 500 ) );
        }
        $attach_data = wp_generate_attachment_metadata( $attach_id, $movefile['file'] );
        wp_update_attachment_metadata( $attach_id, $attach_data );
        return $attach_id;
    } );

    if ( is_wp_error( $result ) ) {
        return $result;
    }
    if ( ! empty( $alt_text ) ) {
        update_post_meta( $result, '_wp_attachment_image_alt', $alt_text );
    }
    return rest_ensure_response( array(
        'success'    => true,
        'media_id'   => (int) $result,
        'source_url' => wp_get_attachment_url( $result ),
        'mime_type'  => get_post_mime_type( $result ),
    ) );
}

function hifibots_ea2_api_key_permission_callback( WP_REST_Request $request ) {
    // Affiliate link creation requires WordPress admin privileges.
    // The HifiBots backend authenticates via WordPress application password (Basic auth).
    return current_user_can( 'manage_options' );
}

function hifibots_ea2_create_link_callback( WP_REST_Request $request ) {
    $slug = $request->get_param( 'slug' );
    $destination_url = $request->get_param( 'destination_url' );
    $title = $request->get_param( 'title' ) ?: $slug;
    $adapter = $request->get_param( 'adapter' );
    $opts = get_option( 'hifibots_ea2_options', array() );
    // HiFiBots is the source of truth: obey the adapter it sends verbatim. Only
    // fall back to the site-local default when no adapter is supplied at all
    // (e.g. a manual/legacy call).
    if ( empty( $adapter ) ) {
        $adapter = $opts['default_adapter'] ?? 'native';
    }

    switch ( $adapter ) {
        case 'pretty_links':
            return hifibots_ea2_create_pretty_link( $slug, $destination_url, $title );
        case 'thirsty_affiliates':
            return hifibots_ea2_create_thirsty_link( $slug, $destination_url, $title );
        default:
            return hifibots_ea2_create_native_link( $slug, $destination_url, $title );
    }
}

function hifibots_ea2_create_pretty_link( $slug, $destination_url, $title ) {
    if ( ! class_exists( 'PrliLink' ) ) {
        return new WP_Error( 'pretty_links_missing', 'Pretty Links plugin is not active.', array( 'status' => 422 ) );
    }

    // Pretty Links stores links in its own table via the PrliLink model.
    $link = new PrliLink();
    $link_id = $link->create( array(
        'url'           => $destination_url,
        'slug'          => $slug,
        'name'          => $title,
        'redirect_type' => '302',
        'nofollow'      => 1,
        'track_me'      => 1,
    ) );

    if ( empty( $link_id ) ) {
        return new WP_Error( 'pretty_links_create_failed', 'Failed to create Pretty Links redirect.', array( 'status' => 500 ) );
    }

    $pretty_url = home_url( '/' . $slug );
    if ( class_exists( 'PrliUtils' ) ) {
        $prli_utils = new PrliUtils();
        if ( method_exists( $prli_utils, 'get_pretty_link_url' ) ) {
            $pretty_url = $prli_utils->get_pretty_link_url( $slug );
        }
    }

    return rest_ensure_response( array(
        'link_id'      => $link_id,
        'redirect_url' => $pretty_url,
        'adapter'      => 'pretty_links',
        'slug'         => $slug,
    ) );
}

function hifibots_ea2_create_thirsty_link( $slug, $destination_url, $title ) {
    if ( ! class_exists( 'ThirstyAffiliates' ) && ! defined( 'TA_VERSION' ) ) {
        return new WP_Error( 'thirsty_affiliates_missing', 'ThirstyAffiliates plugin is not active.', array( 'status' => 422 ) );
    }
    $post_id = wp_insert_post( array(
        'post_type'   => 'thirstylink',
        'post_title'  => $title,
        'post_status' => 'publish',
        'post_name'   => $slug,
    ) );
    if ( is_wp_error( $post_id ) ) {
        return $post_id;
    }
    update_post_meta( $post_id, '_ta_destination_url', $destination_url );
    update_post_meta( $post_id, '_ta_redirect_type', '302' );
    update_post_meta( $post_id, '_ta_no_follow', 'yes' );
    update_post_meta( $post_id, '_ta_open_in_new_tab', 'yes' );
    $actual_slug = get_post_field( 'post_name', $post_id ) ?: $slug;
    $ta_url = get_permalink( $post_id ) ?: home_url( '/recommends/' . $actual_slug );
    return rest_ensure_response( array(
        'link_id'      => $post_id,
        'redirect_url' => $ta_url,
        'adapter'      => 'thirsty_affiliates',
        'slug'         => $actual_slug,
    ) );
}

function hifibots_ea2_create_native_link( $slug, $destination_url, $title ) {
    $registry = get_option( 'hifibots_ea2_link_registry', array() );
    if ( isset( $registry[ $slug ] ) ) {
        $existing = $registry[ $slug ];
        if ( isset( $existing['destination_url'] ) && esc_url_raw( $existing['destination_url'] ) === esc_url_raw( $destination_url ) ) {
            return rest_ensure_response( array(
                'link_id'      => $existing['id'] ?? $slug,
                'redirect_url' => home_url( '/go/' . $slug ),
                'adapter'      => 'native',
                'slug'         => $slug,
            ) );
        }
        return new WP_Error( 'native_link_slug_exists', 'A native affiliate link with this slug already exists.', array( 'status' => 409 ) );
    }

    $max_id = 0;
    foreach ( $registry as $item ) {
        $max_id = max( $max_id, intval( $item['id'] ?? 0 ) );
    }
    $link_id = $max_id + 1;
    $registry[ $slug ] = array(
        'id'              => $link_id,
        'destination_url' => $destination_url,
        'title'           => $title,
        'created_at'      => gmdate( 'c' ),
        'click_count'     => 0,
    );
    update_option( 'hifibots_ea2_link_registry', $registry, false );
    return rest_ensure_response( array(
        'link_id'      => $link_id,
        'redirect_url' => home_url( '/go/' . $slug ),
        'adapter'      => 'native',
        'slug'         => $slug,
    ) );
}

function hifibots_ea2_register_rewrite_rules() {
    add_rewrite_rule( '^go/([a-z0-9\-]+)/?$', 'index.php?hifibots_ea2_go_slug=$matches[1]', 'top' );
}

/**
 * Self-healing rewrite flush.
 *
 * The activation hook only fires on (re)activation, never on a plugin update
 * applied in place. If the `^go/` rewrite rule is introduced or changed by an
 * update — or another plugin/theme re-flushes permalinks while our rule is not
 * yet in the stored set — `/go/{slug}` falls through to the blog instead of
 * redirecting. We bump HIFIBOTS_EA2_REWRITE_VERSION whenever the go-rule changes and
 * flush exactly once per version so the rule is persisted without the admin
 * having to re-save Permalinks.
 */
if ( ! defined( 'HIFIBOTS_EA2_REWRITE_VERSION' ) ) {
    define( 'HIFIBOTS_EA2_REWRITE_VERSION', '2' );
}

function hifibots_ea2_maybe_flush_go_rewrite() {
    if ( get_option( 'hifibots_ea2_rewrite_version' ) === HIFIBOTS_EA2_REWRITE_VERSION ) {
        return;
    }
    // The rule is already registered on this same `init` (priority 10); persist it.
    flush_rewrite_rules( false );
    update_option( 'hifibots_ea2_rewrite_version', HIFIBOTS_EA2_REWRITE_VERSION, false );
}

function hifibots_ea2_add_query_vars( $vars ) {
    $vars[] = 'hifibots_ea2_go_slug';
    return $vars;
}

/**
 * Resolve the requested /go/ slug. Prefers the rewrite-driven query var, but
 * falls back to parsing REQUEST_URI directly so cloaked links keep working even
 * when the rewrite rule has not been flushed into the persistent rule set.
 */
function hifibots_ea2_resolve_go_slug() {
    $slug = get_query_var( 'hifibots_ea2_go_slug' );
    if ( ! empty( $slug ) ) {
        return sanitize_title( $slug );
    }

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    if ( empty( $request_uri ) ) {
        return '';
    }
    $path = wp_parse_url( $request_uri, PHP_URL_PATH );
    if ( empty( $path ) ) {
        return '';
    }
    // Account for subdirectory installs by stripping the home path prefix.
    $home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
    if ( ! empty( $home_path ) && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
        $path = substr( $path, strlen( $home_path ) - 1 );
    }
    if ( preg_match( '#^/go/([a-z0-9\-]+)/?$#i', $path, $m ) ) {
        return sanitize_title( $m[1] );
    }
    return '';
}

/**
 * Resolve the HiFiBots backend base URL. V3 defines HIFIBOTS_V3_API_BASE; the legacy
 * affiliate module used HIFIBOTS_ED_API_BASE. Accept either so the central
 * redirect/click-sync works regardless of which constant the install carries.
 */
function hifibots_ea2_api_base() {
    if ( defined( 'HIFIBOTS_V3_API_BASE' ) && HIFIBOTS_V3_API_BASE ) {
        return rtrim( HIFIBOTS_V3_API_BASE, '/' );
    }
    if ( defined( 'HIFIBOTS_ED_API_BASE' ) && HIFIBOTS_ED_API_BASE ) {
        return rtrim( HIFIBOTS_ED_API_BASE, '/' );
    }
    return '';
}

function hifibots_ea2_handle_go_redirect() {
    $slug = hifibots_ea2_resolve_go_slug();
    if ( empty( $slug ) ) {
        return;
    }
    $registry = get_option( 'hifibots_ea2_link_registry', array() );
    if ( ! isset( $registry[ $slug ] ) ) {
        // Not hosted on-site (e.g. the account uses the central 'hifibots' link
        // mode, so this slug only lives in the HiFiBots backend). Forward to the
        // central /go/ redirect, which resolves the slug and 302s to the real
        // destination. This makes client-domain /go/ links resilient no matter
        // which link mode produced them, instead of dead-ending on the blog.
        $api_base = hifibots_ea2_api_base();
        if ( ! empty( $api_base ) ) {
            // Intentional external redirect to the HiFiBots affiliate resolver;
            // wp_safe_redirect() would block the off-site host. Followed by exit.
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
            wp_redirect( esc_url_raw( $api_base . '/go/' . $slug ), 302 );
            exit;
        }
        return;
    }
    $link = $registry[ $slug ];
    $registry[ $slug ]['click_count'] = ( $registry[ $slug ]['click_count'] ?? 0 ) + 1;
    update_option( 'hifibots_ea2_link_registry', $registry, false );

    // Sync the click to HiFiBots so it shows up in the central Performance
    // dashboard. Non-blocking — never delay the visitor's redirect, and never
    // fail the redirect if the backend is unreachable.
    hifibots_ea2_sync_click_to_hifibots( $slug );

    // Intentional external redirect to the affiliate destination URL;
    // wp_safe_redirect() would block the off-site host. Followed by exit.
    // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
    wp_redirect( esc_url_raw( $link['destination_url'] ), 302 );
    exit;
}

/**
 * Fire-and-forget click report to the HiFiBots backend for native (on-site)
 * affiliate redirects. The backend resolves the account from the (globally
 * unique) slug, so the API key is sent only as a best-effort hint — the ping
 * still works for click analytics if the key is blank.
 */
function hifibots_ea2_sync_click_to_hifibots( $slug ) {
    $api_base = defined( 'HIFIBOTS_ED_API_BASE' ) ? HIFIBOTS_ED_API_BASE : '';
    if ( empty( $api_base ) ) {
        return;
    }

    $opts        = get_option( 'hifibots_ed_options', array() );
    $api_key     = isset( $opts['api_key'] ) ? $opts['api_key'] : '';
    $v3_options  = function_exists( 'hifibots_v3_get_options' ) ? hifibots_v3_get_options() : array();
    $site_id     = isset( $v3_options['site_id'] ) ? $v3_options['site_id'] : '';

    $headers = array( 'Content-Type' => 'application/json' );
    if ( ! empty( $api_key ) ) {
        $headers['X-HifiBots-Key'] = $api_key;
    }

    wp_remote_post(
        trailingslashit( $api_base ) . 'api/affiliate-links/track',
        array(
            'body'      => wp_json_encode( array(
                'slug'     => $slug,
                'site_id'  => $site_id,
                'site_url' => home_url( '/' ),
            ) ),
            'headers'   => $headers,
            'timeout'   => 2,
            'blocking'  => false,
            'sslverify' => true,
        )
    );
}

if ( ! defined( 'HIFIBOTS_V3_MODE' ) ) {
    register_activation_hook( __FILE__, function () {
        hifibots_ea2_register_rewrite_rules();
        flush_rewrite_rules();
    } );

    register_deactivation_hook( __FILE__, function () {
        flush_rewrite_rules();
    } );
}
