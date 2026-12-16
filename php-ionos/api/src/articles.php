<?php
/**
 * Articles et familles.
 */

const ARTICLE_TYPES = ['STOCKE', 'SERVICE'];

function article_select(): string
{
    return 'SELECT a.*, f.libelle AS famille_libelle FROM article a LEFT JOIN famille f ON f.id = a.famille_id';
}

function map_article(array $a): array
{
    return [
        'id' => (int) $a['id'],
        'code' => $a['code'],
        'designation' => $a['designation'],
        'familleId' => i($a['famille_id']),
        'familleLibelle' => $a['famille_libelle'] ?? null,
        'unite' => $a['unite'],
        'prixAchatHt' => n($a['prix_achat_ht']),
        'prixVenteHt' => n($a['prix_vente_ht']),
        'tauxTva' => n($a['taux_tva']),
        'codeBarres' => $a['code_barres'],
        'stockMinimum' => n($a['stock_minimum']),
        'actif' => b($a['actif']),
        'type' => $a['type'],
        'pump' => n($a['pump']),
        'createdAt' => iso_instant($a['created_at']),
        'updatedAt' => iso_instant($a['updated_at']),
    ];
}

function map_article_summary(array $a): array
{
    return [
        'id' => (int) $a['id'],
        'code' => $a['code'],
        'designation' => $a['designation'],
        'familleLibelle' => $a['famille_libelle'] ?? null,
        'unite' => $a['unite'],
        'prixAchatHt' => n($a['prix_achat_ht']),
        'prixVenteHt' => n($a['prix_vente_ht']),
        'tauxTva' => n($a['taux_tva']),
        'codeBarres' => $a['code_barres'],
        'type' => $a['type'],
        'actif' => b($a['actif']),
        'pump' => n($a['pump']),
    ];
}

/** Condition "famille ou une de ses sous-familles". */
function where_famille(array &$where, array &$params, ?int $familleId, string $col = 'a.famille_id'): void
{
    if ($familleId === null) {
        return;
    }
    $where[] = "($col = ? OR $col IN (SELECT sf.id FROM famille sf WHERE sf.parent_id = ?))";
    $params[] = $familleId;
    $params[] = $familleId;
}

function articles_search(): array
{
    $where = ['a.supprime = 0'];
    $params = [];
    where_like($where, $params, q_str('search'), ['a.code', 'a.designation', 'a.code_barres']);
    where_famille($where, $params, q_int('familleId'));
    where_eq($where, $params, 'a.type', q_enum('type', ARTICLE_TYPES));
    $actif = q_bool('actif');
    where_eq($where, $params, 'a.actif', $actif === null ? null : (int) $actif);
    return paginate(article_select() . where_sql($where), $params, [
        'code' => 'a.code', 'designation' => 'a.designation', 'prixAchatHt' => 'a.prix_achat_ht',
        'prixVenteHt' => 'a.prix_vente_ht', 'tauxTva' => 'a.taux_tva', 'type' => 'a.type', 'actif' => 'a.actif',
        'familleLibelle' => 'f.libelle', 'pump' => 'a.pump', 'createdAt' => 'a.created_at', '__id' => 'a.id',
    ], 'code,asc', 'map_article_summary');
}

function article_find(int $id): array
{
    $a = DB::one(article_select() . ' WHERE a.id = ? AND a.supprime = 0', [$id]);
    if (!$a) {
        throw notFound('Article', $id);
    }
    return $a;
}

function articles_get(int $id): array
{
    return map_article(article_find($id));
}

function articles_scan(): array
{
    $term = trim((string) ($_GET['valeur'] ?? ''));
    if ($term === '') {
        throw badRequest('paramètre valeur obligatoire');
    }
    $a = DB::one(article_select() . ' WHERE a.code_barres = ? AND a.supprime = 0', [$term])
        ?? DB::one(article_select() . ' WHERE LOWER(a.code) = LOWER(?) AND a.supprime = 0', [$term]);
    if (!$a) {
        throw notFound('Aucun article pour « ' . $term . ' »');
    }
    return map_article($a);
}

function article_read_request(): array
{
    $v = new V(request_body());
    $code = $v->str('code', ['required' => true, 'max' => 30]);
    $designation = $v->str('designation', ['required' => true, 'max' => 200]);
    $familleId = $v->id('familleId');
    $unite = $v->str('unite', ['required' => true, 'max' => 20]);
    $pa = $v->num('prixAchatHt', ['required' => true, 'min' => 0]);
    $pv = $v->num('prixVenteHt', ['required' => true, 'min' => 0]);
    $tva = $v->num('tauxTva', ['required' => true, 'min' => 0, 'max' => 100]);
    $cb = $v->str('codeBarres', ['max' => 50]);
    $smin = $v->num('stockMinimum', ['required' => true, 'min' => 0]);
    $actif = $v->bool('actif');
    $type = $v->enum('type', ARTICLE_TYPES, ['required' => true]);
    $v->check();
    if ($familleId !== null && !DB::one('SELECT id FROM famille WHERE id = ?', [$familleId])) {
        throw notFound('Famille', $familleId);
    }
    return [
        'code' => trim($code), 'designation' => $designation, 'famille_id' => $familleId, 'unite' => $unite,
        'prix_achat_ht' => qty($pa), 'prix_vente_ht' => qty($pv), 'taux_tva' => money($tva),
        'code_barres' => trim_or_null($cb), 'stock_minimum' => qty($smin), 'actif' => (int) $actif, 'type' => $type,
    ];
}

