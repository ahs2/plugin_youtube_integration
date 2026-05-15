<?php
/**
 * Classe Youtube_API
 *
 * Gère toutes les communications avec l'API YouTube Data v3.
 * Les credentials sont lus depuis les options WordPress — jamais exposés côté JS.
 */

defined( 'ABSPATH' ) || exit;

class Youtube_API {

    /**
     * URL de base de l'API YouTube Data v3
     */
    const API_BASE = 'https://www.googleapis.com/youtube/v3/';

    /**
     * Durée du cache transient en secondes (1 heure)
     */
    const CACHE_TTL = HOUR_IN_SECONDS;

    /**
     * Nombre max de résultats par page (max autorisé par l'API : 50)
     */
    const MAX_RESULTS = 12;

    // ──────────────────────────────────────────
    // Credentials
    // ──────────────────────────────────────────

    /**
     * Retourne la clé API depuis les options WP.
     *
     * @return string
     */
    private function get_api_key(): string {
        return (string) get_option( 'yt_api_key', '' );
    }

    /**
     * Retourne le Channel ID depuis les options WP.
     *
     * @return string
     */
    private function get_channel_id(): string {
        return (string) get_option( 'yt_channel_id', '' );
    }

    /**
     * Vérifie que les credentials sont configurés.
     *
     * @return bool
     */
    public function has_credentials(): bool {
        return ! empty( $this->get_api_key() ) && ! empty( $this->get_channel_id() );
    }

    // ──────────────────────────────────────────
    // Récupération des vidéos
    // ──────────────────────────────────────────

    /**
     * Récupère une page de vidéos depuis la chaîne YouTube.
     * Utilise le cache transient (clé youtube_videos_{pageToken}).
     *
     * @param  string $page_token Token de pagination YouTube ('first' pour la 1ère page).
     * @param  int    $per_page   Nombre de résultats souhaités.
     * @return array{items: array, nextPageToken: string|null, error: string|null}
     */
    public function get_videos( string $page_token = 'first', int $per_page = self::MAX_RESULTS ): array {
        if ( ! $this->has_credentials() ) {
            return [
                'items'         => [],
                'nextPageToken' => null,
                'error'         => __( 'Clé API ou Channel ID non configuré.', 'youtube-mediatheque' ),
            ];
        }

        // Clé de cache : on normalise le token
        $cache_key = 'youtube_videos_' . md5( $page_token . '_' . $per_page );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        // Construction de la requête search.list
        $api_key    = $this->get_api_key();
        $channel_id = $this->get_channel_id();
        $max        = min( absint( $per_page ), 50 );

        $params = [
            'part'          => 'snippet',
            'channelId'     => $channel_id,
            'type'          => 'video',
            'order'         => 'date',
            'maxResults'    => $max,
            'key'           => $api_key,
        ];

        if ( $page_token && $page_token !== 'first' ) {
            $params['pageToken'] = $page_token;
        }

        $url      = self::API_BASE . 'search?' . http_build_query( $params );
        $response = wp_remote_get( $url, [
            'timeout'   => 15,
            'sslverify' => true,
        ] );

        if ( is_wp_error( $response ) ) {
            return [
                'items'         => [],
                'nextPageToken' => null,
                'error'         => $response->get_error_message(),
            ];
        }

        $status = wp_remote_retrieve_response_code( $response );
        $body   = wp_remote_retrieve_body( $response );
        $data   = json_decode( $body, true );

        if ( $status !== 200 || ! isset( $data['items'] ) ) {
            $message = isset( $data['error']['message'] )
                ? sanitize_text_field( $data['error']['message'] )
                : __( 'Erreur inconnue de l\'API YouTube.', 'youtube-mediatheque' );

            return [
                'items'         => [],
                'nextPageToken' => null,
                'error'         => $message,
            ];
        }

        // Formatage + filtrage des items invalides (videoId manquant/invalide)
        $items = array_values(
            array_filter(
                array_map( [ $this, 'format_item' ], $data['items'] ),
                static function ( array $video ): bool {
                    return ! empty( $video['id'] ) && preg_match( '/^[A-Za-z0-9_-]{11}$/', $video['id'] ) === 1;
                }
            )
        );

        $result = [
            'items'         => $items,
            'nextPageToken' => $data['nextPageToken'] ?? null,
            'error'         => null,
        ];

        // Mise en cache
        set_transient( $cache_key, $result, self::CACHE_TTL );

        return $result;
    }

    // ──────────────────────────────────────────
    // Formatage
    // ──────────────────────────────────────────

    /**
     * Formate un item brut de l'API en tableau simple.
     *
     * @param  array $item Item brut YouTube.
     * @return array
     */
    private function format_item( array $item ): array {
        $snippet  = $item['snippet'] ?? [];
        $video_id = $item['id']['videoId'] ?? '';

        return [
            'id'          => sanitize_text_field( $video_id ),
            'title'       => sanitize_text_field( $snippet['title'] ?? '' ),
            'description' => sanitize_textarea_field( $snippet['description'] ?? '' ),
            'thumbnail'   => esc_url_raw( $snippet['thumbnails']['high']['url'] ?? $snippet['thumbnails']['default']['url'] ?? '' ),
            'published'   => sanitize_text_field( $snippet['publishedAt'] ?? '' ),
            'channel'     => sanitize_text_field( $snippet['channelTitle'] ?? '' ),
        ];
    }

    // ──────────────────────────────────────────
    // Gestion du cache
    // ──────────────────────────────────────────

    /**
     * Purge tous les transients du plugin.
     * Appelé depuis class-youtube-admin.php quand les credentials changent.
     */
    public static function purge_cache(): void {
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_youtube_videos_%'
                OR option_name LIKE '_transient_timeout_youtube_videos_%'"
        );
    }
}
