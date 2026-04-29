/**
 * YouTube Médiathèque — Frontend JS
 *
 * - Infinite scroll via IntersectionObserver
 * - Chargement AJAX des vidéos
 * - Modal vidéo YouTube embed
 * - Vanilla JS, aucune dépendance externe
 */

( function () {
    'use strict';

    // ──────────────────────────────────────────────
    // Configuration
    // ──────────────────────────────────────────────

    /** @type {HTMLElement|null} */
    const app = document.getElementById( 'ytm-app' );

    if ( ! app ) return;

    const AJAX_URL  = app.dataset.ajaxurl;
    const NONCE     = app.dataset.nonce;
    const PER_PAGE  = parseInt( app.dataset.perPage, 10 ) || 12;

    const grid       = document.getElementById( 'ytm-grid' );
    const loader     = document.getElementById( 'ytm-loader' );
    const sentinel   = document.getElementById( 'ytm-sentinel' );
    const endMessage = document.getElementById( 'ytm-end-message' );
    const modal      = document.getElementById( 'ytm-modal' );
    const modalBody  = document.getElementById( 'ytm-modal-body' );
    const modalClose = document.getElementById( 'ytm-modal-close' );
    const modalBg    = document.getElementById( 'ytm-modal-bg' );

    // État de l'application
    const state = {
        nextPageToken : null,   // null = 1ère page, string = token suivant, false = fin
        isLoading     : false,
        initialized   : false,
    };

    // ──────────────────────────────────────────────
    // Infinite scroll — IntersectionObserver
    // ──────────────────────────────────────────────

    const observer = new IntersectionObserver(
        ( entries ) => {
            entries.forEach( ( entry ) => {
                if ( entry.isIntersecting && ! state.isLoading && state.nextPageToken !== false ) {
                    loadVideos();
                }
            } );
        },
        { rootMargin: '200px' }
    );

    observer.observe( sentinel );

    // ──────────────────────────────────────────────
    // Chargement AJAX
    // ──────────────────────────────────────────────

    /**
     * Charge la prochaine page de vidéos.
     */
    function loadVideos() {
        if ( state.isLoading ) return;

        state.isLoading = true;
        showLoader();

        const body = new FormData();
        body.append( 'action',   'load_youtube_videos' );
        body.append( 'nonce',    NONCE );
        body.append( 'perPage',  PER_PAGE );

        if ( state.nextPageToken ) {
            body.append( 'pageToken', state.nextPageToken );
        }

        fetch( AJAX_URL, {
            method      : 'POST',
            credentials : 'same-origin',
            body        : body,
        } )
            .then( ( res ) => {
                if ( ! res.ok ) throw new Error( `HTTP ${ res.status }` );
                return res.json();
            } )
            .then( ( json ) => {
                if ( ! json.success ) {
                    throw new Error( json.data?.message || 'Erreur inconnue.' );
                }

                const { items, nextPageToken, hasMore } = json.data;

                renderItems( items );

                state.nextPageToken = hasMore ? nextPageToken : false;
                state.initialized   = true;

                if ( ! hasMore ) {
                    showEndMessage();
                    observer.unobserve( sentinel );
                }
            } )
            .catch( ( err ) => {
                console.error( '[YouTube Médiathèque]', err );
                renderError( err.message );
            } )
            .finally( () => {
                state.isLoading = false;
                hideLoader();
            } );
    }

    // ──────────────────────────────────────────────
    // Rendu des cards
    // ──────────────────────────────────────────────

    /**
     * Crée et insère les cards dans la grille.
     *
     * @param {Array} items Vidéos retournées par l'API.
     */
    function renderItems( items ) {
        if ( ! items || items.length === 0 ) return;

        const fragment = document.createDocumentFragment();

        items.forEach( ( video ) => {
            const col = createCard( video );
            fragment.appendChild( col );
        } );

        grid.appendChild( fragment );

        // Animer les nouvelles cards
        requestAnimationFrame( () => {
            grid.querySelectorAll( '.ytm-card--new' ).forEach( ( card ) => {
                card.classList.remove( 'ytm-card--new' );
            } );
        } );
    }

    /**
     * Construit le DOM d'une card vidéo.
     *
     * @param {Object} video Données de la vidéo.
     * @returns {HTMLElement}
     */
    function createCard( video ) {
        const date = formatDate( video.published );

        const col = document.createElement( 'div' );
        col.className = 'column is-12-mobile is-6-tablet is-4-desktop';

        col.innerHTML = `
            <article class="ytm-card ytm-card--new card" data-video-id="${ escAttr( video.id ) }">
                <div class="ytm-card__thumb card-image" role="img" aria-label="${ escAttr( video.title ) }">
                    <figure class="image is-16by9">
                        <img
                            src="${ escAttr( video.thumbnail ) }"
                            alt="${ escAttr( video.title ) }"
                            loading="lazy"
                            decoding="async"
                        />
                    </figure>
                    <button
                        class="ytm-play-btn"
                        aria-label="Lire : ${ escAttr( video.title ) }"
                        data-video-id="${ escAttr( video.id ) }"
                        data-title="${ escAttr( video.title ) }"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 68 48" aria-hidden="true" focusable="false">
                            <path class="ytm-play-shape" d="M66.52 7.74A8.55 8.55 0 0 0 60.52 1.7C55.19 0 34 0 34 0S12.81 0 7.48 1.7A8.55 8.55 0 0 0 1.48 7.74C0 13.09 0 24 0 24s0 10.91 1.48 16.26A8.55 8.55 0 0 0 7.48 46.3C12.81 48 34 48 34 48s21.19 0 26.52-1.7a8.55 8.55 0 0 0 6-6.04C68 34.91 68 24 68 24s0-10.91-1.48-16.26z"/>
                            <path class="ytm-play-arrow" d="M27 34l18-10-18-10v20z"/>
                        </svg>
                    </button>
                </div>
                <div class="ytm-card__body card-content">
                    <p class="ytm-card__date">${ escHtml( date ) }</p>
                    <h3 class="ytm-card__title">${ escHtml( video.title ) }</h3>
                    <p class="ytm-card__channel">${ escHtml( video.channel ) }</p>
                </div>
            </article>
        `;

        // Listener sur le bouton play
        col.querySelector( '.ytm-play-btn' ).addEventListener( 'click', onPlayClick );

        return col;
    }

    /**
     * Affiche une erreur dans la grille.
     *
     * @param {string} message Message d'erreur.
     */
    function renderError( message ) {
        const div = document.createElement( 'div' );
        div.className = 'column is-12';
        div.innerHTML = `<p class="ytm-error-message">${ escHtml( message ) }</p>`;
        grid.appendChild( div );
    }

    // ──────────────────────────────────────────────
    // Modal
    // ──────────────────────────────────────────────

    /**
     * Ouvre la modal avec l'embed YouTube.
     *
     * @param {Event} e Événement click.
     */
    function onPlayClick( e ) {
        e.preventDefault();
        const btn     = e.currentTarget;
        const videoId = btn.dataset.videoId;
        const title   = btn.dataset.title;

        openModal( videoId, title );
    }

    /**
     * Construit et affiche la modal.
     *
     * @param {string} videoId ID YouTube.
     * @param {string} title   Titre de la vidéo.
     */
    function openModal( videoId, title ) {
        modalBody.innerHTML = `
            <div class="ytm-embed-wrap">
                <iframe
                    src="https://www.youtube-nocookie.com/embed/${ encodeURIComponent( videoId ) }?autoplay=1&rel=0"
                    title="${ escAttr( title ) }"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowfullscreen
                    loading="lazy"
                ></iframe>
            </div>
            <p class="ytm-modal-title">${ escHtml( title ) }</p>
        `;

        modal.classList.add( 'is-active' );
        document.documentElement.classList.add( 'is-clipped' );

        modalClose.focus();
    }

    /**
     * Ferme la modal et stoppe la vidéo.
     */
    function closeModal() {
        modal.classList.remove( 'is-active' );
        document.documentElement.classList.remove( 'is-clipped' );
        // Vider l'iframe pour stopper la lecture
        modalBody.innerHTML = '';
    }

    // Fermer via bouton close
    modalClose.addEventListener( 'click', closeModal );
    // Fermer via fond
    modalBg.addEventListener( 'click', closeModal );
    // Fermer via Échap
    document.addEventListener( 'keydown', ( e ) => {
        if ( e.key === 'Escape' && modal.classList.contains( 'is-active' ) ) {
            closeModal();
        }
    } );

    // ──────────────────────────────────────────────
    // UI helpers
    // ──────────────────────────────────────────────

    function showLoader()    { loader.removeAttribute( 'aria-hidden' ); loader.style.display = 'flex'; }
    function hideLoader()    { loader.setAttribute( 'aria-hidden', 'true' ); loader.style.display = 'none'; }
    function showEndMessage(){ endMessage.style.display = 'block'; }

    // ──────────────────────────────────────────────
    // Utilitaires
    // ──────────────────────────────────────────────

    /**
     * Formate une date ISO 8601 en date locale française.
     *
     * @param {string} iso Chaîne de date ISO.
     * @returns {string}
     */
    function formatDate( iso ) {
        if ( ! iso ) return '';
        try {
            return new Intl.DateTimeFormat( 'fr-FR', {
                day   : 'numeric',
                month : 'long',
                year  : 'numeric',
            } ).format( new Date( iso ) );
        } catch {
            return iso;
        }
    }

    /**
     * Échappe les caractères HTML dangereux.
     *
     * @param {string} str Chaîne à échapper.
     * @returns {string}
     */
    function escHtml( str ) {
        return String( str )
            .replace( /&/g, '&amp;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' )
            .replace( /'/g, '&#039;' );
    }

    /**
     * Échappe pour usage dans attribut HTML.
     *
     * @param {string} str Chaîne à échapper.
     * @returns {string}
     */
    function escAttr( str ) {
        return escHtml( str );
    }

} )();
