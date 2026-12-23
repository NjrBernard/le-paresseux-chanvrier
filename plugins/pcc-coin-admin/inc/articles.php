<?php
/**
 * Coin admin : articles du blog (lister, créer, modifier, publier, mettre à la corbeille).
 *
 * Codes courts :
 *   [pcc_admin_articles]           page /coin-admin/articles/ : la liste
 *   [pcc_admin_formulaire_article] page /coin-admin/ajouter-un-article/ : le formulaire
 *                                  (sert aussi à modifier : ?pcc_article=123)
 *
 * Les articles sont faits avec Elementor : le texte affiché est celui de l'unique
 * widget « Éditeur de texte » de l'article (meta _elementor_data). La photo de
 * l'article est la première image de ce texte, et aussi l'image mise en avant (carte du blog).
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   1. Lire et écrire le texte d'un article
   ========================================================================== */

/** Les éléments Elementor de l'article, ou null s'il n'est pas affiché avec Elementor. */
function pcc_ca_art_elementor( $id ) {
	if ( 'builder' !== get_post_meta( $id, '_elementor_edit_mode', true ) ) {
		return null;
	}
	$brut = get_post_meta( $id, '_elementor_data', true );
	$data = is_string( $brut ) ? json_decode( $brut, true ) : $brut;
	return is_array( $data ) && $data ? $data : null;
}

/** Combien de widgets « Éditeur de texte » ? */
function pcc_ca_art_nb_textes( $elements ) {
	$n = 0;
	foreach ( $elements as $el ) {
		if ( isset( $el['widgetType'] ) && 'text-editor' === $el['widgetType'] ) {
			$n++;
		}
		if ( ! empty( $el['elements'] ) ) {
			$n += pcc_ca_art_nb_textes( $el['elements'] );
		}
	}
	return $n;
}

/** Lit le texte du premier widget « Éditeur de texte » ; le remplace si $nouveau est fourni. */
function pcc_ca_art_texte_widget( &$elements, $nouveau = null ) {
	foreach ( $elements as &$el ) {
		if ( isset( $el['widgetType'] ) && 'text-editor' === $el['widgetType'] ) {
			if ( null !== $nouveau ) {
				$el['settings']['editor'] = $nouveau;
			}
			return isset( $el['settings']['editor'] ) ? (string) $el['settings']['editor'] : '';
		}
		if ( ! empty( $el['elements'] ) ) {
			$t = pcc_ca_art_texte_widget( $el['elements'], $nouveau );
			if ( null !== $t ) {
				return $t;
			}
		}
	}
	return null;
}

/** Sépare la photo du début et le texte. Renvoie array( photo, texte ). */
function pcc_ca_art_separer( $html ) {
	$html  = preg_replace( '/<!--.*?-->/s', '', (string) $html );
	$vide  = '(?:\s|<p>(?:\s|&nbsp;|\xC2\xA0)*<\/p>)*';
	$photo = '';
	if ( preg_match( '/^' . $vide . '(<figure\b[^>]*>.*?<\/figure>|<p>\s*<img\b[^>]*>\s*<\/p>|<img\b[^>]*>)/is', $html, $m ) && false !== stripos( $m[1], '<img' ) ) {
		$photo = $m[1];
		$html  = substr( $html, strlen( $m[0] ) );
	}
	$html = preg_replace( '/^' . $vide . '/i', '', $html );
	return array( $photo, trim( $html ) );
}

/** Des éléments Elementor neufs, copiés sur un article existant pour garder la même mise en page. */
function pcc_ca_art_modele() {
	$ids = get_posts( array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => 30,
		'fields'         => 'ids',
		'meta_key'       => '_elementor_edit_mode',
		'meta_value'     => 'builder',
	) );
	foreach ( $ids as $id ) {
		$data = pcc_ca_art_elementor( $id );
		if ( $data && 1 === count( $data ) && 1 === pcc_ca_art_nb_textes( $data ) && false === strpos( wp_json_encode( $data ), '"widgetType":"image"' ) ) {
			return pcc_ca_art_nouveaux_ids( $data );
		}
	}
	return array( array(
		'id'       => pcc_ca_art_id_element(),
		'elType'   => 'container',
		'settings' => array(),
		'isInner'  => false,
		'elements' => array( array(
			'id'         => pcc_ca_art_id_element(),
			'elType'     => 'widget',
			'widgetType' => 'text-editor',
			'settings'   => array( 'editor' => '' ),
			'elements'   => array(),
		) ),
	) );
}

