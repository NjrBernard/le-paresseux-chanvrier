<?php
/**
 * « Mon compte » : l'état de la commande, côté client.
 * Mêmes étapes et mêmes couleurs que le coin admin, avec des mots pour le client.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Les mots du client pour chaque étape (la clé vient de pcc_ca_cmd_etat). */
function pcc_ca_client_libelles() {
	return array(
		'attente'     => 'En attente de paiement',
		'encours'     => 'En préparation',
		'expediee'    => 'Expédiée',
		'demande'     => 'Demande reçue',
		'retour'      => 'À renvoyer',
		'arembourser' => 'Remboursement en cours',
		'remboursee'  => 'Remboursée',
		'refusee'     => 'Demande refusée',
		'annulee'     => 'Annulée',
	);
}

/** La pastille de l'état d'une commande, pour « Mes commandes » et le détail. */
function pcc_ca_client_pastille( $commande ) {
	$etat = pcc_ca_cmd_etat( $commande );
	$noms = pcc_ca_client_libelles();
	return pcc_ca_client_css() . '<span class="pcc-cl-tag pcc-cl-s-' . esc_attr( $etat ) . '">' . esc_html( $noms[ $etat ] ?? $etat ) . '</span>';
}

/** Le style des pastilles et de l'encadré, une seule fois par page. */
function pcc_ca_client_css() {
	static $fait = false;
	if ( $fait ) {
		return '';
	}
	$fait = true;
	return '<style id="pcc-cl-css">
.pcc-cl-tag{display:inline-block;padding:3px 12px 4px;border-radius:30px;font:700 13px Nunito,sans-serif;vertical-align:middle;white-space:nowrap;box-shadow:0 3px 0 var(--o)}
.pcc-cl-s-attente{background:#f5f1c4;color:#1e2b29;--o:#9a9500}
.pcc-cl-s-encours{background:#dcf1ec;color:#2b7565;--o:#23b2a0}
.pcc-cl-s-expediee{background:#23b2a0;color:#fff;--o:#2b7565}
.pcc-cl-s-demande{background:#ba8257;color:#fff;--o:#8b5e3c}
.pcc-cl-s-retour{background:#f8e6d6;color:#8b5e3c;--o:#ba8257}
.pcc-cl-s-arembourser{background:#c4be00;color:#1e2b29;--o:#9a9500}
.pcc-cl-s-remboursee{background:#cdd8d3;color:#586a63;--o:#586a63}
.pcc-cl-s-refusee,.pcc-cl-s-annulee{background:#fbf6e8;color:#586a63;--o:#cdd8d3}
.pcc-cl-etat{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 14px}
.pcc-cl-etat .pcc-cl-titre{font:600 20px Fredoka,sans-serif;color:#2b7565}
.pcc-cl-msg{border:2px solid #c4be00;background:#f5f1c4;border-radius:14px;padding:12px 16px;margin:0 0 20px;font-family:Nunito,sans-serif;color:#1e2b29}
.pcc-cl-msg b{display:block;margin:0 0 2px;font:600 17px Fredoka,sans-serif;color:#2b7565}
.pcc-cl-msg p{margin:6px 0 0}
body .elementor-widget-woocommerce-my-account .e-my-account-tab .woocommerce .order-again a.button.button{display:inline-block;margin:0;padding:9px 20px;font:800 14px/1.2 Nunito,sans-serif;color:#1e2b29 !important;background:#c4be00 !important;border:2px solid #c4be00 !important;border-radius:40px;box-shadow:0 4px 0 #9a9500;outline:0;text-decoration:none;transition:transform .15s}
body .elementor-widget-woocommerce-my-account .e-my-account-tab .woocommerce .order-again a.button.button:hover,body .elementor-widget-woocommerce-my-account .e-my-account-tab .woocommerce .order-again a.button.button:focus,body .elementor-widget-woocommerce-my-account .e-my-account-tab .woocommerce .order-again a.button.button:focus-visible,body .elementor-widget-woocommerce-my-account .e-my-account-tab .woocommerce .order-again a.button.button:active{color:#fff !important;background:#c4be00 !important;border-color:#c4be00 !important;box-shadow:0 4px 0 #9a9500;transform:translateY(-3px)}
</style>';
}

/** Ce qu'on dit au client à chaque étape : array( titre, texte ) ou null. */
function pcc_ca_client_message( $c, $etat ) {
	switch ( $etat ) {
		case 'encours':
			return array( 'Nous préparons votre colis', "Vous recevrez un e-mail dès qu'il part." );
		case 'expediee':
			$suivi = (string) $c->get_meta( '_pcc_suivi' );
			return array( 'Votre colis est en route', $suivi ? 'Numéro de suivi : ' . $suivi : '' );
		case 'demande':
			return array( 'Demande de rétractation reçue', 'Nous l\'étudions et revenons vers vous très vite.' );
		case 'retour':
			$adresse = (string) $c->get_meta( '_pcc_ret_adresse' );
			if ( '' === $adresse ) {
				$adresse = (string) get_option( 'pcc_ca_adresse_retour', '' );
			}
			return array( 'Votre demande est acceptée', 'Merci de nous renvoyer le colis (frais de retour à votre charge), en indiquant votre numéro de commande.' . ( $adresse ? "\n\nAdresse de retour :\n" . $adresse : '' ) );
		case 'arembourser':
			return array( 'Remboursement en cours', 'Nous avons bien pris en compte votre demande. Le remboursement arrive sur votre moyen de paiement sous quelques jours.' );
		case 'remboursee':
			return array( 'Commande remboursée', 'Le remboursement a été effectué.' );
		case 'refusee':
			$message = (string) $c->get_meta( '_pcc_ret_message' );
			if ( '' === $message ) {
				// Demande refusée avant que le message soit mémorisé : on le relit dans les notes de la commande.
				foreach ( wc_get_order_notes( array( 'order_id' => $c->get_id() ) ) as $note ) {
					$p = strpos( $note->content, 'Message envoyé au client : ' );
					if ( 0 === strpos( $note->content, 'Demande de rétractation refusée' ) && false !== $p ) {
						$message = trim( substr( $note->content, $p + strlen( 'Message envoyé au client : ' ) ) );
						break;
					}
				}
			}
			$suite = $c->has_status( 'completed' ) ? '' : "Votre commande suit son cours : nous la préparons.\n\n";
			return array( 'Votre demande n\'a pas pu être acceptée', ( $message ? "« $message »\n\n" : '' ) . $suite . 'Une question ? Écrivez-nous depuis la page Contact.' );
		case 'annulee':
			return array( 'Commande annulée', 'Si vous aviez déjà payé, vous êtes remboursé(e) par le même moyen de paiement.' );
	}
	return null;
}

// Le détail d'une commande, dans « Mon compte ».
add_action( 'woocommerce_view_order', function ( $id ) {
	$c = wc_get_order( $id );
	if ( ! $c ) {
		return;
	}
	$etat = pcc_ca_cmd_etat( $c );
	$m    = pcc_ca_client_message( $c, $etat );
	echo pcc_ca_client_css() . '<div class="pcc-cl-etat"><span class="pcc-cl-titre">État de la commande</span>' . pcc_ca_client_pastille( $c ) . '</div>';
	if ( $m ) {
		echo '<div class="pcc-cl-msg"><b>' . esc_html( $m[0] ) . '</b>' . ( $m[1] ? '<p>' . nl2br( esc_html( $m[1] ) ) . '</p>' : '' ) . '</div>';
	}
}, 5 );

// Détail d'une commande : la phrase de WooCommerce ne répète plus l'état (il est juste en dessous).
add_filter( 'gettext', function ( $traduit, $texte, $domaine ) {
	if ( 'woocommerce' === $domaine && 'Order #%1$s was placed on %2$s and is currently %3$s.' === $texte ) {
		return 'La commande n°%1$s a été passée le %2$s.';
	}
	return $traduit;
}, 10, 3 );
