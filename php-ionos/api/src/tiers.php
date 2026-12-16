<?php
/**
 * Clients, fournisseurs (avec interlocuteurs), catalogue de suggestions et statistiques de vente client.
 */

const TYPES_REGLEMENT = ['ESPECES', 'CHEQUE', 'EFFET', 'VIREMENT', 'CARTE'];

/** champ API => [colonne, type, règles de validation] */
function client_fields(): array
{
    return [
        'code' => ['code', 's', ['required' => true, 'max' => 30]],
        'raisonSociale' => ['raison_sociale', 's', ['required' => true, 'max' => 150]],
        'prospect' => ['prospect', 'b', []],
        'bloque' => ['bloque', 'b', []],
        'arbitrage' => ['arbitrage', 'b', []],
        'groupeSocietes' => ['groupe_societes', 'b', []],
        'codeGroupe' => ['code_groupe', 's', ['max' => 30]],
        'typeClient' => ['type_client', 'e', ['required' => true, 'values' => ['COMPTANT', 'DEPOSITAIRE', 'A_TERME', 'AUTRE']]],
        'risque' => ['risque', 'e', ['required' => true, 'values' => ['NORMAL', 'LITIGIEUX', 'RISQUE']]],
        'ice' => ['ice', 's', ['pattern' => '/^$|^\d{15}$/', 'patternMessage' => "L'ICE doit contenir 15 chiffres"]],
        'identifiantFiscal' => ['identifiant_fiscal', 's', ['max' => 20]],
        'rc' => ['rc', 's', ['max' => 30]],
        'patente' => ['patente', 's', ['max' => 30]],
        'cnss' => ['cnss', 's', ['max' => 30]],
        'cin' => ['cin', 's', ['max' => 20]],
        'adresse' => ['adresse', 's', ['max' => 255]],
        'pays' => ['pays', 's', ['required' => true, 'max' => 60]],
        'ville' => ['ville', 's', ['max' => 80]],
        'codePostal' => ['code_postal', 's', ['max' => 10]],
        'telephone' => ['telephone', 's', ['max' => 30]],
        'telephone2' => ['telephone2', 's', ['max' => 30]],
        'fax' => ['fax', 's', ['max' => 30]],
        'email' => ['email', 's', ['max' => 120, 'email' => true]],
        'siteWeb' => ['site_web', 's', ['max' => 120]],
        'devise' => ['devise', 's', ['required' => true, 'min' => 3, 'max' => 3]],
        'representant' => ['representant', 's', ['max' => 80]],
        'depotId' => ['depot_id', 'i', []],
        'activite' => ['activite', 's', ['max' => 150]],
        'categorie' => ['categorie', 's', ['max' => 60]],
        'journal' => ['journal', 's', ['max' => 30]],
        'compteComptable' => ['compte_comptable', 's', ['max' => 30]],
        'emailRelance' => ['email_relance', 's', ['max' => 120, 'email' => true]],
        'modeLivraison' => ['mode_livraison', 's', ['max' => 60]],
        'modeReglementDefaut' => ['mode_reglement_defaut', 'e', ['values' => TYPES_REGLEMENT]],
        'delaiPaiement' => ['delai_paiement', 'i', ['required' => true, 'min' => 0, 'max' => 365]],
        'remiseDefaut' => ['remise_defaut', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'escompte' => ['escompte', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'plafondCredit' => ['plafond_credit', 'n', ['required' => true, 'min' => 0]],
        'dateDebutProspect' => ['date_debut_prospect', 'd', []],
        'dateDebutActivite' => ['date_debut_activite', 'd', []],
        'dateFinActivite' => ['date_fin_activite', 'd', []],
        'dateCreationSociete' => ['date_creation_societe', 'd', []],
        'dateFinSociete' => ['date_fin_societe', 'd', []],
        'notes' => ['notes', 's', ['max' => 2000]],
        'actif' => ['actif', 'b', []],
    ];
}

function fournisseur_fields(): array
{
    return [
        'code' => ['code', 's', ['required' => true, 'max' => 30]],
        'raisonSociale' => ['raison_sociale', 's', ['required' => true, 'max' => 150]],
        'codeGroupe' => ['code_groupe', 's', ['max' => 30]],
        'typeFournisseur' => ['type_fournisseur', 'e', ['required' => true, 'values' => ['COMPTANT', 'A_TERME']]],
        'adresse' => ['adresse', 's', ['max' => 255]],
        'pays' => ['pays', 's', ['required' => true, 'max' => 60]],
        'ville' => ['ville', 's', ['max' => 80]],
        'codePostal' => ['code_postal', 's', ['max' => 10]],
        'nationalite' => ['nationalite', 's', ['max' => 60]],
        'telephone' => ['telephone', 's', ['max' => 30]],
        'telephone2' => ['telephone2', 's', ['max' => 30]],
        'fax' => ['fax', 's', ['max' => 30]],
        'email' => ['email', 's', ['max' => 120, 'email' => true]],
        'siteWeb' => ['site_web', 's', ['max' => 120]],
        'activite' => ['activite', 's', ['max' => 150]],
        'devise' => ['devise', 's', ['required' => true, 'min' => 3, 'max' => 3]],
        'categorie' => ['categorie', 's', ['max' => 60]],
        'dateDebutActivite' => ['date_debut_activite', 'd', []],
        'dateFinActivite' => ['date_fin_activite', 'd', []],
        'notes' => ['notes', 's', ['max' => 2000]],
        'actif' => ['actif', 'b', []],
        'formeJuridique' => ['forme_juridique', 's', ['max' => 30]],
        'rc' => ['rc', 's', ['max' => 30]],
        'patente' => ['patente', 's', ['max' => 30]],
        'capital' => ['capital', 'n', ['required' => true, 'min' => 0]],
        'ice' => ['ice', 's', ['pattern' => '/^$|^\d{15}$/', 'patternMessage' => "L'ICE doit contenir 15 chiffres"]],
        'identifiantFiscal' => ['identifiant_fiscal', 's', ['max' => 20]],
        'cnss' => ['cnss', 's', ['max' => 30]],
        'effectif' => ['effectif', 'i', ['required' => true, 'min' => 0]],
        'nonResident' => ['non_resident', 'b', []],
        'commercant' => ['commercant', 'b', []],
        'dateCreationSociete' => ['date_creation_societe', 'd', []],
        'validationSuperviseur' => ['validation_superviseur', 'b', []],
        'modeLivraison' => ['mode_livraison', 's', ['max' => 60]],
        'delaiLivraisonMin' => ['delai_livraison_min', 'i', ['required' => true, 'min' => 0, 'max' => 365]],
        'delaiLivraisonMax' => ['delai_livraison_max', 'i', ['required' => true, 'min' => 0, 'max' => 365]],
        'modeReglementDefaut' => ['mode_reglement_defaut', 'e', ['values' => TYPES_REGLEMENT]],
        'conditionPaiement' => ['condition_paiement', 's', ['max' => 80]],
        'commentairePaiement' => ['commentaire_paiement', 's', ['max' => 2000]],
        'plafondDecouvert' => ['plafond_decouvert', 'n', ['required' => true, 'min' => 0]],
        'delaiPaiement' => ['delai_paiement', 'i', ['required' => true, 'min' => 0, 'max' => 365]],
        'plafondRemise' => ['plafond_remise', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'remiseDefaut' => ['remise_defaut', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'escompte' => ['escompte', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'imputationTva' => ['imputation_tva', 's', ['max' => 30]],
        'codeTva' => ['code_tva', 'n', ['required' => true, 'min' => 0, 'max' => 100]],
        'codeIntegration' => ['code_integration', 's', ['max' => 30]],
        'attestationNumero' => ['attestation_numero', 's', ['max' => 50]],
        'attestationDate' => ['attestation_date', 'd', []],
        'attestationValidite' => ['attestation_validite', 'd', []],
    ];
}

/** Valide le corps selon la table de champs et renvoie les données colonne => valeur. */
function read_fields(V $v, array $fields): array
{
    $data = [];
    foreach ($fields as $api => [$col, $t, $rules]) {
        switch ($t) {
            case 's':
                $data[$col] = $v->str($api, $rules);
                break;
            case 'b':
                $data[$col] = (int) $v->bool($api);
                break;
            case 'i':
                $data[$col] = $v->int($api, $rules);
                break;
            case 'n':
                $val = $v->num($api, $rules);
                $data[$col] = $val === null ? null : money($val);
                break;
            case 'd':
                $data[$col] = $v->date($api, $rules);
                break;
            case 'e':
                $data[$col] = $v->enum($api, $rules['values'], $rules);
                break;
        }
    }
    return $data;
}

function map_with_fields(array $row, array $fields): array
{
    $out = ['id' => (int) $row['id']];
    foreach ($fields as $api => [$col, $t]) {
        $v = $row[$col] ?? null;
        switch ($t) {
            case 'b':
                $out[$api] = b($v);
                break;
            case 'i':
                $out[$api] = i($v);
                break;
            case 'n':
                $out[$api] = n($v);
                break;
            default:
                $out[$api] = $v;
        }
    }
    return $out;
}

function tiers_table(string $kind): string
{
    return $kind === 'clients' ? 'client' : 'fournisseur';
}

function tiers_label(string $kind): string
{
    return $kind === 'clients' ? 'Client' : 'Fournisseur';
}

function tiers_search(string $kind): array
{
    $table = tiers_table($kind);
    $where = ['supprime = 0'];
    $params = [];
    where_like($where, $params, q_str('search'), ['code', 'raison_sociale', 'ice', 'telephone']);
    where_like($where, $params, q_str('ville'), ['ville']);
    $actif = q_bool('actif');
    where_eq($where, $params, 'actif', $actif === null ? null : (int) $actif);
    $isClient = $kind === 'clients';
    return paginate('SELECT * FROM ' . $table . where_sql($where), $params, [
        'code' => 'code', 'raisonSociale' => 'raison_sociale', 'ville' => 'ville', 'ice' => 'ice',
        'telephone' => 'telephone', 'email' => 'email', 'actif' => 'actif', 'createdAt' => 'created_at', '__id' => 'id',
    ], 'raisonSociale,asc', function ($t) use ($isClient) {
        return [
            'id' => (int) $t['id'], 'code' => $t['code'], 'raisonSociale' => $t['raison_sociale'], 'ice' => $t['ice'],
            'ville' => $t['ville'], 'telephone' => $t['telephone'], 'email' => $t['email'], 'actif' => b($t['actif']),
            'prospect' => $isClient ? b($t['prospect']) : null,
            'bloque' => $isClient ? b($t['bloque']) : null,
        ];
    });
}

function tiers_find(string $kind, int $id): array
{
    $t = DB::one('SELECT * FROM ' . tiers_table($kind) . ' WHERE id = ? AND supprime = 0', [$id]);
    if (!$t) {
        throw notFound(tiers_label($kind), $id);
    }
    return $t;
}

function tiers_get(string $kind, int $id): array
{
    $t = tiers_find($kind, $id);
    if ($kind === 'clients') {
        $out = map_with_fields($t, client_fields());
        $out['createdAt'] = iso_instant($t['created_at']);
        return $out;
    }
    $out = map_with_fields($t, fournisseur_fields());
    $contacts = DB::all('SELECT * FROM fournisseur_contact WHERE fournisseur_id = ? ORDER BY id', [$id]);
    $out['contacts'] = array_map(function ($c) {
        return ['id' => (int) $c['id'], 'nom' => $c['nom'], 'prenom' => $c['prenom'], 'fonction' => $c['fonction'],
            'telephone' => $c['telephone'], 'email' => $c['email']];
    }, $contacts);
    $out['situationFiscaleReguliere'] = $t['attestation_validite'] !== null && $t['attestation_validite'] >= today();
    $out['createdAt'] = iso_instant($t['created_at']);
    return $out;
}

function tiers_save(string $kind, ?int $id): array
{
    $table = tiers_table($kind);
    $v = new V(request_body());
    $data = read_fields($v, $kind === 'clients' ? client_fields() : fournisseur_fields());
    $contacts = [];
    if ($kind === 'fournisseurs') {
        $contacts = $v->each('contacts', $v->arr('contacts'), function (V $c) {
            return [
                'nom' => $c->str('nom', ['required' => true, 'requiredMessage' => "Nom de l'interlocuteur obligatoire", 'max' => 80]),
                'prenom' => $c->str('prenom', ['max' => 80]),
                'fonction' => $c->str('fonction', ['max' => 80]),
                'telephone' => $c->str('telephone', ['max' => 30]),
                'email' => $c->str('email', ['max' => 120, 'email' => true]),
            ];
        });
    }
    $v->check();
    $data['code'] = trim($data['code']);
    $excl = $id === null ? '' : ' AND id <> ' . $id;
    if (DB::val('SELECT COUNT(*) FROM ' . $table . ' WHERE LOWER(code) = LOWER(?)' . $excl, [$data['code']]) > 0) {
        throw biz('DUPLICATE', 'Le code ' . ($kind === 'clients' ? 'client' : 'fournisseur') . ' « ' . $data['code'] . ' » existe déjà');
    }
    if ($kind === 'clients' && $data['depot_id'] !== null
        && !DB::one('SELECT id FROM depot WHERE id = ?', [$data['depot_id']])) {
        throw notFound('Dépôt', $data['depot_id']);
    }
    return DB::tx(function () use ($kind, $table, $id, $data, $contacts) {
        if ($id === null) {
            $data['supprime'] = 0;
            $id = DB::insert($table, $data);
            http_response_code(201);
        } else {
            tiers_find($kind, $id);
            DB::update($table, $id, $data);
        }
        if ($kind === 'fournisseurs') {
            DB::run('DELETE FROM fournisseur_contact WHERE fournisseur_id = ?', [$id]);
            foreach ($contacts as $c) {
                $c['fournisseur_id'] = $id;
                DB::insert('fournisseur_contact', $c);
            }
        }
        return tiers_get($kind, $id);
    });
}

function tiers_delete(string $kind, int $id): void
{
    tiers_find($kind, $id);
    DB::update(tiers_table($kind), $id, ['supprime' => 1, 'actif' => 0]);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Suggestions de produits (catalogue client)
// ---------------------------------------------------------------------------------------------------------------------

function map_suggestion(array $s): array
{
    return ['id' => (int) $s['id'], 'articleId' => (int) $s['article_id'], 'code' => $s['code'],
        'designation' => $s['designation'], 'prixVenteHt' => n($s['prix_vente_ht'])];
}

function suggestions_list(int $clientId): array
{
    tiers_find('clients', $clientId);
    return array_map('map_suggestion', DB::all(
        'SELECT s.id, s.article_id, a.code, a.designation, a.prix_vente_ht FROM client_article_suggere s '
        . 'JOIN article a ON a.id = s.article_id WHERE s.client_id = ? ORDER BY s.id', [$clientId]));
}

function suggestions_add(int $clientId): array
{
    $v = new V(request_body());
    $articleId = $v->id('articleId', ['required' => true]);
    $v->check();
    tiers_find('clients', $clientId);
    $a = article_find($articleId);
    if (DB::val('SELECT COUNT(*) FROM client_article_suggere WHERE client_id = ? AND article_id = ?', [$clientId, $articleId]) > 0) {
        throw biz('DUPLICATE', "L'article " . $a['code'] . ' est déjà suggéré à ce client');
    }
    $id = DB::insert('client_article_suggere', ['client_id' => $clientId, 'article_id' => $articleId]);
    http_response_code(201);
    return map_suggestion(['id' => $id, 'article_id' => $articleId, 'code' => $a['code'],
        'designation' => $a['designation'], 'prix_vente_ht' => $a['prix_vente_ht']]);
}

function suggestions_remove(int $clientId, int $suggestionId): void
{
    $s = DB::one('SELECT id FROM client_article_suggere WHERE id = ? AND client_id = ?', [$suggestionId, $clientId]);
    if (!$s) {
        throw notFound('Suggestion', $suggestionId);
    }
    DB::delete('client_article_suggere', $suggestionId);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Statistiques de vente d'un client
// ---------------------------------------------------------------------------------------------------------------------

const STATUTS_VALIDES_SQL = "('VALIDE','TRANSFORME_PARTIEL','TRANSFORME')";

function stats_produits_vendus(int $clientId): array
{
    $rows = DB::all(
        "SELECT l.article_id, l.article_code AS code, MAX(l.designation) AS designation, "
        . "SUM(CASE WHEN d.type = 'FACTURE' THEN l.quantite ELSE -l.quantite END) AS quantite, "
        . "SUM(CASE WHEN d.type = 'FACTURE' THEN l.montant_ht ELSE -l.montant_ht END) AS montant_ht, "
        . "COUNT(DISTINCT CASE WHEN d.type = 'FACTURE' THEN d.id END) AS nb_factures, "
        . "MAX(d.date_document) AS derniere_vente "
        . "FROM document_vente_ligne l JOIN document_vente d ON d.id = l.document_id "
        . "WHERE d.tiers_id = ? AND d.type IN ('FACTURE','AVOIR') AND d.statut IN " . STATUTS_VALIDES_SQL
        . " AND l.article_id IS NOT NULL GROUP BY l.article_id, l.article_code ORDER BY montant_ht DESC",
        [$clientId]);
    return array_map(function ($r) {
        return ['articleId' => (int) $r['article_id'], 'code' => $r['code'], 'designation' => $r['designation'],
            'quantite' => qty($r['quantite']), 'montantHt' => money($r['montant_ht']),
            'nbFactures' => (int) $r['nb_factures'], 'derniereVente' => $r['derniere_vente']];
    }, $rows);
}

function stats_factures_produit(int $clientId, int $articleId): array
{
    $rows = DB::all(
        "SELECT d.id AS document_id, d.type, d.numero, d.date_document, l.prix_unitaire_ht, l.quantite, l.montant_ht "
        . "FROM document_vente_ligne l JOIN document_vente d ON d.id = l.document_id "
        . "WHERE d.tiers_id = ? AND l.article_id = ? AND d.type IN ('FACTURE','AVOIR') AND d.statut IN "
        . STATUTS_VALIDES_SQL . " ORDER BY d.date_document DESC, d.id DESC", [$clientId, $articleId]);
    return array_map(function ($r) {
        $sign = $r['type'] === 'AVOIR' ? -1 : 1;
        return ['documentId' => (int) $r['document_id'], 'type' => $r['type'], 'numero' => $r['numero'],
            'dateDocument' => $r['date_document'], 'prixUnitaireHt' => n($r['prix_unitaire_ht']),
            'quantite' => $sign * (float) $r['quantite'], 'montantHt' => $sign * (float) $r['montant_ht']];
    }, $rows);
}

function stats_ca_annuel(int $clientId): array
{
    $fin = q_int('a') ?? (int) date('Y');
    $debut = q_int('de') ?? $fin - 2;
    if ($fin < $debut || $fin - $debut > 50) {
        throw biz('VALIDATION_ERROR', "Intervalle d'années invalide");
    }
    $rows = DB::all(
        "SELECT YEAR(d.date_document) AS annee, SUM(CASE WHEN d.type = 'FACTURE' THEN d.total_ttc ELSE -d.total_ttc END) AS montant "
        . "FROM document_vente d WHERE d.tiers_id = ? AND d.type IN ('FACTURE','AVOIR') AND d.statut IN " . STATUTS_VALIDES_SQL
        . " AND d.date_document BETWEEN ? AND ? GROUP BY YEAR(d.date_document)",
        [$clientId, $debut . '-01-01', $fin . '-12-31']);
    $par = [];
    foreach ($rows as $r) {
        $par[(int) $r['annee']] = $r['montant'];
    }
    $out = [];
    for ($a = $debut; $a <= $fin; $a++) {
        $out[] = ['annee' => $a, 'montantTtc' => money($par[$a] ?? 0)];
    }
    return $out;
}
