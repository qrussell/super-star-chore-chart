<?php
/**
 * Plugin Name: Super Star Chore Chart
 * Plugin URI:  https://chore-chart.cielocloud.org/
 * Description: Family chore chart with isolated App User accounts (Email Login) and Multi-Tenant Families.
 * Version:     2.6.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author:      Cielo Cloud Plugins
 * Author URI:  https://cielocloud.org/
 * License:     GPL v2 or later
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// 1. DEFINE CONSTANTS
define( 'SSCC_VERSION',    '2.6.0' );
define( 'SSCC_DIR',        plugin_dir_path( __FILE__ ) );
define( 'SSCC_URL',        plugin_dir_url( __FILE__ ) );

// 2. REQUIRE FILES IN THE CORRECT ORDER
require_once SSCC_DIR . 'includes/chart.php';
require_once SSCC_DIR . 'includes/auth.php';
require_once SSCC_DIR . 'includes/db.php';
require_once SSCC_DIR . 'includes/login.php';
require_once SSCC_DIR . 'includes/google.php';
require_once SSCC_DIR . 'includes/ajax.php';
require_once SSCC_DIR . 'includes/shortcode.php';
require_once SSCC_DIR . 'admin/settings.php';

// 3. GITHUB UPDATE CHECKER
// With the branch set to main, the checker uses the latest GitHub release, then
// the latest tag (v2.4.8, …), and only falls back to the branch if neither exists.
// Updates install the release's super-star-chore-chart.zip asset (built by
// bin/build-zip.sh in .github/workflows/release.yml), not GitHub's source zip.
if ( file_exists( SSCC_DIR . 'plugin-update-checker/plugin-update-checker.php' ) ) {
    require_once SSCC_DIR . 'plugin-update-checker/plugin-update-checker.php';

    $sscc_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
        'https://github.com/qrussell/super-star-chore-chart/',
        __FILE__,
        'super-star-chore-chart'
    );
    $sscc_update_checker->setBranch( 'main' );
    $sscc_update_checker->getVcsApi()->enableReleaseAssets( '/super-star-chore-chart\.zip$/' );

    // Fills Plugins → View details (tabs, screenshots, banner, icon) from readme.txt and .wordpress-org/.
    require_once SSCC_DIR . 'includes/class-sscc-update-details.php';
    SSCC_Update_Details::init( $sscc_update_checker );
}

/**
 * Data the front end needs. Only the user's id and email are sent to the browser.
 */
function sscc_frontend_config() {
    $opts   = get_option( 'sscc_settings', [] );
    $user   = sscc_get_auth_user();
    $family = $user ? sscc_get_user_family( $user['id'] ) : null;
    return [
        'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
        'nonce'        => wp_create_nonce( 'sscc_nonce' ),
        'authNonce'    => wp_create_nonce( 'sscc_auth_nonce' ),
        'loggedIn'     => (bool) $user,
        'user'         => $user,
        'family'       => $family,
        'pollInterval' => max( 5, intval( $opts['poll_interval'] ?? 15 ) ) * 1000,
        'version'      => SSCC_VERSION,
        'pluginUrl'    => SSCC_URL,
        'isGuest'      => $user ? sscc_is_guest_email( $user['email'] ) : false,
        'swUrl'        => add_query_arg( 'sscc_sw', '1', home_url( '/' ) ),
        'swScope'      => sscc_site_path(),
    ];
}

/** Path of the site root, e.g. "/" or "/blog/". */
function sscc_site_path() {
    return trailingslashit( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) );
}

function sscc_is_chart_page() {
    $post = get_queried_object();
    return is_singular() && $post instanceof WP_Post && has_shortcode( $post->post_content, 'chore_chart' );
}

// 4. ASSET ENQUEUEING
add_action( 'wp_enqueue_scripts', 'sscc_enqueue_assets' );
function sscc_enqueue_assets() {
    if ( ! sscc_is_chart_page() ) return;

    wp_enqueue_style(  'sscc-app', SSCC_URL . 'assets/app.css', [], SSCC_VERSION );
    wp_enqueue_script( 'sscc-app', SSCC_URL . 'assets/app.js',  [], SSCC_VERSION, true );
    wp_add_inline_script( 'sscc-app', 'var SSCC = ' . wp_json_encode( sscc_frontend_config() ) . ';', 'before' );
}

