Après l'activation, Complianz ouvre son assistant.
Si ce n'est pas le cas : menu de gauche « Complianz » > « Assistant ».
Voici quoi répondre à chaque étape.

ÉTAPE 1 : GÉNÉRAL

Visiteurs

- Région : « Union européenne (RGPD) », et seulement elle.
- « Proposez-vous des produits/services à des personnes de moins de 16 ans ? » : Non.

Documents

- Politique de cookies : « Générée par Complianz ».
- Politique de confidentialité : « Lien vers une page existante » > choisir la page Politique de confidentialité.
- Mentions légales : « Lien vers une page existante » > choisir la page Mentions légales, si l'option est proposée.

Infos du site

- Raison sociale, adresse, email et téléphone : reprendre exactement les infos des mentions légales.

ÉTAPE 2 : CONSENTEMENT

Scan des cookies

- Cliquer sur « Relancer le scan ». Il doit trouver les cookies WooCommerce (woocommerce*cart_hash, wp_woocommerce_session*\*...).
- Ces cookies sont fonctionnels, donc exemptés de consentement : panier et session.
- Si des sbjs\_\* apparaissent encore, c'est que le suivi de l'origine des commandes est toujours actif. Repasser par WooCommerce > Réglages > Avancé > Fonctionnalités pour le décocher.

Statistiques

- Si le client n'a aucun outil de stats (aucun vu sur le site) : répondre « Non ».
- S'il utilise Google Analytics : choisir « Oui, Google Analytics » et laisser Complianz bloquer le script tant que le visiteur n'a pas accepté.

Services

- Cocher uniquement ce qui existe vraiment sur le site : polices Google, vidéos YouTube intégrées, Google Maps, pixel Facebook, outil de newsletter...
- Dans le doute, répondre Non. Le scan reprendra ce qui manque.

Plugins

- Complianz détecte WooCommerce et les autres plugins tout seul. Valider simplement.

ÉTAPE 3 : DOCUMENTS

- Cliquer sur « Créer » pour la Politique de cookies.
- Complianz crée la page /politique-de-cookies/ et la tient à jour après chaque scan.

ÉTAPE 4 : TERMINER

- Cliquer sur « Activer la bannière de cookies ».

RÉGLAGES DU BANDEAU (CONFORMITÉ CNIL)
Complianz > « Bannière de consentement » :

- Type de consentement : Opt-in (rien n'est déposé avant le choix du visiteur)
- Boutons : Accepter, Refuser, Voir les préférences
- Style des boutons Accepter / Refuser : identique (même taille, même couleur, même niveau)
- Croix pour fermer : si elle existe, elle doit valoir « Refuser »
- Durée du consentement : 6 mois (recommandation CNIL)
- Bouton « Gérer le consentement » : activé (petit onglet en bas de page pour changer d'avis)
- Texte : « Nous utilisons des cookies pour faire fonctionner le site et, avec votre accord, pour mesurer l'audience. Vous pouvez accepter, refuser ou personnaliser vos choix. »

VÉRIFIER QUE ÇA MARCHE

1. Ouvrir le site en navigation privée.
2. Ouvrir les outils de développement (F12) > onglet « Application » > « Cookies ».
   Avant tout clic, il ne doit y avoir que des cookies fonctionnels, sans sbjs\_\* ni \_ga.
3. Cliquer sur Refuser et recharger la page : toujours rien de plus.
4. Vérifier que la vérification d'âge (Age Gate) et le bandeau cookies ne se superposent pas mal.
   Normalement, Age Gate s'affiche en premier, puis le bandeau.

LIENS DU FOOTER : VERSION FINALE

Le footer doit contenir :
Mentions légales - CGV - Politique de confidentialité - Politique de cookies - Gérer mes cookies - Contact

Le lien « Gérer mes cookies » rouvre le bandeau.
Pour l'ajouter : mettre le shortcode [cmplz-manage-consent] dans un bloc « Shortcode » du footer.

Le premier paragraphe de l'audit est couvert : pages légales, médiateur, cookies et vérification d'âge.