function article_check_unique(array $data, ?int $id): void
{
    $excl = $id === null ? '' : ' AND id <> ' . (int) $id;
    if (DB::val('SELECT COUNT(*) FROM article WHERE LOWER(code) = LOWER(?)' . $excl, [$data['code']]) > 0) {
        throw biz('DUPLICATE', 'Le code article « ' . $data['code'] . ' » existe déjà');
    }
    if ($data['code_barres'] !== null
        && DB::val('SELECT COUNT(*) FROM article WHERE code_barres = ?' . $excl, [$data['code_barres']]) > 0) {
        throw biz('DUPLICATE', 'Ce code-barres est déjà attribué à un autre article');
    }
}

function articles_create(): array
{
    $data = article_read_request();
    article_check_unique($data, null);
    $data['pump'] = $data['prix_achat_ht'];
    $data['supprime'] = 0;
    $id = DB::insert('article', $data);
    http_response_code(201);
    return articles_get($id);
}

function articles_update(int $id): array
{
    $data = article_read_request();
    article_check_unique($data, $id);
    article_find($id);
    DB::update('article', $id, $data);
    return articles_get($id);
}

function articles_delete(int $id): void
{
    article_find($id);
    DB::update('article', $id, ['supprime' => 1, 'actif' => 0]);
    http_response_code(204);
}

/** Article brut (y compris supprimé) pour les modules documents / stock. */
function article_info(int $id): array
{
    $a = DB::one('SELECT * FROM article WHERE id = ?', [$id]);
    if (!$a) {
        throw notFound('Article', $id);
    }
    return $a;
}

// ---------------------------------------------------------------------------------------------------------------------
// Familles
// ---------------------------------------------------------------------------------------------------------------------

function famille_select(): string
{
    return 'SELECT f.*, p.libelle AS parent_libelle FROM famille f LEFT JOIN famille p ON p.id = f.parent_id';
}

function map_famille(array $f): array
{
    return ['id' => (int) $f['id'], 'code' => $f['code'], 'libelle' => $f['libelle'],
        'parentId' => i($f['parent_id']), 'parentLibelle' => $f['parent_libelle'] ?? null];
}

function familles_search(): array
{
    $where = [];
    $params = [];
    where_like($where, $params, q_str('search'), ['f.code', 'f.libelle']);
    where_eq($where, $params, 'f.parent_id', q_int('parentId'));
    return paginate(famille_select() . where_sql($where), $params,
        ['code' => 'f.code', 'libelle' => 'f.libelle', 'parentLibelle' => 'p.libelle', '__id' => 'f.id'],
        'code,asc', 'map_famille');
}

function familles_all(): array
{
    return array_map('map_famille', DB::all(famille_select() . ' ORDER BY f.code'));
}

function famille_find(int $id): array
{
    $f = DB::one(famille_select() . ' WHERE f.id = ?', [$id]);
    if (!$f) {
        throw notFound('Famille', $id);
    }
    return $f;
}

function familles_get(int $id): array
{
    return map_famille(famille_find($id));
}

function famille_read_request(?int $selfId): array
{
    $v = new V(request_body());
    $code = $v->str('code', ['required' => true, 'max' => 30]);
    $libelle = $v->str('libelle', ['required' => true, 'max' => 120]);
    $parentId = $v->id('parentId');
    $v->check();
    $excl = $selfId === null ? '' : ' AND id <> ' . $selfId;
    if (DB::val('SELECT COUNT(*) FROM famille WHERE LOWER(code) = LOWER(?)' . $excl, [$code]) > 0) {
        throw biz('DUPLICATE', 'Le code famille « ' . $code . ' » existe déjà');
    }
    if ($parentId !== null) {
        if ($parentId === $selfId) {
            throw biz('VALIDATION_ERROR', 'Une famille ne peut pas être son propre parent');
        }
        $parent = famille_find($parentId);
        if ($parent['parent_id'] !== null) {
            throw biz('VALIDATION_ERROR', "Une sous-famille ne peut pas contenir d'autres sous-familles");
        }
        if ($selfId !== null && DB::val('SELECT COUNT(*) FROM famille WHERE parent_id = ?', [$selfId]) > 0) {
            throw biz('VALIDATION_ERROR', 'Une famille ayant des sous-familles ne peut pas devenir sous-famille');
        }
    }
    return ['code' => trim($code), 'libelle' => $libelle, 'parent_id' => $parentId];
}

function familles_create(): array
{
    $data = famille_read_request(null);
    $id = DB::insert('famille', $data);
    http_response_code(201);
    return familles_get($id);
}

function familles_update(int $id): array
{
    famille_find($id);
    $data = famille_read_request($id);
    DB::update('famille', $id, $data);
    return familles_get($id);
}

function familles_delete(int $id): void
{
    famille_find($id);
    if (DB::val('SELECT COUNT(*) FROM famille WHERE parent_id = ?', [$id]) > 0) {
        throw biz('DATA_INTEGRITY', 'Cette famille contient des sous-familles');
    }
    if (DB::val('SELECT COUNT(*) FROM article WHERE famille_id = ? AND supprime = 0', [$id]) > 0) {
        throw biz('DATA_INTEGRITY', 'Cette famille est utilisée par des articles');
    }
    DB::delete('famille', $id);
    http_response_code(204);
}
