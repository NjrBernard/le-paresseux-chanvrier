<?php
// Sécurité : en-têtes HTTP et discrétion sur les versions.
// Snippet Code Snippets « Sécurité - en-têtes » (PHP, partout).

// 1. En-têtes de sécurité envoyés avec chaque page.
add_action( 'send_headers', function () {
	header( 'Strict-Transport-Security: max-age=31536000' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
} );

// 2. Plus de balise « generator » WordPress (la version n'est plus affichée dans le code de la page).
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );
