<?php
/**
 * Plugin Name: Coin admin - Le Paresseux Chanvrier
 * Description: Pages réservées aux gestionnaires de la boutique : tableau de bord et ajout de produit. Socle : accès réservé, entrée de menu, onglets.
 * Version: 0.9.9
 * Author: Nicolas et Xavier
 * Text Domain: pcc-coin-admin
 *
 * Structure attendue des pages (Pages > Ajouter) :
 *   Coin admin                 (adresse /coin-admin/)                      : [pcc_admin_onglets] + tableau de bord
 *     Produits                 (adresse /coin-admin/produits/)             : [pcc_admin_onglets] + [pcc_admin_produits]
 *     Ajouter un produit       (adresse /coin-admin/ajouter-un-produit/)   : [pcc_admin_onglets] + [pcc_admin_formulaire_produit]
 * Les pages « Produits » et « Ajouter un produit » doivent avoir « Coin admin » comme PAGE PARENTE.
 */

defined( 'ABSPATH' ) || exit;

define( 'PCC_CA_VERSION', '0.9.9' );
define( 'PCC_CA_RACINE', 'coin-admin' ); // adresse de la page parente

/* ==========================================================================
   1. Qui a le droit ? Les gestionnaires de la boutique (et les administrateurs).
   ========================================================================== */
function pcc_ca_peut() {
	return is_user_logged_in() && current_user_can( 'manage_woocommerce' );
}

/** Vrai si la page affichée est « Coin admin » ou l'une de ses sous-pages. */
function pcc_ca_page_est_coin_admin() {
	if ( ! is_page() ) {
		return false;
	}
	$page = get_queried_object();
	if ( ! $page ) {
		return false;
	}
	$chemin = get_page_uri( $page );
	return PCC_CA_RACINE === $chemin || 0 === strpos( $chemin, PCC_CA_RACINE . '/' );
}

/* ==========================================================================
   2. Accès réservé : un visiteur ou un client qui tape l'adresse est renvoyé.
   ========================================================================== */
add_action( 'template_redirect', function () {
	if ( ! pcc_ca_page_est_coin_admin() || pcc_ca_peut() ) {
		return;
	}
	nocache_headers();
	// Pas connecté : page de connexion. Connecté mais client : accueil.
	wp_safe_redirect( is_user_logged_in() ? home_url( '/' ) : home_url( '/connexion/' ) );
	exit;
}, 1 );

/** Pas d'indexation par les moteurs de recherche. */
add_filter( 'wp_robots', function ( $robots ) {
	if ( pcc_ca_page_est_coin_admin() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
} );

/** Hors du plan du site WordPress. */
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $type ) {
	if ( 'page' !== $type ) {
		return $args;
	}
	$racine = get_page_by_path( PCC_CA_RACINE );
	if ( ! $racine ) {
		return $args;
	}
	$enfants = get_posts( array(
		'post_type'      => 'page',
		'post_parent'    => $racine->ID,
		'post_status'    => 'any',
		'fields'         => 'ids',
		'posts_per_page' => -1,
	) );
	$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), array( $racine->ID ), $enfants );
	return $args;
}, 10, 2 );

/* ==========================================================================
   3. Entrée de menu : visible seulement des gestionnaires.
   Dans Apparence > Menus : ajouter « Coin admin » (lien vers la page) et, dans
   « Classes CSS », écrire : pcc-admin-seul
   (si le champ n'apparaît pas : Options de l'écran > cocher « Classes CSS »).
   ========================================================================== */
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	if ( pcc_ca_peut() ) {
		return $items;
	}
	foreach ( $items as $cle => $item ) {
		if ( in_array( 'pcc-admin-seul', (array) $item->classes, true ) ) {
			unset( $items[ $cle ] );
		}
	}
	return $items;
} );

/* L’entrée « Coin admin » du menu garde le style du menu du site (aucun CSS ici).
   Elle est seulement masquée aux non-gestionnaires (voir plus haut, classe pcc-admin-seul). */

