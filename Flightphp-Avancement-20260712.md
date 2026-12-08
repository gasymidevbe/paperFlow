# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) |Maria583-an |
| ETU 1 (numéro étudiant du membre 1) | 4056 |
| Membre 2 (nom, prénom) | gasymidevbe |
| ETU 2 (numéro étudiant du membre 2) | 4387 |
| Contexte choisi (gargote, papeterie, autre) | papeterie |
| Nom du projet | Paperflow |
| Adresse du dépôt Git |https://github.com/gasymidevbe/paperFlow|

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | À faire | 07-12-2026 |
| 2 | Environnement installé | À faire | 07-12-2026 |
| 3 | Premier « Hello » avec Flight | À faire | 07-12-2026 |
| 4 | Cahier des charges lu et note de recherche commencée | À faire | 08-12-2026 |
| 5 | Modèle de données et base SQLite | À faire | 08-12-2026 |
| 6 | Première entité de bout en bout (clients) | À faire | 09-12-2026 |
| 7 | Authentification et rôles | À faire | 10-12-2026 |
| 8 | Maquettes et retours visuels | À faire | 12-12-2026 |
| 9 | Jalon de fin de séance | À faire | 10-12-2026 |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [x] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :**
contexte : 4056

dépôt Git : 4387

gitignore : 4387

règles de travail : 4056

**Difficultés rencontrées :** règles de travail 

---

## Étape 2 : Environnement

- [x] PHP installé (version : 8.2.12)
- [x] Composer installé (2.9.7)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** …

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : squelette 
- [ ] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

Le navigateur envoie une requête HTTP que le serveur transmet à public/index.php, qui démarre Flight et charge les routes.
Flight compare l’URL et la méthode HTTP aux routes, sélectionne la bonne route puis appelle le contrôleur associé.
Le contrôleur récupère les données et demande le rendu à Twig, dont le HTML devient directement la réponse HTTP renvoyée au navigateur sans repasser par index.php

---

## Étape 4 : Cahier des charges et note de recherche

- [x] Cahier des charges lu par les deux membres
- [ ] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [ ] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| voir la page d'accueil et le catalogue public | oui |oui| oui | oui |
| s'inscrire / se connecter/ reinitialiser son mot de passe| oui |-| - | - |
| consulter la liste des clients | non |oui| oui | oui |
| créer / modifier un client | non |oui| oui | oui |
| supprimer un client | non |non| oui | oui |
| consulter la liste des produits et catégories | oui |oui| oui | oui |
| créer / modifier un produit ou categorie| non |non| oui | oui |
| supprimer un produit ou une categorie| non |non| oui | oui |




**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Comment stocker un mot de passe en sécurité ? | On ne stocke jamais en clair. On utilise `password_hash()` pour créer un hash et `password_verify()` pour vérifier. MD5 et SHA1 sont à exclure, trop faciles à casser. | PHP Manual, « Hashing passwords » — https://www.php.net/manual/fr/faq.passwords.php |
| Session ou jeton : quelle différence ? | La session garde l'état côté serveur, le navigateur n'a qu'un identifiant dans un cookie. Le jeton (JWT) contient tout et est vérifié à chaque requête. Pour une application web classique, la session est plus simple et plus sûre. | MDN, « Cookies HTTP » — https://developer.mozilla.org/fr/docs/Web/HTTP/Cookies |
| Authentification et autorisation : quelle différence ? | L'authentification vérifie l'identité (« qui es-tu ? »). L'autorisation vérifie les droits (« as-tu le droit ? »). On se connecte d'abord, puis on contrôle le rôle pour chaque action. | MDN, « Authentification » — https://developer.mozilla.org/fr/docs/Glossary/Authentication |
| Où vérifier les droits ? | Toujours côté serveur, à l'entrée de chaque route. Cacher un bouton ne suffit pas : on peut taper l'adresse à la main. Le contrôle doit bloquer avant l'affichage des données. | OWASP, « Broken Access Control » — https://owasp.org/Top10/A01_2021-Broken_Access_Control/ |
| Que désigne une route ? | Une route associe une URL et une méthode HTTP à un traitement. Avec Flight, `Flight::route('/clients/@id', ...)` capture l'identifiant dans l'adresse. Chaque écran a ainsi sa propre adresse. | FlightPHP, « Routing » — https://docs.flightphp.com/learn/routing |
| Comment traiter une adresse inexistante ? | On définit une page 404 avec `Flight::map('notFound', ...)`. Une URL inconnue affiche donc une page claire, pas une erreur technique. On fait pareil si l'identifiant n'existe pas en base. | FlightPHP, « Not Found » — https://docs.flightphp.com/learn/not-found |
| Pagination côté client ou côté serveur ? | Côté serveur : `LIMIT` et `OFFSET` ne renvoient que la page demandée, la base fait le travail. Côté client : tout est chargé puis masqué, acceptable seulement pour de très petites listes. Pour nos listes, on choisit le serveur. | SQLite, « SELECT » — https://www.sqlite.org/lang_select.html |
| Comment trier et filtrer sans tout charger ? | On utilise `ORDER BY` pour le tri et `WHERE` pour les filtres, directement dans la requête SQL. Seules les lignes utiles sont renvoyées. La recherche utilise `WHERE nom LIKE '%...%'`. | SQLite, « SELECT » — https://www.sqlite.org/lang_select.html |
| En quoi consiste le problème N+1 ? | Une requête pour la liste, puis une requête par élément pour ses données liées. Sur 100 commandes, cela fait 101 requêtes au lieu d'une. On corrige avec un `JOIN` ou un `WHERE id IN (...)`. | À compléter : article ou documentation ORM sur le N+1 (source à vérifier) |
| Comment réagir à un identifiant inexistant ? | Si l'identifiant n'existe pas en base, on renvoie une page 404 « élément introuvable ». On n'affiche ni page vide ni détail technique. L'utilisateur comprend ce qui s'est passé. | MDN, « 404 Not Found » — https://developer.mozilla.org/fr/docs/Web/HTTP/Status/404 |
| Où valider les données ? Comment éviter le double envoi ? | La validation se fait côté serveur, qui est la source de vérité. Pour le double envoi, on applique Post-Redirect-Get : après le POST, on redirige vers une page GET. Un rechargement ne rejoue donc pas le formulaire. | MDN, « POST » (section Post/Redirect/Get) — https://developer.mozilla.org/fr/docs/Web/HTTP/Methods/POST |
| Suppression logique ou définitive ? Que devient une donnée liée ? | Logique : une colonne `deleted_at` masque la ligne sans l'effacer, l'historique est conservé. Définitive : la ligne disparaît, avec risque de casser des références. Les contraintes `ON DELETE` (RESTRICT, CASCADE, SET NULL) décident du sort des données liées. | SQLite, « Foreign Keys » — https://www.sqlite.org/foreignkeys.html |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt : `database/schema-diagram.mmd`)
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration
- [x] Base SQLite créée à partir des scripts
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**


