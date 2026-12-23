<?php
/**
 * Coin admin : onglet « Commandes » et page d'une commande.
 *
 * Codes courts : [pcc_admin_commandes] (liste, page /coin-admin/commandes/)
 *                [pcc_admin_commande]  (une commande, page /coin-admin/commande/?pcc_commande=ID)
 *
 * Rien de nouveau n'est stocké chez WooCommerce, sauf :
 *   _pcc_ret    suite d'une demande de rétractation : retour | arembourser | refusee | remboursee
 *   _pcc_suivi  numéro de suivi du colis (facultatif)
 * La demande du client elle-même (_pcc_annulation_le) vient du snippet de rétractation.
 */

defined( 'ABSPATH' ) || exit;

/* ==========================================================================
   1. L'état d'une commande, avec les mots de la boutique (pas ceux de WooCommerce).
   ========================================================================== */
function pcc_ca_cmd_etats() {
	return array(
		'attente'     => 'En attente de paiement',
		'encours'     => 'À préparer',
		'expediee'    => 'Expédiée',
		'demande'     => 'Demande de rétractation',
		'retour'      => 'Retour attendu',
		'arembourser' => 'À rembourser',
		'remboursee'  => 'Remboursée',
		'refusee'     => 'Demande refusée',
		'annulee'     => 'Annulée',
	);
}

function pcc_ca_cmd_etat( $c ) {
	$ret = (string) $c->get_meta( '_pcc_ret' );
	// Remboursée dans WooCommerce (même si le bouton du coin admin n'a pas servi) : c'est terminé.
	if ( $c->has_status( 'refunded' ) ) {
		return 'remboursee';
	}
	if ( in_array( $ret, array( 'retour', 'arembourser', 'remboursee' ), true ) ) {
		return $ret;
	}
	// Demande refusée : la commande est partie (elle reste expédiée) ou elle n'est pas encore partie (elle reste à préparer).
	if ( 'refusee' === $ret && $c->has_status( array( 'completed', 'processing', 'on-hold' ) ) ) {
		return 'refusee';
	}
	if ( $c->has_status( array( 'cancelled', 'failed' ) ) ) {
		return 'annulee';
	}
	if ( $c->get_meta( '_pcc_annulation_le' ) && 'refusee' !== $ret ) {
		return 'demande';
	}
	if ( $c->has_status( 'processing' ) ) {
		return 'encours';
	}
	if ( $c->has_status( 'completed' ) ) {
		return 'expediee';
	}
	return 'attente';
}

/** Date limite de remboursement : 14 jours après la demande du client. */
function pcc_ca_cmd_limite( $c ) {
	$t = (int) $c->get_meta( '_pcc_annulation_le' );
	return $t ? $t + 14 * DAY_IN_SECONDS : 0;
}

/** Le message écrit par le client dans sa demande (il n'est gardé que dans une note de la commande). */
function pcc_ca_cmd_message_client( $c ) {
	foreach ( wc_get_order_notes( array( 'order_id' => $c->get_id() ) ) as $n ) {
		if ( 0 === strpos( $n->content, 'Annulation demandée par le client' ) ) {
			$p = strpos( $n->content, ' Message : ' );
			return false === $p ? '' : trim( substr( $n->content, $p + 11 ) );
		}
	}
	return '';
}

function pcc_ca_cmd_tag( $etat ) {
	$e = pcc_ca_cmd_etats();
	return '<span class="pcc-cmd-tag pcc-cmd-s-' . esc_attr( $etat ) . '">' . esc_html( isset( $e[ $etat ] ) ? $e[ $etat ] : $etat ) . '</span>';
}

function pcc_ca_cmd_lien( $c ) {
	return pcc_ca_url( 'commande', array( 'pcc_commande' => $c->get_id() ) );
}

/* ==========================================================================
   2. La recherche : un seul champ pour le nom, le numéro, l'e-mail, le produit, la date, l'état.
   ========================================================================== */
function pcc_ca_cmd_norm( $s ) {
	$s = remove_accents( (string) $s );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
}

function pcc_ca_cmd_foin( $c ) {
	$mois  = array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' );
	$etats = pcc_ca_cmd_etats();
	$p     = array( $c->get_formatted_billing_full_name(), $c->get_order_number(), $c->get_billing_email(), $c->get_billing_phone(), $etats[ pcc_ca_cmd_etat( $c ) ] );
	foreach ( $c->get_items() as $ligne ) {
		$p[] = $ligne->get_name();
	}
	$d = $c->get_date_created();
	if ( $d ) {
		$m   = (int) $d->date( 'n' );
		$p[] = $d->date( 'd/m' );
		$p[] = $d->date( 'd/m/Y' );
		$p[] = $d->date( 'Y-m-d' );
		$p[] = (int) $d->date( 'j' ) . ' ' . $mois[ $m - 1 ];
		$p[] = $mois[ $m - 1 ] . ' ' . $d->date( 'Y' );
	}
	return pcc_ca_cmd_norm( implode( ' | ', $p ) );
}

function pcc_ca_cmd_trouvees( $q, $etat, $du = '', $au = '' ) {
	$toutes = wc_get_orders( array(
		'type'    => 'shop_order',
		'status'  => array_keys( wc_get_order_statuses() ),
		'limit'   => 1000,
		'orderby' => 'date',
		'order'   => 'DESC',
	) );
	$q      = trim( pcc_ca_cmd_norm( $q ) );
	$mots   = '' === $q ? array() : preg_split( '/\s+/', $q );
	$res    = array();
	$tz     = wp_timezone();
	$debut  = $du ? ( new DateTimeImmutable( $du . ' 00:00:00', $tz ) )->getTimestamp() : 0;
	$fin    = $au ? ( new DateTimeImmutable( $au . ' 23:59:59', $tz ) )->getTimestamp() : 0;
	foreach ( $toutes as $c ) {
		if ( $etat && pcc_ca_cmd_etat( $c ) !== $etat ) {
			continue;
		}
		if ( $debut || $fin ) {
			$t = $c->get_date_created() ? $c->get_date_created()->getTimestamp() : 0;
			if ( ( $debut && $t < $debut ) || ( $fin && $t > $fin ) ) {
				continue;
			}
		}
		if ( '' !== $q ) {
			$foin = pcc_ca_cmd_foin( $c );
			$ok   = false !== strpos( $foin, $q );
			if ( ! $ok ) {
				$ok = true;
				foreach ( $mots as $m ) {
					if ( false === strpos( $foin, $m ) ) {
						$ok = false;
						break;
					}
				}
			}
			if ( ! $ok ) {
				continue;
			}
		}
		$res[] = $c;
	}
	return array( $res, count( $toutes ) );
}

