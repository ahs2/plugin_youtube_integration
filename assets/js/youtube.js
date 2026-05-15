/**
 * YouTube Médiathèque — Frontend JS
 *
 * - Infinite scroll via IntersectionObserver
 * - Chargement AJAX des vidéos
 * - Lecteur vidéo intégré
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
    const player     = document.getElementById( 'ytm-player' );
    const playerFrame   = document.getElementById( 'ytm-player-frame' );
    const playerTitle   = document.getElementById( 'ytm-player-title' );
    const playerChannel = document.getElementById( 'ytm-player-channel' );

    if ( ! grid || ! loader || ! sentinel || ! endMessage || ! player || ! playerFrame || ! playerTitle || ! playerChannel ) {
        return;
    }

    // État de l'application
    const state = {
        nextPageToken : 'first',
        isLoading     : false,
        hasLoadedOnce : false,
        hasError      : false,
    };

    const supportsIO = typeof window.IntersectionObserver !== 'undefined';

    // ──────────────────────────────────────────────
    // Infinite scroll — IntersectionObserver
    // ──────────────────────────────────────────────

    let observer = null;

    if ( supportsIO ) {
        observer = new IntersectionObserver(
            ( entries ) => {
                entries.forEach( ( entry ) => {
                    if ( entry.isIntersecting && ! state.isLoading && state.nextPageToken !== false ) {
                        loadVideos();
                    }
                } );
            },
            { rootMargin: '240px' }
        );

        observer.observe( sentinel );
    } else {
        window.addEventListener( 'scroll', onLegacyScroll, { passive: true } );
    }

    // ──────────────────────────────────────────────
    // Chargement AJAX
    // ──────────────────────────────────────────────

    /**
     * Charge la prochaine page de vidéos.
     */
    function loadVideos() {
        if ( state.isLoading || state.nextPageToken === false ) return;

        state.isLoading = true;
        state.hasError = false;
        showLoader();

        const body = new FormData();
        body.append( 'action',   'load_youtube_videos' );
        body.append( 'nonce',    NONCE );
        body.append( 'perPage',  PER_PAGE );

        if ( state.nextPageToken && state.nextPageToken !== 'first' ) {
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
                state.hasLoadedOnce = true;

                if ( ! hasMore ) {
                    showEndMessage();
                    detachInfiniteScroll();
                }

                if ( items.length === 0 && ! hasMore ) {
                    showEndMessage();
                }
            } )
            .catch( ( err ) => {
                console.error( '[YouTube Médiathèque]', err );
                renderError( err.message );
                state.hasError = true;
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

        if ( ! player.hasAttribute( 'data-ready' ) ) {
            const firstButton = grid.querySelector( '.ytm-card__play' );
            if ( firstButton ) {
                firstButton.click();
                player.setAttribute( 'data-ready', 'true' );
            }
        }
    }

    /**
     * Construit le DOM d'une card vidéo.
     *
     * @param {Object} video Données de la vidéo.
     * @returns {HTMLElement}
     */
    function createCard( video ) {
        const date = formatDate( video.published );

        const card = document.createElement( 'article' );
        card.className = 'ytm-card ytm-card--new';
        card.setAttribute( 'data-video-id', escAttr( video.id ) );

        card.innerHTML = `
            <div class="ytm-card__thumb" role="img" aria-label="${ escAttr( video.title ) }">
                <img
                    src="${ escAttr( video.thumbnail ) }"
                    alt="${ escAttr( video.title ) }"
                    loading="lazy"
                    decoding="async"
                />
                <button
                    type="button"
                    class="ytm-card__play"
                    aria-label="Lire : ${ escAttr( video.title ) }"
                    data-video-id="${ escAttr( video.id ) }"
                    data-title="${ escAttr( video.title ) }"
                    data-channel="${ escAttr( video.channel || '' ) }"
                >
                    <span class="ytm-card__play-icon" aria-hidden="true"></span>
                </button>
            </div>
            <div class="ytm-card__body">
                <p class="ytm-card__date">${ escHtml( date ) }</p>
                <h3 class="ytm-card__title">${ escHtml( video.title ) }</h3>
                <p class="ytm-card__channel">${ escHtml( video.channel ) }</p>
            </div>
        `;

        // Listener sur le bouton play
        card.querySelector( '.ytm-card__play' ).addEventListener( 'click', onPlayClick );

        return card;
    }

    /**
     * Affiche une erreur dans la grille.
     *
     * @param {string} message Message d'erreur.
     */
    function renderError( message ) {
        if ( state.hasError ) return;

        const div = document.createElement( 'div' );
        div.className = 'ytm-message';
        div.innerHTML = `<p class="ytm-error-message">${ escHtml( message ) }</p>`;
        grid.appendChild( div );
    }

    // ──────────────────────────────────────────────
    // Lecteur intégré
    // ──────────────────────────────────────────────

    /**
     * Charge la vidéo dans le lecteur intégré.
     *
     * @param {Event} e Événement click.
     */
    function onPlayClick( e ) {
        e.preventDefault();
        const btn     = e.currentTarget;
        const videoId = btn.dataset.videoId;
        const title   = btn.dataset.title;
        const channel = btn.dataset.channel || '';

        if ( ! isValidYoutubeId( videoId ) ) {
            renderError( 'ID video invalide. Recharge la page ou verifie la configuration YouTube.' );
            return;
        }

        const src = `https://www.youtube-nocookie.com/embed/${ encodeURIComponent( videoId ) }?autoplay=1&rel=0`;

        playerFrame.setAttribute( 'src', src );
        playerFrame.setAttribute( 'title', title || 'Lecteur YouTube' );
        playerTitle.textContent = title || '';
        playerChannel.textContent = channel;
        player.hidden = false;

        grid.querySelectorAll( '.ytm-card.is-active' ).forEach( ( activeCard ) => {
            activeCard.classList.remove( 'is-active' );
        } );

        const parentCard = btn.closest( '.ytm-card' );
        if ( parentCard ) {
            parentCard.classList.add( 'is-active' );
        }

        if ( ! state.hasLoadedOnce || ! player.hasAttribute( 'data-user-opened' ) ) {
            player.scrollIntoView( {
                behavior: 'smooth',
                block: 'start',
            } );
            player.setAttribute( 'data-user-opened', 'true' );
        }
    }

    // ──────────────────────────────────────────────
    // UI helpers
    // ──────────────────────────────────────────────

    function showLoader()    { loader.removeAttribute( 'aria-hidden' ); loader.style.display = 'flex'; }
    function hideLoader()    { loader.setAttribute( 'aria-hidden', 'true' ); loader.style.display = 'none'; }
    function showEndMessage(){ endMessage.style.display = 'block'; }

    function detachInfiniteScroll() {
        if ( observer ) {
            observer.unobserve( sentinel );
            observer.disconnect();
            observer = null;
        }

        window.removeEventListener( 'scroll', onLegacyScroll );
    }

    function onLegacyScroll() {
        if ( state.isLoading || state.nextPageToken === false ) return;

        const triggerDistance = 280;
        const remaining = document.documentElement.scrollHeight - ( window.scrollY + window.innerHeight );

        if ( remaining <= triggerDistance ) {
            loadVideos();
        }
    }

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

    /**
     * Verifie le format standard des IDs YouTube (11 caracteres).
     *
     * @param {string} id Identifiant YouTube.
     * @returns {boolean}
     */
    function isValidYoutubeId( id ) {
        return /^[A-Za-z0-9_-]{11}$/.test( String( id || '' ) );
    }

    // Chargement initial explicite pour eviter les cas ou le sentinel n'intersecte pas immediatement.
    loadVideos();

} )();
