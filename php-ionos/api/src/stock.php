<?php
/**
 * Stock : moteur de mouvements (PUMP), dépôts, état / alertes / valorisation, journal, inventaires, transferts.
 */

const TYPES_MOUVEMENT = ['ENTREE_ACHAT', 'SORTIE_VENTE', 'RETOUR_CLIENT', 'RETOUR_FOURNISSEUR',
    'TRANSFERT_ENTREE', 'TRANSFERT_SORTIE', 'AJUSTEMENT_INVENTAIRE'];
const STATUTS_OPERATION = ['BROUILLON', 'VALIDE', 'ANNULE'];

// ---------------------------------------------------------------------------------------------------------------------
// Moteur de stock
// ---------------------------------------------------------------------------------------------------------------------

/** Ligne stock_article_depot verrouillée (créée si absente). */
function stock_lock(int $articleId, int $depotId): array
{
    DB::run('INSERT IGNORE INTO stock_article_depot (article_id, depot_id, quantite, created_at, updated_at, version) VALUES (?, ?, 0, ?, ?, 0)',
        [$articleId, $depotId, now_utc(), now_utc()]);
    return DB::one('SELECT * FROM stock_article_depot WHERE article_id = ? AND depot_id = ? FOR UPDATE', [$articleId, $depotId]);
}

function stock_quantite(int $articleId, int $depotId): float
{
    return (float) (DB::val('SELECT quantite FROM stock_article_depot WHERE article_id = ? AND depot_id = ?', [$articleId, $depotId]) ?? 0);
}

function pump_calculer(float $stockTotal, float $ancienPump, float $qteEntree, float $cout): float
{
    if ($stockTotal <= 0) {
        return qty($cout);
    }
    $den = $stockTotal + $qteEntree;
    if ($den <= 0) {
        return qty($cout);
    }
    return qty(($stockTotal * $ancienPump + $qteEntree * $cout) / $den);
}

/**
 * $op : articleId, depotId, quantite (>0), coutUnitaire (?float), type, recalculerPump, referenceType,
 *       referenceId, referenceNumero, libelle
 */
function stock_entree(array $op): void
{
    $a = article_info($op['articleId']);
    if ($a['type'] !== 'STOCKE' || $op['quantite'] <= 0) {
        return;
    }
    $stock = stock_lock($op['articleId'], $op['depotId']);
    $pump = (float) $a['pump'];
    if (!empty($op['recalculerPump'])) {
        $total = (float) DB::val('SELECT COALESCE(SUM(quantite), 0) FROM stock_article_depot WHERE article_id = ?', [$op['articleId']]);
        $pump = pump_calculer($total, (float) $a['pump'], $op['quantite'], (float) ($op['coutUnitaire'] ?? 0));
        DB::update('article', (int) $a['id'], ['pump' => $pump]);
    }
    $apres = qty((float) $stock['quantite'] + $op['quantite']);
    DB::update('stock_article_depot', (int) $stock['id'], ['quantite' => $apres]);
    $cout = $op['coutUnitaire'] ?? (float) $a['pump'];
    stock_journaliser($op, $op['quantite'], $cout, $apres, $pump);
}

function stock_sortie(array $op): void
{
    $a = article_info($op['articleId']);
    if ($a['type'] !== 'STOCKE' || $op['quantite'] <= 0) {
        return;
    }
    $stock = stock_lock($op['articleId'], $op['depotId']);
    if ((float) $stock['quantite'] < $op['quantite'] && !stock_negatif_autorise()) {
        throw biz('STOCK_INSUFFICIENT', 'Stock insuffisant pour ' . $a['code'] . ' – ' . $a['designation']
            . ' : disponible ' . plain($stock['quantite']) . ', demandé ' . plain($op['quantite']));
    }
    $apres = qty((float) $stock['quantite'] - $op['quantite']);
    DB::update('stock_article_depot', (int) $stock['id'], ['quantite' => $apres]);
    stock_journaliser($op, -$op['quantite'], (float) $a['pump'], $apres, (float) $a['pump']);
}

