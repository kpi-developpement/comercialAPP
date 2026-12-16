<?php
/**
 * Utilisateurs, paramètres société, taux de TVA, modes de règlement et numérotation.
 */

// ---------------------------------------------------------------------------------------------------------------------
// Utilisateurs (ADMIN)
// ---------------------------------------------------------------------------------------------------------------------

function utilisateurs_search(): array
{
    $where = [];
    $params = [];
    where_like($where, $params, q_str('search'), ['username', 'nom_complet', 'email']);
    where_eq($where, $params, 'role', q_enum('role', ROLES));
    $actif = q_bool('actif');
    where_eq($where, $params, 'actif', $actif === null ? null : (int) $actif);
    return paginate('SELECT * FROM utilisateur' . where_sql($where), $params,
        ['username' => 'username', 'nomComplet' => 'nom_complet', 'email' => 'email', 'role' => 'role',
            'actif' => 'actif', 'createdAt' => 'created_at', '__id' => 'id'],
        'username,asc', 'map_utilisateur');
}

function utilisateur_find(int $id): array
{
    $u = DB::one('SELECT * FROM utilisateur WHERE id = ?', [$id]);
    if (!$u) {
        throw notFound('Utilisateur', $id);
    }
    return $u;
}

function utilisateurs_get(int $id): array
{
    return map_utilisateur(utilisateur_find($id));
}

function utilisateurs_create(): array
{
    $v = new V(request_body());
    $username = $v->str('username', ['required' => true, 'min' => 3, 'max' => 50,
        'pattern' => '/^[a-zA-Z0-9._-]+$/', 'patternMessage' => 'Lettres, chiffres, . _ - uniquement']);
    $nom = $v->str('nomComplet', ['required' => true, 'max' => 120]);
    $email = $v->str('email', ['max' => 120, 'email' => true, 'emptyToNull' => true]);
    $role = $v->enum('role', ROLES, ['required' => true]);
    $actif = $v->bool('actif');
    $pwd = $v->str('motDePasse', ['required' => true, 'min' => 8, 'minMessage' => '8 caractères minimum']);
    $v->check();
    if (DB::val('SELECT COUNT(*) FROM utilisateur WHERE username = ?', [$username]) > 0) {
        throw biz('DUPLICATE', "L'identifiant « $username » existe déjà");
    }
    $id = DB::insert('utilisateur', [
        'username' => $username, 'nom_complet' => $nom, 'email' => $email, 'role' => $role,
        'actif' => (int) $actif, 'password_hash' => password_hash($pwd, PASSWORD_BCRYPT),
    ]);
    http_response_code(201);
    return utilisateurs_get($id);
}

function utilisateurs_update(int $id): array
{
    $v = new V(request_body());
    $nom = $v->str('nomComplet', ['required' => true, 'max' => 120]);
    $email = $v->str('email', ['max' => 120, 'email' => true, 'emptyToNull' => true]);
    $role = $v->enum('role', ROLES, ['required' => true]);
    $actif = $v->bool('actif');
    $v->check();
    $u = utilisateur_find($id);
    $self = strcasecmp($u['username'], current_username()) === 0;
    if ($self && (!$actif || $role !== 'ADMIN')) {
        throw biz('SELF_MODIFICATION', 'Vous ne pouvez pas désactiver votre compte ni retirer votre propre rôle administrateur');
    }
    DB::update('utilisateur', $id, ['nom_complet' => $nom, 'email' => $email, 'role' => $role, 'actif' => (int) $actif]);
    return utilisateurs_get($id);
}

