-- GestCom – schéma MySQL / MariaDB (IONOS)
-- À importer dans phpMyAdmin (onglet Importer). MySQL 5.7+ / 8 ou MariaDB 10.3+, utf8mb4.
-- Ré-importer ce fichier ne supprime rien : il crée seulement les tables manquantes et
-- n'ajoute les données de référence que dans les tables encore vides.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS utilisateur (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(100) NOT NULL,
    nom_complet   VARCHAR(120) NOT NULL,
    email         VARCHAR(120),
    role          VARCHAR(20)  NOT NULL,
    actif         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at    DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by    VARCHAR(50),
    updated_by    VARCHAR(50),
    version       BIGINT       NOT NULL DEFAULT 0,
    UNIQUE KEY ux_utilisateur_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS societe (
    id                      BIGINT AUTO_INCREMENT PRIMARY KEY,
    raison_sociale          VARCHAR(150) NOT NULL,
    forme_juridique         VARCHAR(30),
    ice                     VARCHAR(15),
    identifiant_fiscal      VARCHAR(20),
    rc                      VARCHAR(30),
    patente                 VARCHAR(30),
    cnss                    VARCHAR(30),
    adresse                 VARCHAR(255),
    ville                   VARCHAR(80),
    telephone               VARCHAR(30),
    email                   VARCHAR(120),
    site_web                VARCHAR(120),
    banque                  VARCHAR(80),
    rib                     VARCHAR(30),
    logo                    MEDIUMTEXT,
    devise                  VARCHAR(3)   NOT NULL DEFAULT 'MAD',
    pied_de_page            TEXT,
    autoriser_stock_negatif TINYINT(1)   NOT NULL DEFAULT 0,
    code                    VARCHAR(20),
    telephone2              VARCHAR(30),
    fax                     VARCHAR(30),
    code_postal             VARCHAR(10),
    code_commune            VARCHAR(20),
    observation             TEXT,
    date_creation           DATE,
    date_debut_activite     DATE,
    date_fin_activite       DATE,
    type_personne           VARCHAR(10)    NOT NULL DEFAULT 'MORALE',
    secteur                 VARCHAR(10)    NOT NULL DEFAULT 'PRIVE',
    loyer_annuel            DECIMAL(15, 2) NOT NULL DEFAULT 0,
    entete                  TEXT,
    subdivision             VARCHAR(60),
    raf_reception           VARCHAR(60),
    ville_rc                VARCHAR(80),
    cnss2                   VARCHAR(30),
    taux_cm                 DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    taux_impot              DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    soumis_impot            TINYINT(1)     NOT NULL DEFAULT 0,
    activite                VARCHAR(150),
    agence_bancaire         VARCHAR(80),
    swift                   VARCHAR(20),
    capital                 DECIMAL(15, 2) NOT NULL DEFAULT 0,
    effectif                INT            NOT NULL DEFAULT 0,
    pp_nom                  VARCHAR(80),
    pp_prenom               VARCHAR(80),
    pp_cin                  VARCHAR(20),
    pp_qualite              VARCHAR(80),
    created_at              DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at              DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by              VARCHAR(50),
    updated_by              VARCHAR(50),
    version                 BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS taux_tva (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    taux       DECIMAL(5, 2) NOT NULL,
    libelle    VARCHAR(50)   NOT NULL,
    actif      TINYINT(1)    NOT NULL DEFAULT 1,
    par_defaut TINYINT(1)    NOT NULL DEFAULT 0,
    created_at DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT        NOT NULL DEFAULT 0,
    UNIQUE KEY ux_taux_tva (taux)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mode_reglement (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(20) NOT NULL,
    libelle    VARCHAR(50) NOT NULL,
    actif      TINYINT(1)  NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_mode_reglement (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS numerotation_config (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    type_document VARCHAR(30) NOT NULL,
    prefixe       VARCHAR(10) NOT NULL,
    longueur      INT         NOT NULL DEFAULT 5,
    created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by    VARCHAR(50),
    updated_by    VARCHAR(50),
    version       BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_numerotation_type (type_document)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sequence_document (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    type_document VARCHAR(30) NOT NULL,
    annee         INT         NOT NULL,
    compteur      BIGINT      NOT NULL DEFAULT 0,
    created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by    VARCHAR(50),
    updated_by    VARCHAR(50),
    version       BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_sequence_type_annee (type_document, annee)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS famille (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(30)  NOT NULL,
    libelle    VARCHAR(120) NOT NULL,
    parent_id  BIGINT NULL,
    created_at DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT       NOT NULL DEFAULT 0,
    UNIQUE KEY ux_famille_code (code),
    KEY ix_famille_parent (parent_id),
    CONSTRAINT fk_famille_parent FOREIGN KEY (parent_id) REFERENCES famille (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article (
    id             BIGINT AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(30)    NOT NULL,
    designation    VARCHAR(200)   NOT NULL,
    famille_id     BIGINT NULL,
    unite          VARCHAR(20)    NOT NULL DEFAULT 'U',
    prix_achat_ht  DECIMAL(15, 3) NOT NULL DEFAULT 0,
    prix_vente_ht  DECIMAL(15, 3) NOT NULL DEFAULT 0,
    taux_tva       DECIMAL(5, 2)  NOT NULL DEFAULT 20,
    code_barres    VARCHAR(50) NULL,
    stock_minimum  DECIMAL(15, 3) NOT NULL DEFAULT 0,
    actif          TINYINT(1)     NOT NULL DEFAULT 1,
    type           VARCHAR(20)    NOT NULL DEFAULT 'STOCKE',
    pump           DECIMAL(15, 3) NOT NULL DEFAULT 0,
    supprime       TINYINT(1)     NOT NULL DEFAULT 0,
    created_at     DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at     DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by     VARCHAR(50),
    updated_by     VARCHAR(50),
    version        BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_article_code (code),
    UNIQUE KEY ux_article_code_barres (code_barres),
    KEY ix_article_famille (famille_id),
    KEY ix_article_designation (designation),
    CONSTRAINT fk_article_famille FOREIGN KEY (famille_id) REFERENCES famille (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS depot (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(20)  NOT NULL,
    libelle    VARCHAR(100) NOT NULL,
    adresse    VARCHAR(255),
    actif      TINYINT(1)   NOT NULL DEFAULT 1,
    par_defaut TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT       NOT NULL DEFAULT 0,
    UNIQUE KEY ux_depot_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client (
    id                    BIGINT AUTO_INCREMENT PRIMARY KEY,
    code                  VARCHAR(30)    NOT NULL,
    raison_sociale        VARCHAR(150)   NOT NULL,
    ice                   VARCHAR(15),
    identifiant_fiscal    VARCHAR(20),
    rc                    VARCHAR(30),
    patente               VARCHAR(30),
    adresse               VARCHAR(255),
    ville                 VARCHAR(80),
    telephone             VARCHAR(30),
    email                 VARCHAR(120),
    mode_reglement_defaut VARCHAR(20),
    delai_paiement        INT            NOT NULL DEFAULT 0,
    remise_defaut         DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    plafond_credit        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    notes                 TEXT,
    actif                 TINYINT(1)     NOT NULL DEFAULT 1,
    supprime              TINYINT(1)     NOT NULL DEFAULT 0,
    code_groupe           VARCHAR(30),
    pays                  VARCHAR(60)    NOT NULL DEFAULT 'Maroc',
    code_postal           VARCHAR(10),
    telephone2            VARCHAR(30),
    fax                   VARCHAR(30),
    site_web              VARCHAR(120),
    devise                VARCHAR(3)     NOT NULL DEFAULT 'MAD',
    activite              VARCHAR(150),
    cnss                  VARCHAR(30),
    categorie             VARCHAR(60),
    mode_livraison        VARCHAR(60),
    escompte              DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    date_debut_activite   DATE,
    date_fin_activite     DATE,
    date_creation_societe DATE,
    prospect              TINYINT(1)     NOT NULL DEFAULT 0,
    bloque                TINYINT(1)     NOT NULL DEFAULT 0,
    arbitrage             TINYINT(1)     NOT NULL DEFAULT 0,
    groupe_societes       TINYINT(1)     NOT NULL DEFAULT 0,
    type_client           VARCHAR(20)    NOT NULL DEFAULT 'A_TERME',
    risque                VARCHAR(20)    NOT NULL DEFAULT 'NORMAL',
    representant          VARCHAR(80),
    depot_id              BIGINT NULL,
    cin                   VARCHAR(20),
    journal               VARCHAR(30),
    compte_comptable      VARCHAR(30),
    email_relance         VARCHAR(120),
    date_debut_prospect   DATE,
    date_fin_societe      DATE,
    created_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by            VARCHAR(50),
    updated_by            VARCHAR(50),
    version               BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_client_code (code),
    KEY ix_client_raison_sociale (raison_sociale),
    CONSTRAINT fk_client_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fournisseur (
    id                     BIGINT AUTO_INCREMENT PRIMARY KEY,
    code                   VARCHAR(30)   NOT NULL,
    raison_sociale         VARCHAR(150)  NOT NULL,
    ice                    VARCHAR(15),
    identifiant_fiscal     VARCHAR(20),
    rc                     VARCHAR(30),
    patente                VARCHAR(30),
    adresse                VARCHAR(255),
    ville                  VARCHAR(80),
    telephone              VARCHAR(30),
    email                  VARCHAR(120),
    mode_reglement_defaut  VARCHAR(20),
    delai_paiement         INT           NOT NULL DEFAULT 0,
    remise_defaut          DECIMAL(5, 2) NOT NULL DEFAULT 0,
    notes                  TEXT,
    actif                  TINYINT(1)    NOT NULL DEFAULT 1,
    supprime               TINYINT(1)    NOT NULL DEFAULT 0,
    code_groupe            VARCHAR(30),
    pays                   VARCHAR(60)    NOT NULL DEFAULT 'Maroc',
    code_postal            VARCHAR(10),
    telephone2             VARCHAR(30),
    fax                    VARCHAR(30),
    site_web               VARCHAR(120),
    devise                 VARCHAR(3)     NOT NULL DEFAULT 'MAD',
    activite               VARCHAR(150),
    cnss                   VARCHAR(30),
    categorie              VARCHAR(60),
    mode_livraison         VARCHAR(60),
    escompte               DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    date_debut_activite    DATE,
    date_fin_activite      DATE,
    date_creation_societe  DATE,
    nationalite            VARCHAR(60),
    type_fournisseur       VARCHAR(20)    NOT NULL DEFAULT 'A_TERME',
    forme_juridique        VARCHAR(30),
    capital                DECIMAL(15, 2) NOT NULL DEFAULT 0,
    effectif               INT            NOT NULL DEFAULT 0,
    non_resident           TINYINT(1)     NOT NULL DEFAULT 0,
    commercant             TINYINT(1)     NOT NULL DEFAULT 0,
    validation_superviseur TINYINT(1)     NOT NULL DEFAULT 0,
    delai_livraison_min    INT            NOT NULL DEFAULT 0,
    delai_livraison_max    INT            NOT NULL DEFAULT 0,
    condition_paiement     VARCHAR(80),
    commentaire_paiement   TEXT,
    plafond_decouvert      DECIMAL(15, 2) NOT NULL DEFAULT 0,
    plafond_remise         DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    imputation_tva         VARCHAR(30),
    code_tva               DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    code_integration       VARCHAR(30),
    attestation_numero     VARCHAR(50),
    attestation_date       DATE,
    attestation_validite   DATE,
    created_at             DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at             DATETIME(6)   NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by             VARCHAR(50),
    updated_by             VARCHAR(50),
    version                BIGINT        NOT NULL DEFAULT 0,
    UNIQUE KEY ux_fournisseur_code (code),
    KEY ix_fournisseur_raison_sociale (raison_sociale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fournisseur_contact (
    id             BIGINT AUTO_INCREMENT PRIMARY KEY,
    fournisseur_id BIGINT       NOT NULL,
    nom            VARCHAR(80)  NOT NULL,
    prenom         VARCHAR(80),
    fonction       VARCHAR(80),
    telephone      VARCHAR(30),
    email          VARCHAR(120),
    created_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at     DATETIME(6)  NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by     VARCHAR(50),
    updated_by     VARCHAR(50),
    version        BIGINT       NOT NULL DEFAULT 0,
    KEY ix_fournisseur_contact (fournisseur_id),
    CONSTRAINT fk_contact_fournisseur FOREIGN KEY (fournisseur_id) REFERENCES fournisseur (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client_article_suggere (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    client_id  BIGINT      NOT NULL,
    article_id BIGINT      NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_client_article_suggere (client_id, article_id),
    CONSTRAINT fk_suggere_client FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE CASCADE,
    CONSTRAINT fk_suggere_article FOREIGN KEY (article_id) REFERENCES article (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_article_depot (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    article_id BIGINT         NOT NULL,
    depot_id   BIGINT         NOT NULL,
    quantite   DECIMAL(15, 3) NOT NULL DEFAULT 0,
    created_at DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by VARCHAR(50),
    updated_by VARCHAR(50),
    version    BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_stock_article_depot (article_id, depot_id),
    KEY ix_stock_depot (depot_id),
    CONSTRAINT fk_stock_article FOREIGN KEY (article_id) REFERENCES article (id),
    CONSTRAINT fk_stock_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_mouvement (
    id               BIGINT AUTO_INCREMENT PRIMARY KEY,
    date_mouvement   DATETIME(6)    NOT NULL,
    article_id       BIGINT         NOT NULL,
    depot_id         BIGINT         NOT NULL,
    type             VARCHAR(30)    NOT NULL,
    quantite         DECIMAL(15, 3) NOT NULL,
    cout_unitaire    DECIMAL(15, 3) NOT NULL DEFAULT 0,
    stock_apres      DECIMAL(15, 3) NOT NULL,
    pump_apres       DECIMAL(15, 3) NOT NULL,
    reference_type   VARCHAR(30),
    reference_id     BIGINT,
    reference_numero VARCHAR(30),
    libelle          VARCHAR(255),
    created_at       DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at       DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by       VARCHAR(50),
    updated_by       VARCHAR(50),
    version          BIGINT         NOT NULL DEFAULT 0,
    KEY ix_mouvement_article (article_id, date_mouvement),
    KEY ix_mouvement_depot (depot_id),
    KEY ix_mouvement_reference (reference_type, reference_id),
    CONSTRAINT fk_mouvement_article FOREIGN KEY (article_id) REFERENCES article (id),
    CONSTRAINT fk_mouvement_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_vente (
    id                 BIGINT AUTO_INCREMENT PRIMARY KEY,
    type               VARCHAR(30)    NOT NULL,
    numero             VARCHAR(30) NULL,
    date_document      DATE           NOT NULL,
    statut             VARCHAR(20)    NOT NULL,
    tiers_id           BIGINT         NOT NULL,
    tiers_code         VARCHAR(30)    NOT NULL,
    tiers_nom          VARCHAR(150)   NOT NULL,
    tiers_ice          VARCHAR(15),
    tiers_adresse      VARCHAR(255),
    depot_id           BIGINT         NOT NULL,
    notes              TEXT,
    total_ht           DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_remise       DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_tva          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_ttc          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    date_echeance      DATE,
    montant_regle      DECIMAL(15, 2) NOT NULL DEFAULT 0,
    statut_paiement    VARCHAR(20),
    retour_marchandise TINYINT(1)     NOT NULL DEFAULT 0,
    sources            VARCHAR(500),
    date_validite      DATE,
    created_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by         VARCHAR(50),
    updated_by         VARCHAR(50),
    version            BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_document_vente_numero (numero),
    KEY ix_document_vente_type_date (type, date_document),
    KEY ix_document_vente_tiers (tiers_id),
    KEY ix_document_vente_statut (statut),
    CONSTRAINT fk_dv_client FOREIGN KEY (tiers_id) REFERENCES client (id),
    CONSTRAINT fk_dv_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_vente_ligne (
    id                 BIGINT AUTO_INCREMENT PRIMARY KEY,
    document_id        BIGINT         NOT NULL,
    ordre              INT            NOT NULL,
    article_id         BIGINT NULL,
    article_code       VARCHAR(30),
    designation        VARCHAR(255)   NOT NULL,
    unite              VARCHAR(20),
    quantite           DECIMAL(15, 3) NOT NULL,
    prix_unitaire_ht   DECIMAL(15, 3) NOT NULL,
    remise_pct         DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    taux_tva           DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    montant_remise     DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_ht         DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_tva        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_ttc        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    quantite_restante  DECIMAL(15, 3) NOT NULL DEFAULT 0,
    source_ligne_id    BIGINT NULL,
    source_document_id BIGINT NULL,
    article_stocke     TINYINT(1)     NOT NULL DEFAULT 0,
    impacte_stock      TINYINT(1)     NOT NULL DEFAULT 0,
    cout_unitaire      DECIMAL(15, 3) NOT NULL DEFAULT 0,
    created_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by         VARCHAR(50),
    updated_by         VARCHAR(50),
    version            BIGINT         NOT NULL DEFAULT 0,
    KEY ix_document_vente_ligne_doc (document_id),
    KEY ix_document_vente_ligne_source (source_ligne_id),
    KEY ix_document_vente_ligne_article (article_id),
    CONSTRAINT fk_dvl_document FOREIGN KEY (document_id) REFERENCES document_vente (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_achat (
    id                    BIGINT AUTO_INCREMENT PRIMARY KEY,
    type                  VARCHAR(30)    NOT NULL,
    numero                VARCHAR(30) NULL,
    date_document         DATE           NOT NULL,
    statut                VARCHAR(20)    NOT NULL,
    tiers_id              BIGINT         NOT NULL,
    tiers_code            VARCHAR(30)    NOT NULL,
    tiers_nom             VARCHAR(150)   NOT NULL,
    tiers_ice             VARCHAR(15),
    tiers_adresse         VARCHAR(255),
    depot_id              BIGINT         NOT NULL,
    notes                 TEXT,
    total_ht              DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_remise          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_tva             DECIMAL(15, 2) NOT NULL DEFAULT 0,
    total_ttc             DECIMAL(15, 2) NOT NULL DEFAULT 0,
    date_echeance         DATE,
    montant_regle         DECIMAL(15, 2) NOT NULL DEFAULT 0,
    statut_paiement       VARCHAR(20),
    retour_marchandise    TINYINT(1)     NOT NULL DEFAULT 0,
    sources               VARCHAR(500),
    reference_fournisseur VARCHAR(50),
    created_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at            DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by            VARCHAR(50),
    updated_by            VARCHAR(50),
    version               BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_document_achat_numero (numero),
    KEY ix_document_achat_type_date (type, date_document),
    KEY ix_document_achat_tiers (tiers_id),
    CONSTRAINT fk_da_fournisseur FOREIGN KEY (tiers_id) REFERENCES fournisseur (id),
    CONSTRAINT fk_da_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_achat_ligne (
    id                 BIGINT AUTO_INCREMENT PRIMARY KEY,
    document_id        BIGINT         NOT NULL,
    ordre              INT            NOT NULL,
    article_id         BIGINT NULL,
    article_code       VARCHAR(30),
    designation        VARCHAR(255)   NOT NULL,
    unite              VARCHAR(20),
    quantite           DECIMAL(15, 3) NOT NULL,
    prix_unitaire_ht   DECIMAL(15, 3) NOT NULL,
    remise_pct         DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    taux_tva           DECIMAL(5, 2)  NOT NULL DEFAULT 0,
    montant_remise     DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_ht         DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_tva        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    montant_ttc        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    quantite_restante  DECIMAL(15, 3) NOT NULL DEFAULT 0,
    source_ligne_id    BIGINT NULL,
    source_document_id BIGINT NULL,
    article_stocke     TINYINT(1)     NOT NULL DEFAULT 0,
    impacte_stock      TINYINT(1)     NOT NULL DEFAULT 0,
    cout_unitaire      DECIMAL(15, 3) NOT NULL DEFAULT 0,
    created_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by         VARCHAR(50),
    updated_by         VARCHAR(50),
    version            BIGINT         NOT NULL DEFAULT 0,
    KEY ix_document_achat_ligne_doc (document_id),
    KEY ix_document_achat_ligne_source (source_ligne_id),
    KEY ix_document_achat_ligne_article (article_id),
    CONSTRAINT fk_dal_document FOREIGN KEY (document_id) REFERENCES document_achat (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reglement (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    numero          VARCHAR(30)    NOT NULL,
    sens            VARCHAR(20)    NOT NULL,
    tiers_id        BIGINT         NOT NULL,
    tiers_nom       VARCHAR(150)   NOT NULL,
    date_reglement  DATE           NOT NULL,
    mode            VARCHAR(20)    NOT NULL,
    montant         DECIMAL(15, 2) NOT NULL,
    montant_affecte DECIMAL(15, 2) NOT NULL DEFAULT 0,
    reference       VARCHAR(50),
    banque          VARCHAR(80),
    date_echeance   DATE,
    statut          VARCHAR(20)    NOT NULL,
    notes           TEXT,
    created_at      DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by      VARCHAR(50),
    updated_by      VARCHAR(50),
    version         BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_reglement_numero (numero),
    KEY ix_reglement_tiers (sens, tiers_id),
    KEY ix_reglement_echeance (date_echeance)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reglement_affectation (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    reglement_id    BIGINT         NOT NULL,
    document_id     BIGINT         NOT NULL,
    document_numero VARCHAR(30),
    montant         DECIMAL(15, 2) NOT NULL,
    created_at      DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by      VARCHAR(50),
    updated_by      VARCHAR(50),
    version         BIGINT         NOT NULL DEFAULT 0,
    KEY ix_affectation_reglement (reglement_id),
    KEY ix_affectation_document (document_id),
    CONSTRAINT fk_affectation_reglement FOREIGN KEY (reglement_id) REFERENCES reglement (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventaire (
    id              BIGINT AUTO_INCREMENT PRIMARY KEY,
    numero          VARCHAR(30) NULL,
    depot_id        BIGINT      NOT NULL,
    date_inventaire DATE        NOT NULL,
    statut          VARCHAR(20) NOT NULL,
    notes           TEXT,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by      VARCHAR(50),
    updated_by      VARCHAR(50),
    version         BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_inventaire_numero (numero),
    CONSTRAINT fk_inventaire_depot FOREIGN KEY (depot_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventaire_ligne (
    id                 BIGINT AUTO_INCREMENT PRIMARY KEY,
    inventaire_id      BIGINT         NOT NULL,
    article_id         BIGINT         NOT NULL,
    article_code       VARCHAR(30)    NOT NULL,
    designation        VARCHAR(255)   NOT NULL,
    quantite_theorique DECIMAL(15, 3) NOT NULL DEFAULT 0,
    quantite_comptee   DECIMAL(15, 3) NULL,
    created_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at         DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by         VARCHAR(50),
    updated_by         VARCHAR(50),
    version            BIGINT         NOT NULL DEFAULT 0,
    UNIQUE KEY ux_inventaire_article (inventaire_id, article_id),
    CONSTRAINT fk_il_inventaire FOREIGN KEY (inventaire_id) REFERENCES inventaire (id) ON DELETE CASCADE,
    CONSTRAINT fk_il_article FOREIGN KEY (article_id) REFERENCES article (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transfert (
    id                   BIGINT AUTO_INCREMENT PRIMARY KEY,
    numero               VARCHAR(30) NULL,
    depot_source_id      BIGINT      NOT NULL,
    depot_destination_id BIGINT      NOT NULL,
    date_transfert       DATE        NOT NULL,
    statut               VARCHAR(20) NOT NULL,
    notes                TEXT,
    created_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by           VARCHAR(50),
    updated_by           VARCHAR(50),
    version              BIGINT      NOT NULL DEFAULT 0,
    UNIQUE KEY ux_transfert_numero (numero),
    CONSTRAINT fk_transfert_source FOREIGN KEY (depot_source_id) REFERENCES depot (id),
    CONSTRAINT fk_transfert_destination FOREIGN KEY (depot_destination_id) REFERENCES depot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transfert_ligne (
    id           BIGINT AUTO_INCREMENT PRIMARY KEY,
    transfert_id BIGINT         NOT NULL,
    article_id   BIGINT         NOT NULL,
    article_code VARCHAR(30)    NOT NULL,
    designation  VARCHAR(255)   NOT NULL,
    quantite     DECIMAL(15, 3) NOT NULL,
    created_at   DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at   DATETIME(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_by   VARCHAR(50),
    updated_by   VARCHAR(50),
    version      BIGINT         NOT NULL DEFAULT 0,
    KEY ix_transfert_ligne_transfert (transfert_id),
    CONSTRAINT fk_tl_transfert FOREIGN KEY (transfert_id) REFERENCES transfert (id) ON DELETE CASCADE,
    CONSTRAINT fk_tl_article FOREIGN KEY (article_id) REFERENCES article (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Données de référence --------------------------------------------------------------------------------------------
INSERT INTO societe (raison_sociale, code, devise, autoriser_stock_negatif, pied_de_page)
SELECT * FROM (
    SELECT 'Ma Société SARL' AS c1, '000' AS c2, 'MAD' AS c3, 0 AS c4, 'Merci pour votre confiance.' AS c5
) AS init
WHERE NOT EXISTS (SELECT 1 FROM societe);

INSERT INTO taux_tva (taux, libelle, actif, par_defaut)
SELECT * FROM (
    SELECT 20.00 AS c1, 'TVA 20 %' AS c2, 1 AS c3, 1 AS c4
    UNION ALL SELECT 14.00, 'TVA 14 %', 1, 0
    UNION ALL SELECT 10.00, 'TVA 10 %', 1, 0
    UNION ALL SELECT 7.00,  'TVA 7 %',  1, 0
    UNION ALL SELECT 0.00,  'Exonéré',  1, 0
) AS init
WHERE NOT EXISTS (SELECT 1 FROM taux_tva);

INSERT INTO mode_reglement (code, libelle, actif)
SELECT * FROM (
    SELECT 'ESPECES' AS c1, 'Espèces' AS c2, 1 AS c3
    UNION ALL SELECT 'CHEQUE', 'Chèque', 1
    UNION ALL SELECT 'EFFET', 'Effet (LCN)', 1
    UNION ALL SELECT 'VIREMENT', 'Virement', 1
    UNION ALL SELECT 'CARTE', 'Carte bancaire', 1
) AS init
WHERE NOT EXISTS (SELECT 1 FROM mode_reglement);

INSERT IGNORE INTO numerotation_config (type_document, prefixe, longueur) VALUES
    ('DEVIS', 'DEV', 5),
    ('BON_COMMANDE', 'BC', 5),
    ('BON_LIVRAISON', 'BL', 5),
    ('FACTURE', 'FA', 5),
    ('AVOIR', 'AV', 5),
    ('BC_FOURNISSEUR', 'BCF', 5),
    ('RECEPTION', 'REC', 5),
    ('FACTURE_FOURNISSEUR', 'FAF', 5),
    ('AVOIR_FOURNISSEUR', 'AVF', 5),
    ('REGLEMENT_CLIENT', 'RGC', 5),
    ('REGLEMENT_FOURNISSEUR', 'RGF', 5),
    ('INVENTAIRE', 'INV', 5),
    ('TRANSFERT', 'TRF', 5);

INSERT INTO depot (code, libelle, actif, par_defaut)
SELECT * FROM (
    SELECT 'PRINCIPAL' AS c1, 'Dépôt principal' AS c2, 1 AS c3, 1 AS c4
) AS init
WHERE NOT EXISTS (SELECT 1 FROM depot);

-- Comptes initiaux (à changer après la 1re connexion) : admin / admin123, autres / demo1234
INSERT INTO utilisateur (username, password_hash, nom_complet, role, actif)
SELECT * FROM (
    SELECT 'admin' AS c1, '$2a$10$0XuIXSob4tmv8g0XKGsFxuF0lfAxm6xxNVY7GPnDgBlPEwywTIwN.' AS c2, 'Administrateur' AS c3, 'ADMIN' AS c4, 1 AS c5
    UNION ALL SELECT 'commercial', '$2a$10$BmfmelrTN1ONfFKKJwMSc.LqDZlYICANTGnQ6UprYCAKDLtAQ0gh2', 'Commercial', 'COMMERCIAL', 1
    UNION ALL SELECT 'magasinier', '$2a$10$BmfmelrTN1ONfFKKJwMSc.LqDZlYICANTGnQ6UprYCAKDLtAQ0gh2', 'Magasinier', 'MAGASINIER', 1
    UNION ALL SELECT 'comptable', '$2a$10$BmfmelrTN1ONfFKKJwMSc.LqDZlYICANTGnQ6UprYCAKDLtAQ0gh2', 'Comptable', 'COMPTABLE', 1
) AS init
WHERE NOT EXISTS (SELECT 1 FROM utilisateur);