function stock_ajuster(array $op, float $ecart): void
{
    $a = article_info($op['articleId']);
    if ($a['type'] !== 'STOCKE' || $ecart == 0) {
        return;
    }
    $stock = stock_lock($op['articleId'], $op['depotId']);
    $apres = qty((float) $stock['quantite'] + $ecart);
    DB::update('stock_article_depot', (int) $stock['id'], ['quantite' => $apres]);
    stock_journaliser($op, $ecart, (float) $a['pump'], $apres, (float) $a['pump']);
}

function stock_journaliser(array $op, float $qteSignee, float $cout, float $stockApres, float $pumpApres): void
{
    $defaults = [
        'ENTREE_ACHAT' => 'Entrée achat', 'SORTIE_VENTE' => 'Sortie vente', 'RETOUR_CLIENT' => 'Retour client',
        'RETOUR_FOURNISSEUR' => 'Retour fournisseur', 'TRANSFERT_ENTREE' => 'Transfert entrant',
        'TRANSFERT_SORTIE' => 'Transfert sortant', 'AJUSTEMENT_INVENTAIRE' => "Ajustement d'inventaire",
    ];
    DB::insert('stock_mouvement', [
        'date_mouvement' => now_utc(),
        'article_id' => $op['articleId'],
        'depot_id' => $op['depotId'],
        'type' => $op['type'],
        'quantite' => qty($qteSignee),
        'cout_unitaire' => qty($cout),
        'stock_apres' => $stockApres,
        'pump_apres' => qty($pumpApres),
        'reference_type' => $op['referenceType'] ?? null,
        'reference_id' => $op['referenceId'] ?? null,
        'reference_numero' => $op['referenceNumero'] ?? null,
        'libelle' => $op['libelle'] ?? $defaults[$op['type']],
    ]);
}

