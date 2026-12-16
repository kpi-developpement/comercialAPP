<?php
/**
 * Règlements clients / fournisseurs, affectations aux factures, soldes et échéancier.
 */

const STATUTS_REGLEMENT = ['EN_PORTEFEUILLE', 'REMIS_EN_BANQUE', 'ENCAISSE', 'IMPAYE'];
const TRANSITIONS_REGLEMENT = [
    'EN_PORTEFEUILLE' => ['REMIS_EN_BANQUE', 'ENCAISSE', 'IMPAYE'],
    'REMIS_EN_BANQUE' => ['ENCAISSE', 'IMPAYE'],
    'ENCAISSE' => [],
    'IMPAYE' => [],
];

function sens_of(string $path): string
{
    if ($path === 'clients') {
        return 'CLIENT';
    }
    if ($path === 'fournisseurs') {
        return 'FOURNISSEUR';
    }
    throw badRequest('Sens de règlement inconnu : ' . $path);
}

function sens_cfg(string $sens): array
{
    return doc_cfg($sens === 'CLIENT' ? 'ventes' : 'achats');
}

function est_titre(string $mode): bool
{
    return $mode === 'CHEQUE' || $mode === 'EFFET';
}

function map_reglement(array $r): array
{
    $aff = DB::all('SELECT * FROM reglement_affectation WHERE reglement_id = ? ORDER BY id', [(int) $r['id']]);
    return [
        'id' => (int) $r['id'], 'numero' => $r['numero'], 'sens' => $r['sens'], 'tiersId' => (int) $r['tiers_id'],
        'tiersNom' => $r['tiers_nom'], 'dateReglement' => $r['date_reglement'], 'mode' => $r['mode'],
        'montant' => n($r['montant']), 'montantAffecte' => n($r['montant_affecte']),
        'montantNonAffecte' => money((float) $r['montant'] - (float) $r['montant_affecte']),
        'reference' => $r['reference'], 'banque' => $r['banque'], 'dateEcheance' => $r['date_echeance'],
        'statut' => $r['statut'], 'notes' => $r['notes'],
        'affectations' => array_map(function ($a) {
            return ['id' => (int) $a['id'], 'documentId' => (int) $a['document_id'],
                'documentNumero' => $a['document_numero'], 'montant' => n($a['montant'])];
        }, $aff),
        'createdBy' => $r['created_by'], 'createdAt' => iso_instant($r['created_at']),
    ];
}

