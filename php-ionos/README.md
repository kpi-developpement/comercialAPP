# GestCom — site PHP natif pour IONOS

Gestion commerciale complète (articles, tiers, ventes, achats, stock, règlements, tableau de bord, PDF).
PHP 7.0+ (7.4 / 8.x conseillé) et MySQL, aucun framework, aucune installation (pas de Composer, pas de Node).

Installation en bref (détails dans **guide.pdf**) :

1. Créer une base MySQL dans IONOS et importer `database/schema.sql` avec phpMyAdmin.
2. Envoyer tout le contenu de ce dossier par SFTP (y compris les fichiers cachés `.htaccess`).
3. Copier `api/config.sample.php` en `api/config.php` et le remplir (base de données + `jwt_secret`).
4. Faire pointer un domaine ou sous-domaine sur ce dossier et activer le SSL.
5. Ouvrir `https://votre-domaine/up.php` : toutes les lignes doivent être `[OK]`.
6. Se connecter avec `admin` / `admin123` et changer les mots de passe.

Contenu : `index.html`, `_next/` et dossiers de pages = interface ; `api/` = API PHP (`api/index.php/api/v1/...`) ;
`database/` = scripts SQL (`demo.sql` facultatif) ; `up.php` = vérification de l'installation.
