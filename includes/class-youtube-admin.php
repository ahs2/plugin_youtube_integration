<?php
/**
 * Classe Youtube_Admin
 *
 * Gère la page de réglages WordPress (Settings API) pour le plugin.
 * Menu : Réglages → YouTube Médiathèque
 */

defined( 'ABSPATH' ) || exit;

class Youtube_Admin {

    /**
     * Slug de la page de réglages
     */
    const PAGE_SLUG = 'youtube-mediatheque-settings';

    /**
     * Groupe d'options
     */
    const OPTION_GROUP = 'ytm_options_group';

    /**
     * Nom de la section
     */
    const SECTION_CREDENTIALS = 'ytm_section_credentials';

    // ──────────────────────────────────────────
    // Constructor
    // ──────────────────────────────────────────

    public function __construct() {
        add_action( 'admin_menu',    [ $this, 'add_settings_page' ] );
        add_action( 'admin_init',    [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_styles' ] );

        // Purge du cache quand les options sont mises à jour
        add_action( 'update_option_yt_api_key',    [ $this, 'on_credentials_updated' ], 10, 0 );
        add_action( 'update_option_yt_channel_id', [ $this, 'on_credentials_updated' ], 10, 0 );
    }

    // ──────────────────────────────────────────
    // Menu
    // ──────────────────────────────────────────

    /**
     * Ajoute la page dans Réglages → YouTube Médiathèque
     */
    public function add_settings_page(): void {
        add_options_page(
            __( 'YouTube Médiathèque', 'youtube-mediatheque' ),   // Titre de la page
            __( 'YouTube Médiathèque', 'youtube-mediatheque' ),   // Titre du menu
            'manage_options',                                       // Capacité requise
            self::PAGE_SLUG,                                        // Slug
            [ $this, 'render_settings_page' ]                      // Callback de rendu
        );
    }

    // ──────────────────────────────────────────
    // Settings API
    // ──────────────────────────────────────────

    /**
     * Enregistre les réglages, sections et champs via Settings API.
     */
    public function register_settings(): void {

        // ── Options ──────────────────────────
        register_setting(
            self::OPTION_GROUP,
            'yt_api_key',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        register_setting(
            self::OPTION_GROUP,
            'yt_channel_id',
            [
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            ]
        );

        // ── Section ───────────────────────────
        add_settings_section(
            self::SECTION_CREDENTIALS,
            __( 'Identifiants YouTube API', 'youtube-mediatheque' ),
            [ $this, 'render_section_description' ],
            self::PAGE_SLUG
        );

        // ── Champ : API Key ───────────────────
        add_settings_field(
            'yt_api_key',
            __( 'Clé API YouTube', 'youtube-mediatheque' ),
            [ $this, 'render_field_api_key' ],
            self::PAGE_SLUG,
            self::SECTION_CREDENTIALS,
            [ 'label_for' => 'yt_api_key' ]
        );

        // ── Champ : Channel ID ────────────────
        add_settings_field(
            'yt_channel_id',
            __( 'Channel ID YouTube', 'youtube-mediatheque' ),
            [ $this, 'render_field_channel_id' ],
            self::PAGE_SLUG,
            self::SECTION_CREDENTIALS,
            [ 'label_for' => 'yt_channel_id' ]
        );
    }

    // ──────────────────────────────────────────
    // Callbacks de rendu
    // ──────────────────────────────────────────

    /**
     * Description de la section
     */
    public function render_section_description(): void {
        echo '<p class="ytm-admin-desc">';
        printf(
            /* translators: %s: URL Google Cloud Console */
            wp_kses(
                __( 'Renseignez vos identifiants YouTube Data API v3. Obtenez une clé sur la <a href="%s" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>.', 'youtube-mediatheque' ),
                [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ]
            ),
            'https://console.cloud.google.com/apis/credentials'
        );
        echo '</p>';
    }

    /**
     * Champ : Clé API YouTube
     */
    public function render_field_api_key(): void {
        $value = get_option( 'yt_api_key', '' );
        ?>
        <input
            type="text"
            id="yt_api_key"
            name="yt_api_key"
            value="<?php echo esc_attr( $value ); ?>"
            class="regular-text"
            required
            autocomplete="off"
            placeholder="AIzaSy..."
        />
        <p class="description">
            <?php esc_html_e( 'Votre clé API YouTube Data v3 (requise).', 'youtube-mediatheque' ); ?>
        </p>
        <?php
        $this->render_status_indicator( $value );
    }

    /**
     * Champ : Channel ID YouTube
     */
    public function render_field_channel_id(): void {
        $value = get_option( 'yt_channel_id', '' );
        ?>
        <input
            type="text"
            id="yt_channel_id"
            name="yt_channel_id"
            value="<?php echo esc_attr( $value ); ?>"
            class="regular-text"
            required
            autocomplete="off"
            placeholder="UCxxxxxxxxxxxxxxxxxxxxxx"
        />
        <p class="description">
            <?php esc_html_e( 'L\'identifiant de votre chaîne YouTube (commence par UC…).', 'youtube-mediatheque' ); ?>
        </p>
        <?php
        $this->render_status_indicator( $value );
    }

    /**
     * Indicateur visuel configuré / non configuré
     *
     * @param string $value Valeur courante du champ.
     */
    private function render_status_indicator( string $value ): void {
        if ( ! empty( $value ) ) {
            echo '<span class="ytm-status ytm-status--ok">&#10003; ' . esc_html__( 'Configuré', 'youtube-mediatheque' ) . '</span>';
        } else {
            echo '<span class="ytm-status ytm-status--missing">&#9888; ' . esc_html__( 'Non configuré', 'youtube-mediatheque' ) . '</span>';
        }
    }

    // ──────────────────────────────────────────
    // Rendu de la page
    // ──────────────────────────────────────────

    /**
     * Rendu HTML de la page de réglages.
     */
    public function render_settings_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Accès refusé.', 'youtube-mediatheque' ) );
        }
        ?>
        <div class="wrap ytm-admin-wrap" style="width:100%; ;margin:0 auto;padding:24px 12px;">

            <div class="ytm-admin-header">
                <span class="ytm-admin-logo" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="36" height="36">
                        <path fill="#f00" d="M43.4 8.4A5.53 5.53 0 0 0 39.6 4.6C36.3 3.8 24 3.8 24 3.8s-12.3 0-15.6.8A5.53 5.53 0 0 0 4.6 8.4C3.8 11.7 3.8 24 3.8 24s0 12.3.8 15.6a5.53 5.53 0 0 0 3.8 3.8C11.7 44.2 24 44.2 24 44.2s12.3 0 15.6-.8a5.53 5.53 0 0 0 3.8-3.8c.8-3.3.8-15.6.8-15.6s0-12.3-.8-15.6z"/>
                        <polygon fill="#fff" points="19.4,31.4 31.4,24 19.4,16.6"/>
                    </svg>
                </span>
                <h1><?php esc_html_e( 'YouTube Médiathèque — Réglages', 'youtube-mediatheque' ); ?></h1>
            </div>

            <?php settings_errors( self::OPTION_GROUP ); ?>

            <?php $this->render_shortcode_info(); ?>

            <div class="ytm-admin-card">
                <form method="post" action="options.php">
                    <?php
                    settings_fields( self::OPTION_GROUP );
                    do_settings_sections( self::PAGE_SLUG );
                    submit_button( __( 'Enregistrer les modifications', 'youtube-mediatheque' ) );
                    ?>
                </form>
            </div>

            <?php $this->render_cache_section(); ?>
            <?php $this->render_debug_section(); ?>

        </div>
        <?php
    }

    /**
     * Bloc d'information sur le shortcode
     */
    private function render_shortcode_info(): void {
        ?>
        <div class="ytm-admin-notice ytm-admin-notice--info">
            <strong><?php esc_html_e( 'Utilisation :', 'youtube-mediatheque' ); ?></strong>
            &nbsp;
            <?php esc_html_e( 'Insérez le shortcode suivant dans n\'importe quelle page ou article :', 'youtube-mediatheque' ); ?>
            <code>[youtube_mediatheque]</code>
            &nbsp;|&nbsp;
            <?php esc_html_e( 'Avec paramètre :', 'youtube-mediatheque' ); ?>
            <code>[youtube_mediatheque per_page="6"]</code>
        </div>
        <?php
    }

    /**
     * Bloc de purge manuelle du cache
     */
    private function render_cache_section(): void {
        $purge_url = wp_nonce_url(
            add_query_arg( 'ytm_action', 'purge_cache', admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
            'ytm_purge_cache'
        );

        // Traitement de la purge
        if (
            isset( $_GET['ytm_action'], $_GET['_wpnonce'] ) &&
            $_GET['ytm_action'] === 'purge_cache' &&
            wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'ytm_purge_cache' ) &&
            current_user_can( 'manage_options' )
        ) {
            Youtube_API::purge_cache();
            add_settings_error(
                self::OPTION_GROUP,
                'ytm_cache_purged',
                __( 'Cache vidéos purgé avec succès.', 'youtube-mediatheque' ),
                'updated'
            );
        }
        ?>
        <div class="ytm-admin-card ytm-admin-card--cache">
            <h2><?php esc_html_e( 'Gestion du cache', 'youtube-mediatheque' ); ?></h2>
            <p>
                <?php esc_html_e( 'Les vidéos sont mises en cache pendant 1 heure (transients WordPress). Le cache est automatiquement purgé quand vous mettez à jour les identifiants. Vous pouvez aussi le forcer manuellement.', 'youtube-mediatheque' ); ?>
            </p>
            <a href="<?php echo esc_url( $purge_url ); ?>" class="button button-secondary">
                <?php esc_html_e( 'Purger le cache maintenant', 'youtube-mediatheque' ); ?>
            </a>
        </div>
        <?php
    }

    /**
     * Bloc de débogage — test de connexion API
     */
    private function render_debug_section(): void {
        $api_key    = get_option( 'yt_api_key', '' );
        $channel_id = get_option( 'yt_channel_id', '' );

        if ( empty( $api_key ) || empty( $channel_id ) ) {
            return;
        }

        // Test rapide avec l'API
        $api    = new Youtube_API();
        $result = $api->get_videos( 'first', 1 );
        ?>
        <div class="ytm-admin-card ytm-admin-card--debug">
            <h2><?php esc_html_e( 'Diagnostic', 'youtube-mediatheque' ); ?></h2>
            <?php if ( ! empty( $result['error'] ) ) : ?>
                <div class="ytm-admin-notice ytm-admin-notice--error">
                    <strong><?php esc_html_e( 'Erreur API :', 'youtube-mediatheque' ); ?></strong>
                    <?php echo esc_html( $result['error'] ); ?>
                </div>
            <?php else : ?>
                <div class="ytm-admin-notice ytm-admin-notice--success">
                    <strong>&#10003; <?php esc_html_e( 'Connexion API réussie.', 'youtube-mediatheque' ); ?></strong>
                    <?php
                    printf(
                        esc_html__( ' %d vidéo(s) trouvée(s) sur la chaîne.', 'youtube-mediatheque' ),
                        count( $result['items'] )
                    );
                    ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    // ──────────────────────────────────────────
    // Hooks : purge cache sur update option
    // ──────────────────────────────────────────

    /**
     * Purge le cache quand les credentials sont mis à jour.
     */
    public function on_credentials_updated(): void {
        Youtube_API::purge_cache();
    }

    // ──────────────────────────────────────────
    // Enqueue styles admin
    // ──────────────────────────────────────────

    /**
     * Charge le CSS de la page admin uniquement sur notre page.
     *
     * @param string $hook_suffix Identifiant de la page courante.
     */
    public function enqueue_admin_styles( string $hook_suffix ): void {
        if ( $hook_suffix !== 'settings_page_' . self::PAGE_SLUG ) {
            return;
        }

        wp_add_inline_style( 'wp-admin', $this->get_admin_inline_css() );
    }

    /**
     * CSS inline pour la page admin (minimal, sans fichier externe).
     */
    private function get_admin_inline_css(): string {
        return '
        .ytm-admin-wrap { width: 100%; }

        .ytm-admin-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }
        .ytm-admin-header h1 { margin: 0; }

        .ytm-admin-card {
            background: #fff;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
            padding: 24px 28px;
            margin-bottom: 20px;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }
        .ytm-admin-card h2 { margin-top: 0; }

        .ytm-admin-notice {
            padding: 10px 14px;
            border-radius: 3px;
            margin-bottom: 16px;
            border-left: 4px solid transparent;
        }
        .ytm-admin-notice--info    { background:#e8f4fd; border-color:#2271b1; }
        .ytm-admin-notice--success { background:#edfaee; border-color:#00a32a; }
        .ytm-admin-notice--error   { background:#fce8e8; border-color:#d63638; }
        .ytm-admin-notice code     { background:rgba(0,0,0,.06); padding:2px 6px; border-radius:3px; }

        .ytm-admin-desc { color: #646970; margin-bottom: 0; }

        .ytm-status {
            display: inline-block;
            margin-top: 6px;
            font-size: 12px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 12px;
        }
        .ytm-status--ok      { background:#edfaee; color:#00a32a; }
        .ytm-status--missing { background:#fce8e8; color:#d63638; }

        .ytm-admin-card--cache p { color: #646970; }
        ';
    }
}
