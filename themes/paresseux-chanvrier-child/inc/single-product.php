<?php
/**
 * Fiche produit (modèle Elementor FICHE-PRODUIT-2) : fichier AUTONOME.
 * Il ne dépend d'aucune fonction de shop-cards.php et n'en modifie aucune :
 * on peut l'ajouter à un thème enfant existant sans rien écraser.
 *
 * Shortcodes : [pcc_sticker]  pastille de sous-catégorie (Fleur, Résine, Huile)
 *              [pcc_accroche] accroche manuscrite (champ personnalisé pcc_accroche)
 *              [pcc_taux]     pastilles CBD (champ pcc_cbd) et THC (< 0,3 %)
 * Onglets WooCommerce : Description, Avis, Informations, CBD / THC, uniquement
 * quand la page utilise un de ces shortcodes (le nouveau modèle) : l'ancien
 * modèle garde ses onglets d'origine.
 */

defined( 'ABSPATH' ) || exit;

/** Produit courant : le produit WooCommerce global (fixé par Elementor, même dans l'éditeur), sinon l'article. */
if ( ! function_exists( 'pcc_fp_product_id' ) ) {
	function pcc_fp_product_id() {
		global $product;

		if ( $product instanceof WC_Product ) {
			return $product->get_id();
		}

		return (int) get_the_ID();
	}
}

/** Sous-catégorie du produit (Fleur, Résine, Huile), jamais la catégorie parente. */
if ( ! function_exists( 'pcc_fp_type_term' ) ) {
	function pcc_fp_type_term( $product_id ) {
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return null;
		}

		foreach ( $terms as $term ) {
			if ( $term->parent ) {
				return $term;
			}
		}

		return null;
	}
}

/** Signale que la page utilise le nouveau modèle de fiche. */
if ( ! function_exists( 'pcc_fp_mark_new_fiche' ) ) {
	function pcc_fp_mark_new_fiche() {
		$GLOBALS['pcc_new_fiche'] = true;
	}
}

/**
 * Le widget « Données produit » du nouveau modèle porte la classe CSS fp-tabs : c'est lui
 * qui déclenche les nouveaux onglets. Fonctionne aussi dans l'éditeur Elementor, où chaque
 * widget est rendu dans une requête séparée (les shortcodes n'ont alors pas tourné avant).
 */
add_action( 'elementor/widget/before_render_content', function ( $widget ) {
	if ( 'woocommerce-product-data-tabs' !== $widget->get_name() ) {
		return;
	}
	if ( false !== strpos( (string) $widget->get_settings( '_css_classes' ), 'fp-tabs' ) ) {
		pcc_fp_mark_new_fiche();
	}
} );

/** [pcc_sticker] : pastille de sous-catégorie. */
add_shortcode( 'pcc_sticker', function () {
	pcc_fp_mark_new_fiche();

	$id = pcc_fp_product_id();
	if ( ! $id ) {
		return '';
	}

	$term = pcc_fp_type_term( $id );
	if ( ! $term ) {
		return '';
	}

	return sprintf(
		'<span class="pcc-sticker pcc-sticker--%s">%s</span>',
		esc_attr( $term->slug ),
		esc_html( $term->name )
	);
} );

/** [pcc_accroche] : accroche manuscrite. */
add_shortcode( 'pcc_accroche', function () {
	pcc_fp_mark_new_fiche();

	$id = pcc_fp_product_id();
	if ( ! $id ) {
		return '';
	}

	return esc_html( (string) get_post_meta( $id, 'pcc_accroche', true ) );
} );

/** [pcc_taux] : pastille CBD (si pcc_cbd est renseigné) et pastille THC. */
add_shortcode( 'pcc_taux', function () {
	pcc_fp_mark_new_fiche();

	$id = pcc_fp_product_id();
	if ( ! $id ) {
		return '';
	}

	$cbd  = trim( (string) get_post_meta( $id, 'pcc_cbd', true ) );
	$long = mb_strlen( $cbd ) > 6 ? ' fp-rate--long' : '';
	$out  = '';

	if ( '' !== $cbd ) {
		$out .= sprintf( '<span class="fp-rate cbd%s"><i>CBD</i><b>%s</b></span>', $long, esc_html( $cbd ) );
	}
	$out .= '<span class="fp-rate thc"><i>THC</i><b>&lt; 0,3 %</b></span>';

	return $out;
} );

/**
 * Onglets : Description, Avis, Informations, CBD / THC (nouveau modèle seulement).
 * Priorité 20 : WooCommerce ajoute ses onglets par défaut à la priorité 10, il faut passer après.
 */
add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
	if ( empty( $GLOBALS['pcc_new_fiche'] ) ) {
		return $tabs;
	}

	if ( isset( $tabs['reviews'] ) ) {
		$tabs['reviews']['priority'] = 15;
	}
	if ( isset( $tabs['additional_information'] ) ) {
		$tabs['additional_information']['title']    = 'Informations';
		$tabs['additional_information']['priority'] = 20;
	}

	$tabs['pcc_cbd_thc'] = array(
		'title'    => 'CBD / THC',
		'priority' => 30,
		'callback' => 'pcc_fp_tab_cbd_thc',
	);

	return $tabs;
}, 20 );   // priorité 20 : après les onglets par défaut de WooCommerce (10) et avant leur tri (99)

/** Contenu de l'onglet "CBD / THC". */
function pcc_fp_tab_cbd_thc() {
	?>
	<div class="fp-cbd">
		<h3 class="fp-cbd__title">CBD et THC <span>on t’explique</span></h3>
		<p>Le chanvre contient des dizaines de composés naturels. Deux d’entre eux reviennent sur chaque fiche : le CBD et le THC.</p>

		<div class="fp-duo">
			<div class="fp-card">
				<span class="fp-rate cbd"><i>CBD</i></span>
				<div>
					<h4>Le CBD</h4>
					<p>Le <strong>cannabidiol</strong> est un composé naturel de la plante de chanvre. Il est <strong>non psychotrope</strong> : il ne provoque ni effet planant, ni ivresse. C’est lui qu’on recherche dans nos fleurs, résines et huiles.</p>
				</div>
			</div>
			<div class="fp-card">
				<span class="fp-rate thc"><i>THC</i></span>
				<div>
					<h4>Le THC</h4>
					<p>Le <strong>tétrahydrocannabinol</strong> est l’autre composé bien connu du chanvre, psychotrope à forte dose. Nos produits restent <strong>sous le seuil réglementaire de 0,3 %</strong>.</p>
				</div>
			</div>
		</div>

		<h5 class="fp-cbd__k">Lire le taux</h5>
		<p>Le pourcentage indique la part de CBD dans le produit. <strong>10 %</strong>, c’est 10 g de CBD pour 100 g, soit <strong>100 mg par gramme</strong>. Une fleur de 2 g à 10 % contient donc environ 200 mg de CBD.</p>

		<h5 class="fp-cbd__k">Plus haut, est-ce mieux ?</h5>
		<p>Pas forcément. Le taux ne dit rien du goût, ni des arômes (les terpènes) qui font le caractère d’une fleur. Choisis selon tes envies, sans te presser.</p>

		<p class="fp-cbd__mini">Produits réservés aux adultes. Déconseillés aux femmes enceintes ou allaitantes et avant de conduire. Ils ne remplacent ni un traitement, ni un avis médical.</p>
	</div>
	<?php
}
