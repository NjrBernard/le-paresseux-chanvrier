<?php
/**
 * Coin admin : tableau de bord (ventes, comptes, visites).
 *
 * Code court, sur la page /coin-admin/tableau-de-bord/ : [pcc_admin_tableau]
 * Lecture seule. Ventes : commandes « En cours » et « Terminées » (remboursements déduits).
 * Visites : tables de Koko Analytics.
 */

defined( 'ABSPATH' ) || exit;

/** La période demandée dans l'adresse : vue, début, fin, période d'avant, barres du graphique. */
function pcc_ca_tb_periode() {
	$tz   = wp_timezone();
	$auj  = new DateTimeImmutable( 'today', $tz );
	$g    = wp_unslash( $_GET );
	$vue  = isset( $g['pcc_vue'] ) && in_array( $g['pcc_vue'], array( 'mois', 'an', 'per' ), true ) ? $g['pcc_vue'] : 'mois';
	$date = function ( $texte ) use ( $tz ) {
		$d = is_string( $texte ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $texte, $tz ) : false;
		return $d && $d->format( 'Y' ) >= 2015 && $d->format( 'Y' ) <= 2100 ? $d : null;
	};
	$barres = array();

	if ( 'an' === $vue ) {
		$a     = isset( $g['pcc_a'] ) ? absint( $g['pcc_a'] ) : 0;
		$a     = $a >= 2015 && $a <= 2100 ? $a : (int) $auj->format( 'Y' );
		$du    = $auj->setDate( $a, 1, 1 );
		$fin   = $du->modify( '+1 year' );
		$avant = $du->modify( '-1 year' );
		for ( $d = $du; $d < $fin; $d = $d->modify( '+1 month' ) ) {
			$barres[] = array( 'nom' => wp_date( 'M', $d->getTimestamp(), $tz ), 'du' => $d, 'fin' => $d->modify( '+1 month' ) );
		}
		$titre = 'Ventes par mois';
	} elseif ( 'per' === $vue ) {
		$du = $date( isset( $g['pcc_du'] ) ? $g['pcc_du'] : '' );
		$au = $date( isset( $g['pcc_au'] ) ? $g['pcc_au'] : '' );
		$au = $au ? $au : $auj;
		$du = $du ? $du : $au->modify( '-29 days' );
		if ( $du > $au ) {
			list( $du, $au ) = array( $au, $du );
		}
		if ( $du < $au->modify( '-5 years' ) ) {
			$du = $au->modify( '-5 years' );
		}
		$fin   = $au->modify( '+1 day' );
		$jours = (int) $du->diff( $fin )->days;
		$avant = $du->modify( '-' . $jours . ' days' );
		if ( $jours <= 62 ) {
			for ( $d = $du; $d < $fin; $d = $d->modify( '+7 days' ) ) {
				$barres[] = array( 'nom' => $d->format( 'd/m' ), 'du' => $d, 'fin' => min( $d->modify( '+7 days' ), $fin ) );
			}
		} else {
			for ( $d = $du; $d < $fin; $d = $suite ) {
				$suite    = min( $d->modify( 'first day of next month' ), $fin );
				$barres[] = array( 'nom' => wp_date( $jours > 366 ? 'M y' : 'M', $d->getTimestamp(), $tz ), 'du' => $d, 'fin' => $suite );
			}
		}
		$titre = 'Ventes sur la période';
	} else {
		$m     = isset( $g['pcc_m'] ) && is_string( $g['pcc_m'] ) && preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $g['pcc_m'] ) ? $date( $g['pcc_m'] . '-01' ) : null;
		$du    = $m ? $m : $auj->modify( 'first day of this month' );
		$fin   = $du->modify( '+1 month' );
		$avant = $du->modify( '-1 month' );
		for ( $d = $du; $d < $fin; $d = $d->modify( '+7 days' ) ) {
			$f        = min( $d->modify( '+7 days' ), $fin );
			$dernier  = $f->modify( '-1 day' )->format( 'j' );
			$barres[] = array( 'nom' => $d->format( 'j' ) === $dernier ? $dernier : $d->format( 'j' ) . '-' . $dernier, 'du' => $d, 'fin' => $f );
		}
		$titre = 'Ventes par semaine';
	}
	return compact( 'vue', 'du', 'fin', 'avant', 'barres', 'titre' );
}

function pcc_ca_tb_euros( $montant ) {
	return number_format_i18n( $montant, abs( $montant - round( $montant ) ) < 0.005 ? 0 : 2 ) . ' €';
}

function pcc_ca_tb_evolution( $maintenant, $avant ) {
	if ( $avant <= 0 ) {
		return '';
	}
	$p = (int) round( ( $maintenant - $avant ) / $avant * 100 );
	return '<i class="' . ( $p < 0 ? 'pcc-tb-bas' : 'pcc-tb-haut' ) . '">' . ( $p > 0 ? '+' : '' ) . $p . ' % par rapport à la période d’avant</i>';
}

function pcc_ca_tb_case( $nom, $valeur, $plus = '' ) {
	return '<div class="pcc-tb-case"><span>' . esc_html( $nom ) . '</span><b>' . esc_html( $valeur ) . '</b>' . $plus . '</div>';
}

function pcc_ca_tb_bloc( $titre, $contenu ) {
	return '<div class="pcc-ca-carte pcc-ca-carte--bloc"><h2 class="pcc-ca-titre">' . esc_html( $titre ) . '</h2>' . $contenu . '</div>';
}

