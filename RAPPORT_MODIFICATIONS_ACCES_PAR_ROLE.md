# Compte rendu : écrans et accès par rôle

Date : 10 décembre 2026

## Objectif

Adapter l'écran affiché après connexion aux responsabilités de chaque profil :

- **Employé (`utilisateur`)** : saisir une commande.
- **Gestionnaire** : gérer les produits et les commandes.
- **Administrateur** : accéder à tous les modules depuis l'accueil.

## Modifications effectuées

### Redirection après connexion

Dans `app/controllers/AuthController.php`, l'ancienne redirection envoyait tous
les comptes non administrateurs vers la liste des commandes. Elle est remplacée
par une destination déterminée par le rôle :

```php
private static function homePathForRole($role) {
  if (in_array($role, ['administrateur', 'admin'], true)) {
    return '/';
  }

  if ($role === 'gestionnaire') {
    return '/products.html';
  }

  return '/order-form.html';
}
```

Le même choix est appliqué si un utilisateur connecté ouvre `/` ou
`/dashboard.html`. L'accueil avec les menus est réservé à l'administrateur.

### Permissions des routes

Dans `app/routes.php`, les routes des employés et des clients sont réservées à
l'administrateur. Produits, liste/détails des commandes et suppression d'une
commande sont réservés au gestionnaire et aux rôles supérieurs.

La création d'une commande reste accessible à tout utilisateur connecté, afin
que l'employé puisse saisir une commande :

```php
Flight::route('GET /order-form.html', ['OrderController', 'form'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('POST /orders', ['OrderController', 'save'])
    ->addMiddleware(Authorization::authenticated());
Flight::route('GET /order-list.html', ['OrderController', 'index'])
    ->addMiddleware(Authorization::minimumRole('gestionnaire'));
```

Les pages ajoutées automatiquement depuis les vues sont également protégées
par le rôle administrateur, sauf lorsqu'une route explicite leur donne un autre
niveau d'accès.

### Restriction des modifications de commande

Dans `app/controllers/OrderController.php`, un employé ne peut pas ouvrir le
formulaire en mode modification (`?edit=...`) ni envoyer une commande contenant
un identifiant à modifier. Après une création, il retourne au formulaire de
saisie avec un message de confirmation ; le gestionnaire retourne à la liste
des commandes.

Le formulaire `app/views/auth/order-form.html` masque à l'employé les liens vers
la liste des commandes, affiche une confirmation après création et propose la
déconnexion. Le gestionnaire conserve l'accès rapide aux produits et à la liste
des commandes.

### Résolution du conflit de la liste des commandes

Les marqueurs de conflit Git dans `app/routes.php` et
`app/views/auth/order-list.html` ont été résolus. La liste conserve le tri des
colonnes et les actions explicites de détail, modification et suppression.
L'administrateur peut revenir à l'accueil ; le gestionnaire peut passer aux
produits.

## Pourquoi cette approche

La destination par rôle réutilise les écrans métier déjà présents : il n'est pas
nécessaire de créer trois tableaux de bord presque identiques. Les middlewares
protègent les routes côté serveur : masquer un lien dans une vue ne suffirait
pas, car une personne pourrait saisir directement l'URL.

La création de commande est distincte de sa consultation et de sa modification.
Cela permet à l'employé de faire son travail sans lui donner accès à la gestion
complète des commandes.

## Autre solution possible

Créer un tableau de bord séparé pour chaque rôle, avec une page dédiée contenant
ses raccourcis. Cette solution permettrait de présenter plusieurs fonctionnalités
sur l'écran d'accueil, mais ajouterait des vues et de la navigation à maintenir.
Elle n'a pas été retenue ici, car la demande est d'ouvrir directement la
fonctionnalité principale de l'employé et du gestionnaire.

## Vérifications

- Tests HTTP des redirections et permissions pour Employé, Gestionnaire et
  Administrateur.
- Test de création d'une commande avec un compte Employé, incluant la
  confirmation affichée après l'enregistrement.
- Vérification de la syntaxe de tous les fichiers PHP.
- Suppression des comptes et commandes temporaires utilisés pour ces tests.

## Fichiers concernés

- `app/controllers/AuthController.php`
- `app/controllers/OrderController.php`
- `app/routes.php`
- `app/views/auth/order-form.html`
- `app/views/auth/order-list.html`
