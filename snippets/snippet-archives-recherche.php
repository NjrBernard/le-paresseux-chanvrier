<?php
// Ferme les pages inutilisées : catégories et étiquettes de produits, recherche.

add_action( 'template_redirect', function () {
	// /categorie-produit/... et /etiquette-produit/... : renvoi vers la boutique.
	if ( is_product_category() || is_product_tag() ) {
		wp_safe_redirect( home_url( '/boutique/' ), 301 );
		exit;
	}
	// Recherche (?s=...) : désactivée, la page 404 du site s'affiche.
	if ( is_search() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 1 );

// Ces adresses sortent aussi du plan du site (Google).
add_filter( 'wp_sitemaps_taxonomies', function ( $taxonomies ) {
	unset( $taxonomies['product_cat'], $taxonomies['product_tag'] );
	return $taxonomies;
} );
