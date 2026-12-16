<?php
/**
 * ============================================================================
 *  GestCom – CONFIGURATION (à modifier avant la mise en ligne)
 * ============================================================================
 *  Sur IONOS : Hébergement > Bases de données > MySQL > (votre base)
 *  Recopiez ici "Nom d'hôte", "Port", "Nom de la base", "Nom d'utilisateur"
 *  et le mot de passe choisi lors de la création de la base.
 */
return [
    'db' => [
        'host'     => 'localhost',          // ex. IONOS : db5012345678.hosting-data.io
        'port'     => 3306,
        'name'     => 'gestcom',            // ex. IONOS : dbs12345678
        'user'     => 'root',               // ex. IONOS : dbu12345678
        'password' => '',                   // mot de passe de la base
    ],

    // Clé secrète pour signer les sessions (JWT). Mettez une longue phrase aléatoire (32 caractères minimum).
    'jwt_secret' => 'changez-moi-cette-cle-secrete-0123456789-abcdefghijklmnop',

    // Durée de validité d'une connexion, en minutes (720 = 12 heures).
    'jwt_expiration_minutes' => 720,

    // Fuseau horaire de l'entreprise.
    'timezone' => 'Africa/Casablanca',

    // true uniquement pour diagnostiquer une erreur (affiche le détail technique dans les réponses).
    'debug' => false,
];