// The chart page is different for every visitor (login state, nonce, family),
// so it must never be served from a page cache.
add_action( 'template_redirect', 'sscc_no_cache_chart_page', 0 );
function sscc_no_cache_chart_page() {
    $is_app_view = isset( $_GET['sscc_view'] ) && $_GET['sscc_view'] === 'app';
    if ( ! $is_app_view && ! sscc_is_chart_page() ) return;
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
}

// 5. ACTIVATION HOOK
register_activation_hook( __FILE__, 'sscc_activate' );
register_deactivation_hook( __FILE__, function() { wp_clear_scheduled_hook( 'sscc_auto_archive' ); } );
function sscc_activate() {
    sscc_maybe_upgrade();

    if ( ! get_option( 'sscc_settings' ) ) {
        add_option( 'sscc_settings', [ 'poll_interval' => 15 ] );
    }
    if ( ! get_page_by_path( 'chore-chart' ) ) {
        wp_insert_post( [
            'post_title'   => 'Chore Chart',
            'post_content' => '[chore_chart]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_name'    => 'chore-chart',
        ] );
    }
}

// 6. TEMPLATES
add_filter( 'theme_page_templates', function( $t ) {
    $t['sscc-full-width.php'] = 'Chore Chart – Full Width';
    return $t;
} );

add_filter( 'template_include', function( $tpl ) {
    if ( is_page() && get_post_meta( get_the_ID(), '_wp_page_template', true ) === 'sscc-full-width.php' ) {
        $f = SSCC_DIR . 'templates/full-width.php';
        if ( file_exists( $f ) ) return $f;
    }
    return $tpl;
} );

// ── Mobile Web App (PWA) Meta Tags ──────────────────────────────────────────
add_action( 'wp_head', 'sscc_mobile_web_app_meta' );
function sscc_mobile_web_app_meta() {
    if ( ! sscc_is_chart_page() ) return;

    $manifest_url = admin_url( 'admin-ajax.php?action=sscc_manifest' );
    $icon_url     = SSCC_URL . 'assets/icon.png';
    ?>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Chores">
    <link rel="apple-touch-icon" href="<?php echo esc_url( $icon_url ); ?>">

    <meta name="mobile-web-app-capable" content="yes">
    <link rel="manifest" href="<?php echo esc_url( $manifest_url ); ?>">
    <?php
}

// ── Service Worker (served from the site root so it can control the installed app) ──
add_action( 'init', 'sscc_serve_service_worker', 0 );
function sscc_serve_service_worker() {
    if ( ! isset( $_GET['sscc_sw'] ) ) return;
    $shell = [
        SSCC_URL . 'assets/app.css?ver=' . SSCC_VERSION,
        SSCC_URL . 'assets/app.js?ver=' . SSCC_VERSION,
        SSCC_URL . 'assets/icon-192.png',
        SSCC_URL . 'assets/icon-512.png',
    ];
    $js = strtr( (string) file_get_contents( SSCC_DIR . 'assets/sw.js' ), [
        '__SSCC_VERSION__'     => SSCC_VERSION,
        '__SSCC_PLUGIN_PATH__' => (string) wp_parse_url( SSCC_URL, PHP_URL_PATH ),
        '__SSCC_SHELL__'       => wp_json_encode( array_map( function( $u ) { return (string) wp_parse_url( $u, PHP_URL_PATH ) . ( strpos( $u, '?' ) ? '?' . wp_parse_url( $u, PHP_URL_QUERY ) : '' ); }, $shell ) ),
    ] );
    nocache_headers();
    header( 'Content-Type: application/javascript; charset=utf-8' );
    header( 'Service-Worker-Allowed: ' . sscc_site_path() );
    echo $js; // phpcs:ignore WordPress.Security.EscapeOutput -- static file with JSON-encoded values
    exit;
}