Les six entités du cahier des charges sont retenues : **User, Customer, Category, Product, Order, OrderLine**. **AuditLog** est ajoutée en option (niveau avancé) pour journaliser les actions sensibles.


**Difficultés rencontrées :** …

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [ ] | 09-12-26 | 4056 |
| Pagination | [ ] | 10-12-26 | 4387 |
| Détail | [ ] | 10-12-26 | 4387 |
| Page 404 pour un identifiant inexistant | [ ] | 10-12-26 | 4056 |
| Formulaire de création avec validation côté serveur | [ ] | 11-12-26 | 4387-4056 |
| Modification | [ ] | 11-12-26 | 4056-4387 |
| Suppression avec confirmation | [ ] | 11-12-26 | 4056 |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

…

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [ ] | 11-12-26 | 4387 |
| Connexion avec mot de passe haché | [x] | 09-12-26 | 4056 |
| Déconnexion | [ ] | 11-12-26 | 4387 |
| Protection des pages selon le rôle | [ ] | 13-12-26 | 4387 |
| Contrôle des droits sur chaque route | [ ] | 10-12-26 | 4056 |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

…

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt
- [ ] Messages de succès et d'erreur présents
- [ ] État « liste vide » présent
- [ ] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :** …

---

## Étape 9 : Jalon de fin de séance

- [x] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` expliquant comment installer et lancer le projet
- [x] Base SQLite créée par script
- [ ] Liste des clients affichée depuis la base

**Adresse du dernier commit : …**

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 07-12-2026 | 2 h | Organisation du binôme, choix du projet Paperflow, création du dépôt Git, installation de l'environnement FlightPHP et écriture des scripts SQL | Finaliser les maquettes, la connexion PDO, les fonctions clients, l'authentification et les droits | Vérification des environnements des deux membres |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 - Maria583-an (ETU 4056) | Organisation initiale : choix du contexte et des règles de travail ; rédaction des règles de Git. Participation au choix des rôles et des droits de l'application. Implémentation prévue de la liste des clients, de la gestion des identifiants inexistants et de la suppression avec confirmation. Travail sur l'authentification avec la connexion par mot de passe haché et le contrôle des droits au niveau des routes. Participation aux recherches sur les fondamentaux du web et à la validation des données côté serveur. |
| Membre 2 - gasymidevbe (ETU 4387) | Création et partage du dépôt Git ; mise en place du `.gitignore` et soutien à l'organisation du dépôt. Participation à la définition du modèle de données et aux scripts SQL `schema.sql` et `seed.sql`. Implémentation prévue de la pagination, du détail des clients, de la création des clients et de la déconnexion. Travail sur la protection des pages selon les rôles et sur la vérification des droits. Participation aux choix techniques, aux maquettes et à la documentation du projet. |

---

## Bilan du binôme

**Points réussis :** Organisation, dépôt Git partagé, choix du projet Paperflow et installation de l'environnement. Création des scripts SQL et mise en place des fichiers principaux de l'application FlightPHP.

**Difficultés principales du projet :** Fonctionnement MVC et le passage d'une requête jusqu'à sa réponse. Distinguer les rôles, gérer les erreurs et valider les données côté serveur.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Une route relie une URL à une fonction. Les données sont envoyées avec GET ou POST. PDO permet d'accéder à SQLite. Différence entre authentification et autorisation.

**Points à reprendre avec l'enseignant :** Expliquer l'organisation MVC, les relations SQL et la sécurité des routes. Conseils sur la validation des formulaires, les rôles et la gestion des erreurs.
