# Le Paresseux Chanvrier

Refonte d'une boutique en ligne de CBD artisanal (WordPress, WooCommerce, Elementor),
réalisée par Nicolas et Xavier pendant leur stage.

Site en ligne : https://leparesseuxchanvrier.fr

## Le point de départ

Constat présenté au client au début du stage :

- des pages légales manquantes (mentions légales, CGV, confidentialité) ;
- des textes à réécrire, pour parler du produit sans lui prêter de vertus médicales ;
- des pages à réorganiser (accueil, boutique, fiche produit, contact).

## Avant / après

« Avant » : copie locale du 5 novembre 2026. Nous avons travaillé les premiers jours sur cette copie,
certains éléments (les filtres de la boutique par exemple) étaient donc déjà commencés.
« Après » : site en ligne au 22 décembre 2026.

### Accueil

Nouvelle accroche, mascotte, cartes d'engagement, carrousels des produits et des articles, avertissement 18+ et pied de page avec les informations légales.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-accueil.jpg" width="400"> | <img src="docs/avant-apres/apres-accueil.jpg" width="400"> |

### Boutique

Cartes horizontales avec description, arômes et choix du poids.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-boutique.jpg" width="400"> | <img src="docs/avant-apres/apres-boutique.jpg" width="400"> |

### Histoire

Récit présenté par grandes étapes.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-histoire.jpg" width="400"> | <img src="docs/avant-apres/apres-histoire.jpg" width="400"> |

### Contact

Page contact retravaillée.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-contact.jpg" width="400"> | <img src="docs/avant-apres/apres-contact.jpg" width="400"> |

### Blog

Présentation des articles revue.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-blog.jpg" width="400"> | <img src="docs/avant-apres/apres-blog.jpg" width="400"> |

### Panier

Panier harmonisé avec la nouvelle charte.

| Avant | Après |
|---|---|
| <img src="docs/avant-apres/avant-panier.jpg" width="400"> | <img src="docs/avant-apres/apres-panier.jpg" width="400"> |

## Connexion et inscription

Une seule page, deux écrans. L'inscription demande la date de naissance (vente réservée aux majeurs) et l'acceptation des CGV.

| Connexion | Inscription |
|---|---|
| <img src="docs/connexion/connexion.png" width="400"> | <img src="docs/connexion/inscription.png" width="400"> |

| Connexion (mobile) | Inscription (mobile) |
|---|---|
| <img src="docs/connexion/mobile-connexion.png" width="240"> | <img src="docs/connexion/mobile-inscription.png" width="240"> |

## Le coin admin

Une extension WordPress écrite pour le projet (`plugins/pcc-coin-admin/`) : le gérant suit et administre sa boutique
depuis le site, sans passer par l'administration WordPress. Les pages sont réservées aux gestionnaires et exclues des moteurs de recherche.

- **À faire** : demandes de rétractation, remboursements, commandes à préparer, stocks bas, brouillons.
- **Tableau de bord** : chiffre d'affaires, commandes, panier moyen, meilleures ventes et visites, par période.
- **Produits** et **Articles** : créer, modifier, publier, mettre à la corbeille.
- **Commandes** : recherche, filtres par statut et suivi de chaque commande.

Captures du site en ligne au 23 décembre 2026, avant les premières commandes : les listes de commandes et les ventes sont donc vides.

| À faire | Tableau de bord |
|---|---|
| <img src="docs/coin-admin/a-faire.png" width="400"> | <img src="docs/coin-admin/tableau-de-bord.png" width="400"> |

| Produits | Fiche produit (ajout et modification) |
|---|---|
| <img src="docs/coin-admin/produits.png" width="400"> | <img src="docs/coin-admin/ajouter-un-produit.png" width="400"> |

| Articles | Commandes |
|---|---|
| <img src="docs/coin-admin/articles.png" width="400"> | <img src="docs/coin-admin/commandes.png" width="400"> |

### Sur mobile

Les onglets deviennent un menu déroulant.

| À faire | Produits |
|---|---|
| <img src="docs/coin-admin/mobile-a-faire.png" width="240"> | <img src="docs/coin-admin/mobile-produits.png" width="240"> |

## Le guide remis au client

Extrait du guide écrit pour le commerçant : [Le guide du coin admin (PDF)](docs/guide/Guide-coin-admin.pdf).

## Contenu du dépôt

| Dossier | Contenu |
|---|---|
| `themes/paresseux-chanvrier-child/` | Thème enfant : cartes de la boutique et fiche produit |
| `plugins/pcc-coin-admin/` | Extension pour les gestionnaires : à faire, tableau de bord, produits, articles, commandes |
| `snippets/` | Extraits de code : annulation de commande (rétractation), prix au gramme, sécurité |
| `docs/maquettes/` | Quelques maquettes de travail |
| `docs/avant-apres/` | Captures complètes |
| `docs/coin-admin/` | Captures du coin admin |
| `docs/guide/` | Extrait du guide remis au client |
| `docs/connexion/` | Captures de la connexion et de l'inscription |

Le dépôt ne contient ni base de données, ni sauvegardes, ni extensions payantes.

## Maquettes

### Proposition « luxe » (non retenue)

À la demande du client au début du projet, nous avons proposé une version haut de gamme, sombre et dorée.
Le site final est parti sur une direction claire, autour de la mascotte.

| Journal | Boutique |
|---|---|
| <img src="docs/maquettes/maquette-blog-split.png" width="400"> | <img src="docs/maquettes/maquette-boutique-clair-B-passe-partout.png" width="400"> |

### Piste pour la direction retenue : l'accueil

<img src="docs/maquettes/accueil-v2-pagecomplete.png" width="500">