function pcc_ca_art_id_element() {
	return substr( md5( wp_generate_uuid4() ), 0, 7 );
}

function pcc_ca_art_nouveaux_ids( $elements ) {
	foreach ( $elements as &$el ) {
		$el['id'] = pcc_ca_art_id_element();
		if ( ! empty( $el['elements'] ) ) {
			$el['elements'] = pcc_ca_art_nouveaux_ids( $el['elements'] );
		}
	}
	return $elements;
}

/** Peut-on modifier cet article avec le formulaire sans risque ? */
function pcc_ca_art_modifiable( $id ) {
	$data = pcc_ca_art_elementor( $id );
	return null === $data || 1 === pcc_ca_art_nb_textes( $data );
}

/* ==========================================================================
   2. Traitement des formulaires
   ========================================================================== */

function pcc_ca_art_messages() {
	return array(
		'cree'      => array( 'ok', 'L’article est enregistré en brouillon. Relisez-le, puis publiez-le quand tout est bon.' ),
		'publie'    => array( 'ok', 'L’article est publié : il est visible sur le blog.' ),
		'maj'       => array( 'ok', 'Les modifications sont enregistrées.' ),
		'brouillon' => array( 'ok', 'L’article est en brouillon : il n’est pas visible sur le blog.' ),
		'corbeille' => array( 'ok', 'L’article est à la corbeille. Il peut être restauré depuis l’administration de WordPress.' ),
		'image'     => array( 'erreur', 'L’article est enregistré, mais la photo n’a pas pu être ajoutée. Modifiez l’article et réessayez (JPG, PNG ou WebP, 5 Mo maximum).' ),
		'echec'     => array( 'erreur', 'Cette action n’a pas pu être faite. Rechargez la page et recommencez.' ),
	);
}

add_action( 'template_redirect', function () {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['pcc_art_action'] ) ) {
		return;
	}
	if ( ! pcc_ca_page_est_coin_admin() || ! pcc_ca_peut() ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['pcc_art_action'] ) );
	if ( 'enregistrer' === $action ) {
		pcc_ca_art_enregistrer();
	} elseif ( in_array( $action, array( 'publier', 'depublier', 'corbeille' ), true ) ) {
		pcc_ca_art_action_liste( $action );
	}
}, 5 );