function reglement_find(string $sens, int $id, bool $lock = false): array
{
    $r = DB::one('SELECT * FROM reglement WHERE id = ? AND sens = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $sens]);
    if (!$r) {
        throw notFound('Règlement', $id);
    }
    return $r;
}

function reglements_search(string $path): array
{
    $sens = sens_of($path);
    $where = ['sens = ?'];
    $params = [$sens];
    where_like($where, $params, q_str('search'), ['numero', 'tiers_nom', 'reference', 'banque']);
    where_eq($where, $params, 'tiers_id', q_int('tiersId'));
    where_eq($where, $params, 'mode', q_enum('mode', TYPES_REGLEMENT));
    where_eq($where, $params, 'statut', q_enum('statut', STATUTS_REGLEMENT));
    where_between($where, $params, 'date_reglement', q_date('dateDebut'), q_date('dateFin'));
    return paginate('SELECT * FROM reglement' . where_sql($where), $params, [
        'numero' => 'numero', 'dateReglement' => 'date_reglement', 'tiersNom' => 'tiers_nom',
        'dateEcheance' => 'date_echeance', 'montant' => 'montant', 'mode' => 'mode', 'statut' => 'statut', '__id' => 'id',
    ], 'dateReglement,desc', 'map_reglement');
}

function reglements_get(string $path, int $id): array
{
    return map_reglement(reglement_find(sens_of($path), $id));
}

function read_affectations(V $v, bool $required): array
{
    $opts = $required ? ['required' => true] : [];
    return $v->each('affectations', $v->arr('affectations', $opts), function (V $a) {
        return ['documentId' => $a->id('documentId', ['required' => true]),
            'montant' => $a->num('montant', ['required' => true, 'min' => 0, 'minExclusive' => true])];
    });
}

/** Applique les affectations demandées à un règlement (règles : même tiers, facture validée, reste à payer). */
function reglement_affecter(string $sens, int $reglementId, array $demandes): void
{
    $r = reglement_find($sens, $reglementId, true);
    $cfg = sens_cfg($sens);
    $total = 0.0;
    foreach ($demandes as $d) {
        $total += (float) $d['montant'];
    }
    $nonAffecte = money((float) $r['montant'] - (float) $r['montant_affecte']);
    if (money($total) > $nonAffecte + 1e-9) {
        throw biz('PAYMENT_ALLOCATION_INVALID', 'Le total affecté dépasse le montant disponible du règlement');
    }
    $affecte = (float) $r['montant_affecte'];
    foreach ($demandes as $d) {
        $f = facture_find($cfg, $d['documentId']);
        if ((int) $f['tiers_id'] !== (int) $r['tiers_id']) {
            throw biz('PAYMENT_ALLOCATION_INVALID', 'La facture ' . $f['numero'] . ' appartient à un autre tiers');
        }
        $montant = money($d['montant']);
        $reste = money((float) $f['total_ttc'] - (float) $f['montant_regle']);
        if ($montant > $reste + 1e-9) {
            throw biz('PAYMENT_ALLOCATION_INVALID', 'Le montant affecté à ' . $f['numero'] . ' dépasse son reste à payer');
        }
        facture_appliquer_reglement($cfg, (int) $f['id'], $montant);
        DB::insert('reglement_affectation', ['reglement_id' => $reglementId, 'document_id' => (int) $f['id'],
            'document_numero' => $f['numero'], 'montant' => $montant]);
        $affecte = money($affecte + $montant);
    }
    DB::update('reglement', $reglementId, ['montant_affecte' => $affecte]);
}

function reglements_create(string $path): array
{
    $sens = sens_of($path);
    $v = new V(request_body());
    $tiersId = $v->id('tiersId', ['required' => true]);
    $date = $v->date('dateReglement', ['required' => true]);
    $mode = $v->enum('mode', TYPES_REGLEMENT, ['required' => true]);
    $montant = $v->num('montant', ['required' => true, 'min' => 0, 'minExclusive' => true]);
    $reference = $v->str('reference', ['max' => 50]);
    $banque = $v->str('banque', ['max' => 80]);
    $echeance = $v->date('dateEcheance');
    $notes = $v->str('notes', ['max' => 2000]);
    $affectations = read_affectations($v, false);
    $v->check();
    return DB::tx(function () use ($sens, $tiersId, $date, $mode, $montant, $reference, $banque, $echeance, $notes, $affectations) {
        $tiers = tiers_find($sens === 'CLIENT' ? 'clients' : 'fournisseurs', $tiersId);
        $titre = est_titre($mode);
        if ($titre && blank($reference)) {
            throw biz('VALIDATION_ERROR', "Le numéro du chèque / de l'effet est obligatoire");
        }
        $numero = next_numero($sens === 'CLIENT' ? 'REGLEMENT_CLIENT' : 'REGLEMENT_FOURNISSEUR', $date);
        $id = DB::insert('reglement', [
            'numero' => $numero, 'sens' => $sens, 'tiers_id' => (int) $tiers['id'], 'tiers_nom' => $tiers['raison_sociale'],
            'date_reglement' => $date, 'mode' => $mode, 'montant' => money($montant), 'montant_affecte' => 0,
            'reference' => $reference, 'banque' => $banque,
            'date_echeance' => $titre ? ($echeance ?? $date) : null,
            'statut' => $titre ? 'EN_PORTEFEUILLE' : 'ENCAISSE', 'notes' => $notes,
        ]);
        reglement_affecter($sens, $id, $affectations);
        http_response_code(201);
        return map_reglement(reglement_find($sens, $id));
    });
}

function reglements_affecter(string $path, int $id): array
{
    $sens = sens_of($path);
    $v = new V(request_body());
    $affectations = read_affectations($v, true);
    $v->check();
    return DB::tx(function () use ($sens, $id, $affectations) {
        $r = reglement_find($sens, $id, true);
        if ($r['statut'] === 'IMPAYE') {
            throw biz('PAYMENT_STATUS_INVALID', 'Un règlement impayé ne peut pas être affecté');
        }
        reglement_affecter($sens, $id, $affectations);
        return map_reglement(reglement_find($sens, $id));
    });
}

function reglement_annuler_affectations(string $sens, int $id): void
{
    $cfg = sens_cfg($sens);
    foreach (DB::all('SELECT * FROM reglement_affectation WHERE reglement_id = ?', [$id]) as $a) {
        facture_appliquer_reglement($cfg, (int) $a['document_id'], -(float) $a['montant']);
    }
}

function reglements_statut(string $path, int $id): array
{
    $sens = sens_of($path);
    $v = new V(request_body());
    $statut = $v->enum('statut', STATUTS_REGLEMENT, ['required' => true]);
    $v->check();
    return DB::tx(function () use ($sens, $id, $statut) {
        $r = reglement_find($sens, $id, true);
        if (!in_array($statut, TRANSITIONS_REGLEMENT[$r['statut']] ?? [], true)) {
            throw biz('PAYMENT_STATUS_INVALID', 'Passage de ' . $r['statut'] . ' à ' . $statut . ' impossible');
        }
        if ($statut === 'IMPAYE') {
            reglement_annuler_affectations($sens, $id);
        }
        DB::update('reglement', $id, ['statut' => $statut]);
        return map_reglement(reglement_find($sens, $id));
    });
}

function reglements_delete(string $path, int $id): void
{
    $sens = sens_of($path);
    DB::tx(function () use ($sens, $id) {
        $r = reglement_find($sens, $id, true);
        if ($r['statut'] !== 'IMPAYE') {
            reglement_annuler_affectations($sens, $id);
        }
        DB::run('DELETE FROM reglement_affectation WHERE reglement_id = ?', [$id]);
        DB::delete('reglement', $id);
    });
    http_response_code(204);
}

function reglements_solde(string $path, int $tiersId): array
{
    $sens = sens_of($path);
    tiers_find($sens === 'CLIENT' ? 'clients' : 'fournisseurs', $tiersId);
    $cfg = sens_cfg($sens);
    $e = doc_encours($cfg, $tiersId);
    $nonAffecte = (float) DB::val("SELECT COALESCE(SUM(montant - montant_affecte), 0) FROM reglement WHERE sens = ? AND tiers_id = ? AND statut <> 'IMPAYE'", [$sens, $tiersId]);
    return [
        'tiersId' => $tiersId,
        'totalFactures' => money($e['factures']),
        'totalAvoirs' => money($e['avoirs']),
        'totalRegle' => money($e['regle']),
        'reglementsNonAffectes' => money($nonAffecte),
        'solde' => money($e['factures'] - $e['avoirs'] - $e['regle'] - $nonAffecte),
        'facturesNonSoldees' => factures_non_soldees($cfg, $tiersId),
    ];
}

function reglements_echeancier(string $path): array
{
    $sens = sens_of($path);
    $cfg = sens_cfg($sens);
    $avant = q_bool('enRetard') ? today() : q_date('echeanceAvant');
    [$where, $params] = doc_filters(facture_type($cfg), [
        'search' => q_str('search'), 'tiersId' => q_int('tiersId'), 'nonSoldee' => true, 'echeanceAvant' => $avant,
    ]);
    return paginate('SELECT * FROM ' . $cfg['table'] . where_sql($where), $params, doc_sort_map(),
        'dateEcheance,asc', 'map_doc_summary');
}
