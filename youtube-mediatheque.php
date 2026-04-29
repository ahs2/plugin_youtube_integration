<?php
/**
 * Plugin Name:       YouTube Médiathèque
 * Plugin URI:        https://github.com/ahs2/fssp
 * Description:       Médiathèque YouTube avec grille Bulma, infinite scroll, modal vidéo et système de cache transient.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            FSSF
 * License:           GPL-2.0-or-later
 * Text Domain:       youtube-mediatheque
 */

defined( 'ABSPATH' ) || exit;

// ──────────────────────────────────────────────
// Constantes
// ──────────────────────────────────────────────
define( 'YTM_VERSION',  '1.0.0' );
define( 'YTM_DIR',      plugin_dir_path( __FILE__ ) );
define( 'YTM_URL',      plugin_dir_url( __FILE__ ) );
define( 'YTM_BASENAME', plugin_basename( __FILE__ ) );

// ──────────────────────────────────────────────
// Autoload des classes
// ──────────────────────────────────────────────
require_once YTM_DIR . 'includes/class-youtube-api.php';
require_once YTM_DIR . 'includes/class-youtube-admin.php';
require_once YTM_DIR . 'includes/class-youtube-ajax.php';

// ──────────────────────────────────────────────
// Bootstrap
// ──────────────────────────────────────────────
add_action( 'plugins_loaded', 'ytm_init' );

function ytm_init() {
    // Admin
    if ( is_admin() ) {
        new Youtube_Admin();
    }

    // AJAX (connecté + non-connecté pour compatibilité cache public)
    new Youtube_Ajax();

    // Shortcode
    add_shortcode( 'youtube_mediatheque', 'ytm_render_shortcode' );

    // Enqueue frontend
    add_action( 'wp_enqueue_scripts', 'ytm_enqueue_frontend' );
}

// ──────────────────────────────────────────────
// Shortcode
// ──────────────────────────────────────────────
function ytm_render_shortcode( $atts ) {
    $atts = shortcode_atts( [
        'per_page' => 12,
    ], $atts, 'youtube_mediatheque' );

    $per_page = absint( $atts['per_page'] );

    ob_start();
    ?>
    <div id="ytm-app"
         data-nonce="<?php echo esc_attr( wp_create_nonce( 'ytm_load_videos' ) ); ?>"
         data-per-page="<?php echo esc_attr( $per_page ); ?>"
         data-ajaxurl="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>">

        <div id="ytm-grid" class="columns is-multiline is-variable is-3">
            <!-- Les vidéos sont injectées ici via JS -->
        </div>

        <div id="ytm-loader" class="ytm-loader" aria-hidden="true">
            <span class="ytm-spinner"></span>
        </div>

        <div id="ytm-sentinel" aria-hidden="true"></div>

        <p id="ytm-end-message" class="ytm-end-message" style="display:none;">
            <?php esc_html_e( 'Toutes les vidéos ont été chargées.', 'youtube-mediatheque' ); ?>
        </p>
    </div>

    <!-- Modal vidéo -->
    <div id="ytm-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="ytm-modal-title">
        <div class="modal-background" id="ytm-modal-bg"></div>
        <div class="modal-content ytm-modal-content">
            <div id="ytm-modal-body"></div>
        </div>
        <button class="modal-close is-large" id="ytm-modal-close" aria-label="<?php esc_attr_e( 'Fermer', 'youtube-mediatheque' ); ?>"></button>
    </div>
    <?php
    return ob_get_clean();
}

// ──────────────────────────────────────────────
// Enqueue Frontend
// ──────────────────────────────────────────────
function ytm_enqueue_frontend() {
    global $post;

    // Charger les assets si :
    // - le shortcode est dans le contenu de la page
    // - OU si le template de page est notre template médiathèque
    $in_content  = is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'youtube_mediatheque' );
    $in_template = is_page_template( 'fssf-mediatheque.php' );

    if ( ! $in_content && ! $in_template ) {
        return;
    }

    wp_enqueue_style(
        'youtube-mediatheque',
        YTM_URL . 'assets/css/youtube.css',
        [],
        YTM_VERSION
    );

    wp_enqueue_script(
        'youtube-mediatheque',
        YTM_URL . 'assets/js/youtube.js',
        [],
        YTM_VERSION,
        true
    );
}

// ──────────────────────────────────────────────
// Activation / Désactivation
// ──────────────────────────────────────────────
register_activation_hook( __FILE__, 'ytm_activate' );
register_deactivation_hook( __FILE__, 'ytm_deactivate' );

function ytm_activate() {
    // Rien à faire pour l'instant — les options sont créées via Settings API
}

function ytm_deactivate() {
    // Purger tous les transients au désactivation
    ytm_purge_all_cache();
}

/**
 * Purge tous les transients youtube_videos_*
 */
function ytm_purge_all_cache() {
    global $wpdb;
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE '_transient_youtube_videos_%'
            OR option_name LIKE '_transient_timeout_youtube_videos_%'"
    );
}
