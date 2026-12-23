<?php
/**
 * Cards de la boutique : options en boutons, quantité, total, prix de l'option
 * choisie, ajout au panier direct avec fenêtre de confirmation.
 * "pcc" = paresseux chanvrier child.
 */

defined( 'ABSPATH' ) || exit;

/** Les cards ne servent ni sur le panier ni sur la commande. */
function pcc_cards_enabled() {
	return function_exists( 'is_woocommerce' ) && ! is_cart() && ! is_checkout();
}

/**
 * Options affichables dans la card, ou null si le produit n'est pas géré
 * (pas variable, plusieurs attributs, variation "toutes valeurs").
 */
function pcc_get_card_options( $product ) {
	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return null;
	}

	$attributes = $product->get_variation_attributes();
	if ( 1 !== count( $attributes ) ) {
		return null;
	}

	$attribute_name = array_key_first( $attributes );
	$key            = 'attribute_' . sanitize_title( $attribute_name );
	$options        = array();
	$min_price      = null;

	foreach ( $product->get_available_variations() as $variation ) {
		$value = $variation['attributes'][ $key ] ?? '';
		if ( '' === $value ) {
			return null; // variation "toutes valeurs" : non gérée.
		}

		$label = $value;
		if ( taxonomy_exists( $attribute_name ) ) {
			$term  = get_term_by( 'slug', $value, $attribute_name );
			$label = $term ? $term->name : $value;
		}

		$price     = (float) $variation['display_price'];
		$min_price = null === $min_price ? $price : min( $min_price, $price );

		$options[] = array(
			'id'         => $variation['variation_id'],
			'label'      => $label,
			'amount'     => $price,
			'price_html' => wc_price( $price ),
			'max_qty'    => $variation['max_qty'],
			'in_stock'   => $variation['is_in_stock'] && $variation['is_purchasable'],
		);
	}

	if ( ! $options ) {
		return null;
	}

	return array(
		'attribute' => wc_attribute_label( $attribute_name, $product ),
		'options'   => $options,
		'min_price' => $min_price,
	);
}

/** Prix : "À partir de X €" pour les produits gérés, prix normal sinon. */
function pcc_loop_price() {
	global $product;
	$data = pcc_get_card_options( $product );

	if ( ! $data ) {
		woocommerce_template_loop_price();
		return;
	}

	printf(
		'<span class="pcc-price"><span class="pcc-price__from">À partir de</span> %s</span>',
		wc_price( $data['min_price'] )
	);
}

/** Boutons d'options + quantité + ajout, ou bouton WooCommerce par défaut. */
function pcc_loop_buy_box() {
	global $product;
	$data = pcc_get_card_options( $product );

	if ( ! $data ) {
		woocommerce_template_loop_add_to_cart();
		return;
	}
	?>
	<div class="pcc-buy">
		<div class="pcc-options" role="radiogroup" aria-label="<?php echo esc_attr( $data['attribute'] ); ?>">
			<?php foreach ( $data['options'] as $option ) : ?>
				<button type="button" class="pcc-option" role="radio" aria-checked="false"
					data-variation-id="<?php echo esc_attr( $option['id'] ); ?>"
					data-amount="<?php echo esc_attr( $option['amount'] ); ?>"
					data-price="<?php echo esc_attr( $option['price_html'] ); ?>"
					data-max="<?php echo esc_attr( $option['max_qty'] ); ?>"
					<?php disabled( ! $option['in_stock'] ); ?>>
					<?php echo esc_html( $option['label'] ); ?>
				</button>
			<?php endforeach; ?>
		</div>
		<p class="pcc-total" aria-live="polite" hidden>Total : <strong class="pcc-total__amount"></strong></p>
		<div class="pcc-actions">
			<div class="pcc-qty">
				<button type="button" class="pcc-qty__btn" data-step="-1" aria-label="Diminuer la quantité" disabled>−</button>
				<input type="number" class="pcc-qty__input" value="1" min="1" step="1" inputmode="numeric" aria-label="Quantité" disabled>
				<button type="button" class="pcc-qty__btn" data-step="1" aria-label="Augmenter la quantité" disabled>+</button>
			</div>
			<button type="button" class="pcc-add" disabled>Ajouter au panier</button>
		</div>
		<p class="pcc-message" role="status" aria-live="polite"></p>
	</div>
	<?php
}