/** Classement avec barres : array( array( nom, valeur affichée, nombre ) ). */
function pcc_ca_tb_classement( $lignes, $vide ) {
	if ( ! $lignes ) {
		return '<p class="pcc-tb-vide">' . esc_html( $vide ) . '</p>';
	}
	$max  = max( 1, max( array_column( $lignes, 2 ) ) );
	$html = '';
	foreach ( $lignes as $l ) {
		$html .= '<div class="pcc-tb-ligne"><span>' . esc_html( $l[0] ) . '</span><span>' . esc_html( $l[1] ) . '</span></div>'
			. '<div class="pcc-tb-jauge"><i style="width:' . (int) round( max( 0, $l[2] ) / $max * 100 ) . '%"></i></div>';
	}
	return $html;
}

function pcc_ca_tb_ventes( $p ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return '';
	}
	$commandes = wc_get_orders( array(
		'type'   => 'shop_order',
		'status' => array( 'processing', 'completed' ),
		'limit'  => -1,
	) );
	if ( ! $commandes ) {
		return pcc_ca_tb_bloc( 'Ventes', '<p class="pcc-tb-vide"><strong>Aucune vente pour l’instant.</strong><br>Les chiffres apparaîtront dès la première commande.</p>' );
	}

	$du = $p['du']->getTimestamp();
	$fin = $p['fin']->getTimestamp();
	$avant = $p['avant']->getTimestamp();
	$ca = $ca_avant = $ca_tout = 0.0;
	$nb = $nb_tout = 0;
	$barres = array_fill( 0, count( $p['barres'] ), 0.0 );
	$produits = $poids = array();

	foreach ( $commandes as $c ) {
		if ( ! $c->get_date_created() ) {
			continue;
		}
		$t = $c->get_date_created()->getTimestamp();
		$m = (float) $c->get_total() - (float) $c->get_total_refunded();
		$ca_tout += $m;
		$nb_tout++;
		if ( $t >= $avant && $t < $du ) {
			$ca_avant += $m;
		}
		if ( $t < $du || $t >= $fin ) {
			continue;
		}
		$ca += $m;
		$nb++;
		foreach ( $p['barres'] as $i => $b ) {
			if ( $t >= $b['du']->getTimestamp() && $t < $b['fin']->getTimestamp() ) {
				$barres[ $i ] += $m;
				break;
			}
		}
		foreach ( $c->get_items() as $ligne ) {
			$parent = wc_get_product( $ligne->get_product_id() );
			$nom    = $parent ? $parent->get_name() : $ligne->get_name();
			$produits[ $nom ] = ( isset( $produits[ $nom ] ) ? $produits[ $nom ] : 0 ) + (float) $ligne->get_total() + (float) $ligne->get_total_tax();
			$var = $ligne->get_variation_id() ? wc_get_product( $ligne->get_variation_id() ) : null;
			$f   = $var ? implode( ', ', array_filter( $var->get_attributes() ) ) : '';
			if ( '' !== $f ) {
				$f           = preg_replace( '/(\d)\s*g$/i', '$1 g', $f );
				$poids[ $f ] = ( isset( $poids[ $f ] ) ? $poids[ $f ] : 0 ) + $ligne->get_quantity();
			}
		}
	}

	$html = pcc_ca_tb_bloc( 'Ventes',
		'<div class="pcc-tb-cases">'
		. pcc_ca_tb_case( 'Chiffre d’affaires', pcc_ca_tb_euros( $ca ), pcc_ca_tb_evolution( $ca, $ca_avant ) )
		. pcc_ca_tb_case( 'Commandes', number_format_i18n( $nb ) )
		. pcc_ca_tb_case( 'Panier moyen', $nb ? pcc_ca_tb_euros( $ca / $nb ) : '-' )
		. '</div><p class="pcc-tb-total">Depuis le début : ' . esc_html( pcc_ca_tb_euros( $ca_tout ) . ' · ' . number_format_i18n( $nb_tout ) . ( $nb_tout > 1 ? ' commandes' : ' commande' ) . ( $nb_tout ? ' · panier moyen ' . pcc_ca_tb_euros( $ca_tout / $nb_tout ) : '' ) ) . '</p>'
	);

	if ( ! $nb ) {
		return $html . pcc_ca_tb_bloc( $p['titre'], '<p class="pcc-tb-vide">Aucune vente sur cette période.</p>' );
	}

	$max   = max( 1, max( $barres ) );
	$serre = count( $barres ) > 8 ? ' pcc-tb-serre' : '';
	$g     = '<div class="pcc-tb-barres' . $serre . '">';
	foreach ( $p['barres'] as $i => $b ) {
		$texte = pcc_ca_tb_euros( $barres[ $i ] );
		$g    .= '<div class="pcc-tb-col" tabindex="0" title="' . esc_attr( $b['nom'] . ' : ' . $texte ) . '"><em>' . ( $barres[ $i ] > 0 ? esc_html( $texte ) : '' ) . '</em>'
			. '<i style="height:' . max( 2, (int) round( $barres[ $i ] / $max * 75 ) ) . '%"></i><u>' . esc_html( $b['nom'] ) . '</u></div>';
	}
	$html .= pcc_ca_tb_bloc( $p['titre'], $g . '</div>' );

	arsort( $produits );
	$lignes = array();
	foreach ( array_slice( $produits, 0, 5, true ) as $nom => $m ) {
		$lignes[] = array( $nom, pcc_ca_tb_euros( $m ), $m );
	}
	$contenu = pcc_ca_tb_classement( $lignes, 'Aucune vente sur cette période.' );
	if ( $poids ) {
		arsort( $poids );
		$somme = max( 1, array_sum( $poids ) );
		$parts = array();
		foreach ( $poids as $f => $q ) {
			$parts[] = $f . ' ' . (int) round( $q / $somme * 100 ) . ' %';
		}
		$contenu .= '<p class="pcc-tb-total">Par poids : ' . esc_html( implode( ' · ', $parts ) ) . '</p>';
	}
	return $html . pcc_ca_tb_bloc( 'Meilleures ventes', $contenu );
}

