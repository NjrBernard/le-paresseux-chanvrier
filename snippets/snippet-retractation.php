<?php
/**
 * Annulation de commande (rétractation) : bouton, formulaire, e-mails.
 * Snippet Code Snippets « Compte – Rétractation » (PHP, partout). Page liée : /annuler-ma-commande/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Si le même code est déjà actif ailleurs (Code Snippets), on ne le charge pas deux fois.
if ( ! function_exists( 'pcc_annul_possible' ) ) {


// true = seuls les administrateurs voient le bouton. Passer à false pour mettre en service.
if ( ! defined( 'PCC_ANNUL_TEST' ) ) {
	define( 'PCC_ANNUL_TEST', false );
}

/** Date limite (timestamp) d'une commande terminée, sinon 0. */
if ( ! function_exists( 'pcc_annul_limite' ) ) {
function pcc_annul_limite( $order ) {
	$fin = $order->get_date_completed();
	// 20 jours après « Terminée » : 14 jours légaux + 6 jours de livraison.
	return ( $order->has_status( 'completed' ) && $fin ) ? $fin->getTimestamp() + 20 * DAY_IN_SECONDS : 0;
}
}

/** La commande peut-elle être annulée par le client connecté ? */
function pcc_annul_possible( $order ) {
	if ( ! $order instanceof WC_Order || ! is_user_logged_in() ) {
		return false;
	}
	if ( PCC_ANNUL_TEST && ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( (int) $order->get_user_id() !== get_current_user_id() || $order->get_meta( '_pcc_annulation_le' ) ) {
		return false;
	}
	if ( $order->has_status( array( 'processing', 'on-hold' ) ) ) {
		return true;
	}
	return time() <= pcc_annul_limite( $order );
}

// 1. Le bouton dans « Mes commandes ».
add_filter( 'woocommerce_my_account_my_orders_actions', function ( $actions, $order ) {
	if ( pcc_annul_possible( $order ) ) {
		$actions['pcc-retract'] = array(
			'url'  => add_query_arg( 'commande', $order->get_id(), home_url( '/annuler-ma-commande/' ) ),
			'name' => 'Annuler la commande',
		);
	}
	return $actions;
}, 10, 2 );

// 2. Sous le statut : la date de la demande, ou la date limite.
add_action( 'woocommerce_my_account_my_orders_column_order-status', function ( $order ) {
	// L'état vient de l'extension du coin admin (mêmes étapes et mêmes couleurs) ; sans elle, le statut WooCommerce.
	echo function_exists( 'pcc_ca_client_pastille' ) ? pcc_ca_client_pastille( $order ) : esc_html( wc_get_order_status_name( $order->get_status() ) );
	$demande = (int) $order->get_meta( '_pcc_annulation_le' );
	if ( $demande ) {
		echo '<small class="pcc-annul-info">Annulation demandée le ' . esc_html( wp_date( 'j F Y', $demande ) ) . '</small>';
	} elseif ( pcc_annul_possible( $order ) && pcc_annul_limite( $order ) ) {
		echo '<small class="pcc-annul-info">Annulable jusqu\'au ' . esc_html( wp_date( 'j F Y', pcc_annul_limite( $order ) ) ) . '</small>';
	}
} );

// 3. La page n'est accessible qu'avec une commande annulable.
add_action( 'template_redirect', function () {
	if ( ! is_page( 'annuler-ma-commande' ) || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( home_url( '/connexion/' ) );
		exit;
	}
	nocache_headers();
	$order = isset( $_GET['commande'] ) ? wc_get_order( absint( $_GET['commande'] ) ) : false;
	if ( ! pcc_annul_possible( $order ) && ! current_user_can( 'edit_pages' ) ) {
		wp_safe_redirect( wc_get_account_endpoint_url( 'orders' ) );
		exit;
	}
} );

// 4. Le formulaire se remplit tout seul.
add_filter( 'elementor_pro/forms/render/item', function ( $item, $index, $form ) {
	if ( 'Annulation commande' !== $form->get_settings( 'form_name' ) || ! is_user_logged_in() ) {
		return $item;
	}
	$u       = wp_get_current_user();
	$valeurs = array(
		'nom'      => $u->last_name,
		'prenom'   => $u->first_name,
		'email'    => $u->user_email,
		'commande' => isset( $_GET['commande'] ) ? absint( $_GET['commande'] ) : '',
	);
	$id = $item['custom_id'];
	if ( ! empty( $valeurs[ $id ] ) ) {
		$item['field_value'] = $valeurs[ $id ];
		if ( 'commande' === $id ) {
			$form->add_render_attribute( 'input' . $index, 'readonly', 'readonly' );
		}
	}
	return $item;
}, 10, 3 );

// 5. Contrôle côté serveur : la commande doit appartenir au client et être dans le délai.
add_action( 'elementor_pro/forms/validation', function ( $record, $handler ) {
	if ( 'Annulation commande' !== $record->get_form_settings( 'form_name' ) ) {
		return;
	}
	$champs = $record->get( 'fields' );
	$order  = wc_get_order( absint( $champs['commande']['value'] ?? 0 ) );
	if ( ! pcc_annul_possible( $order ) ) {
		$handler->add_error( 'commande', 'Cette commande ne peut pas être annulée ici. Écrivez-nous via la page Contact.' );
	}
}, 10, 2 );

// 6. Enregistrement de la demande et envoi des e-mails.
add_action( 'elementor_pro/forms/new_record', function ( $record, $handler ) {
	if ( 'Annulation commande' !== $record->get_form_settings( 'form_name' ) ) {
		return;
	}
	$champs = $record->get( 'fields' );
	$order  = wc_get_order( absint( $champs['commande']['value'] ?? 0 ) );
	if ( ! pcc_annul_possible( $order ) ) {
		return;
	}

	$expediee = $order->has_status( 'completed' );
	$message  = sanitize_textarea_field( $champs['message']['value'] ?? '' );
	$quand    = wp_date( 'j F Y' ) . ' à ' . wp_date( 'H:i' );
	$numero   = $order->get_order_number();

	$articles = '';
	foreach ( $order->get_items() as $ligne ) {
		$articles .= '- ' . $ligne->get_name() . ' x ' . $ligne->get_quantity() . "\n";
	}
	$total = html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' );

	$order->update_meta_data( '_pcc_annulation_le', time() );
	$order->add_order_note( "Annulation demandée par le client le $quand." . ( $message ? " Message : $message" : '' ) );
	$order->save();

	// E-mail au client (accusé de réception).
	$suite = $expediee
		? "Vous allez recevoir un e-mail avec l'adresse à laquelle renvoyer votre commande. Les produits sont à renvoyer au plus tard 14 jours après votre demande, les frais de retour sont à votre charge."
		: "Votre commande n'est pas encore partie. Si elle était expédiée entre-temps, nous vous contacterions pour le retour.";

	wp_mail(
		wp_get_current_user()->user_email,
		"Votre demande d'annulation - commande n° $numero",
		"Bonjour,\n\nNous avons bien reçu votre demande d'annulation (rétractation) de la commande n° $numero, le $quand.\n\n"
		. $articles . "Total : $total\n"
		. ( $message ? "\nVotre message : $message\n" : '' )
		. "\n$suite\n\nLe remboursement intervient au plus tard 14 jours après votre demande, par le même moyen de paiement. Pour une commande expédiée, nous pouvons attendre le retour des produits ou la preuve de leur envoi.\n\nLe Paresseux Chanvrier"
	);

	// E-mail au vendeur.
	$a_faire = $expediee
		? "À FAIRE : envoyer au client l'adresse de retour (sous 48 h)."
		: 'À FAIRE : ne pas expédier cette commande, puis rembourser.';

	wp_mail(
		get_option( 'admin_email' ),
		"Annulation demandée - commande n° $numero",
		"$a_faire\n\nDemande du $quand\nClient : " . $order->get_formatted_billing_full_name() . ' <' . wp_get_current_user()->user_email . ">\n\n"
		. $articles . "Total : $total\n"
		. ( $message ? "\nMessage : $message\n" : '' )
		. "\nCommande : " . $order->get_edit_order_url()
	);
}, 10, 2 );

} // Fin de la garde anti-doublon.