function utilisateurs_reset_password(int $id): void
{
    $v = new V(request_body());
    $pwd = $v->str('nouveauMotDePasse', ['required' => true, 'min' => 8, 'minMessage' => '8 caractères minimum']);
    $v->check();
    utilisateur_find($id);
    DB::update('utilisateur', $id, ['password_hash' => password_hash($pwd, PASSWORD_BCRYPT)]);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Société
// ---------------------------------------------------------------------------------------------------------------------

/** champ API => [colonne, type] */
function societe_fields(): array
{
    return [
        'code' => ['code', 's'], 'raisonSociale' => ['raison_sociale', 's'], 'ice' => ['ice', 's'],
        'adresse' => ['adresse', 's'], 'ville' => ['ville', 's'], 'codePostal' => ['code_postal', 's'],
        'telephone' => ['telephone', 's'], 'telephone2' => ['telephone2', 's'], 'fax' => ['fax', 's'],
        'codeCommune' => ['code_commune', 's'], 'email' => ['email', 's'], 'siteWeb' => ['site_web', 's'],
        'observation' => ['observation', 's'], 'dateCreation' => ['date_creation', 'd'],
        'dateDebutActivite' => ['date_debut_activite', 'd'], 'dateFinActivite' => ['date_fin_activite', 'd'],
        'typePersonne' => ['type_personne', 's'], 'secteur' => ['secteur', 's'], 'loyerAnnuel' => ['loyer_annuel', 'n'],
        'logo' => ['logo', 's'], 'entete' => ['entete', 's'], 'piedDePage' => ['pied_de_page', 's'],
        'formeJuridique' => ['forme_juridique', 's'], 'patente' => ['patente', 's'],
        'identifiantFiscal' => ['identifiant_fiscal', 's'], 'subdivision' => ['subdivision', 's'], 'rc' => ['rc', 's'],
        'villeRc' => ['ville_rc', 's'], 'cnss' => ['cnss', 's'], 'cnss2' => ['cnss2', 's'],
        'rafReception' => ['raf_reception', 's'], 'tauxCm' => ['taux_cm', 'n'], 'tauxImpot' => ['taux_impot', 'n'],
        'soumisImpot' => ['soumis_impot', 'b'], 'activite' => ['activite', 's'], 'banque' => ['banque', 's'],
        'agenceBancaire' => ['agence_bancaire', 's'], 'rib' => ['rib', 's'], 'swift' => ['swift', 's'],
        'devise' => ['devise', 's'], 'capital' => ['capital', 'n'], 'effectif' => ['effectif', 'i'],
        'autoriserStockNegatif' => ['autoriser_stock_negatif', 'b'], 'ppNom' => ['pp_nom', 's'],
        'ppPrenom' => ['pp_prenom', 's'], 'ppCin' => ['pp_cin', 's'], 'ppQualite' => ['pp_qualite', 's'],
    ];
}

/** Convertit une ligne SQL en réponse selon une table de champs. */
function map_fields(array $row, array $fields): array
{
    $out = [];
    foreach ($fields as $api => [$col, $t]) {
        $v = $row[$col] ?? null;
        switch ($t) {
            case 'n':
                $out[$api] = n($v);
                break;
            case 'i':
                $out[$api] = i($v);
                break;
            case 'b':
                $out[$api] = b($v);
                break;
            default:
                $out[$api] = $v;
        }
    }
    return $out;
}

function societe_row(): array
{
    $s = DB::one('SELECT * FROM societe ORDER BY id LIMIT 1');
    if (!$s) {
        throw notFound('Paramètres société non initialisés');
    }
    return $s;
}

function societe_get(): array
{
    $s = societe_row();
    return ['id' => (int) $s['id']] + map_fields($s, societe_fields());
}

function societe_update(): array
{
    $v = new V(request_body());
    $data = [];
    $data['code'] = $v->str('code', ['max' => 20]);
    $data['raison_sociale'] = $v->str('raisonSociale', ['required' => true, 'max' => 150]);
    $data['ice'] = $v->str('ice', ['pattern' => '/^$|^\d{15}$/', 'patternMessage' => "L'ICE doit contenir 15 chiffres"]);
    $data['adresse'] = $v->str('adresse', ['max' => 255]);
    $data['ville'] = $v->str('ville', ['max' => 80]);
    $data['code_postal'] = $v->str('codePostal', ['max' => 10]);
    $data['telephone'] = $v->str('telephone', ['max' => 30]);
    $data['telephone2'] = $v->str('telephone2', ['max' => 30]);
    $data['fax'] = $v->str('fax', ['max' => 30]);
    $data['code_commune'] = $v->str('codeCommune', ['max' => 20]);
    $data['email'] = $v->str('email', ['max' => 120, 'email' => true]);
    $data['site_web'] = $v->str('siteWeb', ['max' => 120]);
    $data['observation'] = $v->str('observation', ['max' => 2000]);
    $data['date_creation'] = $v->date('dateCreation');
    $data['date_debut_activite'] = $v->date('dateDebutActivite');
    $data['date_fin_activite'] = $v->date('dateFinActivite');
    $data['type_personne'] = $v->enum('typePersonne', ['MORALE', 'PHYSIQUE'], ['required' => true]);
    $data['secteur'] = $v->enum('secteur', ['PRIVE', 'PUBLIC'], ['required' => true]);
    $data['loyer_annuel'] = $v->num('loyerAnnuel', ['required' => true, 'min' => 0]);
    $data['logo'] = $v->str('logo', ['max' => 700000, 'maxMessage' => 'Logo trop volumineux (500 Ko max)']);
    $data['entete'] = $v->str('entete', ['max' => 2000]);
    $data['pied_de_page'] = $v->str('piedDePage', ['max' => 2000]);
    $data['forme_juridique'] = $v->str('formeJuridique', ['max' => 30]);
    $data['patente'] = $v->str('patente', ['max' => 30]);
    $data['identifiant_fiscal'] = $v->str('identifiantFiscal', ['max' => 20]);
    $data['subdivision'] = $v->str('subdivision', ['max' => 60]);
    $data['rc'] = $v->str('rc', ['max' => 30]);
    $data['ville_rc'] = $v->str('villeRc', ['max' => 80]);
    $data['cnss'] = $v->str('cnss', ['max' => 30]);
    $data['cnss2'] = $v->str('cnss2', ['max' => 30]);
    $data['raf_reception'] = $v->str('rafReception', ['max' => 60]);
    $data['taux_cm'] = $v->num('tauxCm', ['required' => true, 'min' => 0, 'max' => 100]);
    $data['taux_impot'] = $v->num('tauxImpot', ['required' => true, 'min' => 0, 'max' => 100]);
    $data['soumis_impot'] = (int) $v->bool('soumisImpot');
    $data['activite'] = $v->str('activite', ['max' => 150]);
    $data['banque'] = $v->str('banque', ['max' => 80]);
    $data['agence_bancaire'] = $v->str('agenceBancaire', ['max' => 80]);
    $data['rib'] = $v->str('rib', ['pattern' => '/^$|^\d{24}$/', 'patternMessage' => 'Le RIB doit contenir 24 chiffres']);
    $data['swift'] = $v->str('swift', ['max' => 20]);
    $data['devise'] = $v->str('devise', ['required' => true, 'min' => 3, 'max' => 3]);
    $data['capital'] = $v->num('capital', ['required' => true, 'min' => 0]);
    $data['effectif'] = $v->int('effectif', ['required' => true, 'min' => 0]);
    $data['autoriser_stock_negatif'] = (int) $v->bool('autoriserStockNegatif');
    $data['pp_nom'] = $v->str('ppNom', ['max' => 80]);
    $data['pp_prenom'] = $v->str('ppPrenom', ['max' => 80]);
    $data['pp_cin'] = $v->str('ppCin', ['max' => 20]);
    $data['pp_qualite'] = $v->str('ppQualite', ['max' => 80]);
    $v->check();
    $s = societe_row();
    DB::update('societe', (int) $s['id'], $data);
    return societe_get();
}

function stock_negatif_autorise(): bool
{
    return b(DB::val('SELECT autoriser_stock_negatif FROM societe ORDER BY id LIMIT 1') ?? 0);
}

// ---------------------------------------------------------------------------------------------------------------------
// Taux de TVA
// ---------------------------------------------------------------------------------------------------------------------

function map_taux(array $t): array
{
    return ['id' => (int) $t['id'], 'taux' => n($t['taux']), 'libelle' => $t['libelle'],
        'actif' => b($t['actif']), 'parDefaut' => b($t['par_defaut'])];
}

function taux_find(int $id): array
{
    $t = DB::one('SELECT * FROM taux_tva WHERE id = ?', [$id]);
    if (!$t) {
        throw notFound('Taux de TVA', $id);
    }
    return $t;
}

function taux_list(): array
{
    return array_map('map_taux', DB::all('SELECT * FROM taux_tva ORDER BY taux DESC'));
}

function taux_read_request(): array
{
    $v = new V(request_body());
    $taux = $v->num('taux', ['required' => true, 'min' => 0, 'max' => 100]);
    $libelle = $v->str('libelle', ['required' => true, 'max' => 50]);
    $actif = $v->bool('actif');
    $parDefaut = $v->bool('parDefaut');
    $v->check();
    return ['taux' => money($taux), 'libelle' => $libelle, 'actif' => (int) $actif, 'par_defaut' => (int) $parDefaut];
}

function taux_create(): array
{
    $data = taux_read_request();
    return DB::tx(function () use ($data) {
        if (DB::val('SELECT COUNT(*) FROM taux_tva WHERE taux = ?', [$data['taux']]) > 0) {
            throw biz('DUPLICATE', 'Ce taux de TVA existe déjà');
        }
        $id = DB::insert('taux_tva', $data);
        if ($data['par_defaut']) {
            DB::run('UPDATE taux_tva SET par_defaut = 0 WHERE id <> ?', [$id]);
        }
        http_response_code(201);
        return map_taux(taux_find($id));
    });
}

function taux_update(int $id): array
{
    $data = taux_read_request();
    return DB::tx(function () use ($id, $data) {
        if (DB::val('SELECT COUNT(*) FROM taux_tva WHERE taux = ? AND id <> ?', [$data['taux'], $id]) > 0) {
            throw biz('DUPLICATE', 'Ce taux de TVA existe déjà');
        }
        taux_find($id);
        DB::update('taux_tva', $id, $data);
        if ($data['par_defaut']) {
            DB::run('UPDATE taux_tva SET par_defaut = 0 WHERE id <> ?', [$id]);
        }
        return map_taux(taux_find($id));
    });
}

function taux_delete(int $id): void
{
    $t = taux_find($id);
    if (b($t['par_defaut'])) {
        throw biz('DATA_INTEGRITY', 'Impossible de supprimer le taux par défaut');
    }
    DB::delete('taux_tva', $id);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Modes de règlement
// ---------------------------------------------------------------------------------------------------------------------

function map_mode(array $m): array
{
    return ['id' => (int) $m['id'], 'code' => $m['code'], 'libelle' => $m['libelle'], 'actif' => b($m['actif'])];
}

function modes_list(): array
{
    return array_map('map_mode', DB::all('SELECT * FROM mode_reglement ORDER BY id'));
}

function modes_update(int $id): array
{
    $v = new V(request_body());
    $libelle = $v->str('libelle', ['required' => true, 'max' => 50]);
    $actif = $v->bool('actif');
    $v->check();
    $m = DB::one('SELECT * FROM mode_reglement WHERE id = ?', [$id]);
    if (!$m) {
        throw notFound('Mode de règlement', $id);
    }
    DB::update('mode_reglement', $id, ['libelle' => $libelle, 'actif' => (int) $actif]);
    return map_mode(DB::one('SELECT * FROM mode_reglement WHERE id = ?', [$id]));
}

// ---------------------------------------------------------------------------------------------------------------------
// Numérotation
// ---------------------------------------------------------------------------------------------------------------------

const TYPE_LIBELLES = [
    'DEVIS' => 'Devis',
    'BON_COMMANDE' => 'Bon de commande',
    'BON_LIVRAISON' => 'Bon de livraison',
    'FACTURE' => 'Facture',
    'AVOIR' => 'Avoir',
    'BC_FOURNISSEUR' => 'Bon de commande fournisseur',
    'RECEPTION' => 'Bon de réception',
    'FACTURE_FOURNISSEUR' => 'Facture fournisseur',
    'AVOIR_FOURNISSEUR' => 'Avoir fournisseur',
    'REGLEMENT_CLIENT' => 'Règlement client',
    'REGLEMENT_FOURNISSEUR' => 'Règlement fournisseur',
    'INVENTAIRE' => 'Inventaire',
    'TRANSFERT' => 'Transfert',
];

function numero_format(array $config, int $annee, int $compteur): string
{
    return $config['prefixe'] . '-' . $annee . '-' . str_pad((string) $compteur, (int) $config['longueur'], '0', STR_PAD_LEFT);
}

function numerotation_config(string $type): array
{
    $c = DB::one('SELECT * FROM numerotation_config WHERE type_document = ?', [$type]);
    if (!$c) {
        throw notFound('Configuration de numérotation absente pour ' . $type);
    }
    return $c;
}

/** Réserve le prochain numéro (dans la transaction de validation : pas de trou). */
function next_numero(string $type, string $date): string
{
    $config = numerotation_config($type);
    $annee = (int) substr($date, 0, 4);
    DB::run('INSERT IGNORE INTO sequence_document (type_document, annee, compteur, created_at, updated_at, version) VALUES (?, ?, 0, ?, ?, 0)',
        [$type, $annee, now_utc(), now_utc()]);
    $seq = DB::one('SELECT * FROM sequence_document WHERE type_document = ? AND annee = ? FOR UPDATE', [$type, $annee]);
    $next = (int) $seq['compteur'] + 1;
    DB::update('sequence_document', (int) $seq['id'], ['compteur' => $next]);
    return numero_format($config, $annee, $next);
}

function map_numerotation(array $c): array
{
    $annee = (int) date('Y');
    $current = (int) (DB::val('SELECT compteur FROM sequence_document WHERE type_document = ? AND annee = ?',
        [$c['type_document'], $annee]) ?? 0);
    return [
        'id' => (int) $c['id'],
        'typeDocument' => $c['type_document'],
        'libelle' => TYPE_LIBELLES[$c['type_document']] ?? $c['type_document'],
        'prefixe' => $c['prefixe'],
        'longueur' => (int) $c['longueur'],
        'prochainNumero' => numero_format($c, $annee, $current + 1),
    ];
}

function numerotation_list(): array
{
    return array_map('map_numerotation', DB::all('SELECT * FROM numerotation_config ORDER BY id'));
}

function numerotation_update(string $type): array
{
    if (!isset(TYPE_LIBELLES[$type])) {
        throw badRequest('type de document inconnu');
    }
    $v = new V(request_body());
    $prefixe = $v->str('prefixe', ['required' => true, 'pattern' => '/^[A-Z0-9]{1,10}$/',
        'patternMessage' => 'Majuscules et chiffres, 10 caractères max']);
    $longueur = $v->int('longueur', ['required' => true, 'min' => 3, 'max' => 10]);
    $v->check();
    $c = numerotation_config($type);
    DB::update('numerotation_config', (int) $c['id'], ['prefixe' => $prefixe, 'longueur' => $longueur]);
    return map_numerotation(numerotation_config($type));
}
