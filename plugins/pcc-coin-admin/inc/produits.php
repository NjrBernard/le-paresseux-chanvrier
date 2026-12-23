<?php
/**
 * Coin admin : produits (créer, modifier, lister, publier, mettre à la corbeille).
 *
 * Codes courts à placer dans Elementor (widget « Code court ») :
 *   [pcc_admin_formulaire_produit]   page « Ajouter un produit » (sert aussi à modifier : ?produit=ID)
 *   [pcc_admin_produits]             page « Produits » (liste)
 *
 * Un produit créé ici est un produit VARIABLE avec un seul attribut « Poids »
 * (valeurs 2g, 5g, 10g), comme les produits existants. Le thème enfant prend
 * « le seul attribut de variation », quel que soit son nom.
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   1. Petits outils
   ========================================================================== */

/** Les formats proposés, écrits comme dans la boutique actuelle. */
function pcc_ca_formats() {
	return array( '2g', '5g', '10g' );
}

/** Valeur affichée quand le taux de THC est laissé vide. */
function pcc_ca_thc_defaut() {
	return '< 0,3 %';
}

/** Taux saisi (« 10 », « 8 à 10 », « 10% ») → « 10 % ». Vide reste vide. */
function pcc_ca_taux_avec_pourcent( $texte ) {
	$t = trim( str_replace( '%', '', (string) $texte ) );
	$t = preg_replace( '/(\d)\.(\d)/', '$1,$2', $t ); // 0.12 → 0,12
	return '' === $t ? '' : $t . ' %';
}

/** Taux enregistré (« 10 % ») → « 10 », pour le remettre dans le formulaire. */
function pcc_ca_taux_sans_pourcent( $texte ) {
	return trim( str_replace( '%', '', (string) $texte ) );
}

/** Adresse d'une page du Coin admin. */
function pcc_ca_url( $chemin, $args = array() ) {
	$url = home_url( '/' . PCC_CA_RACINE . '/' . $chemin . '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/** Messages de confirmation ou d'erreur affichés après une action (?pcc_msg=code). */
function pcc_ca_messages() {
	return array(
		'cree'      => array( 'ok', 'Le produit est enregistré en brouillon. Relisez-le, puis publiez-le quand tout est bon.' ),
		'publie'    => array( 'ok', 'Le produit est publié : il est visible sur la boutique.' ),
		'maj'       => array( 'ok', 'Les modifications sont enregistrées.' ),
		'brouillon' => array( 'ok', 'Le produit est repassé en brouillon : il n’est plus visible sur la boutique.' ),
		'corbeille' => array( 'ok', 'Le produit est à la corbeille. Il peut être restauré depuis l’administration de WordPress.' ),
		'image'     => array( 'erreur', 'Le produit est enregistré, mais l’image n’a pas pu être ajoutée. Modifiez le produit et réessayez (JPG, PNG ou WebP, 5 Mo maximum).' ),
		'sans-prix' => array( 'erreur', 'Ce produit ne peut pas être publié : aucun format n’a de prix. Modifiez-le et renseignez au moins un prix.' ),
		'echec'     => array( 'erreur', 'Cette action n’a pas pu être faite. Rechargez la page et recommencez.' ),
	);
}

function pcc_ca_message_affiche() {
	$code     = isset( $_GET['pcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['pcc_msg'] ) ) : '';
	$messages = pcc_ca_messages();
	if ( ! isset( $messages[ $code ] ) ) {
		return '';
	}
	list( $type, $texte ) = $messages[ $code ];
	return '<div class="pcc-ca-msg pcc-ca-msg--' . esc_attr( $type ) . '" role="' . ( 'ok' === $type ? 'status' : 'alert' ) . '">' . esc_html( $texte ) . '</div>';
}

/** Ces pages ne doivent jamais être mises en cache (formulaires, nonces). */
add_action( 'template_redirect', function () {
	if ( pcc_ca_page_est_coin_admin() && pcc_ca_peut() ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}
}, 2 );

/** Nom lisible d'une catégorie : « CBD › Fleur ». */
function pcc_ca_categories_choix() {
	$termes = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
	) );
	if ( is_wp_error( $termes ) || ! $termes ) {
		return array();
	}
	$parents = array();
	foreach ( $termes as $t ) {
		if ( $t->parent ) {
			$parents[ $t->parent ] = true;
		}
	}
	$choix = array();
	foreach ( $termes as $t ) {
		// « Non classé » est la catégorie par défaut de WooCommerce, quel que soit son nom : pas proposée.
		if ( (int) get_option( 'default_product_cat' ) === (int) $t->term_id || in_array( $t->slug, array( 'uncategorized', 'non-classe' ), true ) || isset( $parents[ $t->term_id ] ) ) {
			continue; // on propose les catégories « du bout » (Fleur, Huile, Résine…)
		}
		$nom = $t->name;
		if ( $t->parent ) {
			$papa = get_term( $t->parent, 'product_cat' );
			if ( $papa && ! is_wp_error( $papa ) ) {
				$nom = $papa->name . ' › ' . $t->name;
			}
		}
		$choix[ $t->term_id ] = $nom;
	}
	asort( $choix );
	return $choix;
}

/* ==========================================================================
   2. Lecture et contrôle du formulaire
   ========================================================================== */

/** Ce que la personne a saisi, nettoyé. */
function pcc_ca_lire_saisie() {
	$p    = wp_unslash( $_POST );
	$prix = isset( $p['prix'] ) && is_array( $p['prix'] ) ? $p['prix'] : array();
	$stk  = isset( $p['stock'] ) && is_array( $p['stock'] ) ? $p['stock'] : array();

	$v = array(
		'nom'       => sanitize_text_field( isset( $p['nom'] ) ? $p['nom'] : '' ),
		'accroche'  => sanitize_text_field( isset( $p['accroche'] ) ? $p['accroche'] : '' ),
		'cbd'       => sanitize_text_field( isset( $p['cbd'] ) ? $p['cbd'] : '' ),
		'thc'       => sanitize_text_field( isset( $p['thc'] ) ? $p['thc'] : '' ),
		'courte'    => sanitize_textarea_field( isset( $p['courte'] ) ? $p['courte'] : '' ),
		'longue'    => wp_kses_post( isset( $p['longue'] ) ? $p['longue'] : '' ),
		'categorie' => absint( isset( $p['categorie'] ) ? $p['categorie'] : 0 ),
		'aromes'    => sanitize_text_field( isset( $p['aromes'] ) ? $p['aromes'] : '' ),
		'formats'   => array(),
	);
	foreach ( pcc_ca_formats() as $f ) {
		$v['formats'][ $f ] = array(
			'prix'  => sanitize_text_field( isset( $prix[ $f ] ) ? $prix[ $f ] : '' ),
			'stock' => sanitize_text_field( isset( $stk[ $f ] ) ? $stk[ $f ] : '' ),
		);
	}
	return $v;
}

/** Prix saisi (« 23,80 ») → « 23.80 », ou null s'il est vide ou invalide. */
function pcc_ca_lire_prix( $texte ) {
	$t = str_replace( array( ' ', '€', "\xC2\xA0" ), '', (string) $texte );
	$t = str_replace( ',', '.', $t );
	if ( '' === $t || ! is_numeric( $t ) || (float) $t <= 0 ) {
		return null;
	}
	return wc_format_decimal( $t );
}

/** Vérifie l'image envoyée. Renvoie un message d'erreur, ou '' si tout va bien (ou s'il n'y a pas d'image). */
function pcc_ca_verifier_image() {
	if ( empty( $_FILES['image'] ) || ! isset( $_FILES['image']['error'] ) || UPLOAD_ERR_NO_FILE === $_FILES['image']['error'] ) {
		return '';
	}
	if ( UPLOAD_ERR_OK !== $_FILES['image']['error'] ) {
		return 'L’image n’a pas pu être envoyée. Essayez avec un fichier plus léger.';
	}
	if ( $_FILES['image']['size'] > 5 * MB_IN_BYTES ) {
		return 'L’image dépasse 5 Mo. Choisissez-en une plus légère.';
	}
	$mime = wp_get_image_mime( $_FILES['image']['tmp_name'] );
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		return 'L’image doit être au format JPG, PNG ou WebP.';
	}
	return '';
}

/** Envoie l'image dans la médiathèque. Renvoie l'identifiant, ou 0. */
function pcc_ca_televerser_image( $produit_id ) {
	if ( empty( $_FILES['image'] ) || UPLOAD_ERR_OK !== $_FILES['image']['error'] ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$id = media_handle_upload( 'image', $produit_id );
	return is_wp_error( $id ) ? 0 : (int) $id;
}

/** Les arômes saisis (« Agrumes, Sucre de canne ») → identifiants d'étiquettes. */
function pcc_ca_ids_etiquettes( $texte ) {
	$ids = array();
	foreach ( array_slice( array_filter( array_map( 'trim', explode( ',', $texte ) ) ), 0, 12 ) as $nom ) {
		$t = term_exists( $nom, 'product_tag' );
		if ( ! $t ) {
			$t = wp_insert_term( $nom, 'product_tag' );
		}
		if ( ! is_wp_error( $t ) ) {
			$ids[] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
		}
	}
	return array_values( array_unique( $ids ) );
}

/** Les variations d'un produit, rangées par format : '2g' => objet variation. */
function pcc_ca_variations_par_format( $produit, $cle_attribut ) {
	$res = array();
	foreach ( $produit->get_children() as $vid ) {
		$var = wc_get_product( $vid );
		if ( ! $var instanceof WC_Product_Variation ) {
			continue;
		}
		$attrs  = $var->get_attributes();
		$valeur = isset( $attrs[ $cle_attribut ] ) ? $attrs[ $cle_attribut ] : '';
		if ( '' !== $valeur ) {
			$res[ $valeur ] = $var;
		}
	}
	return $res;
}

/* ==========================================================================
   3. Traitement des formulaires (avant l'affichage de la page)
   ========================================================================== */
add_action( 'template_redirect', function () {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return;
	}
	// Envoi plus lourd que la limite du serveur : PHP vide $_POST et $_FILES. On le dit.
	if ( empty( $_POST ) && empty( $_FILES ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) && pcc_ca_page_est_coin_admin() && pcc_ca_peut() ) {
		global $pcc_ca_etat;
		$pcc_ca_etat = array( 'erreurs' => array( 'Rien n’a été enregistré : la photo est trop lourde pour être envoyée. Choisissez une photo de moins de 5 Mo et recommencez.' ) );
		return;
	}
	if ( empty( $_POST['pcc_ca_action'] ) ) {
		return;
	}
	if ( ! pcc_ca_page_est_coin_admin() || ! pcc_ca_peut() || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['pcc_ca_action'] ) );
	if ( 'enregistrer' === $action ) {
		pcc_ca_action_enregistrer();
	} elseif ( in_array( $action, array( 'publier', 'depublier', 'corbeille' ), true ) ) {
		pcc_ca_action_liste( $action );
	}
}, 5 );

