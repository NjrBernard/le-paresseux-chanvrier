<?php
/**
 * Thème enfant Paresseux Chanvrier - functions.php
 *
 * Auteurs : Nico, [Nom du collègue]
 * Rôle    : Charge la feuille de style du thème enfant après celle de Hello Elementor.
 * Version : 1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Bloque l'accès direct au fichier
}

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'paresseux-child',
        get_stylesheet_uri(),
        [ 'hello-elementor' ],
        wp_get_theme()->get( 'Version' )
    );
}, 20 );

require_once get_stylesheet_directory() . '/inc/shop-cards.php';
require_once get_stylesheet_directory() . '/inc/single-product.php';