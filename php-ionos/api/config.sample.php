<?php
/**
 * ============================================================================
 *  GestCom – MODÈLE DE CONFIGURATION
 * ============================================================================
 *  1. Copiez ce fichier sous le nom  config.php  (dans le même dossier api/).
 *  2. Remplissez les valeurs ci-dessous (voir le guide, étape 4.4).
 *  config.php est protégé par .htaccess : il n'est jamais servi au public.
 *
 *  Sur IONOS : Hébergement > Bases de données > MySQL > (votre base)
 *  Recopiez ici "Nom d'hôte", "Port", "Nom de la base", "Nom d'utilisateur"
 *  et le mot de passe choisi lors de la création de la base.
 */
return [
    'db' => [
        'host'     => 'db5012345678.hosting-data.io',  // Nom d'hôte IONOS
        'port'     => 3306,
        'name'     => 'dbs12345678',                   // Nom de la base IONOS
        'user'     => 'dbu12345678',                   // Nom d'utilisateur IONOS
        'password' => 'le mot de passe MySQL',         // choisi à la création de la base
    ],

    // Clé secrète qui signe les connexions (JWT) : 64 caractères aléatoires, à générer avec
    //   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    // La changer plus tard déconnecte simplement tous les utilisateurs.
    'jwt_secret' => 'A_REMPLACER_PAR_64_CARACTERES_ALEATOIRES',

    // Durée de validité d'une connexion, en minutes (720 = 12 heures).
    'jwt_expiration_minutes' => 720,

    // Fuseau horaire de l'entreprise.
    'timezone' => 'Africa/Casablanca',

    // true uniquement pour diagnostiquer une erreur (affiche le détail technique dans les réponses).
    'debug' => false,
];
