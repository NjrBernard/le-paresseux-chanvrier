<?php
// Texte public pour les visiteurs ; rappel en rouge en plus pour les gestionnaires.
// Usage : [pcc_a_completer quoi="moyens de paiement"]Texte public.[/pcc_a_completer]
add_shortcode( 'pcc_a_completer', function ( $atts, $texte = '' ) {
	$atts   = shortcode_atts( array( 'quoi' => '' ), $atts );
	$public = do_shortcode( (string) $texte );

	if ( $atts['quoi'] && current_user_can( 'manage_woocommerce' ) ) {
		$public .= ' <mark style="background:#fde2e1;color:#b3261e;">🔴 À compléter : ' . esc_html( $atts['quoi'] ) . '</mark>';
	}
	return $public;
} );