function pcc_ca_art_enregistrer() {
	global $pcc_ca_art_etat;

	$p      = wp_unslash( $_POST );
	$id     = isset( $p['article_id'] ) ? absint( $p['article_id'] ) : 0;
	$saisie = array(
		'titre'     => sanitize_text_field( isset( $p['titre'] ) ? $p['titre'] : '' ),
		'categorie' => sanitize_text_field( isset( $p['categorie'] ) ? $p['categorie'] : '' ),
		'nouvelle'  => sanitize_text_field( isset( $p['nouvelle'] ) ? $p['nouvelle'] : '' ),
		'extrait'   => sanitize_textarea_field( isset( $p['extrait'] ) ? $p['extrait'] : '' ),
		'texte'     => wp_kses_post( isset( $p['texte'] ) ? $p['texte'] : '' ),
	);
	$etat = array( 'valeurs' => $saisie, 'erreurs' => array() );

	$nonce = isset( $p['pcc_ca_nonce'] ) ? sanitize_text_field( $p['pcc_ca_nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'pcc_art_enregistrer_' . $id ) ) {
		$etat['erreurs'][] = 'Le formulaire a expiré. Vos saisies sont conservées : cliquez à nouveau sur le bouton pour enregistrer.';
		$pcc_ca_art_etat   = $etat;
		return;
	}

	$article = null;
	if ( $id ) {
		$article = get_post( $id );
		if ( ! $article || 'post' !== $article->post_type || 'trash' === $article->post_status || ! current_user_can( 'edit_post', $id ) || ! pcc_ca_art_modifiable( $id ) ) {
			$etat['erreurs'][] = 'Cet article est introuvable ou ne peut pas être modifié ici.';
			$pcc_ca_art_etat   = $etat;
			return;
		}
	}

	$erreurs = array();
	if ( '' === $saisie['titre'] ) {
		$erreurs[] = 'Indiquez le titre de l’article.';
	}
	$cat_id = 0;
	if ( 'autre' === $saisie['categorie'] ) {
		if ( '' === $saisie['nouvelle'] ) {
			$erreurs[] = 'Écrivez le nom de la nouvelle catégorie.';
		}
	} else {
		$cat_id = absint( $saisie['categorie'] );
		if ( ! $cat_id || ! term_exists( $cat_id, 'category' ) ) {
			$erreurs[] = 'Choisissez une catégorie.';
		}
	}
	if ( '' === trim( str_replace( '&nbsp;', '', wp_strip_all_tags( $saisie['texte'] ) ) ) ) {
		$erreurs[] = 'Écrivez le texte de l’article.';
	}
	$erreur_image = pcc_ca_verifier_image();
	if ( $erreur_image ) {
		$erreurs[] = $erreur_image;
	}
	// La catégorie n'est créée que si tout le reste est bon.
	if ( ! $erreurs && 'autre' === $saisie['categorie'] ) {
		$t = term_exists( $saisie['nouvelle'], 'category' );
		if ( ! $t && current_user_can( 'manage_categories' ) ) {
			$t = wp_insert_term( $saisie['nouvelle'], 'category' );
		}
		if ( ! $t || is_wp_error( $t ) ) {
			$erreurs[] = 'La nouvelle catégorie n’a pas pu être créée.';
		} else {
			$cat_id = (int) ( is_array( $t ) ? $t['term_id'] : $t );
		}
	}
	if ( $erreurs ) {
		if ( ! $erreur_image && ! empty( $_FILES['image']['name'] ) ) {
			$erreurs[] = 'Pensez à choisir à nouveau la photo : elle n’est pas gardée quand il y a une erreur.';
		}
		$etat['erreurs'] = $erreurs;
		$pcc_ca_art_etat = $etat;
		return;
	}

	$bouton = isset( $p['bouton'] ) ? sanitize_key( $p['bouton'] ) : 'brouillon';
	if ( 'publier' === $bouton && current_user_can( 'publish_posts' ) ) {
		$statut = 'publish';
		$code   = 'publie';
	} elseif ( 'garder' === $bouton && $article ) {
		$statut = $article->post_status;
		$code   = 'maj';
	} else {
		$statut = 'draft';
		$code   = $id ? 'brouillon' : 'cree';
	}

	// Ce qui est en place aujourd'hui : éléments Elementor, ou texte WordPress à repasser en Elementor.
	$elements = $id ? pcc_ca_art_elementor( $id ) : null;
	$actuel   = '';
	if ( $elements ) {
		$actuel = (string) pcc_ca_art_texte_widget( $elements );
		update_post_meta( $id, '_pcc_ca_sauvegarde', wp_slash( get_post_meta( $id, '_elementor_data', true ) ) );
	} else {
		if ( $article ) {
			$actuel = wpautop( $article->post_content );
			update_post_meta( $id, '_pcc_ca_sauvegarde', wp_slash( $article->post_content ) );
		}
		$elements = pcc_ca_art_modele();
	}
	list( $photo ) = pcc_ca_art_separer( $actuel );
	$texte         = wpautop( preg_replace( '/<h2\b[^>]*>(?:\s|&nbsp;|\xC2\xA0|<br\b[^>]*>|<\/?(?:strong|em|b|i|span)\b[^>]*>)*<\/h2>\s*/i', '', $saisie['texte'] ) ); // sans les intertitres laissés vides

	$champs = array(
		'post_type'     => 'post',
		'post_title'    => $saisie['titre'],
		'post_excerpt'  => $saisie['extrait'],
		'post_status'   => $statut,
		'post_category' => array( $cat_id ),
	);
	if ( $id ) {
		$champs['ID'] = $id;
		if ( 'publish' === $statut && 'publish' !== $article->post_status ) {
			$champs['edit_date'] = true;
		}
		$res = wp_update_post( wp_slash( $champs ), true );
	} else {
		$res = wp_insert_post( wp_slash( $champs + array( 'post_content' => $texte ) ), true );
	}
	if ( is_wp_error( $res ) || ! $res ) {
		$etat['erreurs'][] = 'L’article n’a pas pu être enregistré. Réessayez.';
		$pcc_ca_art_etat   = $etat;
		return;
	}
	$pid = (int) $res;

	$image_ratee = false;
	if ( ! empty( $_FILES['image']['name'] ) && UPLOAD_ERR_NO_FILE !== $_FILES['image']['error'] ) {
		$image_id = pcc_ca_televerser_image( $pid );
		if ( $image_id ) {
			set_post_thumbnail( $pid, $image_id );
			$photo = '<figure class="wp-block-image size-large">' . wp_get_attachment_image( $image_id, 'large', false, array( 'alt' => $saisie['titre'] ) ) . '</figure>';
		} else {
			$image_ratee = true;
		}
	}

	$complet = $photo ? $photo . "\n<p>&nbsp;</p>\n" . $texte : $texte;
	pcc_ca_art_texte_widget( $elements, $complet );
	update_post_meta( $pid, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
	update_post_meta( $pid, '_elementor_edit_mode', 'builder' );
	update_post_meta( $pid, '_elementor_template_type', 'wp-post' );
	if ( defined( 'ELEMENTOR_VERSION' ) ) {
		update_post_meta( $pid, '_elementor_version', ELEMENTOR_VERSION );
	}
	delete_post_meta( $pid, '_elementor_css' );
	delete_post_meta( $pid, '_elementor_element_cache' );
	wp_update_post( wp_slash( array( 'ID' => $pid, 'post_content' => $complet ) ) );

	wp_safe_redirect( pcc_ca_url( 'ajouter-un-article', array( 'pcc_article' => $pid, 'pcc_msg' => $image_ratee ? 'image' : $code ) ) );
	exit;
}

function pcc_ca_art_action_liste( $action ) {
	$id     = isset( $_POST['article_id'] ) ? absint( $_POST['article_id'] ) : 0;
	$nonce  = isset( $_POST['pcc_ca_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pcc_ca_nonce'] ) ) : '';
	$retour = pcc_ca_url( 'articles' );
	$droit  = 'corbeille' === $action ? 'delete_post' : 'edit_post';

	if ( ! $id || 'post' !== get_post_type( $id ) || ! wp_verify_nonce( $nonce, 'pcc_art_liste_' . $id ) || ! current_user_can( $droit, $id ) || ( 'publier' === $action && ! current_user_can( 'publish_posts' ) ) ) {
		wp_safe_redirect( add_query_arg( 'pcc_msg', 'echec', $retour ) );
		exit;
	}
	if ( 'corbeille' === $action ) {
		$ok   = wp_trash_post( $id );
		$code = 'corbeille';
	} else {
		$champs = array( 'ID' => $id, 'post_status' => 'publier' === $action ? 'publish' : 'draft' );
		if ( 'publier' === $action ) {
			$champs['edit_date'] = true;
		}
		$ok   = wp_update_post( $champs );
		$code = 'publier' === $action ? 'publie' : 'brouillon';
	}
	wp_safe_redirect( add_query_arg( 'pcc_msg', $ok ? $code : 'echec', $retour ) );
	exit;
}

/* ==========================================================================
   3. Affichage : [pcc_admin_articles]
   ========================================================================== */

add_shortcode( 'pcc_admin_articles', function () {
	return pcc_ca_peut() ? pcc_ca_art_entete() . pcc_ca_art_liste() : '';
} );

add_shortcode( 'pcc_admin_formulaire_article', function () {
	if ( ! pcc_ca_peut() ) {
		return '';
	}
	return pcc_ca_art_entete() . pcc_ca_art_formulaire( isset( $_GET['pcc_article'] ) ? absint( $_GET['pcc_article'] ) : 0 );
} );

/** Style et messages communs à la liste et au formulaire. */
function pcc_ca_art_entete() {
	global $pcc_ca_art_etat;

	$html     = pcc_ca_css();
	$messages = pcc_ca_art_messages();
	$code     = isset( $_GET['pcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['pcc_msg'] ) ) : '';
	if ( isset( $messages[ $code ] ) && empty( $pcc_ca_art_etat['erreurs'] ) ) {
		list( $type, $texte ) = $messages[ $code ];
		$html .= '<div class="pcc-ca-msg pcc-ca-msg--' . esc_attr( $type ) . '" role="' . ( 'ok' === $type ? 'status' : 'alert' ) . '">' . esc_html( $texte ) . '</div>';
	}
	// Envoi trop lourd : l'erreur est posée par le traitement des produits (même contrôle).
	if ( ! empty( $GLOBALS['pcc_ca_etat']['erreurs'] ) ) {
		foreach ( $GLOBALS['pcc_ca_etat']['erreurs'] as $e ) {
			$html .= '<div class="pcc-ca-msg pcc-ca-msg--erreur" role="alert">' . esc_html( $e ) . '</div>';
		}
	}
	return $html;
}

function pcc_ca_art_formulaire( $id ) {
	global $pcc_ca_art_etat;

	$retour  = '<a class="pcc-ca-btn pcc-ca-btn--lien" href="' . esc_url( pcc_ca_url( 'articles' ) ) . '">Retour à la liste</a>';
	$article = null;
	$photo   = '';
	$v       = array( 'titre' => '', 'categorie' => '', 'nouvelle' => '', 'extrait' => '', 'texte' => '' );

	if ( $id ) {
		$article = get_post( $id );
		if ( ! $article || 'post' !== $article->post_type || 'trash' === $article->post_status || ! current_user_can( 'edit_post', $id ) ) {
			return '<div class="pcc-ca-msg pcc-ca-msg--erreur">Cet article est introuvable.</div><div class="pcc-ca-actions">' . $retour . '</div>';
		}
		if ( ! pcc_ca_art_modifiable( $id ) ) {
			return '<div class="pcc-ca-msg pcc-ca-msg--erreur">La mise en page de cet article est particulière : pour ne pas la casser, modifiez-le avec Elementor.</div><div class="pcc-ca-actions"><a class="pcc-ca-btn pcc-ca-btn--principal" href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=elementor' ) ) . '" target="_blank" rel="noopener">Ouvrir avec Elementor</a>' . $retour . '</div>';
		}
		$elements = pcc_ca_art_elementor( $id );
		$brut     = $elements ? (string) pcc_ca_art_texte_widget( $elements ) : wpautop( $article->post_content );
		list( $photo, $texte ) = pcc_ca_art_separer( $brut );
		$cats = wp_get_post_categories( $id );
		$v    = array(
			'titre'     => $article->post_title,
			'categorie' => $cats ? (string) $cats[0] : '',
			'nouvelle'  => '',
			'extrait'   => $article->post_excerpt,
			'texte'     => $texte,
		);
	}
	if ( ! empty( $pcc_ca_art_etat['valeurs'] ) ) {
		$v = $pcc_ca_art_etat['valeurs'];
	}

	$statut     = $article ? $article->post_status : 'draft';
	$categories = get_categories( array( 'hide_empty' => false, 'orderby' => 'name' ) );
	$defaut     = (int) get_option( 'default_category' );

	ob_start();
	if ( ! empty( $pcc_ca_art_etat['erreurs'] ) ) {
		echo '<div class="pcc-ca-msg pcc-ca-msg--erreur" role="alert"><ul>';
		foreach ( $pcc_ca_art_etat['erreurs'] as $e ) {
			echo '<li>' . esc_html( $e ) . '</li>';
		}
		echo '</ul></div>';
	}
	?>
	<form class="pcc-ca-form pcc-ca-form-article" method="post" enctype="multipart/form-data" action="<?php echo esc_url( pcc_ca_url( 'ajouter-un-article', $id ? array( 'pcc_article' => $id ) : array() ) ); ?>">
		<input type="hidden" name="pcc_art_action" value="enregistrer">
		<input type="hidden" name="article_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( wp_create_nonce( 'pcc_art_enregistrer_' . $id ) ); ?>">

		<div class="pcc-ca-carte">
			<h2 class="pcc-ca-titre"><?php echo $id ? 'Modifier l’article' : 'Nouvel article'; ?>
				<?php if ( $article ) : ?>
					<span class="pcc-ca-pastille pcc-ca-pastille--<?php echo esc_attr( 'publish' === $statut ? 'ok' : 'brouillon' ); ?>"><?php echo 'publish' === $statut ? 'En ligne' : 'Brouillon'; ?></span>
				<?php endif; ?>
			</h2>

			<div class="pcc-ca-champ">
				<label for="pcc-art-titre">Titre <span class="pcc-ca-oblig">obligatoire</span></label>
				<input type="text" id="pcc-art-titre" name="titre" value="<?php echo esc_attr( $v['titre'] ); ?>" maxlength="160" required>
			</div>

			<div class="pcc-ca-ligne">
				<div class="pcc-ca-champ">
					<label for="pcc-art-image">Photo</label>
					<?php if ( $article && has_post_thumbnail( $id ) ) : ?>
						<div class="pcc-ca-image-actuelle"><?php echo get_the_post_thumbnail( $id, 'thumbnail' ); ?><span>Photo actuelle. Choisissez un fichier pour la remplacer.</span></div>
					<?php endif; ?>
					<input type="file" id="pcc-art-image" name="image" accept="image/jpeg,image/png,image/webp">
					<p class="pcc-ca-aide">Choisissez une photo en largeur, avec le sujet au centre : le haut et le bas peuvent être coupés. Format idéal : 1640 × 760 px. JPG, PNG ou WebP, 5 Mo maximum.</p>
				</div>
				<div class="pcc-ca-champ">
					<label for="pcc-art-categorie">Catégorie <span class="pcc-ca-oblig">obligatoire</span></label>
					<select id="pcc-art-categorie" name="categorie" required data-pcc-liste>
						<option value="">Choisir…</option>
						<?php foreach ( $categories as $c ) : ?>
							<?php if ( $defaut === (int) $c->term_id || 'uncategorized' === $c->slug ) { continue; } ?>
							<option value="<?php echo esc_attr( $c->term_id ); ?>"<?php selected( (string) $v['categorie'], (string) $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
						<option value="autre"<?php selected( $v['categorie'], 'autre' ); ?>>Autre…</option>
					</select>
					<div class="pcc-ca-nouvelle"<?php echo 'autre' === $v['categorie'] ? '' : ' hidden'; ?>>
						<label for="pcc-art-nouvelle">Nom de la nouvelle catégorie</label>
						<input type="text" id="pcc-art-nouvelle" name="nouvelle" value="<?php echo esc_attr( $v['nouvelle'] ); ?>" maxlength="60">
						<p class="pcc-ca-aide">Cette catégorie sera créée à l’enregistrement de l’article, et proposée dans la liste les prochaines fois.</p>
					</div>
				</div>
			</div>

			<div class="pcc-ca-champ">
				<label for="pcc-art-extrait">Extrait</label>
				<textarea id="pcc-art-extrait" name="extrait" rows="2" maxlength="300"><?php echo esc_textarea( $v['extrait'] ); ?></textarea>
				<p class="pcc-ca-aide">Une phrase, affichée sur la carte de l’article dans le blog.</p>
			</div>

			<div class="pcc-ca-champ">
				<label for="pcc_art_texte">Texte de l’article <span class="pcc-ca-oblig">obligatoire</span></label>
				<?php
				wp_editor( $v['texte'], 'pcc_art_texte', array(
					'textarea_name' => 'texte',
					'textarea_rows' => 20,
					'media_buttons' => false,
					'quicktags'     => false,
					'wpautop'       => false,
					'tinymce'       => array(
						'menubar'       => false,
						'toolbar1'      => 'pcc_intertitre,bold,italic,bullist,numlist,link,unlink,undo,redo',
						'toolbar2'      => '',
						'statusbar'     => false,
						'setup'         => "function(ed){ed.addButton('pcc_intertitre',{text:'Intertitre',icon:false,tooltip:'Intertitre',onclick:function(){ed.formatter.toggle('h2');},onPostRender:function(){var b=this;ed.on('NodeChange',function(){b.active(!!ed.dom.getParent(ed.selection.getNode(),'h2'));});}});}",
						'content_style' => 'html,body{background:#fbf6e8;color:#2b3a36;font-family:Nunito,Arial,sans-serif;font-size:16px;line-height:1.75}body{padding:6px 16px}p{margin:0 0 16px}a{color:#2b7565}h2{font-family:Fredoka,Arial,sans-serif;font-size:25px;font-weight:500;line-height:1.3;color:#0f6e63;margin:28px 0 16px;padding-bottom:8px;border-bottom:3px solid #c4be00;width:fit-content;max-width:100%}li{margin-bottom:8px}li::marker{color:#c4be00;font-weight:800}',
					),
				) );
				?>
				<p class="pcc-ca-aide">Placez le curseur sur une ligne puis cliquez sur « Intertitre » pour en faire un titre de section.</p>
			</div>
		</div>

		<div class="pcc-ca-actions">
			<?php if ( ! $article ) : ?>
				<button type="submit" name="bouton" value="brouillon" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer en brouillon</button>
				<button type="submit" name="bouton" value="publier" class="pcc-ca-btn pcc-ca-btn--secondaire">Publier maintenant</button>
			<?php elseif ( 'publish' === $statut ) : ?>
				<button type="submit" name="bouton" value="garder" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer les modifications</button>
				<button type="submit" name="bouton" value="brouillon" class="pcc-ca-btn pcc-ca-btn--secondaire">Repasser en brouillon</button>
				<a class="pcc-ca-btn pcc-ca-btn--lien" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">Voir l’article</a>
			<?php else : ?>
				<button type="submit" name="bouton" value="garder" class="pcc-ca-btn pcc-ca-btn--principal">Enregistrer le brouillon</button>
				<button type="submit" name="bouton" value="publier" class="pcc-ca-btn pcc-ca-btn--secondaire">Publier maintenant</button>
				<a class="pcc-ca-btn pcc-ca-btn--lien" href="<?php echo esc_url( get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener">Aperçu</a>
			<?php endif; ?>
			<?php echo $retour; // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</form>
	<style>.pcc-ca-nouvelle{margin-top:14px}.pcc-ca-nouvelle[hidden]{display:none}.pcc-ca-form-article .mce-btn.mce-active button{background:#fff !important;border-radius:8px}.pcc-ca-form-article .mce-btn .mce-txt{color:#0f6e63 !important;font-weight:700}</style>
	<script>
	(function () {
		var f = document.querySelector('.pcc-ca-form-article');
		if (!f) { return; }
		var cat = f.querySelector('#pcc-art-categorie');
		var bloc = f.querySelector('.pcc-ca-nouvelle');
		cat.addEventListener('change', function () { bloc.hidden = cat.value !== 'autre'; });
		var photo = f.querySelector('#pcc-art-image');
		photo.addEventListener('change', function () {
			if (photo.files[0] && photo.files[0].size > 5 * 1024 * 1024) {
				alert('Cette photo dépasse 5 Mo. Choisissez-en une plus légère.');
				photo.value = '';
			}
		});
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
}

function pcc_ca_art_liste() {
	$page = isset( $_GET['pcc_pg'] ) ? max( 1, absint( $_GET['pcc_pg'] ) ) : 1;
	$q    = new WP_Query( array(
		'post_type'           => 'post',
		'post_status'         => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		'posts_per_page'      => 15,
		'paged'               => $page,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
	) );

	$html = '<div class="pcc-ca-ajout"><a class="pcc-ca-btn pcc-ca-btn--principal" href="' . esc_url( pcc_ca_url( 'ajouter-un-article' ) ) . '">Écrire un article</a></div>';
	if ( ! $q->posts ) {
		return $html . '<div class="pcc-ca-carte pcc-ca-vide"><p>Aucun article pour l’instant.</p></div>';
	}

	ob_start();
	echo '<div class="pcc-ca-liste">';
	foreach ( $q->posts as $a ) {
		$id     = $a->ID;
		$statut = $a->post_status;
		$etats  = array( 'publish' => 'En ligne', 'draft' => 'Brouillon', 'pending' => 'En attente', 'private' => 'Privé', 'future' => 'Programmé' );
		$nonce  = wp_create_nonce( 'pcc_art_liste_' . $id );
		$cats   = wp_get_post_terms( $id, 'category', array( 'fields' => 'names' ) );
		$titre  = '' !== $a->post_title ? $a->post_title : '(sans titre)';
		?>
		<article class="pcc-ca-ligne-produit">
			<div class="pcc-ca-miniature"><?php echo has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, 'thumbnail' ) : '<span class="pcc-ca-sans-image">Pas de photo</span>'; ?></div>
			<div class="pcc-ca-infos">
				<h3><?php echo esc_html( $titre ); ?>
					<span class="pcc-ca-pastille pcc-ca-pastille--<?php echo esc_attr( 'publish' === $statut ? 'ok' : 'brouillon' ); ?>"><?php echo esc_html( isset( $etats[ $statut ] ) ? $etats[ $statut ] : $statut ); ?></span>
				</h3>
				<p class="pcc-ca-meta"><?php echo ( ! is_wp_error( $cats ) && $cats ) ? esc_html( implode( ', ', $cats ) ) : 'Sans catégorie'; ?></p>
			</div>
			<div class="pcc-ca-boutons">
				<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal" href="<?php echo esc_url( pcc_ca_url( 'ajouter-un-article', array( 'pcc_article' => $id ) ) ); ?>">Modifier</a>
				<?php if ( 'publish' === $statut ) : ?>
					<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--lien" href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank" rel="noopener">Voir</a>
				<?php else : ?>
					<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--lien" href="<?php echo esc_url( get_preview_post_link( $id ) ); ?>" target="_blank" rel="noopener">Aperçu</a>
				<?php endif; ?>
				<form method="post" class="pcc-ca-inline" action="<?php echo esc_url( pcc_ca_url( 'articles' ) ); ?>">
					<input type="hidden" name="pcc_art_action" value="<?php echo 'publish' === $statut ? 'depublier' : 'publier'; ?>">
					<input type="hidden" name="article_id" value="<?php echo esc_attr( $id ); ?>">
					<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--secondaire"><?php echo 'publish' === $statut ? 'Dépublier' : 'Publier'; ?></button>
				</form>
				<form method="post" class="pcc-ca-inline" action="<?php echo esc_url( pcc_ca_url( 'articles' ) ); ?>" onsubmit="return confirm('Mettre cet article à la corbeille ? Il pourra être restauré depuis WordPress.');">
					<input type="hidden" name="pcc_art_action" value="corbeille">
					<input type="hidden" name="article_id" value="<?php echo esc_attr( $id ); ?>">
					<input type="hidden" name="pcc_ca_nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--danger">Corbeille</button>
				</form>
			</div>
		</article>
		<?php
	}
	echo '</div>';
	if ( $q->max_num_pages > 1 ) {
		echo '<nav class="pcc-ca-pages" aria-label="Pages d’articles">';
		for ( $i = 1; $i <= $q->max_num_pages; $i++ ) {
			echo '<a class="pcc-ca-btn pcc-ca-btn--petit ' . ( $i === $page ? 'pcc-ca-btn--principal' : 'pcc-ca-btn--lien' ) . '" href="' . esc_url( pcc_ca_url( 'articles', array( 'pcc_pg' => $i ) ) ) . '">' . (int) $i . '</a>';
		}
		echo '</nav>';
	}
	return $html . ob_get_clean();
}

/* ==========================================================================
   4. Les deux pages sont créées toutes seules, en copiant leurs équivalentes
   des produits (même héro, mêmes conteneurs), avec le code court des articles.
   ========================================================================== */
add_action( 'admin_init', function () {
	if ( ! pcc_ca_peut() ) {
		return;
	}
	pcc_ca_art_creer_page( 'articles', 'Articles', 'produits', 'pcc_admin_produits', 'pcc_admin_articles' );
	pcc_ca_art_creer_page( 'ajouter-un-article', 'Ajouter un article', 'ajouter-un-produit', 'pcc_admin_formulaire_produit', 'pcc_admin_formulaire_article' );
} );

function pcc_ca_art_creer_page( $adresse, $titre, $adresse_modele, $code_modele, $code ) {
	if ( get_page_by_path( PCC_CA_RACINE . '/' . $adresse ) ) {
		return;
	}
	$modele = get_page_by_path( PCC_CA_RACINE . '/' . $adresse_modele );
	if ( ! $modele ) {
		return;
	}
	$id = wp_insert_post( wp_slash( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $titre,
		'post_name'    => $adresse,
		'post_parent'  => $modele->post_parent,
		'post_content' => '[pcc_admin_onglets][' . $code . ']',
	) ) );
	if ( ! $id || is_wp_error( $id ) ) {
		return;
	}
	foreach ( array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_elementor_page_settings', '_wp_page_template' ) as $cle ) {
		$valeur = get_post_meta( $modele->ID, $cle, true );
		if ( '' === $valeur || array() === $valeur ) {
			continue;
		}
		if ( '_elementor_data' === $cle && is_string( $valeur ) ) {
			$valeur = str_replace( $code_modele, $code, $valeur );
		}
		update_post_meta( $id, $cle, wp_slash( $valeur ) );
	}
}