/* ==========================================================================
   3. Les messages après une action, et les e-mails au client.
   ========================================================================== */
function pcc_ca_cmd_messages() {
	return array(
		'payee'      => array( 'ok', 'Paiement noté : la commande est à préparer.' ),
		'exp'        => array( 'ok', 'La commande est marquée comme expédiée. Le client est prévenu par e-mail.' ),
		'annuler'    => array( 'ok', 'La commande est annulée et le client est prévenu. Si le client avait déjà payé, pensez à le rembourser.' ),
		'accepter'   => array( 'ok', 'Demande acceptée : le client a reçu l’adresse de retour. La commande passe en « Retour attendu ».' ),
		'stoppee'    => array( 'ok', 'Demande acceptée : la commande est stoppée et le client est prévenu. Il reste à le rembourser.' ),
		'refuser'    => array( 'ok', 'Demande refusée : le client a reçu votre message.' ),
		'recu'       => array( 'ok', 'Colis noté comme reçu : il reste à rembourser le client.' ),
		'rembourse'  => array( 'ok', 'Remboursement noté : la commande est clôturée.' ),
		'vide'       => array( 'erreur', 'Le message au client est obligatoire. Écrivez-le, puis recommencez.' ),
		'adresse'    => array( 'erreur', 'L’adresse de retour est obligatoire : le client en a besoin pour renvoyer son colis.' ),
		'echec'      => array( 'erreur', 'Cette action n’a pas pu être faite. Rechargez la page et vérifiez la commande.' ),
	);
}

function pcc_ca_cmd_message_affiche() {
	$code = isset( $_GET['pcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['pcc_msg'] ) ) : '';
	if ( '' === $code ) {
		return '';
	}
	$sans_mail = '_mail' === substr( $code, -5 );
	$code      = $sans_mail ? substr( $code, 0, -5 ) : $code;
	$m         = pcc_ca_cmd_messages();
	if ( ! isset( $m[ $code ] ) ) {
		return '';
	}
	$html = '<div class="pcc-ca-msg pcc-ca-msg--' . esc_attr( $m[ $code ][0] ) . '" role="status">' . esc_html( $m[ $code ][1] ) . '</div>';
	if ( $sans_mail ) {
		$html .= '<div class="pcc-ca-msg pcc-ca-msg--erreur" role="status">L’e-mail au client n’a pas pu partir. Écrivez-lui vous-même, depuis votre messagerie.</div>';
	}
	return $html;
}

function pcc_ca_cmd_mail( $c, $sujet, $texte ) {
	$to = $c->get_billing_email();
	if ( ! is_email( $to ) ) {
		return false;
	}
	$nom     = wp_specialchars_decode( get_option( 'woocommerce_email_from_name', get_bloginfo( 'name' ) ), ENT_QUOTES );
	$de      = get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) );
	$headers = array( 'Content-Type: text/plain; charset=UTF-8', 'From: ' . $nom . ' <' . $de . '>' );
	return wp_mail( $to, $sujet, $texte, $headers );
}

function pcc_ca_cmd_bonjour( $c ) {
	$prenom = trim( $c->get_billing_first_name() );
	return $prenom ? 'Bonjour ' . $prenom . ',' : 'Bonjour,';
}

/** Les textes de départ proposés pour un refus. Le gestionnaire les relit et les modifie. */
function pcc_ca_cmd_modeles( $c ) {
	$bj  = pcc_ca_cmd_bonjour( $c );
	$n   = $c->get_order_number();
	$fin = "\n\nNous restons à votre disposition.\n\nLe Paresseux Chanvrier";
	return array(
		'hors'   => "$bj\n\nNous ne pouvons pas donner suite à votre demande de rétractation pour la commande n° $n : elle nous est parvenue plus de 14 jours après la réception de votre commande." . $fin,
		'desc'   => "$bj\n\nNous ne pouvons pas donner suite à votre demande de rétractation pour la commande n° $n : le produit a été descellé ou ouvert, ce qui l’exclut du droit de rétractation." . $fin,
		'non'    => "$bj\n\nNous ne pouvons pas donner suite à votre demande de rétractation pour la commande n° $n : ce produit n’est pas concerné par ce droit." . $fin,
		'ouvert' => "$bj\n\nNous avons bien reçu votre colis pour la commande n° $n, mais le produit a été ouvert. Nous ne pouvons donc pas procéder au remboursement." . $fin,
		'abime'  => "$bj\n\nNous avons bien reçu votre colis pour la commande n° $n, mais le produit est abîmé. Nous ne pouvons donc pas procéder au remboursement." . $fin,
		'autre'  => '',
	);
}

/* ==========================================================================
   4. Les actions (un seul formulaire par action, avec confirmation).
   ========================================================================== */
function pcc_ca_cmd_actions_permises( $etat ) {
	$a = array(
		'attente'     => array( 'payee', 'annuler' ),
		'encours'     => array( 'exp', 'annuler' ),
		'demande'     => array( 'accepter', 'refuser' ),
		'retour'      => array( 'recu', 'nonconf' ),
		'arembourser' => array( 'rembourse' ),
		'refusee'     => array( 'exp', 'annuler' ), // seulement si la commande n'est pas déjà expédiée (voir pcc_ca_cmd_agir)
	);
	return isset( $a[ $etat ] ) ? $a[ $etat ] : array();
}