/* ==========================================================================
   4. Les onglets : [pcc_admin_onglets] à placer en haut de chaque page.
   Ordinateur et tablette : boutons. Mobile : menu déroulant.
   ========================================================================== */
function pcc_ca_onglets() {
	return array(
		array( 'titre' => 'À faire',            'chemin' => PCC_CA_RACINE . '/a-faire', 'pastille' => pcc_ca_af_total() ),
		array( 'titre' => 'Tableau de bord',    'chemin' => PCC_CA_RACINE . '/tableau-de-bord' ),
		array( 'titre' => 'Produits',           'chemin' => PCC_CA_RACINE . '/produits' ),
		array( 'titre' => 'Articles',           'chemin' => PCC_CA_RACINE . '/articles' ),
		array( 'titre' => 'Commandes',          'chemin' => PCC_CA_RACINE . '/commandes' ),
	);
}

add_shortcode( 'pcc_admin_onglets', function () {
	if ( ! pcc_ca_peut() ) {
		return '';
	}

	$courant = is_page() ? get_page_uri( get_queried_object() ) : '';
	if ( PCC_CA_RACINE . '/ajouter-un-produit' === $courant ) {
		$courant = PCC_CA_RACINE . '/produits'; // le formulaire produit fait partie de l'onglet « Produits »
	}
	if ( PCC_CA_RACINE . '/ajouter-un-article' === $courant ) {
		$courant = PCC_CA_RACINE . '/articles';
	}
	if ( PCC_CA_RACINE . '/commande' === $courant ) {
		$courant = PCC_CA_RACINE . '/commandes'; // la page d'une commande fait partie de l'onglet « Commandes »
	}
	$liens   = '';
	$nom     = 'Coin admin';

	foreach ( pcc_ca_onglets() as $onglet ) {
		$externe = ! empty( $onglet['externe'] );
		$url     = $externe ? $onglet['url'] : home_url( '/' . $onglet['chemin'] . '/' );
		$actif   = ! $externe && $onglet['chemin'] === $courant;
		if ( $actif ) {
			$nom = $onglet['titre'];
		}

		$liens .= sprintf(
			'<a class="pcc-ca-onglet%1$s%2$s" href="%3$s"%4$s%5$s>%6$s</a>',
			$actif ? ' is-active' : '',
			$externe ? ' is-externe' : '',
			esc_url( $url ),
			$actif ? ' aria-current="page"' : '',
			$externe ? ' target="_blank" rel="noopener"' : '',
			esc_html( $onglet['titre'] ) . ( ! empty( $onglet['pastille'] ) ? '<span class="pcc-ca-nb">' . (int) $onglet['pastille'] . '</span>' : '' )
		);
	}

	static $deja = false;
	$style = '';
	if ( ! $deja ) {
		$deja  = true;
		$style = pcc_ca_style_onglets();
	}

	// Un seul jeu de liens : une rangée de boutons sur ordinateur et tablette,
	// la liste du menu déroulant sur mobile (comme « Mon compte »).
	return $style
		. '<nav class="pcc-ca-onglets" aria-label="Coin admin">'
		. '<button type="button" class="pcc-ca-bouton" aria-expanded="false"><span class="pcc-ca-nom">' . esc_html( $nom ) . '</span><span class="pcc-ca-fleche"></span></button>'
		. '<div class="pcc-ca-liens">' . $liens . '</div>'
		. '</nav>'
		. '<script>(function(){document.querySelectorAll(".pcc-ca-onglets").forEach(function(n){var b=n.querySelector(".pcc-ca-bouton");function f(){n.classList.remove("is-open");b.setAttribute("aria-expanded","false");}b.addEventListener("click",function(){var o=n.classList.toggle("is-open");b.setAttribute("aria-expanded",o?"true":"false");});document.addEventListener("click",function(e){if(!n.contains(e.target)){f();}});document.addEventListener("keydown",function(e){if(e.key==="Escape"){f();}});});})();</script>';
} );