add_action( 'init', function () {
	remove_action( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10 );
	remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 );
	add_action( 'woocommerce_after_shop_loop_item_title', 'pcc_loop_price', 10 );
	add_action( 'woocommerce_after_shop_loop_item', 'pcc_loop_buy_box', 10 );
}, 20 );

/** Produits variables non gérés : "Voir le produit" au lieu de "Choix des options". */
add_filter( 'woocommerce_product_add_to_cart_text', function ( $text, $product ) {
	return $product->is_type( 'variable' ) ? 'Voir le produit' : $text;
}, 10, 2 );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! pcc_cards_enabled() ) {
		return;
	}

	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	wp_enqueue_style( 'pcc-shop-cards', $uri . '/assets/shop-cards.css', array( 'paresseux-child' ), filemtime( $dir . '/assets/shop-cards.css' ) );
	wp_enqueue_script( 'pcc-shop-cards', $uri . '/assets/shop-cards.js', array( 'jquery' ), filemtime( $dir . '/assets/shop-cards.js' ), true );
	wp_localize_script( 'pcc-shop-cards', 'pccShop', array(
		'ajaxUrl'  => WC_AJAX::get_endpoint( 'add_to_cart' ),
		'currency' => get_woocommerce_currency(),
		'locale'   => str_replace( '_', '-', get_locale() ),
		'error'    => 'Impossible d’ajouter ce produit, réessayez.',
	) );
}, 30 );

/** Fenêtre de confirmation d'ajout au panier (une seule pour toute la page). */
add_action( 'wp_footer', function () {
	if ( ! pcc_cards_enabled() ) {
		return;
	}
	?>
		<dialog class="pcc-modal" id="pcc-modal" aria-labelledby="pcc-modal-title">
				<button type="button" class="pcc-modal__close" data-close aria-label="Fermer">
			<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">
				<path d="M5 5l14 14M19 5L5 19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
			</svg>
		</button>
		<h2 class="pcc-modal__title" id="pcc-modal-title">Votre article a bien été ajouté au panier</h2>
		<p class="pcc-modal__summary"></p>
		<div class="pcc-modal__actions">
			<a class="pcc-modal__btn pcc-modal__btn--primary" href="<?php echo esc_url( wc_get_cart_url() ); ?>" autofocus>Aller au panier</a>
			<button type="button" class="pcc-modal__btn" data-close>Continuer mes achats</button>
		</div>
	</dialog>
	<?php
} );

/** Sous-catégorie du produit (Fleur, Résine, Huile), jamais la catégorie parente "CBD". */
function pcc_get_type_term( $product ) {
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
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

/** Pastille en haut à gauche de l'image. */
function pcc_loop_sticker() {
	global $product;
	$term = pcc_get_type_term( $product );

	if ( $term ) {
		printf(
	'<span class="pcc-sticker pcc-sticker--%s">%s</span>',
	esc_attr( $term->slug ),
	esc_html( $term->name )
);
	}
}
add_action( 'woocommerce_before_shop_loop_item_title', 'pcc_loop_sticker', 9 );

/** Boutons de filtre : sous-catégories de "CBD" qui contiennent des produits. */
function pcc_loop_filters() {
	$parent = get_term_by( 'slug', 'cbd', 'product_cat' );
	if ( ! $parent ) {
		return;
	}

	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'parent'     => $parent->term_id,
		'hide_empty' => true,
	) );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return;
	}
	?>
	<div class="pcc-filters" role="group" aria-label="Filtrer par type de produit">
		<button type="button" class="pcc-filter is-active" data-filter="all" aria-pressed="true">Tout</button>
		<?php foreach ( $terms as $term ) : ?>
			<button type="button" class="pcc-filter" data-filter="<?php echo esc_attr( $term->slug ); ?>" aria-pressed="false">
				<?php echo esc_html( $term->name ); ?>
			</button>
		<?php endforeach; ?>
	</div>
	<?php
}
add_action( 'woocommerce_before_shop_loop', 'pcc_loop_filters', 40 );