/** Fait l'action. Retourne le code du message à afficher. */
function pcc_ca_cmd_agir( $c, $action, $p ) {
	$etat = pcc_ca_cmd_etat( $c );
	if ( ! in_array( $action, pcc_ca_cmd_actions_permises( $etat ), true ) ) {
		return 'echec';
	}
	// Demande refusée sur une commande déjà expédiée : rien à faire de plus.
	if ( 'refusee' === $etat && $c->has_status( 'completed' ) ) {
		return 'echec';
	}
	$n       = $c->get_order_number();
	$bj      = pcc_ca_cmd_bonjour( $c );
	$limite  = pcc_ca_cmd_limite( $c );
	$message = isset( $p['pcc_message'] ) ? trim( sanitize_textarea_field( wp_unslash( $p['pcc_message'] ) ) ) : '';
	$suffixe = function ( $ok ) {
		return $ok ? '' : '_mail';
	};

	switch ( $action ) {
		case 'payee':
			$c->update_status( 'processing', 'Paiement noté depuis le coin admin.', true );
			return 'payee';

		case 'exp':
			$suivi = isset( $p['pcc_suivi'] ) ? sanitize_text_field( wp_unslash( $p['pcc_suivi'] ) ) : '';
			if ( '' !== $suivi ) {
				$c->update_meta_data( '_pcc_suivi', $suivi );
				$c->add_order_note( 'Numéro de suivi : ' . $suivi );
			}
			$c->update_status( 'completed', 'Marquée comme expédiée depuis le coin admin.', true );
			return 'exp';

		case 'annuler':
			$c->update_status( 'cancelled', 'Annulée depuis le coin admin.', true );
			$ok = pcc_ca_cmd_mail( $c, "Votre commande n° $n a été annulée", "$bj\n\nVotre commande n° $n a été annulée. Si vous aviez déjà payé, vous serez remboursé(e) par le même moyen de paiement.\n\nN’hésitez pas à nous écrire si vous avez une question.\n\nLe Paresseux Chanvrier" );
			return 'annuler' . $suffixe( $ok );

		case 'accepter':
			$date = $limite ? wp_date( 'j F Y', $limite ) : '';
			if ( $c->has_status( 'completed' ) ) {
				$adresse = isset( $p['pcc_adresse'] ) ? trim( sanitize_textarea_field( wp_unslash( $p['pcc_adresse'] ) ) ) : '';
				if ( '' === $adresse ) {
					return 'adresse';
				}
				update_option( 'pcc_ca_adresse_retour', $adresse, false );
				$c->update_meta_data( '_pcc_ret_adresse', $adresse );
				$c->update_meta_data( '_pcc_ret', 'retour' );
				$c->add_order_note( 'Demande de rétractation acceptée : adresse de retour envoyée au client.' );
				$c->save();
				$ok = pcc_ca_cmd_mail( $c, "Votre demande de rétractation est acceptée - commande n° $n", "$bj\n\nVotre demande de rétractation pour la commande n° $n est acceptée.\n\nMerci de renvoyer les produits à l’adresse suivante (les frais de retour sont à votre charge), en indiquant votre numéro de commande dans le colis :\n\n$adresse\n\nDès réception et vérification des produits, nous procéderons au remboursement" . ( $date ? ", au plus tard le $date" : '' ) . ", par le même moyen de paiement.\n\nLe Paresseux Chanvrier" );
				return 'accepter' . $suffixe( $ok );
			}
			$c->update_meta_data( '_pcc_ret', 'arembourser' );
			$c->update_status( 'cancelled', 'Demande de rétractation acceptée : commande stoppée, à rembourser.', true );
			$ok = pcc_ca_cmd_mail( $c, "Votre demande de rétractation est acceptée - commande n° $n", "$bj\n\nVotre demande de rétractation pour la commande n° $n est acceptée. Votre commande n’était pas encore partie : elle ne sera pas expédiée.\n\nVous serez remboursé(e)" . ( $date ? ", au plus tard le $date" : '' ) . ", par le même moyen de paiement.\n\nLe Paresseux Chanvrier" );
			return 'stoppee' . $suffixe( $ok );

		case 'refuser':
		case 'nonconf':
			if ( '' === $message ) {
				return 'vide';
			}
			$motif = isset( $p['pcc_motif'] ) ? sanitize_key( wp_unslash( $p['pcc_motif'] ) ) : '';
			$c->update_meta_data( '_pcc_ret', 'refusee' );
			$c->update_meta_data( '_pcc_ret_message', $message );
			$c->add_order_note( 'Demande de rétractation refusée' . ( $motif ? " ($motif)" : '' ) . ". Message envoyé au client : $message" );
			$c->save();
			$ok = pcc_ca_cmd_mail( $c, "Votre demande de rétractation - commande n° $n", $message );
			return 'refuser' . $suffixe( $ok );

		case 'recu':
			$c->update_meta_data( '_pcc_ret', 'arembourser' );
			$c->add_order_note( 'Colis de retour reçu et conforme : à rembourser.' );
			$c->save();
			return 'recu';

		case 'rembourse':
			$c->update_meta_data( '_pcc_ret', 'remboursee' );
			$c->add_order_note( 'Remboursement effectué par le gestionnaire (hors site) : commande clôturée.' );
			$c->save();
			$reste = (float) $c->get_remaining_refund_amount();
			if ( $reste > 0 ) {
				// Un vrai remboursement dans WooCommerce, sans toucher au paiement (c'est déjà fait à la banque).
				$r = wc_create_refund( array(
					'amount'         => $reste,
					'reason'         => 'Rétractation du client',
					'order_id'       => $c->get_id(),
					'refund_payment' => false,
					'restock_items'  => false,
				) );
				if ( is_wp_error( $r ) ) {
					return 'echec';
				}
			}
			$c = wc_get_order( $c->get_id() );
			if ( $c && ! $c->has_status( 'refunded' ) ) {
				$c->update_status( 'refunded', 'Remboursement noté depuis le coin admin.', true );
			}
			return 'rembourse';
	}
	return 'echec';
}

add_action( 'template_redirect', function () {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['pcc_cmd_action'] ) ) {
		return;
	}
	if ( ! pcc_ca_page_est_coin_admin() || ! pcc_ca_peut() || ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	$id     = isset( $_POST['pcc_cmd_id'] ) ? absint( $_POST['pcc_cmd_id'] ) : 0;
	$nonce  = isset( $_POST['pcc_ca_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pcc_ca_nonce'] ) ) : '';
	$action = sanitize_key( wp_unslash( $_POST['pcc_cmd_action'] ) );
	$c      = $id ? wc_get_order( $id ) : null;
	$code   = 'echec';
	if ( $c && 'shop_order' === $c->get_type() && wp_verify_nonce( $nonce, 'pcc_cmd_' . $id ) ) {
		$code = pcc_ca_cmd_agir( $c, $action, $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}
	wp_safe_redirect( pcc_ca_url( 'commande', array( 'pcc_commande' => $id, 'pcc_msg' => $code ) ) );
	exit;
}, 5 );

