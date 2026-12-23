<?php
// Affiche le prix au gramme sur la ligne du total : « Total : 69,00 € (soit 6,90 €/g) ».
// Calculé à partir du prix et du nom du format (2g, 5g, 10g…) : rien à saisir.

add_action( 'wp_footer', function () {
	?>
	<style>
		.pcc-unit { font-size: 12px; font-weight: 400; opacity: .75; white-space: nowrap; }
	</style>
	<script>
	( function () {
		// Après un clic sur un format (le thème a déjà mis le total à jour).
		document.addEventListener( 'click', function ( event ) {
			const bouton = event.target.closest( '.pcc-option' );
			if ( ! bouton || bouton.disabled ) {
				return;
			}
			const carte = bouton.closest( '.pcc-achat' );
			const total = carte && carte.querySelector( '.pcc-total' );
			if ( ! total ) {
				return;
			}

			let texte = total.querySelector( '.pcc-unit' );
			if ( ! texte ) {
				texte = document.createElement( 'span' );
				texte.className = 'pcc-unit';
				total.append( ' ', texte );
			}

			// « 2g » donne 2. Un format sans poids en grammes n'affiche rien.
			const format = bouton.textContent.trim().match( /^(\d+(?:[.,]\d+)?)\s*g$/i );
			const poids = format ? parseFloat( format[1].replace( ',', '.' ) ) : 0;
			const prix = parseFloat( bouton.dataset.amount );

			texte.textContent = poids > 0 && prix > 0
				? '(soit ' + ( prix / poids ).toLocaleString( 'fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) + ' €/g)'
				: '';
		} );
	} )();
	</script>
	<?php
}, 99 );