function pcc_ca_tb_comptes( $du = null, $fin = null ) {
	$args = array(
		'role__not_in' => array( 'administrator', 'shop_manager' ),
		'fields'       => 'ID',
		'number'       => 1,
		'count_total'  => true,
	);
	if ( $du ) {
		$utc                = new DateTimeZone( 'UTC' );
		$args['date_query'] = array( array(
			'column'    => 'user_registered',
			'after'     => $du->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'before'    => $fin->modify( '-1 second' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'inclusive' => true,
		) );
	}
	$q = new WP_User_Query( $args );
	return (int) $q->get_total();
}

function pcc_ca_tb_table_existe( $table ) {
	global $wpdb;
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

function pcc_ca_tb_visites( $p ) {
	global $wpdb;
	$site   = $wpdb->prefix . 'koko_analytics_site_stats';
	$pages  = $wpdb->prefix . 'koko_analytics_post_stats';
	$refs   = $wpdb->prefix . 'koko_analytics_referrer_stats';
	// Les Koko récents rangent les provenances dans « labels » (value, unique_hits), les anciens dans « urls » (url, visitors).
	$urls   = $wpdb->prefix . 'koko_analytics_referrer_labels';
	$recent = pcc_ca_tb_table_existe( $urls );
	if ( ! $recent ) {
		$urls = $wpdb->prefix . 'koko_analytics_referrer_urls';
	}
	$col_url = $recent ? 'value' : 'url';
	$col_nb  = $recent ? 'unique_hits' : 'visitors';
	$du     = $p['du']->format( 'Y-m-d' );
	$au     = $p['fin']->modify( '-1 day' )->format( 'Y-m-d' );
	$koko   = pcc_ca_tb_table_existe( $site );
	$comptes = pcc_ca_tb_case( 'Comptes créés', number_format_i18n( pcc_ca_tb_comptes( $p['du'], $p['fin'] ) ) );
	$clients = number_format_i18n( pcc_ca_tb_comptes() ) . ' comptes clients existants';

	if ( ! $koko ) {
		return pcc_ca_tb_bloc( 'Visites et comptes', '<div class="pcc-tb-cases">' . $comptes . '</div><p class="pcc-tb-total">' . esc_html( $clients ) . '. Les visites ne sont pas disponibles : vérifiez que Koko Analytics est activé.</p>' );
	}

	$somme = function ( $a, $b ) use ( $wpdb, $site ) {
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(visitors),0) AS v, COALESCE(SUM(pageviews),0) AS p FROM {$site} WHERE date >= %s AND date <= %s", $a, $b ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $r ? array( (int) $r->v, (int) $r->p ) : array( 0, 0 );
	};
	list( $v, $pv )   = $somme( $du, $au );
	list( $v_avant )  = $somme( $p['avant']->format( 'Y-m-d' ), $p['du']->modify( '-1 day' )->format( 'Y-m-d' ) );
	list( $v_tout )   = $somme( '2000-01-01', '2100-01-01' );

	$koko_lien = ( current_user_can( 'view_koko_analytics' ) || current_user_can( 'manage_options' ) )
		? ' <a href="' . esc_url( admin_url( 'index.php?page=koko-analytics' ) ) . '" target="_blank" rel="noopener">Voir le détail dans Koko Analytics</a>'
		: '';
	$html = pcc_ca_tb_bloc( 'Visites et comptes',
		'<div class="pcc-tb-cases">'
		. pcc_ca_tb_case( 'Visiteurs', number_format_i18n( $v ), pcc_ca_tb_evolution( $v, $v_avant ) )
		. pcc_ca_tb_case( 'Pages vues', number_format_i18n( $pv ) )
		. $comptes
		. '</div><p class="pcc-tb-total">' . esc_html( 'Depuis le début : ' . number_format_i18n( $v_tout ) . ' visiteurs · ' . $clients ) . $koko_lien . '</p>'
	);

	$top_pages = $top_articles = array();
	if ( pcc_ca_tb_table_existe( $pages ) ) {
		// Selon la version de Koko, l'identifiant de la page est dans « post_id » ou dans « id ».
		$col  = $wpdb->get_var( "SHOW COLUMNS FROM {$pages} LIKE 'post_id'" ) ? 'post_id' : 'id'; // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$col} AS pid, SUM(pageviews) AS n FROM {$pages} WHERE date >= %s AND date <= %s AND {$col} > 0 GROUP BY {$col} ORDER BY n DESC LIMIT 100", $du, $au ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $rows as $r ) {
			$post = get_post( (int) $r->pid );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}
			$ligne = array( wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), number_format_i18n( (int) $r->n ), (int) $r->n );
			$ligne[0] = html_entity_decode( $ligne[0], ENT_QUOTES, 'UTF-8' );
			if ( 'post' === $post->post_type ) {
				if ( count( $top_articles ) < 5 ) {
					$top_articles[] = $ligne;
				}
			} elseif ( count( $top_pages ) < 5 ) {
				$uri = 'page' === $post->post_type ? get_page_uri( $post ) : '';
				if ( PCC_CA_RACINE !== $uri && 0 !== strpos( $uri, PCC_CA_RACINE . '/' ) ) {
					$top_pages[] = $ligne;
				}
			}
		}
	}
	$html .= '<div class="pcc-tb-deux">'
		. pcc_ca_tb_bloc( 'Pages les plus vues', pcc_ca_tb_classement( $top_pages, 'Aucune visite sur cette période.' ) )
		. pcc_ca_tb_bloc( 'Articles les plus lus', pcc_ca_tb_classement( $top_articles, 'Aucun article lu sur cette période.' ) )
		. '</div>';

	$sources = array();
	if ( pcc_ca_tb_table_existe( $refs ) && pcc_ca_tb_table_existe( $urls ) ) {
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT u.{$col_url} AS url, SUM(s.{$col_nb}) AS n FROM {$refs} s JOIN {$urls} u ON u.id = s.id WHERE s.date >= %s AND s.date <= %s GROUP BY u.{$col_url}", $du, $au ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$connu = 0;
		foreach ( (array) $rows as $r ) {
			$hote = wp_parse_url( false === strpos( $r->url, '://' ) ? 'https://' . $r->url : $r->url, PHP_URL_HOST );
			$hote = strtolower( preg_replace( '/^(www|m|l|lm)\./i', '', $hote ? $hote : $r->url ) );
			$nom  = $hote;
			foreach ( array( 'google' => 'Google', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'qwant' => 'Qwant' ) as $cle => $joli ) {
				if ( false !== strpos( $hote, $cle ) ) {
					$nom = $joli;
					break;
				}
			}
			$sources[ $nom ] = ( isset( $sources[ $nom ] ) ? $sources[ $nom ] : 0 ) + (int) $r->n;
			$connu          += (int) $r->n;
		}
		if ( $v > $connu ) {
			$sources['Accès direct ou inconnu'] = $v - $connu;
		}
	}
	arsort( $sources );
	$total  = max( 1, array_sum( $sources ) );
	$lignes = array();
	foreach ( array_slice( $sources, 0, 6, true ) as $nom => $n ) {
		$pc       = (int) round( $n / $total * 100 );
		$lignes[] = array( $nom, $pc . ' %', $pc );
	}
	return $html . pcc_ca_tb_bloc( 'D’où viennent les visiteurs', pcc_ca_tb_classement( $lignes, 'Aucune visite sur cette période.' ) );
}