/** Le numéro de suivi, dans l'e-mail « commande terminée » envoyé au client. */
add_action( 'woocommerce_email_before_order_table', function ( $order, $pour_admin, $texte_brut, $email = null ) {
	if ( $pour_admin || ! is_object( $email ) || 'customer_completed_order' !== $email->id ) {
		return;
	}
	$suivi = $order->get_meta( '_pcc_suivi' );
	if ( ! $suivi ) {
		return;
	}
	echo $texte_brut ? "\nNuméro de suivi : " . esc_html( $suivi ) . "\n\n" : '<p><strong>Numéro de suivi :</strong> ' . esc_html( $suivi ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
}, 10, 4 );

/** Les deux pastilles « du » et « au » (même calendrier que le tableau de bord). Vides = toutes les dates. */
function pcc_ca_cmd_dates( $du, $au ) {
	$ico   = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>';
	$champ = function ( $cle, $v ) use ( $ico ) {
		$texte = $v ? wp_date( 'j M Y', ( new DateTimeImmutable( $v . ' 12:00:00', wp_timezone() ) )->getTimestamp() ) : 'Toutes';
		return '<button type="button" class="pcc-tb-date" data-champ="' . $cle . '" aria-expanded="false">' . $ico . '<small>' . $cle . '</small><span>' . esc_html( $texte ) . '</span></button>'
			. '<input type="hidden" name="pcc_' . $cle . '" value="' . esc_attr( $v ) . '">';
	};
	$js = <<<'JS'
<script>(function(){
var f=document.querySelector(".pcc-cmd-periode");if(!f){return;}
var form=f.closest("form"),pan=f.querySelector(".pcc-tb-cal"),eff=f.querySelector(".pcc-cmd-effacer"),o="",y=0,m=0;
var M=["Janvier","Février","Mars","Avril","Mai","Juin","Juillet","Août","Septembre","Octobre","Novembre","Décembre"];
var C=["janv.","févr.","mars","avr.","mai","juin","juil.","août","sept.","oct.","nov.","déc."];
var MAX=f.dataset.max,MIN="2015-01-01";
function z(n){return(n<10?"0":"")+n;}
function iso(a,b,c){return a+"-"+z(b+1)+"-"+z(c);}
function inp(k){return f.querySelector('input[name="pcc_'+k+'"]');}
function ecrire(k,v){inp(k).value=v;var t=v.split("-");f.querySelector('[data-champ="'+k+'"] span').textContent=v?(+t[2])+" "+C[t[1]-1]+" "+t[0]:"Toutes";}
function nav(n,s,nom,off){return '<button type="button" data-n="'+n+'" aria-label="'+nom+'"'+(off?" disabled":"")+'>'+s+'</button>';}
function dessiner(){
var du=inp("du").value,au=inp("au").value,k=y*12+m,kmax=(+MAX.slice(0,4))*12+(+MAX.slice(5,7))-1,kmin=2015*12;
var h='<div class="pcc-tb-cal-tete"><div>'+nav(-12,"«","Année précédente",k-12<kmin)+nav(-1,"‹","Mois précédent",k-1<kmin)+'</div><b>'+M[m]+" "+y+'</b><div>'+nav(1,"›","Mois suivant",k+1>kmax)+nav(12,"»","Année suivante",k+12>kmax)+'</div></div><div class="pcc-tb-cal-grille">';
["L","M","M","J","V","S","D"].forEach(function(x){h+="<u>"+x+"</u>";});
for(var v=(new Date(y,m,1).getDay()+6)%7;v>0;v--){h+="<i></i>";}
for(var j=1,n=new Date(y,m+1,0).getDate();j<=n;j++){
var d=iso(y,m,j),c=(d===du||d===au)?"is-borne":(du&&au&&d>du&&d<au?"is-dans":"");
h+='<button type="button" class="'+c+'" data-jour="'+d+'"'+(d>MAX||d<MIN?" disabled":"")+">"+j+"</button>";}
pan.innerHTML=h+'</div><p>'+(o==="du"?"Choisissez la date de début":"Choisissez la date de fin")+"</p>";}
function ouvrir(k){o=k;pan.hidden=!k;
f.querySelectorAll("[data-champ]").forEach(function(b){b.setAttribute("aria-expanded",b.dataset.champ===k?"true":"false");});
if(k){var t=(inp(k).value||MAX).split("-");y=+t[0];m=t[1]-1;dessiner();}}
f.addEventListener("click",function(e){
var b=e.target.closest("button");if(!b){return;}
if(b.dataset.champ){ouvrir(o===b.dataset.champ?"":b.dataset.champ);}
else if(b.dataset.n){var k=y*12+m+(+b.dataset.n);y=Math.floor(k/12);m=k%12;dessiner();}
else if(b.dataset.jour){var d=b.dataset.jour;ecrire(o,d);
var du=inp("du").value,au=inp("au").value;
if(du&&au&&du>au){ecrire(o==="du"?"au":"du",d);}
ouvrir("");}
else if(b.classList.contains("pcc-cmd-effacer")){ecrire("du","");ecrire("au","");}});
document.addEventListener("click",function(e){if(o&&e.target.isConnected&&!f.contains(e.target)){ouvrir("");}});
document.addEventListener("keydown",function(e){if(e.key==="Escape"){ouvrir("");}});
})();</script>
JS;
	return '<div class="pcc-tb-periode pcc-cmd-periode" data-max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"><div class="pcc-tb-dates">' . $champ( 'du', $du ) . $champ( 'au', $au )
		. ( $du || $au ? '<button type="button" class="pcc-cmd-effacer">Effacer les dates</button>' : '' ) . '</div><div class="pcc-tb-cal" hidden></div></div>' . $js;
}

/* ==========================================================================
   5. La liste : [pcc_admin_commandes]
   ========================================================================== */
add_shortcode( 'pcc_admin_commandes', function () {
	if ( ! pcc_ca_peut() || ! function_exists( 'wc_get_orders' ) ) {
		return '';
	}
	$q      = isset( $_GET['pcc_q'] ) ? sanitize_text_field( wp_unslash( $_GET['pcc_q'] ) ) : '';
	$etat   = isset( $_GET['pcc_statut'] ) ? sanitize_key( wp_unslash( $_GET['pcc_statut'] ) ) : '';
	$etats  = pcc_ca_cmd_etats();
	$etat   = isset( $etats[ $etat ] ) ? $etat : '';
	$page   = isset( $_GET['pcc_pg'] ) ? max( 1, absint( $_GET['pcc_pg'] ) ) : 1;
	$par    = 20;
	$date_ok = function ( $cle ) {
		$v = isset( $_GET[ $cle ] ) ? sanitize_text_field( wp_unslash( $_GET[ $cle ] ) ) : '';
		return preg_match( '/^(20[1-9]\d|2100)-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $v ) && checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ) ) ? $v : '';
	};
	$du = $date_ok( 'pcc_du' );
	$au = $date_ok( 'pcc_au' );
	if ( $du && $au && $du > $au ) {
		list( $du, $au ) = array( $au, $du );
	}

	list( $trouvees, $total ) = pcc_ca_cmd_trouvees( $q, $etat, $du, $au );
	$nb     = count( $trouvees );
	$pages  = max( 1, (int) ceil( $nb / $par ) );
	$page   = min( $page, $pages );
	$visibles = array_slice( $trouvees, ( $page - 1 ) * $par, $par );

	$html  = pcc_ca_css() . pcc_ca_cal_css() . pcc_ca_cmd_css() . pcc_ca_cmd_message_affiche();
	$html .= '<div class="pcc-ca-carte pcc-ca-carte--bloc"><h2 class="pcc-ca-titre">Commandes</h2>';
	$html .= '<form class="pcc-ca-form pcc-cmd-filtres" method="get" action="' . esc_url( pcc_ca_url( 'commandes' ) ) . '">'
		. '<input type="text" name="pcc_q" value="' . esc_attr( $q ) . '" placeholder="Rechercher : nom, n°, e-mail, produit, date…" aria-label="Rechercher une commande">'
		. '<select name="pcc_statut" aria-label="Statut" data-pcc-liste data-pcc-auto><option value="">Tous les statuts</option>';
	foreach ( $etats as $cle => $nom ) {
		$html .= '<option value="' . esc_attr( $cle ) . '"' . selected( $etat, $cle, false ) . '>' . esc_html( $nom ) . '</option>';
	}
	$html .= '</select><button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal">Rechercher</button>'
		. pcc_ca_cmd_dates( $du, $au ) . '</form>'
		. '<p class="pcc-ca-aide pcc-cmd-astuce">Essayez : « dupont », « sour rna », « 15/12 », « décembre 2026 », « rembours »</p>';

	if ( ! $visibles ) {
		$html .= '<p class="pcc-cmd-vide">' . ( $total ? 'Aucune commande ne correspond.' : '<strong>Aucune commande pour l’instant.</strong> Elles apparaîtront ici dès la première vente.' ) . '</p></div>';
		return $html;
	}

	$html .= '<div class="pcc-ca-liste pcc-ca-liste--bloc">';
	foreach ( $visibles as $c ) {
		$nom   = trim( $c->get_formatted_billing_full_name() );
		$prix  = html_entity_decode( wp_strip_all_tags( wc_price( $c->get_total(), array( 'currency' => $c->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
		$date  = $c->get_date_created() ? wp_date( 'j F Y', $c->get_date_created()->getTimestamp() ) : '';
		$meta  = implode( ' · ', array_filter( array( $nom, $prix, $date ) ) );
		$html .= '<article class="pcc-ca-ligne-produit"><div class="pcc-ca-infos"><h3>Commande n° ' . esc_html( $c->get_order_number() ) . ' ' . pcc_ca_cmd_tag( pcc_ca_cmd_etat( $c ) ) . '</h3>'
			. '<p class="pcc-ca-meta">' . esc_html( $meta ) . '</p></div>'
			. '<div class="pcc-ca-boutons"><a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal" href="' . esc_url( pcc_ca_cmd_lien( $c ) ) . '">Ouvrir</a></div></article>';
	}
	$html .= '</div><p class="pcc-ca-aide pcc-cmd-compte">' . (int) $nb . ( $nb > 1 ? ' commandes' : ' commande' ) . ' sur ' . (int) $total . '</p>';

	if ( $pages > 1 ) {
		$html .= '<nav class="pcc-ca-pages" aria-label="Pages de commandes">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$html .= '<a class="pcc-ca-btn pcc-ca-btn--petit ' . ( $i === $page ? 'pcc-ca-btn--principal' : 'pcc-ca-btn--lien' ) . '" href="' . esc_url( pcc_ca_url( 'commandes', array( 'pcc_q' => $q, 'pcc_statut' => $etat, 'pcc_du' => $du, 'pcc_au' => $au, 'pcc_pg' => $i ) ) ) . '">' . (int) $i . '</a>';
		}
		$html .= '</nav>';
	}
	return $html . '</div>';
} );

/* ==========================================================================
   6. Une commande : [pcc_admin_commande]
   ========================================================================== */
function pcc_ca_cmd_bouton_action( $c, $cle, $titre, $style, $corps, $envoi, $attr_select = '' ) {
	return '<details class="pcc-cmd-act"><summary class="pcc-ca-btn pcc-ca-btn--' . esc_attr( $style ) . '">' . esc_html( $titre ) . '</summary>'
		. '<form method="post" class="pcc-ca-form pcc-cmd-conf" action="' . esc_url( pcc_ca_cmd_lien( $c ) ) . '" onsubmit="if(this.dataset.envoi){return false;}this.dataset.envoi=1;">'
		. '<div class="pcc-cmd-conf-titre">' . esc_html( $titre ) . ' ?</div>' . $corps
		. '<input type="hidden" name="pcc_cmd_action" value="' . esc_attr( $cle ) . '">'
		. '<input type="hidden" name="pcc_cmd_id" value="' . esc_attr( $c->get_id() ) . '">'
		. '<input type="hidden" name="pcc_ca_nonce" value="' . esc_attr( wp_create_nonce( 'pcc_cmd_' . $c->get_id() ) ) . '">'
		. '<div class="pcc-ca-boutons"><button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal"' . ( $attr_select ? ' disabled' : '' ) . '>' . esc_html( $envoi ) . '</button>'
		. '<button type="button" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--lien" onclick="this.closest(\'details\').open=false;">Annuler</button></div></form></details>';
}

function pcc_ca_cmd_actions( $c, $etat ) {
	$modeles = pcc_ca_cmd_modeles( $c );
	$refus   = function ( $motifs ) use ( $modeles ) {
		$sel = '<label>Motif</label><select name="pcc_motif" data-pcc-liste data-modeles="' . esc_attr( wp_json_encode( $modeles ) ) . '"><option value="">Choisir un motif…</option>';
		foreach ( $motifs as $k => $nom ) {
			$sel .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $nom ) . '</option>';
		}
		return $sel . '</select><label>Message envoyé au client <span class="pcc-ca-oblig">obligatoire, modifiable</span></label><textarea name="pcc_message" rows="6"></textarea>';
	};
	$exp  = $c->has_status( 'completed' );
	$date = pcc_ca_cmd_limite( $c ) ? wp_date( 'j F Y', pcc_ca_cmd_limite( $c ) ) : '';
	$a    = array();

	switch ( $etat ) {
		case 'attente':
			$a[] = pcc_ca_cmd_bouton_action( $c, 'payee', 'Paiement reçu', 'principal', '<p>La commande passe « À préparer ». Ce bouton ne sert que pour les chèques et les virements : les paiements par carte se mettent à jour tout seuls.</p>', 'Oui, payée' );
			$a[] = pcc_ca_cmd_bouton_action( $c, 'annuler', 'Annuler la commande', 'brun', '<p>Le client reçoit un e-mail d’annulation et le stock est remis.</p><p class="pcc-cmd-alerte">Si le client a déjà payé, il faudra le rembourser à part.</p>', 'Oui, annuler' );
			break;
		case 'refusee':
			if ( $exp ) {
				break; // déjà expédiée : la demande est refusée, il n'y a plus rien à faire
			}
			// Pas encore partie : la commande reste à préparer, mêmes boutons que « À préparer ».
		case 'encours':
			$a[] = pcc_ca_cmd_bouton_action( $c, 'exp', 'Marquer comme expédiée', 'principal', '<label for="pcc-suivi">Numéro de suivi <span class="pcc-ca-oblig">facultatif</span></label><input type="text" id="pcc-suivi" name="pcc_suivi" placeholder="Ex. 6A12345678901"><p class="pcc-ca-aide">Le client reçoit l’e-mail « commande expédiée », avec ce numéro s’il est rempli.</p>', 'Oui, elle est partie' );
			$a[] = pcc_ca_cmd_bouton_action( $c, 'annuler', 'Annuler la commande', 'brun', '<p>Le client reçoit un e-mail d’annulation et le stock est remis.</p><p class="pcc-cmd-alerte">Si le client a déjà payé, il faudra le rembourser à part.</p>', 'Oui, annuler' );
			break;
		case 'demande':
			if ( $exp ) {
				$corps = '<p>La commande est déjà partie : le client reçoit un e-mail avec <strong>l’adresse de retour</strong> et les consignes. Vous rembourserez à la réception du colis.</p>'
					. '<label for="pcc-adresse">Adresse de retour envoyée au client</label><textarea id="pcc-adresse" name="pcc_adresse" rows="4" placeholder="Nom, rue, code postal, ville">' . esc_textarea( get_option( 'pcc_ca_adresse_retour', '' ) ) . '</textarea><p class="pcc-ca-aide">Elle est gardée pour la prochaine fois.</p>';
			} else {
				$corps = '<p>La commande n’est pas partie : elle est stoppée et le stock est remis. Il n’y a rien à retourner : vous passez directement à « À rembourser »' . ( $date ? ' (avant le ' . esc_html( $date ) . ')' : '' ) . '.</p>';
			}
			$a[] = pcc_ca_cmd_bouton_action( $c, 'accepter', 'Accepter la demande', 'principal', $corps, 'Oui, accepter et prévenir le client' );
			$a[] = pcc_ca_cmd_bouton_action( $c, 'refuser', 'Refuser la demande', 'brun', $refus( array( 'hors' => 'Hors délai (plus de 14 jours)', 'desc' => 'Produit descellé ou ouvert', 'non' => 'Produit non concerné', 'autre' => 'Autre (message à écrire)' ) ), 'Refuser et envoyer ce message', true );
			break;
		case 'retour':
			$a[] = pcc_ca_cmd_bouton_action( $c, 'recu', 'Colis reçu, conforme', 'principal', '<p>Vous passez à « À rembourser ». La date limite reste celle de la demande' . ( $date ? ' (' . esc_html( $date ) . ')' : '' ) . '.</p>', 'Oui, colis reçu' );
			$a[] = pcc_ca_cmd_bouton_action( $c, 'nonconf', 'Colis non conforme', 'brun', $refus( array( 'ouvert' => 'Produit ouvert ou entamé', 'abime' => 'Produit abîmé', 'autre' => 'Autre (message à écrire)' ) ), 'Refuser et envoyer ce message', true );
			break;
		case 'arembourser':
			$a[] = pcc_ca_cmd_bouton_action( $c, 'rembourse', 'Marquer comme remboursée', 'principal', '<p class="pcc-cmd-alerte">Ce bouton ne rend pas l’argent. Faites d’abord le remboursement depuis votre banque ou votre prestataire de paiement : ensuite seulement, cliquez ici.</p><p>Le client reçoit l’e-mail « commande remboursée ».</p>', 'Oui, c’est remboursé' );
			break;
	}
	if ( ! $a ) {
		return '<p class="pcc-ca-aide">Rien à faire sur cette commande.</p>';
	}
	return '<div class="pcc-cmd-actions">' . implode( '', $a ) . '</div>';
}

add_shortcode( 'pcc_admin_commande', function () {
	if ( ! pcc_ca_peut() || ! function_exists( 'wc_get_order' ) ) {
		return '';
	}
	$retour = '<p class="pcc-ca-ajout"><a class="pcc-ca-btn pcc-ca-btn--lien" href="' . esc_url( pcc_ca_url( 'commandes' ) ) . '">Retour aux commandes</a></p>';
	$id     = isset( $_GET['pcc_commande'] ) ? absint( $_GET['pcc_commande'] ) : 0;
	$c      = $id ? wc_get_order( $id ) : null;
	if ( ! $c || 'shop_order' !== $c->get_type() ) {
		return pcc_ca_css() . '<div class="pcc-ca-msg pcc-ca-msg--erreur">Cette commande est introuvable.</div>' . $retour;
	}

	$etat   = pcc_ca_cmd_etat( $c );
	$limite = pcc_ca_cmd_limite( $c );
	$html   = pcc_ca_css() . pcc_ca_cmd_css() . $retour . pcc_ca_cmd_message_affiche();
	$html  .= '<div class="pcc-ca-carte pcc-ca-carte--bloc"><h2 class="pcc-ca-titre">Commande n° ' . esc_html( $c->get_order_number() ) . ' ' . pcc_ca_cmd_tag( $etat ) . '</h2>';

	// La demande de rétractation, si le client en a fait une.
	$demande = (int) $c->get_meta( '_pcc_annulation_le' );
	if ( $demande ) {
		$exp     = $c->get_date_completed();
		$citation = pcc_ca_cmd_message_client( $c );
		$html   .= '<div class="pcc-cmd-bloc"><h3>Demande de rétractation</h3><p>Reçue le ' . esc_html( wp_date( 'j F Y', $demande ) )
			. ( $exp ? ' · commande expédiée le ' . esc_html( wp_date( 'j F Y', $exp->getTimestamp() ) ) : '' )
			. ( in_array( $etat, array( 'demande', 'retour', 'arembourser' ), true )
				? ' · <span class="pcc-cmd-rouge">À rembourser avant le ' . esc_html( wp_date( 'j F Y', $limite ) ) . '</span></p>'
					. '<p class="pcc-ca-aide">Le délai de 14 jours court à partir de la réception du colis par le client : à vous de juger avec la date d’envoi et le suivi.</p>'
				: ( 'refusee' === $etat ? ' · demande refusée</p>' : '</p>' ) )
			. ( $citation ? '<blockquote class="pcc-cmd-cit">' . esc_html( $citation ) . '</blockquote>' : '' ) . '</div>';
	}

	$html .= '<div class="pcc-cmd-bloc"><h3>Ce qui est à faire</h3>' . pcc_ca_cmd_actions( $c, $etat ) . '</div>';

	// Client et historique.
	$adresse = $c->get_formatted_shipping_address() ? $c->get_formatted_shipping_address() : $c->get_formatted_billing_address();
	$client  = '<p><strong>' . esc_html( $c->get_formatted_billing_full_name() ) . '</strong></p>'
		. ( $c->get_billing_email() ? '<p class="pcc-ca-meta"><a href="mailto:' . esc_attr( $c->get_billing_email() ) . '">' . esc_html( $c->get_billing_email() ) . '</a></p>' : '' )
		. ( $c->get_billing_phone() ? '<p class="pcc-ca-meta">' . esc_html( $c->get_billing_phone() ) . '</p>' : '' )
		. ( $adresse ? '<p class="pcc-ca-meta">' . wp_kses_post( $adresse ) . '</p>' : '' )
		. ( $c->get_shipping_method() ? '<p class="pcc-ca-meta">Livraison : ' . esc_html( $c->get_shipping_method() ) . '</p>' : '' )
		. ( $c->get_payment_method_title() ? '<p class="pcc-ca-meta">Paiement : ' . esc_html( $c->get_payment_method_title() ) . '</p>' : '' )
		. ( $c->get_meta( '_pcc_suivi' ) ? '<p class="pcc-ca-meta">Suivi : ' . esc_html( $c->get_meta( '_pcc_suivi' ) ) . '</p>' : '' );

	$notes = array_reverse( wc_get_order_notes( array( 'order_id' => $c->get_id() ) ) );
	$hist  = '<p class="pcc-cmd-hist"><strong>Commande passée</strong> ' . ( $c->get_date_created() ? esc_html( wp_date( 'j F Y à H:i', $c->get_date_created()->getTimestamp() ) ) : '' ) . '</p>';
	foreach ( array_slice( $notes, -12 ) as $n ) {
		$hist .= '<p class="pcc-cmd-hist"><strong>' . esc_html( wp_date( 'j M Y', $n->date_created->getTimestamp() ) ) . '</strong> ' . esc_html( wp_strip_all_tags( $n->content ) ) . '</p>';
	}
	$html .= '<div class="pcc-cmd-deux"><div class="pcc-cmd-bloc"><h3>Client</h3>' . $client . '</div><div class="pcc-cmd-bloc"><h3>Historique</h3>' . $hist . '</div></div>';

	// Les produits.
	$lignes = '';
	foreach ( $c->get_items() as $ligne ) {
		$lignes .= '<div class="pcc-cmd-prod"><span>' . esc_html( $ligne->get_name() ) . ' × ' . (int) $ligne->get_quantity() . '</span><span>' . wp_kses_post( wc_price( (float) $ligne->get_total() + (float) $ligne->get_total_tax(), array( 'currency' => $c->get_currency() ) ) ) . '</span></div>';
	}
	if ( (float) $c->get_shipping_total() > 0 ) {
		$lignes .= '<div class="pcc-cmd-prod"><span>Livraison</span><span>' . wp_kses_post( wc_price( (float) $c->get_shipping_total() + (float) $c->get_shipping_tax(), array( 'currency' => $c->get_currency() ) ) ) . '</span></div>';
	}
	$lignes .= '<div class="pcc-cmd-prod pcc-cmd-total"><span>Total</span><span>' . wp_kses_post( $c->get_formatted_order_total() ) . '</span></div>';
	if ( (float) $c->get_total_refunded() > 0 ) {
		$lignes .= '<div class="pcc-cmd-prod"><span>Déjà remboursé</span><span>' . wp_kses_post( wc_price( $c->get_total_refunded(), array( 'currency' => $c->get_currency() ) ) ) . '</span></div>';
	}
	$html .= '<div class="pcc-cmd-bloc"><h3>Produits</h3>' . $lignes . '</div>';
	$html .= '<p class="pcc-ca-aide">Pour les cas rares (remboursement partiel, changer une adresse ou un produit) : <a href="' . esc_url( $c->get_edit_order_url() ) . '" target="_blank" rel="noopener">ouvrir cette commande dans WordPress</a>.</p></div>';

	return $html . '<script>(function(){var w=document.querySelector(".pcc-cmd-actions");if(!w){return;}
w.addEventListener("toggle",function(e){if(e.target.open){w.querySelectorAll("details[open]").forEach(function(d){if(d!==e.target){d.open=false;}});}},true);
function maj(f){var t=f.querySelector("textarea[name=pcc_message]"),b=f.querySelector("button[type=submit]");if(t&&b){b.disabled=!t.value.trim();}}
w.addEventListener("change",function(e){var s=e.target;if(s.matches("select[data-modeles]")){var f=s.closest("form"),m=JSON.parse(s.dataset.modeles);f.querySelector("textarea[name=pcc_message]").value=m[s.value]||"";maj(f);}});
w.addEventListener("input",function(e){if(e.target.matches("textarea[name=pcc_message]")){maj(e.target.closest("form"));}});
})();</script>';
} );

/* ==========================================================================
   7. Style (même charte que les autres pages ; les pastilles reprennent les couleurs du site)
   ========================================================================== */
function pcc_ca_cmd_css() {
	static $deja = false;
	if ( $deja ) {
		return '';
	}
	$deja = true;
	return '<style id="pcc-ca-commandes-css">
.pcc-cmd-filtres{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,1.2fr) auto;gap:12px;align-items:center;margin-bottom:6px}
.pcc-cmd-astuce{margin:0 0 18px}
.pcc-cmd-periode{grid-column:1/-1;margin:4px 0 0 !important}
body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date,body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date:hover,body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date:focus{background:#fbf6e8 !important;border:1px solid #cdd8d3 !important}
body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date:hover,body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date:focus-visible,body .pcc-cmd-periode.pcc-tb-periode button.pcc-tb-date[aria-expanded=true]{border-color:#2b7565 !important}
body .pcc-cmd-effacer,body .pcc-cmd-effacer:hover,body .pcc-cmd-effacer:focus{background:transparent !important;border:0 !important;box-shadow:none !important;padding:0 !important;margin:0 !important;color:#2b7565 !important;font:700 15px Nunito,sans-serif !important;text-decoration:underline !important;text-underline-offset:3px;text-transform:none !important;cursor:pointer}
.pcc-cmd-compte{text-align:center;margin:0 0 6px}
.pcc-cmd-vide{margin:0;font:400 16px Nunito,sans-serif;color:#586a63}
.pcc-cmd-tag{display:inline-block;padding:3px 12px 4px;border-radius:30px;font:700 13px Nunito,sans-serif;vertical-align:middle;white-space:nowrap;box-shadow:0 3px 0 var(--o)}
.pcc-cmd-s-attente{background:#f5f1c4;color:#1e2b29;--o:#9a9500}
.pcc-cmd-s-encours{background:#dcf1ec;color:#2b7565;--o:#23b2a0}
.pcc-cmd-s-expediee{background:#23b2a0;color:#fff;--o:#2b7565}
.pcc-cmd-s-demande{background:#ba8257;color:#fff;--o:#8b5e3c}
.pcc-cmd-s-retour{background:#f8e6d6;color:#8b5e3c;--o:#ba8257}
.pcc-cmd-s-arembourser{background:#c4be00;color:#1e2b29;--o:#9a9500}
.pcc-cmd-s-remboursee{background:#cdd8d3;color:#586a63;--o:#586a63}
.pcc-cmd-s-refusee,.pcc-cmd-s-annulee{background:#fbf6e8;color:#586a63;--o:#cdd8d3}
.pcc-cmd-bloc{box-sizing:border-box;background:#fbf6e8;border-radius:26px;padding:18px 22px 20px;margin-bottom:16px;font-family:Nunito,sans-serif;color:#1e2b29}
.pcc-cmd-bloc h3{margin:0 0 10px;font:600 21px Fredoka,sans-serif;color:#2b7565}
.pcc-cmd-bloc p{margin:0 0 6px;font-size:16px;line-height:1.6}
.pcc-cmd-bloc p.pcc-ca-meta{font-size:15px;line-height:1.6}
.pcc-cmd-bloc a{color:#2b7565}
.pcc-cmd-deux{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px}
.pcc-cmd-hist{font-size:14px !important;color:#586a63}
.pcc-cmd-hist strong{color:#1e2b29}
.pcc-cmd-prod{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid #f8e6d6;font:400 16px Nunito,sans-serif}
.pcc-cmd-prod:last-child{border:0}
.pcc-cmd-total{font-weight:700}
.pcc-cmd-cit{margin:10px 0 0;padding:10px 16px;background:#fff;border-left:4px solid #ba8257;border-radius:8px;color:#586a63;font:italic 400 15px Nunito,sans-serif}
body .pcc-cmd-bloc .pcc-cmd-rouge,body .pcc-cmd-rouge{color:#b23a36 !important;font-weight:700}
.pcc-cmd-actions{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;padding-bottom:6px}
.pcc-cmd-act{display:block;min-width:0}
.pcc-cmd-act[open]{flex:1 1 100%}
.pcc-cmd-act summary{list-style:none;display:table}
.pcc-cmd-act summary::-webkit-details-marker{display:none}
.pcc-cmd-conf{box-sizing:border-box;width:100%;margin:16px 0 0;padding:16px 18px 18px;background:#f5f1c4;border:2px solid #c4be00;border-radius:18px}
body .pcc-cmd-conf .pcc-cmd-conf-titre{margin:0 0 10px;font:600 20px Fredoka,sans-serif !important;color:#2b7565}
.pcc-cmd-conf p{margin:0 0 12px;font:400 16px Nunito,sans-serif;color:#1e2b29}
.pcc-cmd-conf label{margin-top:10px}
.pcc-cmd-conf select,.pcc-cmd-conf textarea,.pcc-cmd-conf input[type=text]{margin-bottom:12px}
.pcc-cmd-conf .pcc-ca-boutons{margin-top:6px}
.pcc-cmd-alerte{padding:10px 14px;background:#fbf6e8;border:2px solid #ba8257;border-radius:14px;font-weight:700 !important}
body .pcc-ca-btn--brun,body .pcc-ca-btn--brun:hover,body .pcc-ca-btn--brun:focus{background:#fbf6e8 !important;color:#1e2b29 !important;box-shadow:0 5px 0 #ba8257 !important}
body .pcc-ca-btn--brun:hover,body .pcc-ca-btn--brun:focus-visible{background:#ba8257 !important;color:#fff !important;transform:translateY(-3px) !important}
body button.pcc-ca-btn[disabled]{opacity:.4;cursor:default;transform:none !important}
@media (max-width:767px){
.pcc-cmd-filtres{grid-template-columns:minmax(0,1fr)}
.pcc-cmd-deux{grid-template-columns:minmax(0,1fr)}
.pcc-cmd-bloc{padding:16px 14px 18px}
.pcc-cmd-actions .pcc-ca-btn{width:100%}
}
</style>';
}

/* ==========================================================================
   8. Les deux pages sont créées toutes seules, en copiant la page « Produits ».
   ========================================================================== */
add_action( 'admin_init', function () {
	if ( pcc_ca_peut() ) {
		pcc_ca_art_creer_page( 'commandes', 'Commandes', 'produits', 'pcc_admin_produits', 'pcc_admin_commandes' );
		pcc_ca_art_creer_page( 'commande', 'Commande', 'produits', 'pcc_admin_produits', 'pcc_admin_commande' );
	}
} );
