<?php
// Masquer les identifiants des comptes aux visiteurs.

// 1. API : la liste des comptes n'est plus lisible sans être connecté.
add_filter( 'rest_pre_dispatch', function ( $resultat, $serveur, $requete ) {
	if ( ! is_user_logged_in() && 0 === strpos( strtolower( $requete->get_route() ), '/wp/v2/users' ) ) {
		return new WP_Error( 'rest_interdit', 'Accès refusé.', array( 'status' => 401 ) );
	}
	return $resultat;
}, 10, 3 );

// 2. Pages auteur (/author/... et ?author=1) : renvoi vers l'accueil.
add_action( 'template_redirect', function () {
	if ( is_author() || isset( $_GET['author'] ) ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}, 1 );

// 3. Plan du site : plus de liste des auteurs.
add_filter( 'wp_sitemaps_add_provider', function ( $fournisseur, $nom ) {
	return 'users' === $nom ? false : $fournisseur;
}, 10, 2 );

// 4. Aperçus intégrés (oEmbed) : plus de lien vers la page auteur.
add_filter( 'oembed_response_data', function ( $donnees ) {
	unset( $donnees['author_url'], $donnees['author_name'] );
	return $donnees;
} );

// 5. Page de connexion WordPress : un message qui ne dit pas si l'identifiant existe.
add_filter( 'login_errors', function () {
	return 'Identifiant ou mot de passe incorrect.';
} );