function pcc_ca_style_onglets() {
	return '<style id="pcc-ca-onglets-css">
.pcc-ca-onglets{position:relative;margin:28px 0 24px}
.pcc-ca-liens{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}
.pcc-ca-onglets a.pcc-ca-onglet{display:inline-block;border:2px solid #2b7565 !important;border-radius:40px;padding:8px 22px;background:transparent !important;color:#2b7565 !important;font:600 16px Fredoka,sans-serif;text-decoration:none !important;box-shadow:none !important;line-height:1.3;transition:background-color .2s ease,color .2s ease}
.pcc-ca-onglets a.pcc-ca-onglet:hover,.pcc-ca-onglets a.pcc-ca-onglet:focus-visible{background:#23b2a0 !important;border-color:#23b2a0 !important;color:#fff !important;text-decoration:none !important}
.pcc-ca-onglets a.pcc-ca-onglet.is-active,.pcc-ca-onglets a.pcc-ca-onglet.is-active:hover,.pcc-ca-onglets a.pcc-ca-onglet.is-active:focus-visible{background:#c4be00 !important;border-color:#c4be00 !important;color:#1e2b29 !important}
.pcc-ca-onglets .pcc-ca-nb{display:inline-block;min-width:22px;box-sizing:border-box;margin-left:7px;padding:1px 7px;border-radius:20px;background:#b23a36;color:#fff;font-size:13px;line-height:20px;text-align:center}
.pcc-ca-onglets .pcc-ca-bouton{display:none}
@media (max-width:767px){
.pcc-ca-onglets .pcc-ca-bouton,.pcc-ca-onglets .pcc-ca-bouton:hover,.pcc-ca-onglets .pcc-ca-bouton:focus,.pcc-ca-onglets .pcc-ca-bouton:active{display:flex;align-items:center;justify-content:space-between;width:100%;padding:10px 22px;background:transparent !important;color:#2b7565 !important;border:2px solid #2b7565 !important;border-radius:40px;box-shadow:none !important;font:600 16px Fredoka,sans-serif;text-align:left;text-transform:none;text-decoration:none;cursor:pointer}
.pcc-ca-fleche{width:9px;height:9px;margin:-4px 2px 0 0;border-right:3px solid #2b7565;border-bottom:3px solid #2b7565;transform:rotate(45deg)}
.pcc-ca-onglets.is-open .pcc-ca-fleche{margin:4px 2px 0 0;transform:rotate(-135deg)}
.pcc-ca-liens{display:none;position:absolute;left:0;right:0;top:calc(100% + 10px);z-index:20;flex-direction:column;flex-wrap:nowrap;gap:4px;padding:10px;background:#fff;border-radius:14px;box-shadow:0 8px 24px rgba(30,43,41,.18)}
.pcc-ca-onglets.is-open .pcc-ca-liens{display:flex}
.pcc-ca-onglets a.pcc-ca-onglet{border:0 !important;border-radius:10px;padding:11px 14px;font:600 16px Fredoka,sans-serif}
}
</style>';
}

/* Produits : formulaire, liste, publication (fichier séparé). */
require_once __DIR__ . "/inc/produits.php";

/* Articles du blog : formulaire, liste, publication. */
require_once __DIR__ . "/inc/articles.php";

/* Page « À faire » : commandes, annulations, stock, brouillons. */
require_once __DIR__ . "/inc/commandes.php";

/* À faire : ce qui attend une action du gérant. */
require_once __DIR__ . "/inc/a-faire.php";

/* Tableau de bord : ventes, comptes, visites. */
require_once __DIR__ . "/inc/tableau.php";

/* Mon compte : l'état des commandes vu par le client. */
require_once __DIR__ . "/inc/mon-compte.php";


/* Page Connexion : afficher ou masquer le mot de passe. */
require_once __DIR__ . "/inc/oeil-mdp.php";