/** La première année pour laquelle il y a des visites ou des ventes. */
function pcc_ca_tb_premiere_annee() {
	global $wpdb;
	$annee = (int) wp_date( 'Y' );
	$site  = $wpdb->prefix . 'koko_analytics_site_stats';
	if ( pcc_ca_tb_table_existe( $site ) ) {
		$d = $wpdb->get_var( "SELECT MIN(date) FROM {$site}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $d && (int) substr( $d, 0, 4 ) >= 2015 ) {
			$annee = min( $annee, (int) substr( $d, 0, 4 ) );
		}
	}
	if ( function_exists( 'wc_get_orders' ) ) {
		$premiere = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'processing', 'completed' ), 'limit' => 1, 'orderby' => 'date', 'order' => 'ASC' ) );
		if ( $premiere && $premiere[0]->get_date_created() ) {
			$annee = min( $annee, (int) $premiere[0]->get_date_created()->date( 'Y' ) );
		}
	}
	return $annee;
}

/** Style du calendrier de période, partagé avec l'onglet Commandes. */
function pcc_ca_cal_css() {
	static $deja = false;
	if ( $deja ) {
		return '';
	}
	$deja = true;
	return '<style id="pcc-ca-calendrier-css">
.pcc-tb-periode{margin:0 0 22px;text-align:center}
.pcc-tb-dates{display:flex;justify-content:center;align-items:center;gap:12px;flex-wrap:wrap;padding-bottom:5px}
body .pcc-tb-periode button.pcc-tb-date,body .pcc-tb-periode button.pcc-tb-date:hover,body .pcc-tb-periode button.pcc-tb-date:focus{display:inline-flex !important;align-items:center;justify-content:center;gap:10px;min-width:215px;margin:0 !important;padding:11px 20px 13px !important;background:#f8e6d6 !important;border:0 !important;border-radius:40px !important;color:#2b7565 !important;font:500 19px Fredoka,sans-serif !important;text-transform:none !important;letter-spacing:0 !important;box-shadow:none !important;transform:none !important;cursor:pointer}
body .pcc-tb-periode button.pcc-tb-date:hover,body .pcc-tb-periode button.pcc-tb-date:focus-visible,body .pcc-tb-periode button.pcc-tb-date[aria-expanded=true]{box-shadow:inset 0 0 0 2px #2b7565 !important;outline:none}
.pcc-tb-date small{font:400 13px Nunito,sans-serif;color:#586a63}
.pcc-tb-cal{box-sizing:border-box;max-width:320px;margin:14px auto 0;padding:14px;background:#fbf6e8;border-radius:22px;box-shadow:0 8px 24px rgba(30,43,41,.16)}
.pcc-tb-cal[hidden]{display:none}
.pcc-tb-cal-tete{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.pcc-tb-cal-tete div{display:flex}
.pcc-tb-cal-tete b{font:600 17px Fredoka,sans-serif;color:#0f6e63}
body .pcc-tb-cal button,body .pcc-tb-cal button:hover,body .pcc-tb-cal button:focus{min-width:0 !important;width:auto;margin:0 !important;padding:0 !important;background:transparent !important;border:0 !important;border-radius:40px !important;color:#2b7565 !important;box-shadow:none !important;transform:none !important;text-transform:none !important;letter-spacing:0 !important;line-height:1 !important;cursor:pointer}
body .pcc-tb-cal .pcc-tb-cal-tete button{width:30px !important;height:34px;font:600 20px Fredoka,sans-serif !important}
.pcc-tb-cal-grille{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));row-gap:3px}
.pcc-tb-cal-grille u{text-decoration:none;font:400 12px Nunito,sans-serif;color:#586a63;padding-bottom:4px}
body .pcc-tb-cal .pcc-tb-cal-grille button{height:36px;font:400 14px Fredoka,sans-serif !important}
body .pcc-tb-cal button:not(:disabled):hover,body .pcc-tb-cal button:not(:disabled):focus-visible{background:#dcf1ec !important}
body .pcc-tb-cal button.is-dans{background:#dcf1ec !important;border-radius:0 !important}
body .pcc-tb-cal button.is-borne,body .pcc-tb-cal button.is-borne:hover,body .pcc-tb-cal button.is-borne:focus{background:#c4be00 !important;color:#1e2b29 !important}
body .pcc-tb-cal button:disabled{opacity:.25;cursor:default}
.pcc-tb-cal p{margin:10px 0 0 !important;font:400 13px Nunito,sans-serif;color:#586a63}
@media (max-width:767px){
.pcc-tb-dates{flex-direction:column}
body .pcc-tb-periode button.pcc-tb-date{font-size:17px !important}
}
</style>';
}

/** Vue « Période » : deux pastilles « du » et « au », chacune ouvre le même petit calendrier. */
function pcc_ca_tb_choix_periode( $p, $action ) {
	$du  = $p['du'];
	$au  = $p['fin']->modify( '-1 day' );
	$ico = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>';
	$champ = function ( $cle, $d ) use ( $ico ) {
		return '<button type="button" class="pcc-tb-date" data-champ="' . $cle . '" aria-expanded="false">' . $ico
			. '<small>' . $cle . '</small><span>' . esc_html( wp_date( 'j M Y', $d->getTimestamp() ) ) . '</span></button>'
			. '<input type="hidden" name="pcc_' . $cle . '" value="' . esc_attr( $d->format( 'Y-m-d' ) ) . '">';
	};
	$js = <<<'JS'
<script>(function(){
var f=document.querySelector(".pcc-tb-periode");if(!f){return;}
var pan=f.querySelector(".pcc-tb-cal"),o="",y=0,m=0;
var M=["Janvier","Février","Mars","Avril","Mai","Juin","Juillet","Août","Septembre","Octobre","Novembre","Décembre"];
var C=["janv.","févr.","mars","avr.","mai","juin","juil.","août","sept.","oct.","nov.","déc."];
var MAX=f.dataset.max,MIN="2015-01-01";
function z(n){return(n<10?"0":"")+n;}
function iso(a,b,c){return a+"-"+z(b+1)+"-"+z(c);}
function inp(k){return f.querySelector('input[name="pcc_'+k+'"]');}
function ecrire(k,v){inp(k).value=v;var t=v.split("-");f.querySelector('[data-champ="'+k+'"] span').textContent=(+t[2])+" "+C[t[1]-1]+" "+t[0];}
function nav(n,s,nom,off){return '<button type="button" data-n="'+n+'" aria-label="'+nom+'"'+(off?" disabled":"")+'>'+s+'</button>';}
function dessiner(){
var du=inp("du").value,au=inp("au").value,k=y*12+m,kmax=(+MAX.slice(0,4))*12+(+MAX.slice(5,7))-1,kmin=2015*12;
var h='<div class="pcc-tb-cal-tete"><div>'+nav(-12,"«","Année précédente",k-12<kmin)+nav(-1,"‹","Mois précédent",k-1<kmin)+'</div><b>'+M[m]+" "+y+'</b><div>'+nav(1,"›","Mois suivant",k+1>kmax)+nav(12,"»","Année suivante",k+12>kmax)+'</div></div><div class="pcc-tb-cal-grille">';
["L","M","M","J","V","S","D"].forEach(function(x){h+="<u>"+x+"</u>";});
for(var v=(new Date(y,m,1).getDay()+6)%7;v>0;v--){h+="<i></i>";}
for(var j=1,n=new Date(y,m+1,0).getDate();j<=n;j++){
var d=iso(y,m,j),c=(d===du||d===au)?"is-borne":(d>du&&d<au?"is-dans":"");
h+='<button type="button" class="'+c+'" data-jour="'+d+'"'+(d>MAX||d<MIN?" disabled":"")+">"+j+"</button>";}
pan.innerHTML=h+'</div><p>'+(o==="du"?"Choisissez la date de début":"Choisissez la date de fin")+"</p>";}
function ouvrir(k){o=k;pan.hidden=!k;
f.querySelectorAll("[data-champ]").forEach(function(b){b.setAttribute("aria-expanded",b.dataset.champ===k?"true":"false");});
if(k){var t=inp(k).value.split("-");y=+t[0];m=t[1]-1;dessiner();}}
f.addEventListener("click",function(e){
var b=e.target.closest("button");if(!b){return;}
if(b.dataset.champ){ouvrir(o===b.dataset.champ?"":b.dataset.champ);}
else if(b.dataset.n){var k=y*12+m+(+b.dataset.n);y=Math.floor(k/12);m=k%12;dessiner();}
else if(b.dataset.jour){var d=b.dataset.jour;ecrire(o,d);
if(inp("du").value>inp("au").value){ecrire(o==="du"?"au":"du",d);}
ouvrir("");}});
document.addEventListener("click",function(e){if(o&&e.target.isConnected&&!f.contains(e.target)){ouvrir("");}});
document.addEventListener("keydown",function(e){if(e.key==="Escape"){ouvrir("");}});
})();</script>
JS;
	return '<form class="pcc-tb-periode" method="get" action="' . $action . '" data-max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"><input type="hidden" name="pcc_vue" value="per">'
		. '<div class="pcc-tb-dates">' . $champ( 'du', $du ) . $champ( 'au', $au )
		. '<button type="submit" class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal">Afficher</button></div>'
		. '<div class="pcc-tb-cal" hidden></div></form>' . $js;
}

/** Mois / Année / Période. Mois et année : une pastille avec flèches et grille de choix. */
function pcc_ca_tb_selecteur( $p ) {
	global $wp_locale;
	$url = function ( $args ) {
		return esc_url( pcc_ca_url( 'tableau-de-bord', $args ) );
	};
	$ca   = (int) wp_date( 'Y' );
	$cm   = (int) wp_date( 'n' );
	$a    = (int) $p['du']->format( 'Y' );
	$m    = (int) $p['du']->format( 'n' );
	if ( 'per' === $p['vue'] ) {
		$a = (int) $p['fin']->modify( '-1 day' )->format( 'Y' );
		$m = (int) $p['fin']->modify( '-1 day' )->format( 'n' );
	}
	$a = min( $a, $ca );
	$m = $a === $ca ? min( $m, $cm ) : $m;
	$lien_mois = function ( $annee, $mois ) use ( $url ) {
		return $url( array( 'pcc_vue' => 'mois', 'pcc_m' => sprintf( '%04d-%02d', $annee, $mois ) ) );
	};
	$lien_an = function ( $annee ) use ( $url ) {
		return $url( array( 'pcc_vue' => 'an', 'pcc_a' => $annee ) );
	};

	$vues = array(
		'mois' => array( 'Mois', $lien_mois( $a, $m ) ),
		'an'   => array( 'Année', $lien_an( $a ) ),
		'per'  => array( 'Période', $url( array( 'pcc_vue' => 'per' ) ) ),
	);
	$html = '<nav class="pcc-tb-vues" aria-label="Affichage">';
	foreach ( $vues as $cle => $v ) {
		$html .= '<a class="pcc-ca-btn pcc-ca-btn--petit pcc-ca-btn--principal' . ( $cle === $p['vue'] ? ' pcc-tb-actif' : '' ) . '" href="' . $v[1] . '"' . ( $cle === $p['vue'] ? ' aria-current="true"' : '' ) . '>' . $v[0] . '</a>';
	}
	$html .= '</nav>';

	if ( 'per' === $p['vue'] ) {
		return $html . pcc_ca_tb_choix_periode( $p, $url( array() ) );
	}

	$an     = 'an' === $p['vue'];
	$min    = min( pcc_ca_tb_premiere_annee(), $a );
	$annees = range( $ca, $min );
	$nom_mois = function ( $n ) use ( $wp_locale ) {
		$t = $wp_locale->get_month( $n );
		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $t, 0, 1 ) ) . mb_substr( $t, 1 ) : ucfirst( $t );
	};

	if ( $an ) {
		$prec  = $a > $min ? $lien_an( $a - 1 ) : '';
		$suiv  = $a < $ca ? $lien_an( $a + 1 ) : '';
		$titre = (string) $a;
		$pan   = '<div class="pcc-tb-grille">';
		foreach ( $annees as $y ) {
			$pan .= '<a class="pcc-tb-opt' . ( $y === $a ? ' is-on' : '' ) . '" href="' . $lien_an( $y ) . '">' . $y . '</a>';
		}
		$pan   .= '</div>';
		$retour = $a !== $ca ? '<a href="' . $lien_an( $ca ) . '">Revenir à cette année</a>' : '';
	} else {
		$prec  = ( $a > $min || $m > 1 ) ? ( $m > 1 ? $lien_mois( $a, $m - 1 ) : $lien_mois( $a - 1, 12 ) ) : '';
		$suiv  = ( $a < $ca || $m < $cm ) ? ( $m < 12 ? $lien_mois( $a, $m + 1 ) : $lien_mois( $a + 1, 1 ) ) : '';
		$titre = $nom_mois( $m ) . ' ' . $a;
		$pan   = '';
		foreach ( $annees as $y ) {
			$pan .= '<div class="pcc-tb-annee" data-annee="' . $y . '"' . ( $y === $a ? '' : ' hidden' ) . '><div class="pcc-tb-an">'
				. '<button type="button" data-pas="-1" aria-label="Année précédente"' . ( $y <= $min ? ' disabled' : '' ) . '>‹</button><b>' . $y . '</b>'
				. '<button type="button" data-pas="1" aria-label="Année suivante"' . ( $y >= $ca ? ' disabled' : '' ) . '>›</button></div><div class="pcc-tb-grille">';
			for ( $i = 1; $i <= 12; $i++ ) {
				$pan .= ( $y === $ca && $i > $cm )
					? '<span class="pcc-tb-opt is-non">' . esc_html( $nom_mois( $i ) ) . '</span>'
					: '<a class="pcc-tb-opt' . ( $y === $a && $i === $m ? ' is-on' : '' ) . '" href="' . $lien_mois( $y, $i ) . '">' . esc_html( $nom_mois( $i ) ) . '</a>';
			}
			$pan .= '</div></div>';
		}
		$retour = ( $a !== $ca || $m !== $cm ) ? '<a href="' . $lien_mois( $ca, $cm ) . '">Revenir à ce mois-ci</a>' : '';
	}

	$fleche = function ( $lien, $signe, $nom ) {
		return $lien
			? '<a class="pcc-tb-fleche" href="' . $lien . '" aria-label="' . $nom . '">' . $signe . '</a>'
			: '<span class="pcc-tb-fleche is-off" aria-hidden="true">' . $signe . '</span>';
	};
	$html .= '<div class="pcc-tb-nav"><div class="pcc-tb-pastille">' . $fleche( $prec, '‹', 'Précédent' )
		. '<details class="pcc-tb-menu"><summary>' . esc_html( $titre ) . '<i aria-hidden="true"></i></summary><div class="pcc-tb-panneau">' . $pan . '</div></details>'
		. $fleche( $suiv, '›', 'Suivant' ) . '</div>'
		. ( $retour ? '<p class="pcc-tb-retour">' . $retour . '</p>' : '' ) . '</div>'
		. '<script>(function(){var n=document.querySelector(".pcc-tb-nav");if(!n){return;}var d=n.querySelector("details");'
		. 'n.addEventListener("click",function(e){var b=e.target.closest("[data-pas]");if(!b||b.disabled){return;}var c=b.closest("[data-annee]");var s=n.querySelector("[data-annee=\'"+(+c.dataset.annee+ +b.dataset.pas)+"\']");if(s){c.hidden=true;s.hidden=false;}});'
		. 'document.addEventListener("click",function(e){if(d.open&&!n.contains(e.target)&&!e.target.closest("[data-pas]")){d.open=false;}});'
		. 'document.addEventListener("keydown",function(e){if(e.key==="Escape"){d.open=false;}});})();</script>';
	return $html;
}

/**
 * Changer de vue, de mois ou de période sans recharger la page : on va chercher la page demandée
 * et on ne remplace que le tableau de bord. Au moindre souci, on suit le lien normalement.
 */
function pcc_ca_tb_sans_rechargement() {
	return <<<'JS'
<script>(function(){
var z=document.getElementById("pcc-tb");if(!z||!window.fetch||!window.DOMParser||!history.pushState){return;}
var n=0;
function relancer(){[].forEach.call(z.querySelectorAll("script"),function(v){var s=document.createElement("script");s.textContent=v.textContent;v.parentNode.replaceChild(s,v);});}
function aller(url,memoriser){var moi=++n;z.setAttribute("aria-busy","true");
fetch(url,{credentials:"same-origin"}).then(function(r){if(!r.ok){throw 0;}return r.text();}).then(function(t){
if(moi!==n){return;}
var nv=new DOMParser().parseFromString(t,"text/html").getElementById("pcc-tb");if(!nv){throw 0;}
z.innerHTML=nv.innerHTML;relancer();z.removeAttribute("aria-busy");
if(memoriser){history.pushState({pccTb:1},"",url);}
}).catch(function(){if(moi===n){window.location.href=url;}});}
z.addEventListener("click",function(e){
var a=e.target.closest(".pcc-tb-vues a,.pcc-tb-nav a");
if(!a||e.button||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey){return;}
e.preventDefault();aller(a.href,true);});
z.addEventListener("submit",function(e){
var f=e.target;if(!f.classList.contains("pcc-tb-periode")){return;}
e.preventDefault();var u=new URL(f.getAttribute("action"),window.location.href);
new FormData(f).forEach(function(v,k){u.searchParams.set(k,v);});aller(u.href,true);});
window.addEventListener("popstate",function(){aller(window.location.href,false);});
})();</script>
JS;
}

add_shortcode( 'pcc_admin_tableau', function () {
	if ( ! pcc_ca_peut() ) {
		return '';
	}
	$p = pcc_ca_tb_periode();
	return pcc_ca_css() . pcc_ca_cal_css() . '<div id="pcc-tb">' . pcc_ca_tb_selecteur( $p ) . pcc_ca_tb_ventes( $p ) . pcc_ca_tb_visites( $p ) . '</div>' . pcc_ca_tb_sans_rechargement() . '<style>
.pcc-tb-vues,.pcc-tb-choix{display:flex;justify-content:center;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 20px;padding-bottom:5px}
body .pcc-tb-vues .pcc-ca-btn.pcc-tb-actif{background:#23b2a0 !important;color:#fff !important}
.pcc-tb-deux{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 22px}
.pcc-tb-nav{margin:0 0 22px;text-align:center}
.pcc-tb-pastille{position:relative;display:flex;align-items:center;gap:12px;width:fit-content;max-width:100%;box-sizing:border-box;margin:0 auto;padding:8px 10px 12px;background:#f8e6d6;border-radius:40px}
body .pcc-tb-pastille .pcc-tb-fleche{display:flex;align-items:center;justify-content:center;flex:none;width:40px;height:38px;box-sizing:border-box;border-radius:50%;background:#fbf6e8;color:#1e2b29 !important;box-shadow:0 5px 0 #2b7565;font:600 24px/1 Fredoka,sans-serif;text-decoration:none !important;transition:transform .15s ease,background-color .15s ease,color .15s ease}
body .pcc-tb-pastille a.pcc-tb-fleche:hover,body .pcc-tb-pastille a.pcc-tb-fleche:focus-visible{background:#23b2a0;color:#fff !important;transform:translateY(-3px)}
body .pcc-tb-pastille .pcc-tb-fleche.is-off{opacity:.35}
.pcc-tb-menu{margin:0}
.pcc-tb-menu summary{display:flex;align-items:center;justify-content:center;gap:10px;min-width:190px;padding:3px 6px 0;list-style:none;cursor:pointer;font:600 22px Fredoka,sans-serif;color:#2b7565}
.pcc-tb-menu summary::-webkit-details-marker{display:none}
.pcc-tb-menu summary i{width:7px;height:7px;margin-top:-4px;border-right:3px solid #2b7565;border-bottom:3px solid #2b7565;transform:rotate(45deg)}
.pcc-tb-menu[open] summary i{margin-top:4px;transform:rotate(-135deg)}
.pcc-tb-panneau{position:absolute;z-index:30;left:50%;top:calc(100% + 10px);transform:translateX(-50%);width:330px;max-width:calc(100vw - 40px);box-sizing:border-box;padding:12px;background:#fbf6e8;border:1px solid #cdd8d3;border-radius:22px;box-shadow:0 8px 24px rgba(30,43,41,.16)}
.pcc-tb-annee[hidden]{display:none}
.pcc-tb-an{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
.pcc-tb-an b{font:600 19px Fredoka,sans-serif;color:#0f6e63}
body .pcc-tb-an button,body .pcc-tb-an button:hover,body .pcc-tb-an button:focus{padding:4px 14px !important;margin:0 !important;background:transparent !important;border:0 !important;border-radius:40px !important;box-shadow:none !important;color:#2b7565 !important;font:600 22px Fredoka,sans-serif !important;cursor:pointer}
body .pcc-tb-an button:not(:disabled):hover{background:#dcf1ec !important}
body .pcc-tb-an button:disabled{opacity:.3;cursor:default}
.pcc-tb-grille{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
body .pcc-tb-grille .pcc-tb-opt{display:block;padding:9px 2px;border-radius:40px;text-align:center;font:500 15px Fredoka,sans-serif;color:#2b7565 !important;text-decoration:none !important}
body .pcc-tb-grille a.pcc-tb-opt:hover{background:#dcf1ec}
body .pcc-tb-grille a.pcc-tb-opt.is-on{background:#c4be00;color:#1e2b29 !important}
.pcc-tb-grille .pcc-tb-opt.is-non{opacity:.3}
.pcc-tb-retour{margin:12px 0 0 !important;font:600 14px Nunito,sans-serif}
body .pcc-tb-retour a{color:#f8e6d6 !important;text-decoration:underline !important;text-underline-offset:3px;transition:color .15s ease}
body .pcc-tb-retour a:hover,body .pcc-tb-retour a:focus-visible{color:#fff !important}
#pcc-tb{transition:opacity .15s ease}
#pcc-tb[aria-busy=true]{opacity:.55;pointer-events:none}
#pcc-tb>.pcc-ca-carte:last-of-type{margin-bottom:0}
.pcc-tb-cases{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.pcc-tb-case{background:#fbf6e8;border-radius:20px;padding:16px 18px;font-family:Nunito,sans-serif}
.pcc-tb-case span{display:block;font-size:14px;color:#586a63}
.pcc-tb-case b{display:block;font:600 30px/1.3 Fredoka,sans-serif;color:#2b7565}
.pcc-tb-case i{display:block;font-style:normal;font-size:13px}
.pcc-tb-haut{color:#0f6e63}.pcc-tb-bas{color:#b23a36}
.pcc-tb-total{margin:14px 0 0;font:400 14px Nunito,sans-serif;color:#586a63}
body .pcc-tb-total a{color:#2b7565 !important;font-weight:700;text-decoration:underline !important;text-underline-offset:3px;margin-left:6px}
.pcc-tb-vide{margin:0;font:400 16px Nunito,sans-serif;color:#586a63}
.pcc-tb-barres{display:flex;align-items:flex-end;gap:8px;height:230px}
.pcc-tb-col{flex:1;min-width:0;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;outline:none}
.pcc-tb-col em{font:700 13px Nunito,sans-serif;font-style:normal;color:#2b7565;margin-bottom:4px;white-space:nowrap}
.pcc-tb-col i{display:block;width:100%;background:#23b2a0;border-radius:10px 10px 0 0;transition:background-color .15s ease}
.pcc-tb-col:hover i,.pcc-tb-col:focus i{background:#2b7565}
.pcc-tb-col u{text-decoration:none;font:400 12px Nunito,sans-serif;color:#586a63;margin-top:6px;white-space:nowrap}
.pcc-tb-serre .pcc-tb-col em{visibility:hidden}
.pcc-tb-serre .pcc-tb-col:hover em,.pcc-tb-serre .pcc-tb-col:focus em{visibility:visible}
.pcc-tb-ligne{display:flex;justify-content:space-between;gap:12px;margin-top:14px;font:400 15px Nunito,sans-serif;color:#1e2b29}
.pcc-tb-ligne:first-of-type{margin-top:0}
.pcc-tb-jauge{height:8px;margin-top:5px;background:#fbf6e8;border-radius:8px;overflow:hidden}
.pcc-tb-jauge i{display:block;height:100%;background:#23b2a0;border-radius:8px}
@media (max-width:767px){
.pcc-tb-cases,.pcc-tb-deux{grid-template-columns:minmax(0,1fr)}
.pcc-tb-pastille{gap:6px}
.pcc-tb-menu summary{min-width:0;font-size:19px}
.pcc-tb-barres{gap:4px}
.pcc-tb-col em{visibility:hidden}
.pcc-tb-col:hover em,.pcc-tb-col:focus em{visibility:visible}
.pcc-tb-col u{font-size:10px}
.pcc-tb-serre .pcc-tb-col u{writing-mode:vertical-rl}
}
</style>';
} );

/** La page « Tableau de bord » est créée toute seule, en copiant la page « Produits ». */
add_action( 'admin_init', function () {
	if ( pcc_ca_peut() ) {
		pcc_ca_art_creer_page( 'tableau-de-bord', 'Tableau de bord', 'produits', 'pcc_admin_produits', 'pcc_admin_tableau' );
	}
} );