// ── Pure App iFrame Endpoint ────────────────────────────────────────────────
add_action( 'template_redirect', 'sscc_render_iframe_view' );
function sscc_render_iframe_view() {
    if ( ! isset( $_GET['sscc_view'] ) || $_GET['sscc_view'] !== 'app' ) return;

    if ( isset( $_GET['reset'] ) ) {
        wp_safe_redirect( sscc_add_query_arg_url( 'reset', sanitize_text_field( wp_unslash( $_GET['reset'] ) ) ) );
        exit;
    }

    $cfg = sscc_frontend_config();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>Chore Chart</title>

        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="mobile-web-app-capable" content="yes">
        <link rel="manifest" href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=sscc_manifest' ) ); ?>">
        <link rel="apple-touch-icon" href="<?php echo esc_url( SSCC_URL . 'assets/icon.png' ); ?>">

        <link rel="stylesheet" href="<?php echo esc_url( SSCC_URL . 'assets/app.css?ver=' . SSCC_VERSION ); ?>">
        <style>
            /* Allow Dark Mode auto-switching by referencing variables rather than hardcoded hex colors */
            body { margin: 0; padding: 0; background: var(--bg-color, #f8fafc); font-family: sans-serif; }
            .sscc-pwa-wrapper { max-width: 100%; height: 100vh; overflow-y: auto; }
        </style>
    </head>
    <body>
        <div class="sscc-pwa-wrapper">
            <?php if ( ! $cfg['loggedIn'] ): ?>
                <?php echo do_shortcode( '[chore_chart]' ); ?>
            <?php else: ?>
                <div id="sscc-app"></div>
                <script>var SSCC = <?php echo wp_json_encode( $cfg ); ?>;</script>
                <script src="<?php echo esc_url( SSCC_URL . 'assets/app.js?ver=' . SSCC_VERSION ); ?>" defer></script>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ── Invite (Magic) Links ────────────────────────────────────────────────────
add_action( 'init', 'sscc_process_magic_links' );
function sscc_process_magic_links() {
    if ( ! isset( $_GET['magic'] ) || wp_doing_ajax() ) return;

    global $wpdb;
    $token  = sanitize_text_field( wp_unslash( $_GET['magic'] ) );
    $key    = 'sscc_magic_' . $token;
    $fid    = $token !== '' ? (int) get_transient( $key ) : 0;
    $notice = 'invite_invalid';

    if ( $fid && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sscc_families WHERE id = %d", $fid ) ) ) {
        $user = sscc_get_auth_user();

        if ( ! $user ) {
            // No account on this device: create a guest account and log it in.
            $email = 'guest_' . strtolower( wp_generate_password( 12, false ) ) . '@guest.invalid';
            $hash  = wp_hash_password( wp_generate_password( 32, true, true ) );
            $wpdb->insert( "{$wpdb->prefix}sscc_users", [ 'email' => $email, 'pass_hash' => $hash ], [ '%s', '%s' ] );
            if ( $wpdb->insert_id ) {
                $user = [ 'id' => (int) $wpdb->insert_id, 'email' => $email ];
                sscc_set_auth_cookie( [ 'id' => $user['id'], 'email' => $email, 'pass_hash' => $hash ] );
            }
        }

        if ( $user ) {
            $current = sscc_get_user_family( $user['id'] );
            if ( ! $current ) {
                $wpdb->insert( "{$wpdb->prefix}sscc_members", [ 'family_id' => $fid, 'user_id' => $user['id'], 'role' => 'member' ], [ '%d', '%d', '%s' ] );
                delete_transient( $key ); // single use, only once it has actually been used
                $notice = 'invite_joined';
            } elseif ( $current['id'] === $fid ) {
                $notice = 'invite_joined';
            } else {
                $notice = 'invite_other_family';
            }
        }
    }

    wp_safe_redirect( add_query_arg( 'sscc_notice', $notice, sscc_chart_page_url() ) );
    exit;
}
