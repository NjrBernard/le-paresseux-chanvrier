<?php
/**
 * Coin admin : page « À faire ».
 *
 * Code court, sur la page /coin-admin/a-faire/ : [pcc_admin_a_faire]
 * Rien n'est stocké ici : la page lit les commandes, les stocks et les brouillons.
 * Les actions sur une commande se font sur sa page (inc/commandes.php) : chaque ligne y envoie.
 */

defined( 'ABSPATH' ) || exit;

/** Tout ce qui attend une action. Calculé une seule fois par page (sert aussi à la pastille). */
function pcc_ca_af_donnees() {
	static $d = null;
	if ( null !== $d ) {
		return $d;
	}
	// « retours » : des colis en route, ce n'est pas au gérant d'agir (ils ne comptent pas dans la pastille).
	$d = array( 'demandes' => array(), 'arembourser' => array(), 'commandes' => array(), 'retours' => array(), 'stock' => array(), 'brouillons' => array() );
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return $d;
	}

	$commandes = wc_get_orders( array(
		'type'    => 'shop_order',
		'status'  => array( 'on-hold', 'processing', 'completed', 'cancelled' ),
		'limit'   => 500,
		'orderby' => 'date',
		'order'   => 'DESC',
	) );
	foreach ( $commandes as $c ) {
		switch ( pcc_ca_cmd_etat( $c ) ) {
			case 'demande':
				$d['demandes'][] = $c;
				break;
			case 'arembourser':
				$d['arembourser'][] = $c;
				break;
			case 'retour':
				$d['retours'][] = $c;
				break;
			case 'encours':
				$d['commandes'][] = $c;
				break;
			case 'refusee':
				// Demande refusée, mais la commande n'est pas partie : elle reste à préparer.
				if ( ! $c->has_status( 'completed' ) ) {
					$d['commandes'][] = $c;
				}
				break;
			case 'attente':
				if ( $c->has_status( 'on-hold' ) ) { // chèque ou virement à vérifier
					$d['commandes'][] = $c;
				}
				break;
		}
	}
	// Les plus pressées d'abord : la date limite pour les demandes, la plus ancienne pour les commandes.
	$limite = function ( $a, $b ) {
		return pcc_ca_cmd_limite( $a ) <=> pcc_ca_cmd_limite( $b );
	};
	usort( $d['demandes'], $limite );
	usort( $d['arembourser'], $limite );
	usort( $d['retours'], $limite );
	$d['commandes'] = array_reverse( $d['commandes'] );

	$seuil_defaut = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 300 ) ) as $p ) {
		$articles = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
		foreach ( $articles as $a ) {
			if ( 'publish' !== $a->get_status() ) {
				continue;
			}
			$suivi = true === $a->get_manage_stock();
			if ( ! $suivi && 'outofstock' !== $a->get_stock_status() ) {
				continue;
			}
			$seuil = '' !== (string) $a->get_low_stock_amount() ? (int) $a->get_low_stock_amount() : $seuil_defaut;
			$reste = $suivi ? (int) $a->get_stock_quantity() : 0;
			if ( $suivi && $reste > $seuil && 'outofstock' !== $a->get_stock_status() ) {
				continue;
			}
			$format = $a->is_type( 'variation' ) ? implode( ', ', array_filter( $a->get_attributes() ) ) : '';
			$d['stock'][] = array(
				'produit' => $p,
				'nom'     => $p->get_name() . ( $format ? ', ' . $format : '' ),
				'reste'   => $reste,
			);
		}
	}

	$d['brouillons'] = get_posts( array(
		'post_type'      => array( 'product', 'post' ),
		'post_status'    => 'draft',
		'posts_per_page' => 50,
		'orderby'        => 'modified',
		'order'          => 'DESC',
	) );
	return $d;
}

/** Le nombre affiché dans la pastille de l'onglet. */
function pcc_ca_af_total() {
	$d = pcc_ca_af_donnees();
	unset( $d['retours'] );
	return array_sum( array_map( 'count', $d ) );
}

