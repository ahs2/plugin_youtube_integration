# YouTube Mediatheque (WordPress)

Plugin WordPress pour afficher une mediatheque YouTube avec:

- creation automatique de page a l'activation
- grille responsive
- infinite scroll
- lecteur video integre
- style CSS autonome (sans framework)
- cache transient pour de bonnes performances

## Guide d'utilisation rapide

1. Active le plugin.
2. Va dans Reglages > YouTube Mediatheque.
3. Renseigne ta Cle API YouTube et ton Channel ID.
4. Ouvre la page creee automatiquement (slug: youtube-mediatheque).
5. Verifie que les videos se chargent et que le lecteur fonctionne au clic.

## 1) Installation

1. Copie le dossier du plugin dans wp-content/plugins/.
2. Active le plugin dans WordPress.
3. Ouvre Reglages > YouTube Mediatheque.
4. Configure les deux champs obligatoires:

- Cle API YouTube
- Channel ID YouTube

5. Clique sur Enregistrer les modifications.

## 2) Configuration YouTube (Google Cloud)

1. Cree un projet sur Google Cloud.
2. Active l'API YouTube Data v3.
3. Genere une cle API.
4. (Recommande) Restreins la cle:

- par API: YouTube Data API v3
- par IP serveur si possible

5. Recupere le Channel ID de ta chaine YouTube (commence generalement par UC...).

## 3) Ce que fait l'activation du plugin

Lors de l'activation, le plugin:

- recherche une page existante avec les slugs youtube-mediatheque ou mediatheque-youtube
- sinon cree une page publiee Mediatheque YouTube
- insere le shortcode [youtube_mediatheque per_page="12"]
- stocke l'ID de page dans l'option ytm_mediatheque_page_id

## 4) Utilisation du shortcode

Shortcode standard:

```text
[youtube_mediatheque]
```

Avec pagination personnalisee:

```text
[youtube_mediatheque per_page="12"]
```

Regles:

- per_page est borne de 1 a 50
- valeur conseillee: 12

Important:

- utilise bien les crochets [] du shortcode
- si tu mets juste youtube_mediatheque en texte, le plugin essaye de corriger automatiquement, mais la bonne pratique reste le shortcode complet

## 5) Fonctionnement de la page mediatheque

- chargement initial automatique des videos
- infinite scroll pour charger les pages suivantes
- fallback scroll si IntersectionObserver n'est pas disponible
- clic sur une carte => lecture dans le lecteur integre en haut
- premiere video auto-chargee dans le lecteur

## 6) Performance

- reponses API YouTube mises en cache 1 heure via transients
- purge auto du cache quand la cle API ou le Channel ID change
- purge manuelle disponible dans la page Reglages

## 7) Securite

- la cle API reste cote serveur (jamais envoyee au JS)
- requetes AJAX protegees par nonce
- sanitation/escaping cote PHP + JS

## 8) Design et personnalisation

Fichier CSS principal:

- assets/css/youtube.css

Classes utiles a surcharger dans un theme enfant:

- #ytm-app
- .ytm-player
- .ytm-grid
- .ytm-card
- .ytm-loader
- .ytm-end-message
- .ytm-error-message

## 9) Depannage (checklist)

Si rien ne s'affiche:

1. Verifie que le plugin est actif.
2. Verifie la presence du shortcode sur la page.
3. Verifie Cle API + Channel ID dans Reglages.
4. Verifie que YouTube Data API v3 est active.
5. Purge le cache plugin + cache WordPress/CDN + Ctrl+F5.

Si le texte youtube_mediatheque s'affiche au lieu de la grille:

1. Remplace le texte par [youtube_mediatheque].
2. Mets a jour la page.

Si la page mediatheque n'existe pas:

1. Desactive puis reactive le plugin.
2. Verifie les droits de creation de pages.

## 10) Compatibilite

- WordPress minimum: 5.8
- PHP minimum: 7.4
- Aucune dependance frontend externe obligatoire

## 11) Support

Pour un diagnostic rapide, fournis:

- URL de la page mediatheque
- capture d'ecran du rendu
- message d'erreur (s'il y en a un)
- version WordPress + theme actif
