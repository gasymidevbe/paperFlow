# Lancement de PaperFlow avec FlightPHP

1. Installer les dépendances depuis la racine du projet :

   ```bash
   composer install
   ```

2. Installer les dépendances front-end et générer les feuilles de style :

   ```bash
   npm install
   npm run build:css
   ```

3. Créer la base SQLite et importer les données de démonstration (facultatif) :

   ```bash
   sqlite3 database/paperflow.sqlite < database/schema.sqlite.sql
   sqlite3 database/paperflow.sqlite < database/seed.sqlite.sql
   ```

   La connexion SQLite est activée par défaut dans `app/config.php`.
   Pour MySQL/MariaDB, utiliser les fichiers `database/schema.sql` et
   `database/seed.sql`, puis définir `DB_DRIVER=mysql`.

4. Démarrer le serveur PHP :

   ```bash
   php -S 127.0.0.1:8000 -t public public/router.php
   ```

5. Ouvrir `http://127.0.0.1:8000/login` et se connecter avec le compte
   de démonstration. Après connexion, Flight affiche le tableau de bord
   à l'accueil et protège les autres écrans.

Le fichier SQLite créé est `database/paperflow.sqlite`.

6. Connection en tant que admin :

admin@paperflow.test

PaperFlow123!