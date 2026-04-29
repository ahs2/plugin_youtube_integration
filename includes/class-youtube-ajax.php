<?php
/**
 * Classe Youtube_Ajax
 *
 * Gère les requêtes AJAX du frontend.
 * La clé API n'est jamais transmise au navigateur.
 */

defined( 'ABSPATH' ) || exit;

class Youtube_Ajax {

    public function __construct() {
        // Utilisateurs connectés
        add_action( 'wp_ajax_load_youtube_videos', [ $this, 'handle_load_videos' ] );
        // Visiteurs non connectés
        add_action( 'wp_ajax_nopriv_load_youtube_videos', [ $this, 'handle_load_videos' ] );
    }

    // ──────────────────────────────────────────
    // Handler principal
    // ──────────────────────────────────────────

    /**
     * Traite la requête AJAX et retourne un JSON.
     */
    public function handle_load_videos(): void {

        // ── Vérification nonce ────────────────
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

        if ( ! wp_verify_nonce( $nonce, 'ytm_load_videos' ) ) {
            wp_send_json_error(
                [ 'message' => __( 'Requête non autorisée.', 'youtube-mediatheque' ) ],
                403
            );
        }

        // ── Paramètres ────────────────────────
        $page_token = isset( $_POST['pageToken'] )
            ? sanitize_text_field( wp_unslash( $_POST['pageToken'] ) )
            : 'first';

        $per_page = isset( $_POST['perPage'] )
            ? absint( $_POST['perPage'] )
            : 12;

        // Limites de sécurité
        $per_page = max( 1, min( $per_page, 50 ) );

        // ── Appel API ─────────────────────────
        $api    = new Youtube_API();
        $result = $api->get_videos( $page_token, $per_page );

        if ( ! empty( $result['error'] ) ) {
            wp_send_json_error(
                [ 'message' => $result['error'] ],
                500
            );
        }

        // ── Réponse succès ────────────────────
        wp_send_json_success( [
            'items'         => $result['items'],
            'nextPageToken' => $result['nextPageToken'],
            'hasMore'       => ! empty( $result['nextPageToken'] ),
        ] );
    }
}
