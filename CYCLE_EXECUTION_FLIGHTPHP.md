# Cycle d'execution de l'application FlightPHP

Ce guide resume comment une requete traverse PaperFlow, ou trouver chaque etape
et comment organiser le code d'une nouvelle fonctionnalite.

## Schema general

```mermaid
flowchart TD
    A[Navigateur : requete HTTP] --> B[public/index.php]
    B --> C[app/bootstrap.php : configuration, session, DB]
    C --> D[app/routes.php : choix de la route]
    D --> E{Middleware ?}
    E -- Non ou autorise --> F[Controleur]
    E -- Refuse --> X[Redirection ou reponse 403]
    F --> G[Lire la requete et valider les donnees]
    G --> H{Logique metier complexe ?}
    H -- Oui --> I[Service]
    H -- Non --> J[Repository ou acces DB simple]
    I --> J
    J --> K[(Base de donnees)]
    K --> L[Controleur : choisir la reponse]
    L --> M[Vue HTML, JSON ou redirection]
    M --> N[Navigateur]
```

Le service est une couche utile, mais FlightPHP ne l'impose pas. L'important est
de garder chaque responsabilite a sa place et d'eviter de laisser une logique
metier importante ou des requetes SQL se multiplier dans les controleurs.

## Demarrage de l'application

```mermaid
sequenceDiagram
    participant Serveur as Serveur PHP
    participant Index as public/index.php
    participant Bootstrap as app/bootstrap.php
    participant Routes as app/routes.php
    participant Flight

    Serveur->>Index: Requete HTTP
    Index->>Index: Charge Composer
    Index->>Bootstrap: Charge le bootstrap
    Bootstrap->>Bootstrap: Charge la configuration et demarre la session
    Bootstrap->>Bootstrap: Configure la connexion PDO
    Bootstrap->>Routes: Enregistre les routes
    Index->>Flight: Flight::start()
    Flight->>Routes: Cherche une route correspondante
```

Dans le projet, le point d'entree est [public/index.php](public/index.php).
Le bootstrap configure notamment la session et PDO dans [app/bootstrap.php](app/bootstrap.php).
Les routes HTTP sont declarees dans [app/routes.php](app/routes.php).

## Une requete en detail

```mermaid
sequenceDiagram
    actor Client as Navigateur
    participant Router as Route FlightPHP
    participant Auth as Middleware Authorization
    participant Controller as Controleur
    participant Service as Service metier
    participant Repository as Repository
    participant DB as Base de donnees

    Client->>Router: POST /login
    Router->>Auth: Verifier l'acces si middleware configure
    Auth-->>Router: Autoriser ou interrompre
    Router->>Controller: AuthController::postLogin()
    Controller->>Controller: Lire les champs et verifier le CSRF
    Controller->>Service: authenticate(email, mot de passe)
    Service->>Repository: findByEmail(email)
    Repository->>DB: SELECT utilisateur
    DB-->>Repository: Resultat
    Repository-->>Service: Utilisateur ou null
    Service->>Service: Verifier le mot de passe
    Service-->>Controller: Utilisateur authentifie ou null
    Controller-->>Client: Redirection ou formulaire avec erreur
```

## Exemple present : connexion

La route `POST /login` appelle `AuthController::postLogin()`. Le controleur
verifie le jeton CSRF, lit les champs du formulaire et delegue l'authentification
a `UserService`. Le service utilise `UserRepository` pour chercher l'utilisateur
et verifier son mot de passe. Le controleur met ensuite la session a jour et
redirige le navigateur, ou reaffiche le formulaire en cas d'erreur.

Fichiers concernes :

- [app/routes.php](app/routes.php) : association de `POST /login` au controleur.
- [app/controllers/AuthController.php](app/controllers/AuthController.php) : orchestration de la connexion.
- [app/services/UserService.php](app/services/UserService.php) : authentification et logique utilisateur.
- [app/repositories/UserRepository.php](app/repositories/UserRepository.php) : requetes SQL sur les utilisateurs.

## Organisation actuelle des clients et produits

Les controleurs clients et produits effectuent actuellement eux-memes la
validation et les requetes PDO. Ils n'utilisent pas encore de service ni de
repository dedie :

- [app/controllers/CustomerController.php](app/controllers/CustomerController.php)
- [app/controllers/ProductController.php](app/controllers/ProductController.php)

C'est donc normal que le schema general ne corresponde pas encore exactement
a toutes les fonctionnalites existantes. Pour une nouvelle fonctionnalite,
tu peux commencer avec le meme style si le besoin est simple, puis extraire la
logique metier et l'acces aux donnees en services/repositories si cela devient
necessaire.

## Ordre pratique pour coder une fonctionnalite

1. **Definir l'URL et la methode HTTP** : par exemple `GET /products.html` ou
   `POST /products`.
2. **Ajouter la route** dans `app/routes.php`, avec le middleware requis si la
   page doit etre protegee.
3. **Creer ou completer l'action du controleur** : lire les donnees, verifier
   les entrees et orchestrer l'action.
4. **Ajouter un service** si une regle metier doit etre reutilisee ou merite
   d'etre isolee.
5. **Ajouter un repository** pour regrouper les requetes SQL relatives a une
   entite, en particulier si plusieurs actions les utilisent.
6. **Choisir la reponse** : `Flight::render()` pour une vue, `Flight::json()`
   pour une reponse JSON ou `Flight::redirect()` apres une action de formulaire.
7. **Tester le parcours complet** : acces autorise/refuse, donnees valides et
   invalides, puis resultat affiche.

### Regle simple des responsabilites

| Couche | Responsabilite |
| --- | --- |
| Route | Relier une URL et une methode HTTP a une action |
| Middleware | Autoriser ou refuser l'acces avant l'action |
| Controleur | Lire la requete, coordonner les couches et retourner la reponse |
| Service | Appliquer les regles metier |
| Repository | Lire/ecrire les donnees via SQL |
| Vue | Afficher les donnees au navigateur |