/** @param array $besoins articleId => quantité demandée */
function stock_verifier_disponibilite(int $depotId, array $besoins): void
{
    if (!$besoins || stock_negatif_autorise()) {
        return;
    }
    $ids = array_keys($besoins);
    $articles = [];
    foreach (DB::all('SELECT id, code, type FROM article WHERE id IN (' . DB::in($ids) . ')', $ids) as $a) {
        $articles[(int) $a['id']] = $a;
    }
    $dispo = [];
    $params = array_merge([$depotId], $ids);
    foreach (DB::all('SELECT article_id, quantite FROM stock_article_depot WHERE depot_id = ? AND article_id IN (' . DB::in($ids) . ')', $params) as $s) {
        $dispo[(int) $s['article_id']] = (float) $s['quantite'];
    }
    $manquants = [];
    foreach ($besoins as $id => $besoin) {
        $a = $articles[$id] ?? null;
        if (!$a || $a['type'] !== 'STOCKE') {
            continue;
        }
        $d = $dispo[$id] ?? 0.0;
        if ($d < $besoin - 1e-9) {
            $manquants[] = $a['code'] . ' (disponible ' . plain($d) . ', demandé ' . plain($besoin) . ')';
        }
    }
    if ($manquants) {
        throw biz('STOCK_INSUFFICIENT', 'Stock insuffisant : ' . implode(', ', $manquants));
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Dépôts
// ---------------------------------------------------------------------------------------------------------------------

function map_depot(array $d): array
{
    return ['id' => (int) $d['id'], 'code' => $d['code'], 'libelle' => $d['libelle'], 'adresse' => $d['adresse'],
        'actif' => b($d['actif']), 'parDefaut' => b($d['par_defaut'])];
}

function depot_find(int $id): array
{
    $d = DB::one('SELECT * FROM depot WHERE id = ?', [$id]);
    if (!$d) {
        throw notFound('Dépôt', $id);
    }
    return $d;
}

function depot_require_actif(int $id): array
{
    $d = depot_find($id);
    if (!b($d['actif'])) {
        throw biz('VALIDATION_ERROR', 'Le dépôt ' . $d['code'] . ' est inactif');
    }
    return $d;
}

function depot_libelles(): array
{
    $out = [];
    foreach (DB::all('SELECT id, libelle FROM depot') as $d) {
        $out[(int) $d['id']] = $d['libelle'];
    }
    return $out;
}

function depots_search(): array
{
    $where = [];
    $params = [];
    where_like($where, $params, q_str('search'), ['code', 'libelle']);
    $actif = q_bool('actif');
    where_eq($where, $params, 'actif', $actif === null ? null : (int) $actif);
    return paginate('SELECT * FROM depot' . where_sql($where), $params,
        ['code' => 'code', 'libelle' => 'libelle', 'actif' => 'actif', '__id' => 'id'], 'code,asc', 'map_depot');
}

function depots_all(): array
{
    return array_map('map_depot', DB::all('SELECT * FROM depot ORDER BY code'));
}

function depots_get(int $id): array
{
    return map_depot(depot_find($id));
}

function depots_save(?int $id): array
{
    $v = new V(request_body());
    $code = $v->str('code', ['required' => true, 'max' => 20]);
    $libelle = $v->str('libelle', ['required' => true, 'max' => 100]);
    $adresse = $v->str('adresse', ['max' => 255]);
    $actif = $v->bool('actif');
    $parDefaut = $v->bool('parDefaut');
    $v->check();
    $excl = $id === null ? '' : ' AND id <> ' . $id;
    if (DB::val('SELECT COUNT(*) FROM depot WHERE LOWER(code) = LOWER(?)' . $excl, [$code]) > 0) {
        throw biz('DUPLICATE', 'Le code dépôt « ' . $code . ' » existe déjà');
    }
    return DB::tx(function () use ($id, $code, $libelle, $adresse, $actif, $parDefaut) {
        $data = ['code' => trim($code), 'libelle' => $libelle, 'adresse' => $adresse, 'actif' => (int) $actif, 'par_defaut' => (int) $parDefaut];
        if ($id === null) {
            $id = DB::insert('depot', $data);
            http_response_code(201);
        } else {
            depot_find($id);
            DB::update('depot', $id, $data);
        }
        if ($parDefaut) {
            DB::run('UPDATE depot SET par_defaut = 0 WHERE id <> ?', [$id]);
        }
        return depots_get($id);
    });
}

function depots_delete(int $id): void
{
    depot_find($id);
    DB::delete('depot', $id);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// État du stock, alertes, valorisation, stock par dépôt, mouvements
// ---------------------------------------------------------------------------------------------------------------------

function stock_etat(?bool $forceSousMinimum = null): array
{
    $depotId = $forceSousMinimum ? null : q_int('depotId');
    $familleId = $forceSousMinimum ? null : q_int('familleId');
    $sousMinimum = $forceSousMinimum ?? q_bool('sousMinimum');
    $params = [];
    $depotCond = '';
    if ($depotId !== null) {
        $depotCond = ' AND s.depot_id = ?';
        $params[] = $depotId;
    }
    $inner = 'SELECT a.id AS article_id, a.code, a.designation, f.libelle AS famille_libelle, a.unite, '
        . 'a.stock_minimum, a.pump, a.famille_id, f.parent_id AS famille_parent_id, '
        . 'COALESCE(SUM(s.quantite), 0) AS quantite, ROUND(COALESCE(SUM(s.quantite), 0) * a.pump, 2) AS valeur '
        . 'FROM article a LEFT JOIN famille f ON f.id = a.famille_id '
        . 'LEFT JOIN stock_article_depot s ON s.article_id = a.id' . $depotCond
        . " WHERE a.supprime = 0 AND a.type = 'STOCKE' "
        . 'GROUP BY a.id, a.code, a.designation, f.libelle, a.unite, a.stock_minimum, a.pump, a.famille_id, f.parent_id';
    $where = [];
    where_like($where, $params, q_str('search'), ['t.code', 't.designation']);
    if ($familleId !== null) {
        $where[] = '(t.famille_id = ? OR t.famille_parent_id = ?)';
        $params[] = $familleId;
        $params[] = $familleId;
    }
    if ($sousMinimum) {
        $where[] = '(t.stock_minimum > 0 AND t.quantite < t.stock_minimum)';
    }
    return paginate('SELECT * FROM (' . $inner . ') t' . where_sql($where), $params, [
        'code' => 't.code', 'designation' => 't.designation', 'quantite' => 't.quantite', 'valeur' => 't.valeur',
        'familleLibelle' => 't.famille_libelle', 'pump' => 't.pump', 'stockMinimum' => 't.stock_minimum', '__id' => 't.article_id',
    ], 'code,asc', function ($r) {
        $min = (float) ($r['stock_minimum'] ?? 0);
        $q = qty($r['quantite']);
        return [
            'articleId' => (int) $r['article_id'], 'code' => $r['code'], 'designation' => $r['designation'],
            'familleLibelle' => $r['famille_libelle'], 'unite' => $r['unite'], 'stockMinimum' => $min + 0.0,
            'quantite' => $q, 'pump' => qty($r['pump']), 'valeur' => money($r['valeur']),
            'sousMinimum' => $min > 0 && $q < $min,
        ];
    });
}

function stock_valorisation(): array
{
    $rows = DB::all('SELECT d.id, d.code, d.libelle, '
        . 'COUNT(CASE WHEN s.quantite <> 0 THEN s.id END) AS nb_articles, '
        . 'COALESCE(SUM(s.quantite), 0) AS quantite, ROUND(COALESCE(SUM(s.quantite * a.pump), 0), 2) AS valeur '
        . 'FROM depot d LEFT JOIN stock_article_depot s ON s.depot_id = d.id LEFT JOIN article a ON a.id = s.article_id '
        . 'GROUP BY d.id, d.code, d.libelle ORDER BY d.code');
    $depots = [];
    $q = 0.0;
    $val = 0.0;
    foreach ($rows as $r) {
        $d = ['depotId' => (int) $r['id'], 'depotCode' => $r['code'], 'depotLibelle' => $r['libelle'],
            'nbArticles' => (int) $r['nb_articles'], 'quantite' => qty($r['quantite']), 'valeur' => money($r['valeur'])];
        $q += $d['quantite'];
        $val += $d['valeur'];
        $depots[] = $d;
    }
    return ['depots' => $depots, 'quantiteTotale' => qty($q), 'valeurTotale' => money($val)];
}

function stock_par_depot(int $articleId): array
{
    $rows = DB::all('SELECT d.id, d.code, d.libelle, COALESCE(s.quantite, 0) AS quantite FROM depot d '
        . 'LEFT JOIN stock_article_depot s ON s.depot_id = d.id AND s.article_id = ? ORDER BY d.code', [$articleId]);
    return array_map(function ($r) {
        return ['depotId' => (int) $r['id'], 'depotCode' => $r['code'], 'depotLibelle' => $r['libelle'], 'quantite' => n($r['quantite'])];
    }, $rows);
}

/** Bornes UTC d'une journée locale (fuseau de l'entreprise). */
function jour_debut_utc(string $date): string
{
    $d = new DateTime($date . ' 00:00:00', new DateTimeZone(date_default_timezone_get()));
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s.u');
}

function stock_mouvements(): array
{
    $where = [];
    $params = [];
    where_eq($where, $params, 'm.article_id', q_int('articleId'));
    where_eq($where, $params, 'm.depot_id', q_int('depotId'));
    where_eq($where, $params, 'm.type', q_enum('type', TYPES_MOUVEMENT));
    where_like($where, $params, q_str('search'), ['m.reference_numero', 'm.libelle']);
    if ($d = q_date('dateDebut')) {
        $where[] = 'm.date_mouvement >= ?';
        $params[] = jour_debut_utc($d);
    }
    if ($d = q_date('dateFin')) {
        $where[] = 'm.date_mouvement < ?';
        $params[] = jour_debut_utc(date_add_days($d, 1));
    }
    $sql = 'SELECT m.*, a.code AS article_code, a.designation AS article_designation, d.libelle AS depot_libelle '
        . 'FROM stock_mouvement m LEFT JOIN article a ON a.id = m.article_id LEFT JOIN depot d ON d.id = m.depot_id';
    return paginate($sql . where_sql($where), $params, [
        'dateMouvement' => 'm.date_mouvement', 'type' => 'm.type', 'quantite' => 'm.quantite',
        'referenceNumero' => 'm.reference_numero', '__id' => 'm.id',
    ], 'dateMouvement,desc', function ($m) {
        return [
            'id' => (int) $m['id'], 'dateMouvement' => iso_instant($m['date_mouvement']),
            'articleId' => (int) $m['article_id'], 'articleCode' => $m['article_code'],
            'articleDesignation' => $m['article_designation'], 'depotId' => (int) $m['depot_id'],
            'depotLibelle' => $m['depot_libelle'], 'type' => $m['type'], 'quantite' => n($m['quantite']),
            'coutUnitaire' => n($m['cout_unitaire']), 'stockApres' => n($m['stock_apres']),
            'pumpApres' => n($m['pump_apres']), 'referenceType' => $m['reference_type'],
            'referenceId' => i($m['reference_id']), 'referenceNumero' => $m['reference_numero'],
            'libelle' => $m['libelle'], 'createdBy' => $m['created_by'],
        ];
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// Inventaires
// ---------------------------------------------------------------------------------------------------------------------

function operation_filters(array &$where, array &$params, string $dateCol, bool $transfert): void
{
    where_like($where, $params, q_str('search'), ['o.numero', 'o.notes']);
    $depotId = q_int('depotId');
    if ($depotId !== null) {
        if ($transfert) {
            $where[] = '(o.depot_source_id = ? OR o.depot_destination_id = ?)';
            $params[] = $depotId;
            $params[] = $depotId;
        } else {
            where_eq($where, $params, 'o.depot_id', $depotId);
        }
    }
    where_eq($where, $params, 'o.statut', q_enum('statut', STATUTS_OPERATION));
    where_between($where, $params, 'o.' . $dateCol, q_date('dateDebut'), q_date('dateFin'));
}

function inventaires_search(): array
{
    $where = [];
    $params = [];
    operation_filters($where, $params, 'date_inventaire', false);
    $sql = 'SELECT o.*, d.libelle AS depot_libelle, (SELECT COUNT(*) FROM inventaire_ligne l WHERE l.inventaire_id = o.id) AS nb_lignes '
        . 'FROM inventaire o LEFT JOIN depot d ON d.id = o.depot_id';
    return paginate($sql . where_sql($where), $params, [
        'numero' => 'o.numero', 'dateInventaire' => 'o.date_inventaire', 'statut' => 'o.statut', '__id' => 'o.id',
    ], 'dateInventaire,desc', function ($o) {
        return ['id' => (int) $o['id'], 'numero' => $o['numero'], 'depotId' => (int) $o['depot_id'],
            'depotLibelle' => $o['depot_libelle'], 'dateInventaire' => $o['date_inventaire'], 'statut' => $o['statut'],
            'nbLignes' => (int) $o['nb_lignes'], 'createdBy' => $o['created_by']];
    });
}

function inventaire_find(int $id): array
{
    $o = DB::one('SELECT * FROM inventaire WHERE id = ?', [$id]);
    if (!$o) {
        throw notFound('Inventaire', $id);
    }
    return $o;
}

function inventaire_find_brouillon(int $id): array
{
    $o = inventaire_find($id);
    if ($o['statut'] !== 'BROUILLON') {
        throw biz('OPERATION_NOT_EDITABLE', 'Cet inventaire est déjà validé');
    }
    return $o;
}

function inventaires_get(int $id): array
{
    $o = inventaire_find($id);
    $lignes = DB::all('SELECT * FROM inventaire_ligne WHERE inventaire_id = ? ORDER BY article_code, id', [$id]);
    return [
        'id' => (int) $o['id'], 'numero' => $o['numero'], 'depotId' => (int) $o['depot_id'],
        'depotLibelle' => depot_find((int) $o['depot_id'])['libelle'], 'dateInventaire' => $o['date_inventaire'],
        'statut' => $o['statut'], 'notes' => $o['notes'],
        'lignes' => array_map(function ($l) {
            $c = $l['quantite_comptee'];
            return ['id' => (int) $l['id'], 'articleId' => (int) $l['article_id'], 'articleCode' => $l['article_code'],
                'designation' => $l['designation'], 'quantiteTheorique' => n($l['quantite_theorique']),
                'quantiteComptee' => n($c), 'ecart' => $c === null ? null : qty((float) $c - (float) $l['quantite_theorique'])];
        }, $lignes),
    ];
}

function inventaires_create(): array
{
    $v = new V(request_body());
    $depotId = $v->id('depotId', ['required' => true]);
    $date = $v->date('dateInventaire', ['required' => true]);
    $familleId = $v->id('familleId');
    $notes = $v->str('notes', ['max' => 2000]);
    $v->check();
    return DB::tx(function () use ($depotId, $date, $familleId, $notes) {
        depot_require_actif($depotId);
        $where = ["a.supprime = 0", "a.type = 'STOCKE'", 'a.actif = 1'];
        $params = [];
        where_famille($where, $params, $familleId);
        $articles = DB::all('SELECT a.* FROM article a' . where_sql($where) . ' ORDER BY a.code', $params);
        if (!$articles) {
            throw biz('DOCUMENT_EMPTY', 'Aucun article stocké à inventorier');
        }
        $id = DB::insert('inventaire', ['depot_id' => $depotId, 'date_inventaire' => $date, 'statut' => 'BROUILLON', 'notes' => $notes]);
        foreach ($articles as $a) {
            DB::insert('inventaire_ligne', [
                'inventaire_id' => $id, 'article_id' => (int) $a['id'], 'article_code' => $a['code'],
                'designation' => $a['designation'], 'quantite_theorique' => stock_quantite((int) $a['id'], $depotId),
            ]);
        }
        http_response_code(201);
        return inventaires_get($id);
    });
}

function inventaires_comptage(int $id): array
{
    $v = new V(request_body());
    $notes = $v->str('notes', ['max' => 2000]);
    $lignes = $v->each('lignes', $v->arr('lignes', ['required' => false]), function (V $l) {
        return ['ligneId' => $l->id('ligneId', ['required' => true]), 'quantiteComptee' => $l->num('quantiteComptee', ['min' => 0])];
    });
    if (!array_key_exists('lignes', request_body()) || request_body()['lignes'] === null) {
        throw new ApiException(400, 'VALIDATION_ERROR', 'Données invalides', [['field' => 'lignes', 'message' => 'ne doit pas être nul']]);
    }
    $v->check();
    return DB::tx(function () use ($id, $notes, $lignes) {
        inventaire_find_brouillon($id);
        foreach ($lignes as $l) {
            $row = DB::one('SELECT id FROM inventaire_ligne WHERE id = ? AND inventaire_id = ?', [$l['ligneId'], $id]);
            if (!$row) {
                throw notFound("Ligne d'inventaire", $l['ligneId']);
            }
            DB::update('inventaire_ligne', $l['ligneId'], ['quantite_comptee' => $l['quantiteComptee'] === null ? null : qty($l['quantiteComptee'])]);
        }
        DB::update('inventaire', $id, ['notes' => $notes]);
        return inventaires_get($id);
    });
}

function inventaires_valider(int $id): array
{
    return DB::tx(function () use ($id) {
        $o = inventaire_find_brouillon($id);
        $lignes = DB::all('SELECT * FROM inventaire_ligne WHERE inventaire_id = ? ORDER BY id', [$id]);
        $comptees = array_filter($lignes, function ($l) {
            return $l['quantite_comptee'] !== null;
        });
        if (!$comptees) {
            throw biz('DOCUMENT_EMPTY', "Aucune quantité comptée n'a été saisie");
        }
        $numero = next_numero('INVENTAIRE', $o['date_inventaire']);
        DB::update('inventaire', $id, ['numero' => $numero]);
        $depotId = (int) $o['depot_id'];
        foreach ($comptees as $l) {
            $theo = stock_quantite((int) $l['article_id'], $depotId);
            DB::update('inventaire_ligne', (int) $l['id'], ['quantite_theorique' => $theo]);
            $ecart = qty((float) $l['quantite_comptee'] - $theo);
            stock_ajuster([
                'articleId' => (int) $l['article_id'], 'depotId' => $depotId, 'quantite' => abs($ecart),
                'coutUnitaire' => null, 'type' => 'AJUSTEMENT_INVENTAIRE', 'referenceType' => 'INVENTAIRE',
                'referenceId' => $id, 'referenceNumero' => $numero, 'libelle' => 'Inventaire ' . $numero,
            ], $ecart);
        }
        DB::update('inventaire', $id, ['statut' => 'VALIDE']);
        return inventaires_get($id);
    });
}

function inventaires_delete(int $id): void
{
    inventaire_find_brouillon($id);
    DB::delete('inventaire', $id);
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Transferts
// ---------------------------------------------------------------------------------------------------------------------

function map_transfert(array $t, array $depots, ?array $lignes = null): array
{
    if ($lignes === null) {
        $lignes = DB::all('SELECT * FROM transfert_ligne WHERE transfert_id = ? ORDER BY id', [(int) $t['id']]);
    }
    return [
        'id' => (int) $t['id'], 'numero' => $t['numero'],
        'depotSourceId' => (int) $t['depot_source_id'], 'depotSourceLibelle' => $depots[(int) $t['depot_source_id']] ?? null,
        'depotDestinationId' => (int) $t['depot_destination_id'], 'depotDestinationLibelle' => $depots[(int) $t['depot_destination_id']] ?? null,
        'dateTransfert' => $t['date_transfert'], 'statut' => $t['statut'], 'notes' => $t['notes'],
        'lignes' => array_map(function ($l) {
            return ['id' => (int) $l['id'], 'articleId' => (int) $l['article_id'], 'articleCode' => $l['article_code'],
                'designation' => $l['designation'], 'quantite' => n($l['quantite'])];
        }, $lignes),
        'createdBy' => $t['created_by'],
    ];
}

function transferts_search(): array
{
    $where = [];
    $params = [];
    operation_filters($where, $params, 'date_transfert', true);
    $depots = depot_libelles();
    return paginate('SELECT o.* FROM transfert o' . where_sql($where), $params, [
        'numero' => 'o.numero', 'dateTransfert' => 'o.date_transfert', 'statut' => 'o.statut', '__id' => 'o.id',
    ], 'dateTransfert,desc', function ($t) use ($depots) {
        return map_transfert($t, $depots);
    });
}

function transfert_find(int $id): array
{
    $t = DB::one('SELECT * FROM transfert WHERE id = ?', [$id]);
    if (!$t) {
        throw notFound('Transfert', $id);
    }
    return $t;
}

function transfert_find_brouillon(int $id): array
{
    $t = transfert_find($id);
    if ($t['statut'] !== 'BROUILLON') {
        throw biz('OPERATION_NOT_EDITABLE', 'Ce transfert est déjà validé');
    }
    return $t;
}

function transferts_get(int $id): array
{
    return map_transfert(transfert_find($id), depot_libelles());
}

function transferts_save(?int $id): array
{
    $v = new V(request_body());
    $src = $v->id('depotSourceId', ['required' => true]);
    $dst = $v->id('depotDestinationId', ['required' => true]);
    $date = $v->date('dateTransfert', ['required' => true]);
    $notes = $v->str('notes', ['max' => 2000]);
    $lignes = $v->each('lignes', $v->arr('lignes', ['required' => true, 'requiredMessage' => 'Ajoutez au moins une ligne']), function (V $l) {
        return ['articleId' => $l->id('articleId', ['required' => true]),
            'quantite' => $l->num('quantite', ['required' => true, 'min' => 0, 'minExclusive' => true])];
    });
    $v->check();
    return DB::tx(function () use ($id, $src, $dst, $date, $notes, $lignes) {
        if ($id !== null) {
            transfert_find_brouillon($id);
        }
        if ($src === $dst) {
            throw biz('VALIDATION_ERROR', 'Le dépôt de destination doit être différent du dépôt source');
        }
        depot_require_actif($src);
        depot_require_actif($dst);
        $rows = [];
        foreach ($lignes as $l) {
            $a = DB::one('SELECT * FROM article WHERE id = ?', [$l['articleId']]);
            if (!$a) {
                throw notFound('Article', $l['articleId']);
            }
            if ($a['type'] !== 'STOCKE') {
                throw biz('VALIDATION_ERROR', "L'article " . $a['code'] . " n'est pas stocké");
            }
            $rows[] = ['article_id' => (int) $a['id'], 'article_code' => $a['code'], 'designation' => $a['designation'], 'quantite' => qty($l['quantite'])];
        }
        $data = ['depot_source_id' => $src, 'depot_destination_id' => $dst, 'date_transfert' => $date, 'notes' => $notes];
        if ($id === null) {
            $data['statut'] = 'BROUILLON';
            $id = DB::insert('transfert', $data);
            http_response_code(201);
        } else {
            DB::update('transfert', $id, $data);
            DB::run('DELETE FROM transfert_ligne WHERE transfert_id = ?', [$id]);
        }
        foreach ($rows as $r) {
            $r['transfert_id'] = $id;
            DB::insert('transfert_ligne', $r);
        }
        return transferts_get($id);
    });
}

function transferts_valider(int $id): array
{
    return DB::tx(function () use ($id) {
        $t = transfert_find_brouillon($id);
        $src = (int) $t['depot_source_id'];
        $dst = (int) $t['depot_destination_id'];
        depot_require_actif($src);
        depot_require_actif($dst);
        $lignes = DB::all('SELECT * FROM transfert_ligne WHERE transfert_id = ? ORDER BY id', [$id]);
        $besoins = [];
        foreach ($lignes as $l) {
            $besoins[(int) $l['article_id']] = ($besoins[(int) $l['article_id']] ?? 0) + (float) $l['quantite'];
        }
        stock_verifier_disponibilite($src, $besoins);
        $numero = next_numero('TRANSFERT', $t['date_transfert']);
        DB::update('transfert', $id, ['numero' => $numero]);
        foreach ($lignes as $l) {
            $op = ['articleId' => (int) $l['article_id'], 'quantite' => (float) $l['quantite'], 'coutUnitaire' => null,
                'recalculerPump' => false, 'referenceType' => 'TRANSFERT', 'referenceId' => $id,
                'referenceNumero' => $numero, 'libelle' => 'Transfert ' . $numero];
            stock_sortie($op + ['depotId' => $src, 'type' => 'TRANSFERT_SORTIE']);
            stock_entree($op + ['depotId' => $dst, 'type' => 'TRANSFERT_ENTREE']);
        }
        DB::update('transfert', $id, ['statut' => 'VALIDE']);
        return transferts_get($id);
    });
}

function transferts_delete(int $id): void
{
    transfert_find_brouillon($id);
    DB::delete('transfert', $id);
    http_response_code(204);
}
