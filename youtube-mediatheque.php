<?php
/**
 * Plugin Name:       YouTube Médiathèque
 * Plugin URI:        https://github.com/ahs2/fssp
 * Description:       Médiathèque YouTube autonome (sans framework CSS), infinite scroll, lecteur intégré et cache transient.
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

    // Fallback si l'utilisateur a saisi le token sans crochets dans la page.
    add_filter( 'the_content', 'ytm_fix_plain_token_content', 20 );
}

/**
 * Fallback: si le contenu est uniquement "youtube_mediatheque",
 * on rend le shortcode automatiquement.
 *
 * @param string $content Contenu de la page.
 * @return string
 */
function ytm_fix_plain_token_content( $content ) {
    if ( is_admin() ) {
        return $content;
    }

    if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
        return $content;
    }

    if ( strpos( $content, '[youtube_mediatheque' ) !== false ) {
        return $content;
    }

    $plain_content = trim( wp_strip_all_tags( $content ) );

    if ( $plain_content !== 'youtube_mediatheque' ) {
        return $content;
    }

    return do_shortcode( '[youtube_mediatheque]' );
}

// ──────────────────────────────────────────────
// Shortcode
// ──────────────────────────────────────────────
function ytm_render_shortcode( $atts ) {
    ytm_enqueue_assets();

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

        <section id="ytm-player" class="ytm-player" hidden aria-live="polite">
            <div class="ytm-player__media">
                <iframe
                    id="ytm-player-frame"
                    title="<?php esc_attr_e( 'Lecteur YouTube', 'youtube-mediatheque' ); ?>"
                    allow="autoplay; encrypted-media; picture-in-picture"
                    allowfullscreen
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                ></iframe>
            </div>
            <div class="ytm-player__meta">
                <h2 id="ytm-player-title" class="ytm-player__title"></h2>
                <p id="ytm-player-channel" class="ytm-player__channel"></p>
            </div>
        </section>

        <div id="ytm-grid" class="ytm-grid">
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

    ytm_enqueue_assets();
}

/**
 * Charge les assets frontend du plugin.
 */
function ytm_enqueue_assets() {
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
    ytm_maybe_create_mediatheque_page();
    flush_rewrite_rules();
}

function ytm_deactivate() {
    // Purger tous les transients au désactivation
    ytm_purge_all_cache();
    flush_rewrite_rules();
}

/**
 * Cree ou retrouve la page publique de la mediatheque.
 */
function ytm_maybe_create_mediatheque_page() {
    $stored_id = absint( get_option( 'ytm_mediatheque_page_id', 0 ) );

    if ( $stored_id > 0 ) {
        $stored_post = get_post( $stored_id );
        if ( $stored_post instanceof WP_Post && $stored_post->post_type === 'page' && $stored_post->post_status !== 'trash' ) {
            return $stored_id;
        }
    }

    $known_slugs = [ 'youtube-mediatheque', 'mediatheque-youtube' ];

    foreach ( $known_slugs as $slug ) {
        $existing_post = get_page_by_path( $slug, OBJECT, 'page' );
        if ( $existing_post instanceof WP_Post ) {
            update_option( 'ytm_mediatheque_page_id', (int) $existing_post->ID );
            return (int) $existing_post->ID;
        }
    }

    $page_id = wp_insert_post( [
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => __( 'Mediatheque YouTube', 'youtube-mediatheque' ),
        'post_name'    => 'youtube-mediatheque',
        'post_content' => "[youtube_mediatheque per_page=\"12\"]",
    ], true );

    if ( ! is_wp_error( $page_id ) ) {
        update_option( 'ytm_mediatheque_page_id', (int) $page_id );
        return (int) $page_id;
    }

    return 0;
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