function pcc_ca_af_bouton( $url, $texte, $nouvel_onglet = false ) {
	return '<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal" href="' . esc_url( $url ) . '"' . ( $nouvel_onglet ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $texte ) . '</a>';
}

function pcc_ca_af_ligne( $titre, $detail, $boutons, $alerte = '', $apres = '' ) {
	return '<article class="pcc-ca-ligne-produit"><div class="pcc-ca-infos"><h3>' . esc_html( $titre ) . '</h3>'
		. '<p class="pcc-ca-meta">' . esc_html( $detail ) . '</p>'
		. ( $alerte ? '<p class="pcc-ca-meta pcc-ca-alerte">' . esc_html( $alerte ) . '</p>' : '' )
		. '</div><div class="pcc-ca-boutons">' . $boutons . '</div>' . $apres . '</article>';
}

function pcc_ca_af_bloc( $titre, $lignes ) {
	return '<div class="pcc-ca-carte pcc-ca-carte--bloc"><h2 class="pcc-ca-titre">' . esc_html( $titre ) . '</h2><div class="pcc-ca-liste pcc-ca-liste--bloc">' . $lignes . '</div></div>';
}

function pcc_ca_af_resume_commande( $c ) {
	$nom = trim( $c->get_formatted_billing_full_name() );
	$p   = array();
	if ( '' !== $nom ) {
		$p[] = $nom;
	}
	$p[] = html_entity_decode( wp_strip_all_tags( wc_price( $c->get_total(), array( 'currency' => $c->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
	if ( $c->get_date_created() ) {
		$p[] = 'il y a ' . human_time_diff( $c->get_date_created()->getTimestamp(), time() );
	}
	return implode( ' · ', $p );
}

/** Les commandes d'une étape : une ligne chacune, avec un bouton qui ouvre la page de la commande. */
function pcc_ca_af_lignes_commandes( $liste, $bouton, $alerte = 'limite' ) {
	$lignes = '';
	foreach ( $liste as $c ) {
		$limite = pcc_ca_cmd_limite( $c );
		$texte  = '';
		if ( 'limite' === $alerte && $limite ) {
			$texte = ( time() > $limite ? 'En retard : à rembourser avant le ' : 'À rembourser avant le ' ) . wp_date( 'j F', $limite );
		} elseif ( 'paiement' === $alerte ) {
			$texte = 'En attente : vérifiez que le paiement est bien arrivé';
		}
		$texte_bouton = is_array( $bouton ) ? ( 'on-hold' === $c->get_status() ? $bouton[1] : $bouton[0] ) : $bouton;
		$lignes .= pcc_ca_af_ligne( 'Commande n° ' . $c->get_order_number(), pcc_ca_af_resume_commande( $c ), pcc_ca_af_bouton( pcc_ca_cmd_lien( $c ), $texte_bouton ), 'paiement' === $alerte && ! $c->has_status( 'on-hold' ) ? '' : $texte );
	}
	return $lignes;
}

add_shortcode( 'pcc_admin_a_faire', function () {
	if ( ! pcc_ca_peut() ) {
		return '';
	}
	$html     = pcc_ca_css();
	$messages = array(
		'echec' => array( 'erreur', 'Cette action n’a pas pu être faite. Rechargez la page et vérifiez la commande.' ),
	);
	$code = isset( $_GET['pcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['pcc_msg'] ) ) : '';
	if ( isset( $messages[ $code ] ) ) {
		$html .= '<div class="pcc-ca-msg pcc-ca-msg--' . esc_attr( $messages[ $code ][0] ) . '" role="status">' . esc_html( $messages[ $code ][1] ) . '</div>';
	}

	$d = pcc_ca_af_donnees();
	if ( ! pcc_ca_af_total() && ! $d['retours'] ) {
		return $html . '<div class="pcc-ca-carte pcc-ca-vide"><h2 class="pcc-ca-titre pcc-ca-titre--vide">Rien à faire, vous pouvez paresser</h2><p>Les commandes, les demandes de rétractation et les brouillons apparaîtront ici.</p></div>';
	}

	if ( $d['demandes'] ) {
		$lignes = pcc_ca_af_lignes_commandes( $d['demandes'], 'Traiter la demande' );
		$html  .= pcc_ca_af_bloc( 'Demandes de rétractation', $lignes );
	}

	if ( $d['arembourser'] ) {
		$html .= pcc_ca_af_bloc( 'À rembourser', pcc_ca_af_lignes_commandes( $d['arembourser'], 'Rembourser' ) );
	}

	if ( $d['commandes'] ) {
		$html .= pcc_ca_af_bloc( 'Commandes à préparer', pcc_ca_af_lignes_commandes( $d['commandes'], array( 'Marquer comme expédiée', 'Voir' ), 'paiement' ) );
	}

	if ( $d['retours'] ) {
		$html .= pcc_ca_af_bloc( 'Colis attendus en retour', pcc_ca_af_lignes_commandes( $d['retours'], 'Colis reçu ?' ) );
	}

	if ( $d['stock'] ) {
		$lignes = '';
		foreach ( $d['stock'] as $s ) {
			$p       = $s['produit'];
			$url     = $p->is_type( 'variable' ) ? pcc_ca_url( 'ajouter-un-produit', array( 'pcc_produit' => $p->get_id() ) ) : get_edit_post_link( $p->get_id(), 'raw' );
			$lignes .= pcc_ca_af_ligne( $s['nom'], $s['reste'] > 0 ? 'Il en reste ' . $s['reste'] : 'En rupture de stock', pcc_ca_af_bouton( $url, 'Modifier le stock' ) );
		}
		$html .= pcc_ca_af_bloc( 'Stock bientôt épuisé', $lignes );
	}

	if ( $d['brouillons'] ) {
		$lignes = '';
		foreach ( $d['brouillons'] as $b ) {
			if ( 'post' === $b->post_type ) {
				$type = 'Article';
				$url  = pcc_ca_url( 'ajouter-un-article', array( 'pcc_article' => $b->ID ) );
			} else {
				$type = 'Produit';
				$p    = wc_get_product( $b->ID );
				$url  = $p && $p->is_type( 'variable' ) ? pcc_ca_url( 'ajouter-un-produit', array( 'pcc_produit' => $b->ID ) ) : get_edit_post_link( $b->ID, 'raw' );
			}
			$lignes .= pcc_ca_af_ligne( '' !== $b->post_title ? $b->post_title : '(sans titre)', $type . ' · modifié il y a ' . human_time_diff( (int) get_post_modified_time( 'U', true, $b ), time() ), pcc_ca_af_bouton( $url, 'Reprendre' ) );
		}
		$html .= pcc_ca_af_bloc( 'Brouillons à finir', $lignes );
	}

	return $html . '<style>
.pcc-ca-liste--bloc{margin-bottom:0}
.pcc-ca-liste--bloc .pcc-ca-aide{margin:0}
body .pcc-ca-ligne-produit p.pcc-ca-meta.pcc-ca-alerte{color:#b23a36 !important;font-weight:700}
.pcc-ca-titre--vide{margin:0 auto 18px}
</style>';
} );

/** La page « À faire » est créée toute seule, en copiant la page « Produits ». */
add_action( 'admin_init', function () {
	if ( pcc_ca_peut() ) {
		pcc_ca_art_creer_page( 'a-faire', 'À faire', 'produits', 'pcc_admin_produits', 'pcc_admin_a_faire' );
	}
} );

/** L'entrée « Coin admin » du menu ouvre la page « À faire ». */
add_filter( 'wp_nav_menu_objects', function ( $items ) {
	if ( ! pcc_ca_peut() || ! get_page_by_path( PCC_CA_RACINE . '/a-faire' ) ) {
		return $items;
	}
	foreach ( $items as $item ) {
		if ( in_array( 'pcc-admin-seul', (array) $item->classes, true ) ) {
			$item->url = pcc_ca_url( 'a-faire' );
		}
	}
	return $items;
}, 20 );
