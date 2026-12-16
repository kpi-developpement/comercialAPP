# GestCom — version PHP pour hébergement IONOS

Application de gestion commerciale (articles, clients, fournisseurs, devis → commandes → livraisons → factures → avoirs,
achats, stock multi-dépôts, inventaires, transferts, règlements, échéancier, tableau de bord, PDF).
Même interface et mêmes fonctionnalités que la version d'origine, réécrite pour un hébergement **PHP + MySQL** :

- **API** : PHP 8 natif (aucun framework, aucune installation Composer) dans `site/api/`
- **Interface** : fichiers statiques déjà compilés (HTML/JS/CSS) à la racine de `site/`
- **Base de données** : MySQL 8 / MariaDB 10 — scripts dans `site/install/`

---

## 1. Créer la base de données MySQL (espace client IONOS)

1. *Hébergement* → *Bases de données* (ou *MySQL*) → **Créer une base de données** (MySQL 8).
2. Choisissez un mot de passe et notez les informations affichées :

| Information IONOS     | Exemple                         | Ligne de `config.php` |
|-----------------------|---------------------------------|-----------------------|
| Nom d'hôte            | `db5012345678.hosting-data.io`  | `'host'`              |
| Port                  | `3306`                          | `'port'`              |
| Nom de la base        | `dbs12345678`                   | `'name'`              |
| Nom d'utilisateur     | `dbu12345678`                   | `'user'`              |
| Mot de passe          | (celui que vous avez choisi)    | `'password'`          |

3. Cliquez sur **Ouvrir phpMyAdmin**, sélectionnez la base à gauche, onglet **Importer** :
   - importez `site/install/schema.sql` (**obligatoire** : tables + paramètres + comptes) ;
   - puis, facultatif, `site/install/demo.sql` (société, dépôts, familles, 30 articles, 10 clients, 5 fournisseurs de démonstration).

## 2. Renseigner la configuration

Ouvrez `site/api/config.php` avec un éditeur de texte et remplacez les valeurs :

```php
'db' => [
    'host'     => 'db5012345678.hosting-data.io',
    'port'     => 3306,
    'name'     => 'dbs12345678',
    'user'     => 'dbu12345678',
    'password' => 'VotreMotDePasse',
],
'jwt_secret' => 'une-longue-phrase-aleatoire-de-plus-de-32-caracteres',
```

`jwt_secret` : mettez n'importe quelle longue phrase secrète (au moins 32 caractères). La changer déconnecte tout le monde.

## 3. Mettre en ligne

1. Dans IONOS, vérifiez la version PHP du domaine : **PHP 8.0 minimum** (8.2 ou 8.3 conseillé).
2. Envoyez **tout le contenu** du dossier `site/` (pas le dossier lui-même) à la racine du domaine ou d'un
   sous-domaine (ex. `gestion.mondomaine.ma`) avec le *Webspace Explorer* IONOS ou un client SFTP (FileZilla).
   - ⚠️ Les fichiers **`.htaccess`** sont des fichiers cachés : vérifiez qu'ils sont bien envoyés
     (`site/.htaccess`, `site/api/.htaccess`, `site/api/src/.htaccess`, `site/api/lib/.htaccess`, `site/install/.htaccess`).
   - L'application doit être à la **racine** du (sous-)domaine, pas dans un sous-dossier.
3. Activez le certificat SSL (HTTPS) du domaine dans IONOS.

## 4. Vérifier

- `https://votre-domaine/api/v1/health` doit afficher `{"status":"UP"}`.
- `https://votre-domaine/` ouvre l'écran de connexion.

Comptes créés par `schema.sql` (**changez les mots de passe dès la première connexion** : menu *Utilisateurs*) :

| Identifiant  | Mot de passe | Rôle           |
|--------------|--------------|----------------|
| `admin`      | `admin123`   | Administrateur |
| `commercial` | `demo1234`   | Commercial     |
| `magasinier` | `demo1234`   | Magasinier     |
| `comptable`  | `demo1234`   | Comptable      |

Ensuite : *Paramètres* → fiche société (raison sociale, ICE, RC, IF, RIB, logo…) qui apparaît sur les PDF.

## Dépannage

| Symptôme | Solution |
|----------|----------|
| `/api/v1/health` renvoie une page 404 IONOS | Le fichier `site/.htaccess` (caché) n'a pas été envoyé. |
| `{"code":"INTERNAL_ERROR"...}` | Mettez `'debug' => true` dans `config.php`, rechargez pour lire le détail, puis remettez `false`. Le plus souvent : identifiants de base incorrects. |
| « Identifiant ou mot de passe incorrect » alors que tout est juste | `schema.sql` n'a pas été importé (table `utilisateur` absente ou vide). |
| Pages blanches / styles absents | Le dossier `_next/` n'a pas été envoyé, ou le site est dans un sous-dossier. |

## Contenu du paquet

```
site/                 ← à envoyer sur l'hébergement
  .htaccess           réécriture d'URL (API + pages)
  index.html, _next/, login/, ventes/, ...   interface (fichiers statiques)
  api/
    index.php         point d'entrée de l'API (/api/v1/...)
    config.php        ⚙️ configuration base de données
    src/              code PHP (protégé)
    lib/fpdf/         génération des PDF (FPDF, licence libre)
  install/
    schema.sql        structure + données de référence (obligatoire)
    demo.sql          données de démonstration (facultatif)
README-INSTALLATION.md
CONFIG-BASE-DE-DONNEES.txt
```

Sauvegardes : exportez régulièrement la base depuis phpMyAdmin (*Exporter* → SQL).