/** Enregistrer le formulaire produit (création ou modification). */
function pcc_ca_action_enregistrer() {
	global $pcc_ca_etat;

	$id     = isset( $_POST['produit_id'] ) ? absint( $_POST['produit_id'] ) : 0;
	$saisie = pcc_ca_lire_saisie();
	$etat   = array( 'id' => $id, 'valeurs' => $saisie, 'erreurs' => array() );

	// Sécurité : le formulaire doit venir de cette page, pour ce produit.
	$nonce = isset( $_POST['pcc_ca_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pcc_ca_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'pcc_ca_enregistrer_' . $id ) ) {
		$etat['erreurs'][] = 'Le formulaire a expiré. Vos saisies sont conservées : cliquez à nouveau sur le bouton pour enregistrer.';
		$etat['relancer']  = true;
		$pcc_ca_etat       = $etat;
		return;
	}

	// Produit existant : doit exister, être variable, ne pas être à la corbeille.
	$produit    = null;
	$nom_attr   = 'Poids';
	if ( $id ) {
		$produit = wc_get_product( $id );
		if ( ! $produit || ! $produit->is_type( 'variable' ) || 'trash' === $produit->get_status() || ! current_user_can( 'edit_post', $id ) ) {
			$etat['erreurs'][] = 'Ce produit est introuvable ou ne peut pas être modifié ici.';
			$pcc_ca_etat       = $etat;
			return;
		}
		$va = $produit->get_variation_attributes();
		if ( count( $va ) > 1 ) {
			$etat['erreurs'][] = 'Ce produit a plusieurs attributs de variation : modifiez-le dans l’administration de WordPress.';
			$pcc_ca_etat       = $etat;
			return;
		}
		if ( $va ) {
			$nom_attr = (string) array_key_first( $va ); // on garde le nom d'attribut existant
		}
	}
	$cle_attr = sanitize_title( $nom_attr );

	// Contrôles.
	$erreurs = array();
	if ( '' === $saisie['nom'] ) {
		$erreurs[] = 'Indiquez le nom du produit.';
	}
	$terme = $saisie['categorie'] ? get_term( $saisie['categorie'], 'product_cat' ) : null;
	if ( ! $terme || is_wp_error( $terme ) ) {
		$erreurs[] = 'Choisissez une catégorie.';
	}
	$formats = array();
	foreach ( $saisie['formats'] as $f => $champs ) {
		if ( '' === $champs['prix'] ) {
			if ( '' !== $champs['stock'] ) {
				$erreurs[] = 'Format ' . $f . ' : un stock est indiqué mais pas de prix.';
			}
			continue;
		}
		$prix = pcc_ca_lire_prix( $champs['prix'] );
		if ( null === $prix ) {
			$erreurs[] = 'Format ' . $f . ' : le prix n’est pas valide (exemple : 23,80).';
			continue;
		}
		$stock = null;
		if ( '' !== $champs['stock'] ) {
			if ( ! ctype_digit( $champs['stock'] ) ) {
				$erreurs[] = 'Format ' . $f . ' : le stock doit être un nombre entier (0, 5, 12…).';
				continue;
			}
			$stock = (int) $champs['stock'];
		}
		$formats[ $f ] = array( 'prix' => $prix, 'stock' => $stock );
	}
	if ( ! $formats && ! $erreurs ) {
		$erreurs[] = 'Renseignez le prix d’au moins un format (2 g, 5 g ou 10 g).';
	}
	$erreur_image = pcc_ca_verifier_image();
	if ( $erreur_image ) {
		$erreurs[] = $erreur_image;
	}
	if ( $erreurs ) {
		if ( ! $erreur_image && ! empty( $_FILES['image']['name'] ) ) {
			$erreurs[] = 'Pensez à choisir à nouveau la photo : elle n’est pas gardée quand il y a une erreur.';
		}
		$etat['erreurs'] = $erreurs;
		$pcc_ca_etat     = $etat;
		return;
	}

	// Quel statut ?
	$bouton = isset( $_POST['bouton'] ) ? sanitize_key( wp_unslash( $_POST['bouton'] ) ) : 'brouillon';
	if ( 'publier' === $bouton ) {
		$statut = 'publish';
		$code   = 'publie';
	} elseif ( 'garder' === $bouton && $produit ) {
		$statut = $produit->get_status();
		$code   = 'maj';
	} else {
		$statut = 'draft';
		$code   = $id ? 'brouillon' : 'cree';
	}

	// Le produit.
	if ( ! $produit ) {
		$produit = new WC_Product_Variable();
	}
	$produit->set_name( $saisie['nom'] );
	$produit->set_short_description( $saisie['courte'] );
	$produit->set_description( $saisie['longue'] );
	$produit->set_status( $statut );
	$produit->set_category_ids( array_map( 'intval', array_merge( array( $terme->term_id ), get_ancestors( $terme->term_id, 'product_cat', 'taxonomy' ) ) ) );
	$produit->set_tag_ids( pcc_ca_ids_etiquettes( $saisie['aromes'] ) );

	$attribut = new WC_Product_Attribute();
	$attribut->set_id( 0 );
	$attribut->set_name( $nom_attr );
	$attribut->set_options( array_keys( $formats ) );
	$attribut->set_position( 0 );
	$attribut->set_visible( true );
	$attribut->set_variation( true );
	$produit->set_attributes( array( $attribut ) );

	foreach ( array( 'pcc_accroche' => $saisie['accroche'], 'pcc_cbd' => pcc_ca_taux_avec_pourcent( $saisie['cbd'] ), 'pcc_thc' => '' === pcc_ca_taux_avec_pourcent( $saisie['thc'] ) ? pcc_ca_thc_defaut() : pcc_ca_taux_avec_pourcent( $saisie['thc'] ) ) as $cle => $valeur ) {
		if ( '' === $valeur ) {
			$produit->delete_meta_data( $cle );
		} else {
			$produit->update_meta_data( $cle, $valeur );
		}
	}
	$produit->save();
	$pid = $produit->get_id();

	// Les variations (un format = une variation).
	$existantes = pcc_ca_variations_par_format( $produit, $cle_attr );
	foreach ( pcc_ca_formats() as $f ) {
		if ( isset( $formats[ $f ] ) ) {
			$var = isset( $existantes[ $f ] ) ? $existantes[ $f ] : new WC_Product_Variation();
			$var->set_parent_id( $pid );
			$var->set_attributes( array( $cle_attr => $f ) );
			$var->set_status( 'publish' );
			$var->set_regular_price( $formats[ $f ]['prix'] );
			if ( null !== $formats[ $f ]['stock'] ) {
				$var->set_manage_stock( true );
				$var->set_stock_quantity( $formats[ $f ]['stock'] );
				$var->set_stock_status( $formats[ $f ]['stock'] > 0 ? 'instock' : 'outofstock' );
			} else {
				$var->set_manage_stock( false );
				$var->set_stock_status( 'instock' );
			}
			$var->save();
		} elseif ( isset( $existantes[ $f ] ) ) {
			$existantes[ $f ]->set_status( 'private' ); // format retiré : désactivé, pas supprimé
			$existantes[ $f ]->save();
		}
	}

	// L'image (après la création, pour qu'elle soit rattachée au produit).
	$image_ratee = false;
	if ( ! empty( $_FILES['image']['name'] ) && UPLOAD_ERR_NO_FILE !== $_FILES['image']['error'] ) {
		$image_id = pcc_ca_televerser_image( $pid );
		if ( $image_id ) {
			$produit->set_image_id( $image_id );
			$produit->save();
		} else {
			$image_ratee = true;
		}
	}

	WC_Product_Variable::sync( $pid );
	wc_delete_product_transients( $pid );

	wp_safe_redirect( pcc_ca_url( 'ajouter-un-produit', array( 'pcc_produit' => $pid, 'pcc_msg' => $image_ratee ? 'image' : $code ) ) );
	exit;
}

/** Combien de formats ont un prix (variations actives) ? */
function pcc_ca_nb_formats_actifs( $produit ) {
	$n = 0;
	foreach ( $produit->get_children() as $vid ) {
		$var = wc_get_product( $vid );
		if ( $var && 'publish' === $var->get_status() && '' !== (string) $var->get_regular_price() ) {
			$n++;
		}
	}
	return $n;
}

/** Actions de la liste : publier, dépublier, mettre à la corbeille. */
function pcc_ca_action_liste( $action ) {
	$id    = isset( $_POST['produit_id'] ) ? absint( $_POST['produit_id'] ) : 0;
	$nonce = isset( $_POST['pcc_ca_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pcc_ca_nonce'] ) ) : '';
	$retour = pcc_ca_url( 'produits' );

	$produit = $id ? wc_get_product( $id ) : null;
	if ( ! $produit || ! wp_verify_nonce( $nonce, 'pcc_ca_liste_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_safe_redirect( add_query_arg( 'pcc_msg', 'echec', $retour ) );
		exit;
	}

	if ( 'publier' === $action ) {
		if ( ! pcc_ca_nb_formats_actifs( $produit ) ) {
			wp_safe_redirect( add_query_arg( 'pcc_msg', 'sans-prix', $retour ) );
			exit;
		}
		$produit->set_status( 'publish' );
		$produit->save();
		$code = 'publie';
	} elseif ( 'depublier' === $action ) {
		$produit->set_status( 'draft' );
		$produit->save();
		$code = 'brouillon';
	} else {
		if ( ! current_user_can( 'delete_post', $id ) ) {
			wp_safe_redirect( add_query_arg( 'pcc_msg', 'echec', $retour ) );
			exit;
		}
		wp_trash_post( $id );
		$code = 'corbeille';
	}

	wc_delete_product_transients( $id );
	wp_safe_redirect( add_query_arg( 'pcc_msg', $code, $retour ) );
	exit;
}

/* ==========================================================================
   4. Page « Ajouter un produit » : [pcc_admin_formulaire_produit]
   ========================================================================== */

/** Les valeurs d'un produit existant, au format du formulaire. */
function pcc_ca_valeurs_produit( $produit ) {
	$cat = 0;
	foreach ( $produit->get_category_ids() as $tid ) {
		$t = get_term( $tid, 'product_cat' );
		if ( $t && ! is_wp_error( $t ) && ( $t->parent || ! $cat ) ) {
			$cat = (int) $tid;
		}
	}
	$etiquettes = wp_get_post_terms( $produit->get_id(), 'product_tag', array( 'fields' => 'names' ) );

	$v = array(
		'nom'       => $produit->get_name(),
		'accroche'  => (string) $produit->get_meta( 'pcc_accroche' ),
		'cbd'       => pcc_ca_taux_sans_pourcent( $produit->get_meta( 'pcc_cbd' ) ),
		'thc'       => pcc_ca_thc_defaut() === (string) $produit->get_meta( 'pcc_thc' ) ? '' : pcc_ca_taux_sans_pourcent( $produit->get_meta( 'pcc_thc' ) ),
		'courte'    => $produit->get_short_description(),
		'longue'    => $produit->get_description(),
		'categorie' => $cat,
		'aromes'    => is_wp_error( $etiquettes ) ? '' : implode( ', ', $etiquettes ),
		'formats'   => array(),
	);
	foreach ( pcc_ca_formats() as $f ) {
		$v['formats'][ $f ] = array( 'prix' => '', 'stock' => '' );
	}

	$va       = $produit->get_variation_attributes();
	$cle_attr = $va ? sanitize_title( (string) array_key_first( $va ) ) : 'poids';
	foreach ( pcc_ca_variations_par_format( $produit, $cle_attr ) as $format => $var ) {
		if ( ! isset( $v['formats'][ $format ] ) || 'publish' !== $var->get_status() ) {
			continue;
		}
		$v['formats'][ $format ] = array(
			'prix'  => str_replace( '.', ',', (string) $var->get_regular_price() ),
			'stock' => $var->get_manage_stock() ? (string) $var->get_stock_quantity() : '',
		);
	}
	return $v;
}

add_shortcode( 'pcc_admin_formulaire_produit', function () {
	if ( ! pcc_ca_peut() || ! function_exists( 'wc_get_product' ) ) {
		return '';
	}
	global $pcc_ca_etat;

	$id = isset( $_GET['pcc_produit'] ) ? absint( $_GET['pcc_produit'] ) : 0;
	if ( $pcc_ca_etat && isset( $pcc_ca_etat['id'] ) ) {
		$id = (int) $pcc_ca_etat['id'];
	}

	$produit = null;
	if ( $id ) {
		$produit = wc_get_product( $id );
		if ( ! $produit || ! $produit->is_type( 'variable' ) || 'trash' === $produit->get_status() ) {
			return pcc_ca_css() . '<div class="pcc-ca-msg pcc-ca-msg--erreur">Ce produit est introuvable. <a href="' . esc_url( pcc_ca_url( 'produits' ) ) . '">Retour à la liste des produits</a></div>';
		}
	}

	if ( $pcc_ca_etat && isset( $pcc_ca_etat['valeurs'] ) ) {
		$v = $pcc_ca_etat['valeurs'];
	} elseif ( $produit ) {
		$v = pcc_ca_valeurs_produit( $produit );
	} else {
		$v = array( 'nom' => '', 'accroche' => '', 'cbd' => '', 'thc' => '', 'courte' => '', 'longue' => '', 'categorie' => 0, 'aromes' => '', 'formats' => array() );
		foreach ( pcc_ca_formats() as $f ) {
			$v['formats'][ $f ] = array( 'prix' => '', 'stock' => '' );
		}
	}

	$statut  = $produit ? $produit->get_status() : 'draft';
	$erreurs = $pcc_ca_etat && ! empty( $pcc_ca_etat['erreurs'] ) ? $pcc_ca_etat['erreurs'] : array();
	$nonce   = wp_create_nonce( 'pcc_ca_enregistrer_' . $id );

	ob_start();
	echo pcc_ca_css(); // phpcs:ignore WordPress.Security.EscapeOutput
	echo pcc_ca_message_affiche(); // phpcs:ignore WordPress.Security.EscapeOutput

	if ( $erreurs ) {
		echo '<div class="pcc-ca-msg pcc-ca-msg--erreur" role="alert"><ul>';
		foreach ( $erreurs as $e ) {
			echo '<li>' . esc_html( $e ) . '</li>';
		}
		echo '</ul></div>';
	}
	?>
	<form class="pcc-ca-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $id ? pcc_ca_url( 'ajouter-un-produit', array( 'pcc_produit' => $id ) ) : pcc_ca_url( 'ajouter-un-produit' ) ); ?>">
		<input type="hidden" name="pcc_ca_action" value="enregistrer">
		<input type="hidden" name="produit_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( $nonce ); ?>">

		<div class="pcc-ca-carte">
			<h2 class="pcc-ca-titre"><?php echo $id ? 'Modifier le produit' : 'Nouveau produit'; ?>
				<?php if ( $produit ) : ?>
					<span class="pcc-ca-pastille pcc-ca-pastille--<?php echo esc_attr( 'publish' === $statut ? 'ok' : 'brouillon' ); ?>"><?php echo 'publish' === $statut ? 'En ligne' : 'Brouillon'; ?></span>
				<?php endif; ?>
			</h2>

			<div class="pcc-ca-champ">
				<label for="pcc-nom">Nom du produit <span class="pcc-ca-oblig">obligatoire</span></label>
				<input type="text" id="pcc-nom" name="nom" value="<?php echo esc_attr( $v['nom'] ); ?>" maxlength="120" required>
			</div>

			<div class="pcc-ca-champ">
				<label for="pcc-image">Photo du produit</label>
				<?php if ( $produit && $produit->get_image_id() ) : ?>
					<div class="pcc-ca-image-actuelle"><?php echo wp_get_attachment_image( $produit->get_image_id(), 'thumbnail' ); ?><span>Photo actuelle. Choisissez un fichier pour la remplacer.</span></div>
				<?php endif; ?>
				<input type="file" id="pcc-image" name="image" accept="image/jpeg,image/png,image/webp">
				<p class="pcc-ca-aide">JPG, PNG ou WebP, 5 Mo maximum.</p>
			</div>

			<div class="pcc-ca-ligne">
				<div class="pcc-ca-champ">
					<label for="pcc-accroche">Accroche</label>
					<input type="text" id="pcc-accroche" name="accroche" value="<?php echo esc_attr( $v['accroche'] ); ?>" maxlength="60">
					<p class="pcc-ca-aide">Le petit titre manuscrit, par exemple « Citrus Rêveur ».</p>
				</div>
				<div class="pcc-ca-champ">
					<label for="pcc-cbd">Taux de CBD (%)</label>
					<input type="text" id="pcc-cbd" name="cbd" value="<?php echo esc_attr( $v['cbd'] ); ?>" maxlength="20">
					<p class="pcc-ca-aide">Juste le nombre, le % s’ajoute tout seul : « 10 » ou « 8 à 10 ».</p>
				</div>
				<div class="pcc-ca-champ">
					<label for="pcc-thc">Taux de THC (%)</label>
					<input type="text" id="pcc-thc" name="thc" value="<?php echo esc_attr( $v['thc'] ); ?>" maxlength="20">
					<p class="pcc-ca-aide">Laissez vide pour afficher « &lt; 0,3 % ». Sinon, la valeur de l’analyse, sans le % : « 0,12 ».</p>
				</div>
			</div>

			<div class="pcc-ca-ligne">
				<div class="pcc-ca-champ">
					<label for="pcc-categorie">Catégorie <span class="pcc-ca-oblig">obligatoire</span></label>
					<select id="pcc-categorie" name="categorie" required data-pcc-liste>
						<option value="">Choisir…</option>
						<?php foreach ( pcc_ca_categories_choix() as $tid => $nom ) : ?>
							<option value="<?php echo esc_attr( $tid ); ?>"<?php selected( (int) $v['categorie'], (int) $tid ); ?>><?php echo esc_html( $nom ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="pcc-ca-champ">
					<label for="pcc-aromes">Arômes</label>
					<input type="text" id="pcc-aromes" name="aromes" value="<?php echo esc_attr( $v['aromes'] ); ?>" maxlength="200">
					<p class="pcc-ca-aide">Séparés par des virgules : « Agrumes acidulés, Sucre de canne ».</p>
				</div>
			</div>

			<div class="pcc-ca-champ">
				<label for="pcc-courte">Description courte</label>
				<textarea id="pcc-courte" name="courte" rows="2" maxlength="300"><?php echo esc_textarea( $v['courte'] ); ?></textarea>
				<p class="pcc-ca-aide">Une phrase, affichée sur la carte et en haut de la fiche.</p>
			</div>

			<div class="pcc-ca-champ">
				<label for="pcc_longue">Description détaillée</label>
				<?php
				wp_editor( $v['longue'], 'pcc_longue', array(
					'textarea_name' => 'longue',
					'textarea_rows' => 10,
					'media_buttons' => false,
					'quicktags'     => false,
					'tinymce'       => array(
						'menubar'  => false,
						'toolbar1' => 'bold,italic,bullist,numlist,link,unlink,undo,redo',
						'toolbar2' => '',
						'statusbar' => false,
						'content_style' => 'html,body{background:#fbf6e8;color:#1e2b29;font-family:Nunito,Arial,sans-serif;font-size:16px;line-height:1.6}body{padding:10px 14px}p{margin:0 0 12px}a{color:#2b7565}',
					),
				) );
				?>
				<p class="pcc-ca-aide">Le bouton <strong>B</strong> met un titre ou un mot en gras.</p>
			</div>
		</div>

		<div class="pcc-ca-carte">
			<h2 class="pcc-ca-titre">Formats, prix et stock</h2>
			<p class="pcc-ca-aide pcc-ca-aide--haut">Renseignez le prix des formats vendus. Un format sans prix n’est pas proposé. Laissez le stock vide si vous ne le suivez pas.</p>
			<div class="pcc-ca-formats">
				<?php foreach ( pcc_ca_formats() as $f ) : ?>
					<fieldset class="pcc-ca-format">
						<legend><?php echo esc_html( str_replace( 'g', ' g', $f ) ); ?></legend>
						<label for="pcc-prix-<?php echo esc_attr( $f ); ?>">Prix (€)</label>
						<input type="text" inputmode="decimal" id="pcc-prix-<?php echo esc_attr( $f ); ?>" name="prix[<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( $v['formats'][ $f ]['prix'] ); ?>" placeholder="ex. 23,80">
						<label for="pcc-stock-<?php echo esc_attr( $f ); ?>">Stock</label>
						<input type="number" min="0" step="1" id="pcc-stock-<?php echo esc_attr( $f ); ?>" name="stock[<?php echo esc_attr( $f ); ?>]" value="<?php echo esc_attr( $v['formats'][ $f ]['stock'] ); ?>">
					</fieldset>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pcc-ca-actions">
			<?php if ( ! $produit ) : ?>
				<button type="submit" name="bouton" value="brouillon" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer en brouillon</button>
				<button type="submit" name="bouton" value="publier" class="pcc-ca-btn pcc-ca-btn--secondaire">Publier maintenant</button>
			<?php elseif ( 'publish' === $statut ) : ?>
				<button type="submit" name="bouton" value="garder" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer les modifications</button>
				<button type="submit" name="bouton" value="brouillon" class="pcc-ca-btn pcc-ca-btn--secondaire">Repasser en brouillon</button>
				<a class="pcc-ca-btn pcc-ca-btn--lien" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">Voir le produit</a>
			<?php else : ?>
				<button type="submit" name="bouton" value="garder" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer le brouillon</button>
				<button type="submit" name="bouton" value="publier" class="pcc-ca-btn pcc-ca-btn--secondaire">Publier maintenant</button>
				<a class="pcc-ca-btn pcc-ca-btn--lien" href="<?php echo esc_url( get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener">Aperçu</a>
			<?php endif; ?>
			<a class="pcc-ca-btn pcc-ca-btn--lien" href="<?php echo esc_url( pcc_ca_url( 'produits' ) ); ?>">Retour à la liste</a>
		</div>
	</form>
	<script>
	(function () {
		var f = document.querySelector('.pcc-ca-form');
		if (!f) { return; }
		// Photo trop lourde : on prévient tout de suite, avant l'envoi.
		var photo = f.querySelector('#pcc-image');
		photo.addEventListener('change', function () {
			if (photo.files[0] && photo.files[0].size > 5 * 1024 * 1024) {
				alert('Cette photo dépasse 5 Mo. Choisissez-en une plus légère.');
				photo.value = '';
			}
		});
		// Double clic sur un bouton : un seul envoi, donc un seul produit créé.
		var envoi = false;
		f.addEventListener('submit', function (e) {
			if (envoi) { e.preventDefault(); return; }
			envoi = true;
		});
		window.addEventListener('pageshow', function () { envoi = false; });
	})();
	</script>
	<?php
	return ob_get_clean();
} );

/* ==========================================================================
   5. Page « Produits » : [pcc_admin_produits]
   ========================================================================== */
add_shortcode( 'pcc_admin_produits', function () {
	if ( ! pcc_ca_peut() || ! function_exists( 'wc_get_products' ) ) {
		return '';
	}
	$page = isset( $_GET['pcc_pg'] ) ? max( 1, absint( $_GET['pcc_pg'] ) ) : 1;
	$res  = wc_get_products( array(
		'status'   => array( 'publish', 'draft', 'pending', 'private' ),
		'limit'    => 15,
		'page'     => $page,
		'orderby'  => 'date',
		'order'    => 'DESC',
		'paginate' => true,
	) );

	ob_start();
	echo pcc_ca_css(); // phpcs:ignore WordPress.Security.EscapeOutput
	echo pcc_ca_message_affiche(); // phpcs:ignore WordPress.Security.EscapeOutput

	echo '<div class="pcc-ca-ajout"><a class="pcc-ca-btn pcc-ca-btn--principal" href="' . esc_url( pcc_ca_url( 'ajouter-un-produit' ) ) . '">Ajouter un produit</a></div>';

	if ( ! $res->products ) {
		echo '<div class="pcc-ca-carte pcc-ca-vide"><p>Aucun produit pour l’instant.</p></div>';
		return ob_get_clean();
	}

	echo '<div class="pcc-ca-liste">';
	foreach ( $res->products as $p ) {
		$id     = $p->get_id();
		$statut = $p->get_status();
		$etats  = array( 'publish' => 'En ligne', 'draft' => 'Brouillon', 'pending' => 'En attente', 'private' => 'Privé' );
		$nonce  = wp_create_nonce( 'pcc_ca_liste_' . $id );

		// Prix et stock, par format.
		$detail = array();
		if ( $p->is_type( 'variable' ) ) {
			foreach ( $p->get_children() as $vid ) {
				$var = wc_get_product( $vid );
				if ( ! $var || 'publish' !== $var->get_status() ) {
					continue;
				}
				$attrs   = array_values( $var->get_attributes() );
				$etiq    = $attrs ? $attrs[0] : '';
				$stock   = $var->get_manage_stock() ? ( (int) $var->get_stock_quantity() . ' en stock' ) : 'stock non suivi';
				$detail[] = esc_html( $etiq ) . ' : ' . wp_kses_post( wc_price( $var->get_regular_price() ) ) . ' (' . esc_html( $stock ) . ')';
			}
		} else {
			$detail[] = wp_kses_post( wc_price( $p->get_price() ) );
		}

		$cats = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );
		?>
		<article class="pcc-ca-ligne-produit">
			<div class="pcc-ca-miniature"><?php echo $p->get_image_id() ? wp_get_attachment_image( $p->get_image_id(), 'thumbnail' ) : '<span class="pcc-ca-sans-image">Pas de photo</span>'; ?></div>
			<div class="pcc-ca-infos">
				<h3><?php echo esc_html( $p->get_name() ); ?>
					<span class="pcc-ca-pastille pcc-ca-pastille--<?php echo esc_attr( 'publish' === $statut ? 'ok' : 'brouillon' ); ?>"><?php echo esc_html( isset( $etats[ $statut ] ) ? $etats[ $statut ] : $statut ); ?></span>
				</h3>
				<p class="pcc-ca-meta"><?php echo ( ! is_wp_error( $cats ) && $cats ) ? esc_html( implode( ', ', $cats ) ) : 'Sans catégorie'; ?></p>
				<p class="pcc-ca-meta"><?php echo $detail ? implode( '<br>', $detail ) : 'Aucun format'; // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			</div>
			<div class="pcc-ca-boutons">
				<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal" href="<?php echo esc_url( pcc_ca_url( 'ajouter-un-produit', array( 'pcc_produit' => $id ) ) ); ?>">Modifier</a>
				<?php if ( 'publish' === $statut ) : ?>
					<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--lien" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">Voir</a>
				<?php else : ?>
					<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--lien" href="<?php echo esc_url( get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener">Aperçu</a>
				<?php endif; ?>
				<form method="post" class="pcc-ca-inline" action="<?php echo esc_url( pcc_ca_url( 'produits' ) ); ?>">
					<input type="hidden" name="pcc_ca_action" value="<?php echo 'publish' === $statut ? 'depublier' : 'publier'; ?>">
					<input type="hidden" name="produit_id" value="<?php echo esc_attr( $id ); ?>">
					<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--secondaire"><?php echo 'publish' === $statut ? 'Dépublier' : 'Publier'; ?></button>
				</form>
				<form method="post" class="pcc-ca-inline" action="<?php echo esc_url( pcc_ca_url( 'produits' ) ); ?>" onsubmit="return confirm('Mettre ce produit à la corbeille ? Il pourra être restauré depuis WordPress.');">
					<input type="hidden" name="pcc_ca_action" value="corbeille">
					<input type="hidden" name="produit_id" value="<?php echo esc_attr( $id ); ?>">
					<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--danger">Corbeille</button>
				</form>
			</div>
		</article>
		<?php
	}
	echo '</div>';

	if ( $res->max_num_pages > 1 ) {
		echo '<nav class="pcc-ca-pages" aria-label="Pages de produits">';
		for ( $i = 1; $i <= $res->max_num_pages; $i++ ) {
			echo '<a class="pcc-ca-btn pcc-ca-btn--petit ' . ( $i === $page ? 'pcc-ca-btn--principal' : 'pcc-ca-btn--lien' ) . '" href="' . esc_url( pcc_ca_url( 'produits', array( 'pcc_pg' => $i ) ) ) . '">' . (int) $i . '</a>';
		}
		echo '</nav>';
	}
	return ob_get_clean();
} );

/* ==========================================================================
   6. Style (charte du site : vert, olive, crème ; Fredoka et Nunito)
   ========================================================================== */
function pcc_ca_css() {
	static $deja = false;
	if ( $deja ) {
		return '';
	}
	$deja = true;
	return '<style id="pcc-ca-produits-css">
.pcc-ca-carte,.pcc-ca-msg,.pcc-ca-liste,.pcc-ca-actions,.pcc-ca-pages{width:100%;max-width:none;margin-left:0;margin-right:0;box-sizing:border-box}
.pcc-ca-carte{box-sizing:border-box;background:#f8e6d6;border:1px solid #cdd8d3;border-radius:30px;padding:28px 32px;margin-bottom:22px;font-family:Nunito,sans-serif;color:#1e2b29}
.elementor-shortcode>.pcc-ca-carte:last-of-type{margin-bottom:0}
.pcc-ca-titre{margin:0 0 20px;font:600 26px Fredoka,sans-serif;color:#2b7565;display:flex;align-items:center;gap:12px;flex-wrap:wrap;width:fit-content;max-width:100%}
.pcc-ca-ajout{text-align:center;margin:0 0 24px;padding-bottom:5px}
body .pcc-ca-carte.pcc-ca-carte--bloc{border:0 !important}
.pcc-ca-champ{margin-bottom:18px;flex:1 1 0;min-width:0}
.pcc-ca-ligne{display:flex;gap:18px;flex-wrap:wrap}
.pcc-ca-ligne .pcc-ca-champ{flex:1 1 260px}
.pcc-ca-form label{display:block;margin:0 0 6px;font:700 17px Nunito,sans-serif;color:#1e2b29}
.pcc-ca-oblig{font:400 13px Nunito,sans-serif;color:#7a8a87;margin-left:6px}
.pcc-ca-form input[type=text],.pcc-ca-form input[type=number],.pcc-ca-form select,.pcc-ca-form textarea{display:block;width:100%;box-sizing:border-box;padding:10px 12px;background:#fbf6e8 !important;color:#1e2b29 !important;border:1px solid #cdd8d3 !important;border-radius:6px !important;font:400 16px Nunito,sans-serif;box-shadow:none !important}
.pcc-ca-form input:focus,.pcc-ca-form select:focus,.pcc-ca-form textarea:focus{outline:none;border-color:#23b2a0 !important}
.pcc-ca-form input[type=file]{font:400 15px Nunito,sans-serif;color:#586a63;max-width:100%;padding:6px 0 8px !important;margin-top:-6px;overflow:visible !important;background:transparent !important;border:0 !important}
.pcc-ca-form input[type=file]::file-selector-button{margin:0 14px 0 0;padding:9px 20px;background:#fff;color:#1e2b29;border:0;border-radius:12px;box-shadow:0 4px 0 #ba8257;font:700 15px Nunito,sans-serif;cursor:pointer;transition:transform .15s ease}
.pcc-ca-form input[type=file]::file-selector-button:hover{transform:translateY(-3px)}
.pcc-ca-form .wp-editor-container{border:1px solid #cdd8d3 !important;border-radius:6px;overflow:hidden;background:#fbf6e8}
.pcc-ca-form .wp-editor-tools{display:none}
.pcc-ca-form .mce-btn button,.pcc-ca-form .mce-btn button:hover,.pcc-ca-form .mce-btn button:focus{background:transparent !important;box-shadow:none !important;border:0 !important;color:#1e2b29 !important;transform:none !important;padding:4px 6px !important;margin:0 !important}
.pcc-ca-form .mce-toolbar-grp,.pcc-ca-form .mce-panel{background:#f8e6d6 !important;border-color:#cdd8d3 !important}
.pcc-ca-aide{margin:6px 0 0;font:400 14px Nunito,sans-serif;color:#586a63}
.pcc-ca-aide--haut{margin:-10px 0 16px}
.pcc-ca-image-actuelle{display:flex;align-items:center;gap:14px;margin-bottom:10px;font-size:14px;color:#586a63}
.pcc-ca-image-actuelle img{width:72px;height:72px;object-fit:cover;border-radius:50%;background:#dcf1ec}
.pcc-ca-formats{display:flex;gap:16px;flex-wrap:wrap}
.pcc-ca-format{flex:1 1 200px;margin:0;padding:14px 16px 6px;border:1px solid #cdd8d3;border-radius:18px;background:transparent}
.pcc-ca-format legend{padding:0 10px;font:600 20px Fredoka,sans-serif;color:#2b7565}
.pcc-ca-format input{margin-bottom:12px !important}
.pcc-ca-actions{display:flex;gap:16px;flex-wrap:wrap;align-items:center;margin-bottom:44px;padding-bottom:6px}
.pcc-ca-btn,.pcc-ca-btn:hover,.pcc-ca-btn:focus{display:inline-block;box-sizing:border-box;cursor:pointer;text-decoration:none !important;border-radius:12px !important;padding:12px 26px;font:700 16px Nunito,sans-serif;line-height:1.2;text-align:center;border:0 !important;transition:transform .15s ease,background-color .15s ease,color .15s ease}
.pcc-ca-btn--secondaire,.pcc-ca-btn--lien,.pcc-ca-btn--principal{background:#fbf6e8 !important;color:#1e2b29 !important;box-shadow:0 5px 0 #2b7565 !important}
.pcc-ca-btn--danger{background:#fbf6e8 !important;color:#b23a36 !important;box-shadow:0 5px 0 #7d2623 !important}
.pcc-ca-btn--secondaire:hover,.pcc-ca-btn--lien:hover,.pcc-ca-btn--principal:hover,.pcc-ca-btn--secondaire:focus-visible,.pcc-ca-btn--lien:focus-visible,.pcc-ca-btn--principal:focus-visible{background:#23b2a0 !important;color:#fff !important;box-shadow:0 5px 0 #2b7565 !important;transform:translateY(-3px)}
.pcc-ca-btn--danger:hover,.pcc-ca-btn--danger:focus-visible{background:#b23a36 !important;color:#fff !important;box-shadow:0 5px 0 #7d2623 !important;transform:translateY(-3px)}
.pcc-ca-btn--petit{padding:8px 18px;font-size:15px;}
body .pcc-ca-btn,body .pcc-ca-btn:hover,body .pcc-ca-btn:focus,body .pcc-ca-btn:active{scale:none !important;zoom:1 !important;rotate:none !important;letter-spacing:normal !important;text-transform:none !important;font-size:16px !important;font-weight:700 !important;padding:12px 26px !important;margin:0 !important;filter:none !important;outline:none}
body .pcc-ca-btn--petit,body .pcc-ca-btn--petit:hover,body .pcc-ca-btn--petit:focus,body .pcc-ca-btn--petit:active{font-size:15px !important;padding:8px 18px !important}
body .pcc-ca-btn{transform:none !important}
body .pcc-ca-btn--secondaire:hover,body .pcc-ca-btn--lien:hover,body .pcc-ca-btn--principal:hover,body .pcc-ca-btn--danger:hover,body .pcc-ca-btn:focus-visible{transform:translateY(-3px) !important}
.pcc-ca-msg{box-sizing:border-box;margin-bottom:20px;padding:14px 20px;border:2px solid;border-radius:18px;font:700 16px Nunito,sans-serif}
.pcc-ca-msg ul{margin:0;padding-left:20px}
.pcc-ca-msg--ok{background:#dcf1ec;color:#0f6e63;border-color:#0f6e63}
.pcc-ca-msg--erreur{background:#fdeceb;color:#b23a36;border-color:#b23a36}
.pcc-ca-msg a{color:inherit}
.pcc-ca-pastille{display:inline-block;padding:3px 12px;border-radius:30px;font:700 13px Nunito,sans-serif;vertical-align:middle}
.pcc-ca-pastille--ok{background:#fff;color:#0f6e63;border:1px solid #b9e3da}
.pcc-ca-pastille--brouillon{background:#fff;color:#8a5a2b;border:1px solid #cdd8d3}
.pcc-ca-liste{display:flex;flex-direction:column;gap:16px;margin-bottom:30px}
.pcc-ca-ligne-produit{display:flex;gap:18px;align-items:center;flex-wrap:wrap;background:#fbf6e8;border:1px solid #cdd8d3;border-radius:26px;padding:16px 22px 20px;font-family:Nunito,sans-serif;color:#1e2b29}
.pcc-ca-liste > .pcc-ca-ligne-produit:nth-child(3n+1){background:#fbf6e8}
.pcc-ca-liste > .pcc-ca-ligne-produit:nth-child(3n+2){background:#f5f1c4}
.pcc-ca-liste > .pcc-ca-ligne-produit:nth-child(3n){background:#dcf1ec}
.pcc-ca-miniature{flex:0 0 76px;width:76px;height:76px;border-radius:50%;background:#fff;overflow:hidden;display:flex;align-items:center;justify-content:center}
.pcc-ca-miniature img{width:100%;height:100%;object-fit:cover}
.pcc-ca-sans-image{font-size:12px;color:#586a63;text-align:center}
.pcc-ca-infos{flex:1 1 240px;min-width:0}
.pcc-ca-infos h3{margin:0 0 4px;font:600 21px Fredoka,sans-serif;color:#2b7565;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.pcc-ca-meta{margin:0 0 6px;font-size:14px;line-height:1.7;color:#586a63}
.pcc-ca-boutons{display:flex;gap:14px;flex-wrap:wrap;align-items:center;padding-bottom:5px}
.pcc-ca-inline{margin:0}
.pcc-ca-vide{text-align:center}
.pcc-ca-pages{display:flex;gap:14px;justify-content:center;margin-bottom:34px}
.pcc-cmd-sel{position:relative;min-width:0}
body .pcc-cmd-sel button.pcc-cmd-cur,body .pcc-cmd-sel button.pcc-cmd-cur:hover,body .pcc-cmd-sel button.pcc-cmd-cur:focus{display:flex !important;align-items:center;justify-content:space-between;gap:8px;width:100%;height:42px;box-sizing:border-box;margin:0 !important;padding:0 12px !important;background:#fbf6e8 !important;color:#1e2b29 !important;border:1px solid #cdd8d3 !important;border-radius:6px !important;box-shadow:none !important;transform:none !important;text-transform:none !important;letter-spacing:0 !important;font:400 16px Nunito,sans-serif !important;text-align:left;cursor:pointer}
body .pcc-cmd-sel.is-open button.pcc-cmd-cur,body .pcc-cmd-sel button.pcc-cmd-cur:focus-visible{border-color:#23b2a0 !important;outline:none}
.pcc-cmd-cur i{flex:none;width:8px;height:8px;margin-top:-4px;border-right:2px solid #2b7565;border-bottom:2px solid #2b7565;transform:rotate(45deg);transition:transform .15s ease}
.pcc-cmd-sel.is-open .pcc-cmd-cur i{margin-top:4px;transform:rotate(-135deg)}
body .pcc-cmd-sel .pcc-cmd-liste{display:none;position:absolute;z-index:30;left:0;top:calc(100% + 6px);min-width:100%;box-sizing:border-box;margin:0 !important;padding:8px !important;list-style:none !important;background:#fbf6e8;border:1px solid #cdd8d3;border-radius:22px;box-shadow:0 8px 24px rgba(30,43,41,.16)}
body .pcc-cmd-sel.is-open .pcc-cmd-liste{display:block}
body .pcc-cmd-sel .pcc-cmd-liste li{margin:0 !important;padding:9px 16px !important;border-radius:40px;background:transparent !important;color:#2b7565 !important;font:600 15px Fredoka,sans-serif;white-space:nowrap;cursor:pointer;list-style:none !important;user-select:none;transition:background-color .12s ease,color .12s ease}
body .pcc-cmd-sel .pcc-cmd-liste li:hover,body .pcc-cmd-sel .pcc-cmd-liste li.fo{background:#23b2a0 !important;color:#fff !important}
body .pcc-cmd-sel .pcc-cmd-liste li.on{background:#c4be00 !important;color:#1e2b29 !important}
.pcc-cmd-sel select{position:absolute !important;left:0;top:0;width:100% !important;height:100% !important;margin:0 !important;opacity:0 !important;pointer-events:none !important}
@media (max-width:767px){.pcc-ca-carte{padding:20px 16px;border-radius:24px}.pcc-ca-ligne-produit{padding:14px 14px 18px}.pcc-ca-actions .pcc-ca-btn{width:100%}}
</style><script>(function(){
function creer(sel){
if(sel.dataset.pccOk){return;}sel.dataset.pccOk="1";
var w=document.createElement("div");w.className="pcc-cmd-sel";sel.parentNode.insertBefore(w,sel);w.appendChild(sel);
var b=document.createElement("button"),t=document.createElement("span"),ic=document.createElement("i"),u=document.createElement("ul"),li=[],fo=-1;
b.type="button";b.className="pcc-cmd-cur";b.setAttribute("aria-haspopup","listbox");b.setAttribute("aria-expanded","false");
if(sel.getAttribute("aria-label")){b.setAttribute("aria-label",sel.getAttribute("aria-label"));}
ic.setAttribute("aria-hidden","true");u.className="pcc-cmd-liste";u.setAttribute("role","listbox");
b.appendChild(t);b.appendChild(ic);w.appendChild(b);w.appendChild(u);sel.tabIndex=-1;
[].forEach.call(sel.options,function(o,i){var l=document.createElement("li");l.setAttribute("role","option");l.textContent=o.text;l.dataset.i=i;if(o.disabled){l.hidden=true;}u.appendChild(l);li.push(l);});
function peindre(){var o=sel.options[sel.selectedIndex];t.textContent=o?o.text:"";li.forEach(function(l,i){l.classList.toggle("on",i===sel.selectedIndex);l.setAttribute("aria-selected",i===sel.selectedIndex?"true":"false");});}
function foc(i){fo=i;li.forEach(function(l,k){l.classList.toggle("fo",k===i);});}
function ouvrir(v){w.classList.toggle("is-open",v);b.setAttribute("aria-expanded",v?"true":"false");foc(v?sel.selectedIndex:-1);}
function choisir(i){sel.selectedIndex=i;peindre();ouvrir(false);sel.dispatchEvent(new Event("change",{bubbles:true}));if(sel.hasAttribute("data-pcc-auto")&&sel.form){sel.form.submit();}}
function suivant(d){var i=fo,n=li.length;do{i=(i+d+n)%n;}while(li[i].hidden);foc(i);}
b.addEventListener("click",function(){ouvrir(!w.classList.contains("is-open"));});
u.addEventListener("click",function(e){var l=e.target.closest("li");if(l){choisir(+l.dataset.i);}});
document.addEventListener("click",function(e){if(!w.contains(e.target)){ouvrir(false);}});
b.addEventListener("keydown",function(e){var o=w.classList.contains("is-open");
if(e.key==="Escape"){ouvrir(false);}
else if(e.key==="ArrowDown"||e.key==="ArrowUp"){e.preventDefault();if(!o){ouvrir(true);return;}suivant(e.key==="ArrowDown"?1:-1);}
else if((e.key==="Enter"||e.key===" ")&&o&&fo>=0){e.preventDefault();choisir(fo);}});
sel.addEventListener("change",peindre);
peindre();}
function tout(){[].forEach.call(document.querySelectorAll("select[data-pcc-liste]"),creer);}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",tout);}else{tout();}
})();</script>';
}
