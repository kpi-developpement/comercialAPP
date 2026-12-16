<?php
/**
 * Documents commerciaux de vente et d'achat : brouillons, validation (numérotation + stock),
 * annulation, transformations, regroupement, liens source/cible et informations de facturation.
 */

const VENTE_PATHS = ['devis' => 'DEVIS', 'commandes' => 'BON_COMMANDE', 'livraisons' => 'BON_LIVRAISON',
    'factures' => 'FACTURE', 'avoirs' => 'AVOIR'];
const ACHAT_PATHS = ['commandes' => 'BC_FOURNISSEUR', 'receptions' => 'RECEPTION',
    'factures' => 'FACTURE_FOURNISSEUR', 'avoirs' => 'AVOIR_FOURNISSEUR'];
const STATUTS_DOCUMENT = ['BROUILLON', 'VALIDE', 'TRANSFORME_PARTIEL', 'TRANSFORME', 'ANNULE'];
const STATUTS_VALIDES = ['VALIDE', 'TRANSFORME_PARTIEL', 'TRANSFORME'];
const STATUTS_PAIEMENT = ['NON_PAYEE', 'PARTIELLE', 'PAYEE'];

/** Transformations autorisées (ordre de déclaration des types). */
const TRANSFORMATIONS = [
    'DEVIS' => ['BON_COMMANDE', 'BON_LIVRAISON', 'FACTURE'],
    'BON_COMMANDE' => ['BON_LIVRAISON', 'FACTURE'],
    'BON_LIVRAISON' => ['FACTURE'],
    'FACTURE' => ['AVOIR'],
    'BC_FOURNISSEUR' => ['RECEPTION', 'FACTURE_FOURNISSEUR'],
    'RECEPTION' => ['FACTURE_FOURNISSEUR'],
    'FACTURE_FOURNISSEUR' => ['AVOIR_FOURNISSEUR'],
];
const ANNULABLES = ['DEVIS', 'BON_COMMANDE', 'BC_FOURNISSEUR'];

function doc_cfg(string $domain): array
{
    $achat = $domain === 'achats';
    return [
        'domain' => $domain,
        'achat' => $achat,
        'table' => $achat ? 'document_achat' : 'document_vente',
        'ltable' => $achat ? 'document_achat_ligne' : 'document_vente_ligne',
        'kind' => $achat ? 'fournisseurs' : 'clients',
        'paths' => $achat ? ACHAT_PATHS : VENTE_PATHS,
    ];
}

function doc_type(array $cfg, string $path): string
{
    if (!isset($cfg['paths'][$path])) {
        throw badRequest('type de document inconnu : ' . $path);
    }
    return $cfg['paths'][$path];
}

function type_path(string $type): string
{
    foreach ([VENTE_PATHS, ACHAT_PATHS] as $paths) {
        $p = array_search($type, $paths, true);
        if ($p !== false) {
            return $p;
        }
    }
    return strtolower($type);
}

function type_libelle(string $type): string
{
    return TYPE_LIBELLES[$type] ?? $type;
}

function est_facture(string $type): bool
{
    return $type === 'FACTURE' || $type === 'FACTURE_FOURNISSEUR';
}

function est_avoir(string $type): bool
{
    return $type === 'AVOIR' || $type === 'AVOIR_FOURNISSEUR';
}

function peut_transformer(string $source, string $cible): bool
{
    return in_array($cible, TRANSFORMATIONS[$source] ?? [], true);
}

function statut_transformable(string $statut): bool
{
    return $statut === 'VALIDE' || $statut === 'TRANSFORME_PARTIEL';
}

function statut_paiement(float $regle, float $ttc): string
{
    if (abs($regle) < 0.005) {
        return 'NON_PAYEE';
    }
    return $regle >= $ttc - 0.005 ? 'PAYEE' : 'PARTIELLE';
}

/** Droit d'écriture sur un type de document (chemin d'URL). */
function doc_require_write(array $cfg, string $path): void
{
    if ($cfg['achat']) {
        require_roles(in_array($path, ['receptions', 'commandes'], true) ? R_LOGISTIQUE : R_VENTE_WRITE);
    } else {
        require_roles($path === 'livraisons' ? R_LOGISTIQUE : R_VENTE_WRITE);
    }
}

function effet_stock(string $type, ?string $sourceType, bool $retour): string
{
    switch ($type) {
        case 'BON_LIVRAISON':
            return 'SORTIE';
        case 'FACTURE':
            return $sourceType === 'BON_LIVRAISON' ? 'AUCUN' : 'SORTIE';
        case 'AVOIR':
            return $retour ? 'ENTREE' : 'AUCUN';
        case 'RECEPTION':
            return 'ENTREE';
        case 'FACTURE_FOURNISSEUR':
            return $sourceType === 'RECEPTION' ? 'AUCUN' : 'ENTREE';
        case 'AVOIR_FOURNISSEUR':
            return $retour ? 'SORTIE' : 'AUCUN';
        default:
            return 'AUCUN';
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Chargement et réponses
// ---------------------------------------------------------------------------------------------------------------------

function doc_find(array $cfg, string $type, int $id, bool $lock = false): array
{
    $d = DB::one('SELECT * FROM ' . $cfg['table'] . ' WHERE id = ? AND type = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $type]);
    if (!$d) {
        throw notFound(type_libelle($type), $id);
    }
    return $d;
}

function doc_find_brouillon(array $cfg, string $type, int $id): array
{
    $d = doc_find($cfg, $type, $id, true);
    if ($d['statut'] !== 'BROUILLON') {
        throw biz('DOCUMENT_NOT_EDITABLE', 'Le document ' . $d['numero'] . ' est validé : il ne peut plus être modifié');
    }
    return $d;
}

function doc_lignes(array $cfg, int $docId): array
{
    return DB::all('SELECT * FROM ' . $cfg['ltable'] . ' WHERE document_id = ? ORDER BY ordre, id', [$docId]);
}

function map_doc_ligne(array $l): array
{
    return [
        'id' => (int) $l['id'], 'ordre' => (int) $l['ordre'], 'articleId' => i($l['article_id']),
        'articleCode' => $l['article_code'], 'designation' => $l['designation'], 'unite' => $l['unite'],
        'quantite' => n($l['quantite']), 'prixUnitaireHt' => n($l['prix_unitaire_ht']), 'remisePct' => n($l['remise_pct']),
        'tauxTva' => n($l['taux_tva']), 'montantRemise' => n($l['montant_remise']), 'montantHt' => n($l['montant_ht']),
        'montantTva' => n($l['montant_tva']), 'montantTtc' => n($l['montant_ttc']),
        'quantiteRestante' => n($l['quantite_restante']), 'sourceLigneId' => i($l['source_ligne_id']),
        'sourceDocumentId' => i($l['source_document_id']), 'articleStocke' => b($l['article_stocke']),
    ];
}

function recap_tva(array $lignes): array
{
    $par = [];
    foreach ($lignes as $l) {
        $k = number_format(money($l['taux_tva']), 2, '.', '');
        if (!isset($par[$k])) {
            $par[$k] = [0.0, 0.0];
        }
        $par[$k][0] += (float) $l['montant_ht'];
        $par[$k][1] += (float) $l['montant_tva'];
    }
    uksort($par, function ($a, $b) {
        return (float) $b <=> (float) $a;
    });
    $out = [];
    foreach ($par as $taux => [$ht, $tva]) {
        $out[] = ['taux' => (float) $taux, 'baseHt' => money($ht), 'montantTva' => money($tva)];
    }
    return $out;
}

function cibles_possibles(array $doc, array $lignes): array
{
    $reste = false;
    foreach ($lignes as $l) {
        if ((float) $l['quantite_restante'] > 0) {
            $reste = true;
            break;
        }
    }
    if (!statut_transformable($doc['statut']) || !$reste) {
        return [];
    }
    return TRANSFORMATIONS[$doc['type']] ?? [];
}

function doc_response(array $cfg, int $id, array $warnings = []): array
{
    $d = DB::one('SELECT * FROM ' . $cfg['table'] . ' WHERE id = ?', [$id]);
    $lignes = doc_lignes($cfg, $id);
    $depot = DB::one('SELECT libelle FROM depot WHERE id = ?', [(int) $d['depot_id']]);
    return [
        'id' => (int) $d['id'], 'type' => $d['type'], 'numero' => $d['numero'], 'dateDocument' => $d['date_document'],
        'statut' => $d['statut'], 'tiersId' => (int) $d['tiers_id'], 'tiersCode' => $d['tiers_code'],
        'tiersNom' => $d['tiers_nom'], 'tiersIce' => $d['tiers_ice'], 'tiersAdresse' => $d['tiers_adresse'],
        'depotId' => (int) $d['depot_id'], 'depotLibelle' => $depot['libelle'] ?? null, 'notes' => $d['notes'],
        'totalHt' => n($d['total_ht']), 'totalRemise' => n($d['total_remise']), 'totalTva' => n($d['total_tva']),
        'totalTtc' => n($d['total_ttc']), 'dateEcheance' => $d['date_echeance'],
        'dateValidite' => $cfg['achat'] ? null : $d['date_validite'],
        'montantRegle' => n($d['montant_regle']), 'resteAPayer' => money((float) $d['total_ttc'] - (float) $d['montant_regle']),
        'statutPaiement' => $d['statut_paiement'], 'retourMarchandise' => b($d['retour_marchandise']),
        'sources' => $d['sources'], 'referenceFournisseur' => $cfg['achat'] ? $d['reference_fournisseur'] : null,
        'montantEnLettres' => AmountInWords::toWords($d['total_ttc']),
        'lignes' => array_map('map_doc_ligne', $lignes),
        'recapTva' => recap_tva($lignes),
        'transformationsPossibles' => cibles_possibles($d, $lignes),
        'warnings' => array_values($warnings),
        'createdBy' => $d['created_by'], 'createdAt' => iso_instant($d['created_at']),
        'updatedAt' => iso_instant($d['updated_at']), 'version' => (int) $d['version'],
    ];
}

function map_doc_summary(array $d): array
{
    return [
        'id' => (int) $d['id'], 'type' => $d['type'], 'numero' => $d['numero'], 'dateDocument' => $d['date_document'],
        'statut' => $d['statut'], 'tiersId' => (int) $d['tiers_id'], 'tiersCode' => $d['tiers_code'],
        'tiersNom' => $d['tiers_nom'], 'totalHt' => n($d['total_ht']), 'totalTtc' => n($d['total_ttc']),
        'dateEcheance' => $d['date_echeance'], 'montantRegle' => n($d['montant_regle']),
        'resteAPayer' => money((float) $d['total_ttc'] - (float) $d['montant_regle']),
        'statutPaiement' => $d['statut_paiement'], 'sources' => $d['sources'], 'createdBy' => $d['created_by'],
    ];
}

/** Filtres de liste (DocumentFilter) ; renvoie [where, params]. */
function doc_filters(string $type, array $f): array
{
    $where = ['type = ?'];
    $params = [$type];
    where_like($where, $params, $f['search'] ?? null, ['numero', 'tiers_nom', 'tiers_code', 'sources']);
    where_eq($where, $params, 'tiers_id', $f['tiersId'] ?? null);
    where_eq($where, $params, 'depot_id', $f['depotId'] ?? null);
    where_eq($where, $params, 'statut', $f['statut'] ?? null);
    where_eq($where, $params, 'statut_paiement', $f['statutPaiement'] ?? null);
    where_between($where, $params, 'date_document', $f['dateDebut'] ?? null, $f['dateFin'] ?? null);
    if (!empty($f['nonSoldee'])) {
        $where[] = "statut IN ('VALIDE','TRANSFORME_PARTIEL','TRANSFORME') AND montant_regle < total_ttc";
    }
    if (!empty($f['echeanceAvant'])) {
        $where[] = 'date_echeance < ?';
        $params[] = $f['echeanceAvant'];
    }
    if (!empty($f['transformable'])) {
        $where[] = "statut IN ('VALIDE','TRANSFORME_PARTIEL')";
    }
    return [$where, $params];
}

function doc_sort_map(): array
{
    return [
        'numero' => 'numero', 'dateDocument' => 'date_document', 'tiersNom' => 'tiers_nom', 'totalHt' => 'total_ht',
        'totalTtc' => 'total_ttc', 'dateEcheance' => 'date_echeance', 'statut' => 'statut', 'montantRegle' => 'montant_regle',
        'createdAt' => 'created_at', '__id' => 'id',
    ];
}

function docs_search(string $domain, string $path): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    [$where, $params] = doc_filters($type, [
        'search' => q_str('search'), 'tiersId' => q_int('tiersId'), 'depotId' => q_int('depotId'),
        'statut' => q_enum('statut', STATUTS_DOCUMENT), 'statutPaiement' => q_enum('statutPaiement', STATUTS_PAIEMENT),
        'dateDebut' => q_date('dateDebut'), 'dateFin' => q_date('dateFin'), 'nonSoldee' => q_bool('nonSoldee'),
        'echeanceAvant' => q_date('echeanceAvant'), 'transformable' => q_bool('transformable'),
    ]);
    return paginate('SELECT * FROM ' . $cfg['table'] . where_sql($where), $params, doc_sort_map(),
        'dateDocument,desc', 'map_doc_summary');
}

function docs_get(string $domain, string $path, int $id): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_find($cfg, $type, $id);
    return doc_response($cfg, $id);
}

// ---------------------------------------------------------------------------------------------------------------------
// Tiers autorisé
// ---------------------------------------------------------------------------------------------------------------------

function adresse_complete(array $t): ?string
{
    $ville = $t['ville'] ?? null;
    $adresse = $t['adresse'] ?? null;
    if (blank($ville)) {
        return $adresse;
    }
    return blank($adresse) ? $ville : $adresse . ', ' . $ville;
}

function doc_tiers_actif(array $cfg, int $tiersId, string $type): array
{
    $t = tiers_find($cfg['kind'], $tiersId);
    if (!$cfg['achat']) {
        if (!b($t['actif'])) {
            throw biz('VALIDATION_ERROR', 'Le client ' . $t['code'] . ' est inactif');
        }
        if (b($t['bloque']) && $type !== 'AVOIR') {
            throw biz('CLIENT_BLOQUE', 'Le compte du client ' . $t['code'] . ' est bloqué : aucun nouveau document de vente');
        }
        if (b($t['prospect']) && $type !== 'DEVIS') {
            throw biz('CLIENT_PROSPECT', $t['raison_sociale'] . ' est un prospect : seuls les devis sont autorisés. Passez-le en client.');
        }
    } elseif (!b($t['actif'])) {
        throw biz('VALIDATION_ERROR', 'Le fournisseur ' . $t['code'] . ' est inactif');
    }
    return $t;
}

// ---------------------------------------------------------------------------------------------------------------------
// Lignes et totaux
// ---------------------------------------------------------------------------------------------------------------------

function calculer_ligne(array &$l): void
{
    $brut = money((float) $l['quantite'] * (float) $l['prix_unitaire_ht']);
    $remise = percent($brut, $l['remise_pct']);
    $ht = money($brut - $remise);
    $tva = percent($ht, $l['taux_tva']);
    $l['montant_remise'] = $remise;
    $l['montant_ht'] = $ht;
    $l['montant_tva'] = $tva;
    $l['montant_ttc'] = money($ht + $tva);
}

/** Calcule les lignes et renvoie les totaux d'en-tête. */
function calculer_totaux(array &$lignes): array
{
    $ht = 0.0;
    $remise = 0.0;
    $tva = 0.0;
    foreach ($lignes as &$l) {
        calculer_ligne($l);
        $ht += $l['montant_ht'];
        $remise += $l['montant_remise'];
        $tva += $l['montant_tva'];
    }
    unset($l);
    return ['total_ht' => money($ht), 'total_remise' => money($remise), 'total_tva' => money($tva), 'total_ttc' => money($ht + $tva)];
}

function ligne_copie(array $source, float $quantite, int $ordre): array
{
    return [
        'ordre' => $ordre, 'article_id' => $source['article_id'], 'article_code' => $source['article_code'],
        'designation' => $source['designation'], 'unite' => $source['unite'], 'quantite' => qty($quantite),
        'prix_unitaire_ht' => $source['prix_unitaire_ht'], 'remise_pct' => $source['remise_pct'],
        'taux_tva' => $source['taux_tva'], 'article_stocke' => (int) $source['article_stocke'],
        'source_ligne_id' => (int) $source['id'], 'source_document_id' => null,
    ];
}

/** Valide le corps DocumentRequest et construit en-tête + lignes. */
function doc_read_request(array $cfg, string $type): array
{
    $v = new V(request_body());
    $tiersId = $v->id('tiersId', ['required' => true, 'requiredMessage' => 'Le tiers est obligatoire']);
    $date = $v->date('dateDocument', ['required' => true]);
    $depotId = $v->id('depotId', ['required' => true, 'requiredMessage' => 'Le dépôt est obligatoire']);
    $notes = $v->str('notes', ['max' => 2000]);
    $echeance = $v->date('dateEcheance');
    $validite = $v->date('dateValidite');
    $retour = $v->bool('retourMarchandise');
    $refFour = $v->str('referenceFournisseur', ['max' => 50]);
    $reqLignes = $v->each('lignes', $v->arr('lignes', ['required' => true, 'requiredMessage' => 'Ajoutez au moins une ligne']), function (V $l) {
        return [
            'articleId' => $l->id('articleId'),
            'designation' => $l->str('designation', ['max' => 255]),
            'quantite' => $l->num('quantite', ['required' => true, 'min' => 0, 'minExclusive' => true, 'message' => 'La quantité doit être positive']),
            'prixUnitaireHt' => $l->num('prixUnitaireHt', ['min' => 0]),
            'remisePct' => $l->num('remisePct', ['min' => 0, 'max' => 100]),
            'tauxTva' => $l->num('tauxTva', ['min' => 0, 'max' => 100]),
            'sourceLigneId' => $l->id('sourceLigneId'),
        ];
    });
    $v->check();

    $tiers = doc_tiers_actif($cfg, $tiersId, $type);
    depot_require_actif($depotId);
    $header = [
        'tiers_id' => (int) $tiers['id'], 'tiers_code' => $tiers['code'], 'tiers_nom' => $tiers['raison_sociale'],
        'tiers_ice' => $tiers['ice'], 'tiers_adresse' => adresse_complete($tiers),
        'date_document' => $date, 'depot_id' => $depotId, 'notes' => $notes, 'date_echeance' => $echeance,
        'retour_marchandise' => (int) (est_avoir($type) && $retour),
    ];
    if ($cfg['achat']) {
        $header['reference_fournisseur'] = $refFour;
    } else {
        $header['date_validite'] = $type === 'DEVIS' ? $validite : null;
    }
    $ids = array_values(array_unique(array_filter(array_column($reqLignes, 'articleId'), function ($x) {
        return $x !== null;
    })));
    $articles = [];
    if ($ids) {
        foreach (DB::all('SELECT * FROM article WHERE id IN (' . DB::in($ids) . ')', $ids) as $a) {
            $articles[(int) $a['id']] = $a;
        }
    }
    $remiseDefaut = (float) ($tiers['remise_defaut'] ?? 0);
    $lignes = [];
    $ordre = 1;
    foreach ($reqLignes as $r) {
        $l = [
            'ordre' => $ordre, 'quantite' => qty($r['quantite']),
            'remise_pct' => money($r['remisePct'] ?? $remiseDefaut),
            'source_ligne_id' => $r['sourceLigneId'], 'source_document_id' => null,
        ];
        if ($r['articleId'] === null) {
            if (blank($r['designation'])) {
                throw biz('VALIDATION_ERROR', 'Ligne ' . $ordre . ' : la désignation est obligatoire pour une ligne libre');
            }
            $l += ['article_id' => null, 'article_code' => null, 'unite' => null, 'designation' => trim($r['designation']),
                'prix_unitaire_ht' => qty($r['prixUnitaireHt']), 'taux_tva' => money($r['tauxTva']), 'article_stocke' => 0];
        } else {
            $a = $articles[$r['articleId']] ?? null;
            if (!$a) {
                throw notFound('Article', $r['articleId']);
            }
            if (!b($a['actif'])) {
                throw biz('ARTICLE_INACTIVE', "L'article " . $a['code'] . ' est inactif');
            }
            $prixDefaut = $cfg['achat'] ? $a['prix_achat_ht'] : $a['prix_vente_ht'];
            $l += ['article_id' => (int) $a['id'], 'article_code' => $a['code'], 'unite' => $a['unite'],
                'designation' => blank($r['designation']) ? $a['designation'] : trim($r['designation']),
                'prix_unitaire_ht' => qty($r['prixUnitaireHt'] ?? $prixDefaut),
                'taux_tva' => money($r['tauxTva'] ?? $a['taux_tva']),
                'article_stocke' => (int) ($a['type'] === 'STOCKE')];
        }
        $lignes[] = $l;
        $ordre++;
    }
    $header += calculer_totaux($lignes);
    return [$header, $lignes];
}

// ---------------------------------------------------------------------------------------------------------------------
// Liens source / cible
// ---------------------------------------------------------------------------------------------------------------------

/** Consomme sur les lignes sources les quantités des lignes liées ; renvoie la valeur de "sources". */
function liens_consommer(array $cfg, string $cibleType, int $cibleTiersId, array &$lignes): ?string
{
    $touches = [];
    foreach ($lignes as &$l) {
        if (empty($l['source_ligne_id'])) {
            continue;
        }
        $src = DB::one('SELECT * FROM ' . $cfg['ltable'] . ' WHERE id = ? FOR UPDATE', [$l['source_ligne_id']]);
        if (!$src) {
            throw notFound('Ligne source', $l['source_ligne_id']);
        }
        $docSrc = DB::one('SELECT * FROM ' . $cfg['table'] . ' WHERE id = ?', [(int) $src['document_id']]);
        if (!statut_transformable($docSrc['statut'])) {
            throw biz('DOCUMENT_INVALID_STATE', 'Le document ' . $docSrc['numero'] . " n'est pas transformable (statut " . $docSrc['statut'] . ')');
        }
        if (!peut_transformer($docSrc['type'], $cibleType)) {
            throw biz('TRANSFORMATION_NOT_ALLOWED', type_libelle($docSrc['type']) . ' ne peut pas être transformé en ' . type_libelle($cibleType));
        }
        if ((int) $docSrc['tiers_id'] !== $cibleTiersId) {
            throw biz('GROUPING_INVALID', 'Le document ' . $docSrc['numero'] . ' concerne un autre tiers');
        }
        if ((float) $l['quantite'] > (float) $src['quantite_restante'] + 1e-9) {
            throw biz('QUANTITY_EXCEEDS_REMAINING', 'Quantité ' . plain($l['quantite']) . ' supérieure au reste ('
                . plain($src['quantite_restante']) . ') pour « ' . $src['designation'] . ' » de ' . $docSrc['numero']);
        }
        DB::update($cfg['ltable'], (int) $src['id'], ['quantite_restante' => qty((float) $src['quantite_restante'] - (float) $l['quantite'])]);
        $l['source_document_id'] = (int) $docSrc['id'];
        $touches[(int) $docSrc['id']] = $docSrc['numero'];
    }
    unset($l);
    foreach (array_keys($touches) as $docId) {
        liens_rafraichir_statut($cfg, $docId);
    }
    $numeros = array_filter(array_values($touches), function ($x) {
        return $x !== null;
    });
    return $touches ? implode(', ', $numeros) : null;
}

/** Rend aux lignes sources les quantités consommées par un brouillon (modifié ou supprimé). */
function liens_liberer(array $cfg, array $lignesExistantes): void
{
    $touches = [];
    foreach ($lignesExistantes as $l) {
        if (empty($l['source_ligne_id'])) {
            continue;
        }
        $src = DB::one('SELECT * FROM ' . $cfg['ltable'] . ' WHERE id = ? FOR UPDATE', [(int) $l['source_ligne_id']]);
        if (!$src) {
            throw notFound('Ligne source', $l['source_ligne_id']);
        }
        $restante = min((float) $src['quantite_restante'] + (float) $l['quantite'], (float) $src['quantite']);
        DB::update($cfg['ltable'], (int) $src['id'], ['quantite_restante' => qty($restante)]);
        $touches[(int) $src['document_id']] = true;
    }
    foreach (array_keys($touches) as $docId) {
        liens_rafraichir_statut($cfg, $docId);
    }
}

function liens_rafraichir_statut(array $cfg, int $docId): void
{
    $d = DB::one('SELECT id, statut FROM ' . $cfg['table'] . ' WHERE id = ?', [$docId]);
    if (!$d || !in_array($d['statut'], STATUTS_VALIDES, true)) {
        return;
    }
    $tout = true;
    $rien = true;
    foreach (doc_lignes($cfg, $docId) as $l) {
        $r = (float) $l['quantite_restante'];
        if (abs($r) > 1e-9) {
            $tout = false;
        }
        if (abs($r - (float) $l['quantite']) > 1e-9) {
            $rien = false;
        }
    }
    $statut = $tout ? 'TRANSFORME' : ($rien ? 'VALIDE' : 'TRANSFORME_PARTIEL');
    if ($statut !== $d['statut']) {
        DB::update($cfg['table'], $docId, ['statut' => $statut]);
    }
}

function doc_inserer_lignes(array $cfg, int $docId, array $lignes): void
{
    foreach ($lignes as $l) {
        $l['document_id'] = $docId;
        DB::insert($cfg['ltable'], $l);
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// CRUD brouillons
// ---------------------------------------------------------------------------------------------------------------------

function docs_create(string $domain, string $path): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_require_write($cfg, $path);
    return DB::tx(function () use ($cfg, $type) {
        [$header, $lignes] = doc_read_request($cfg, $type);
        $header['sources'] = liens_consommer($cfg, $type, $header['tiers_id'], $lignes);
        $header += ['type' => $type, 'statut' => 'BROUILLON', 'montant_regle' => 0];
        $id = DB::insert($cfg['table'], $header);
        doc_inserer_lignes($cfg, $id, $lignes);
        http_response_code(201);
        return doc_response($cfg, $id);
    });
}

function docs_update(string $domain, string $path, int $id): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_require_write($cfg, $path);
    return DB::tx(function () use ($cfg, $type, $id) {
        doc_find_brouillon($cfg, $type, $id);
        liens_liberer($cfg, doc_lignes($cfg, $id));
        [$header, $lignes] = doc_read_request($cfg, $type);
        $header['sources'] = liens_consommer($cfg, $type, $header['tiers_id'], $lignes);
        DB::update($cfg['table'], $id, $header);
        DB::run('DELETE FROM ' . $cfg['ltable'] . ' WHERE document_id = ?', [$id]);
        doc_inserer_lignes($cfg, $id, $lignes);
        return doc_response($cfg, $id);
    });
}

function docs_delete(string $domain, string $path, int $id): void
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_require_write($cfg, $path);
    DB::tx(function () use ($cfg, $type, $id) {
        doc_find_brouillon($cfg, $type, $id);
        liens_liberer($cfg, doc_lignes($cfg, $id));
        DB::run('DELETE FROM ' . $cfg['ltable'] . ' WHERE document_id = ?', [$id]);
        DB::delete($cfg['table'], $id);
    });
    http_response_code(204);
}

// ---------------------------------------------------------------------------------------------------------------------
// Validation et annulation
// ---------------------------------------------------------------------------------------------------------------------

function docs_valider(string $domain, string $path, int $id): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_require_write($cfg, $path);
    return DB::tx(function () use ($cfg, $type, $id) {
        $doc = doc_find_brouillon($cfg, $type, $id);
        $lignes = doc_lignes($cfg, $id);
        if (!$lignes) {
            throw biz('DOCUMENT_EMPTY', 'Le document ne contient aucune ligne');
        }
        $tiers = doc_tiers_actif($cfg, (int) $doc['tiers_id'], $type);
        $depotId = (int) $doc['depot_id'];
        depot_require_actif($depotId);
        $totaux = calculer_totaux($lignes);
        $retour = b($doc['retour_marchandise']);

        // Types des documents sources
        $srcIds = array_values(array_unique(array_filter(array_map(function ($l) {
            return $l['source_document_id'] === null ? null : (int) $l['source_document_id'];
        }, $lignes))));
        $typesSources = [];
        if ($srcIds) {
            foreach (DB::all('SELECT id, type FROM ' . $cfg['table'] . ' WHERE id IN (' . DB::in($srcIds) . ')', $srcIds) as $r) {
                $typesSources[(int) $r['id']] = $r['type'];
            }
        }
        $effets = [];
        $besoins = [];
        foreach ($lignes as $k => $l) {
            $st = $l['source_document_id'] === null ? null : ($typesSources[(int) $l['source_document_id']] ?? null);
            $effets[$k] = effet_stock($type, $st, $retour);
            if ($effets[$k] === 'SORTIE' && b($l['article_stocke']) && $l['article_id'] !== null) {
                $aid = (int) $l['article_id'];
                $besoins[$aid] = ($besoins[$aid] ?? 0) + (float) $l['quantite'];
            }
        }
        stock_verifier_disponibilite($depotId, $besoins);

        $warnings = [];
        if (!$cfg['achat'] && in_array($type, ['BON_COMMANDE', 'BON_LIVRAISON', 'FACTURE'], true)) {
            $plafond = (float) ($tiers['plafond_credit'] ?? 0);
            if ($plafond > 0) {
                $e = doc_encours($cfg, (int) $tiers['id']);
                $encours = $e['factures'] - $e['regle'] - $e['avoirs'];
                if ($encours + $totaux['total_ttc'] > $plafond + 1e-9) {
                    $warnings[] = 'Plafond de crédit dépassé : encours ' . fmt_montant($encours) . ' + document '
                        . fmt_montant($totaux['total_ttc']) . ' > plafond ' . fmt_montant($plafond);
                }
            }
        }

        $numero = next_numero($type, $doc['date_document']);
        $libelle = type_libelle($type) . ' ' . $numero;
        foreach ($lignes as $k => $l) {
            $upd = ['quantite_restante' => $l['quantite'], 'montant_remise' => $l['montant_remise'],
                'montant_ht' => $l['montant_ht'], 'montant_tva' => $l['montant_tva'], 'montant_ttc' => $l['montant_ttc']];
            $article = $l['article_id'] === null ? null : DB::one('SELECT * FROM article WHERE id = ?', [(int) $l['article_id']]);
            if ($cfg['achat']) {
                $q = (float) $l['quantite'];
                $upd['cout_unitaire'] = $q == 0 ? 0 : qty($l['montant_ht'] / $q);
            } elseif ($article) {
                $upd['cout_unitaire'] = $article['pump'];
            }
            $effet = $effets[$k];
            if ($article && b($l['article_stocke']) && !b($l['impacte_stock']) && $effet !== 'AUCUN') {
                $op = ['articleId' => (int) $l['article_id'], 'depotId' => $depotId, 'quantite' => (float) $l['quantite'],
                    'referenceType' => $type, 'referenceId' => $id, 'referenceNumero' => $numero, 'libelle' => $libelle];
                if ($cfg['achat']) {
                    if ($effet === 'ENTREE') {
                        stock_entree($op + ['coutUnitaire' => (float) $upd['cout_unitaire'], 'type' => 'ENTREE_ACHAT', 'recalculerPump' => true]);
                    } else {
                        stock_sortie($op + ['coutUnitaire' => null, 'type' => 'RETOUR_FOURNISSEUR', 'recalculerPump' => false]);
                    }
                } elseif ($effet === 'SORTIE') {
                    stock_sortie($op + ['coutUnitaire' => (float) $article['pump'], 'type' => 'SORTIE_VENTE', 'recalculerPump' => false]);
                } else {
                    stock_entree($op + ['coutUnitaire' => (float) $article['pump'], 'type' => 'RETOUR_CLIENT', 'recalculerPump' => false]);
                }
                $upd['impacte_stock'] = 1;
            }
            DB::update($cfg['ltable'], (int) $l['id'], $upd);
        }
        $header = $totaux + ['numero' => $numero, 'statut' => 'VALIDE'];
        if (est_facture($type)) {
            if ($doc['date_echeance'] === null) {
                $header['date_echeance'] = date_add_days($doc['date_document'], (int) ($tiers['delai_paiement'] ?? 0));
            }
            $header['montant_regle'] = 0;
            $header['statut_paiement'] = 'NON_PAYEE';
        }
        DB::update($cfg['table'], $id, $header);
        return doc_response($cfg, $id, $warnings);
    });
}

function docs_annuler(string $domain, string $path, int $id): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    doc_require_write($cfg, $path);
    return DB::tx(function () use ($cfg, $type, $id) {
        $doc = doc_find($cfg, $type, $id, true);
        if (!in_array($type, ANNULABLES, true)) {
            throw biz('DOCUMENT_INVALID_STATE', 'Ce document ne peut pas être annulé : établissez un avoir' . ($cfg['achat'] ? ' fournisseur' : ''));
        }
        if ($doc['statut'] !== 'VALIDE') {
            throw biz('DOCUMENT_INVALID_STATE', 'Seul un document validé et non transformé peut être annulé (brouillon : supprimez-le)');
        }
        DB::run('UPDATE ' . $cfg['ltable'] . ' SET quantite_restante = 0 WHERE document_id = ?', [$id]);
        DB::update($cfg['table'], $id, ['statut' => 'ANNULE']);
        return doc_response($cfg, $id);
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// Transformation et regroupement
// ---------------------------------------------------------------------------------------------------------------------

function doc_nouveau_depuis(array $source, string $type, ?string $date): array
{
    return [
        'type' => $type, 'statut' => 'BROUILLON', 'date_document' => $date ?? today(),
        'tiers_id' => (int) $source['tiers_id'], 'tiers_code' => $source['tiers_code'], 'tiers_nom' => $source['tiers_nom'],
        'tiers_ice' => $source['tiers_ice'], 'tiers_adresse' => $source['tiers_adresse'], 'depot_id' => (int) $source['depot_id'],
        'montant_regle' => 0, 'retour_marchandise' => 0,
    ];
}

function doc_enregistrer(array $cfg, array $header, array $lignes): array
{
    $header += calculer_totaux($lignes);
    $header['sources'] = liens_consommer($cfg, $header['type'], $header['tiers_id'], $lignes);
    $id = DB::insert($cfg['table'], $header);
    doc_inserer_lignes($cfg, $id, $lignes);
    http_response_code(201);
    return doc_response($cfg, $id);
}

function docs_transformer(string $domain, string $path, int $id): array
{
    $cfg = doc_cfg($domain);
    $type = doc_type($cfg, $path);
    require_roles($cfg['achat'] ? R_ACHAT_READ : R_VENTE_READ);
    $all = array_merge(array_values(VENTE_PATHS), array_values(ACHAT_PATHS));
    $v = new V(request_body());
    $cible = $v->enum('cible', $all, ['required' => true]);
    $date = $v->date('dateDocument');
    $retour = $v->bool('retourMarchandise');
    $demandes = $v->each('lignes', $v->arr('lignes'), function (V $l) {
        return ['ligneId' => $l->id('ligneId', ['required' => true]), 'quantite' => $l->num('quantite', ['required' => true, 'min' => 0])];
    });
    $v->check();
    $ciblePath = array_search($cible, $cfg['paths'], true);
    if ($ciblePath === false) {
        throw biz('TRANSFORMATION_NOT_ALLOWED', type_libelle($type) . ' ne peut pas être transformé en ' . type_libelle($cible));
    }
    doc_require_write($cfg, $ciblePath);
    return DB::tx(function () use ($cfg, $type, $id, $cible, $date, $retour, $demandes) {
        $source = doc_find($cfg, $type, $id, true);
        if (!peut_transformer($type, $cible)) {
            throw biz('TRANSFORMATION_NOT_ALLOWED', type_libelle($type) . ' ne peut pas être transformé en ' . type_libelle($cible));
        }
        if (!statut_transformable($source['statut'])) {
            throw biz('DOCUMENT_INVALID_STATE', 'Le document doit être validé et avoir des quantités restantes pour être transformé');
        }
        $lignesSource = doc_lignes($cfg, $id);
        $quantites = [];
        if (!$demandes) {
            foreach ($lignesSource as $l) {
                if ((float) $l['quantite_restante'] > 0) {
                    $quantites[(int) $l['id']] = (float) $l['quantite_restante'];
                }
            }
        } else {
            $ids = array_map(function ($l) {
                return (int) $l['id'];
            }, $lignesSource);
            foreach ($demandes as $d) {
                if (!in_array($d['ligneId'], $ids, true)) {
                    throw notFound('Ligne du document source', $d['ligneId']);
                }
                if ($d['quantite'] > 0) {
                    $quantites[$d['ligneId']] = $d['quantite'];
                }
            }
        }
        if (!$quantites) {
            throw biz('DOCUMENT_EMPTY', 'Aucune quantité à transformer');
        }
        $header = doc_nouveau_depuis($source, $cible, $date);
        $header['retour_marchandise'] = (int) (est_avoir($cible) && $retour);
        $lignes = [];
        $ordre = 1;
        foreach ($lignesSource as $l) {
            if (isset($quantites[(int) $l['id']])) {
                $lignes[] = ligne_copie($l, $quantites[(int) $l['id']], $ordre++);
            }
        }
        return doc_enregistrer($cfg, $header, $lignes);
    });
}

function docs_grouper(string $domain): array
{
    $cfg = doc_cfg($domain);
    require_roles($cfg['achat'] ? R_ACHAT_WRITE : R_VENTE_WRITE);
    $v = new V(request_body());
    $ids = $v->arr('documentIds', ['required' => true, 'requiredMessage' => 'Sélectionnez au moins un document']);
    $date = $v->date('dateDocument');
    $v->check();
    $srcType = $cfg['achat'] ? 'RECEPTION' : 'BON_LIVRAISON';
    $factType = $cfg['achat'] ? 'FACTURE_FOURNISSEUR' : 'FACTURE';
    return DB::tx(function () use ($cfg, $ids, $date, $srcType, $factType) {
        $docs = [];
        foreach (array_unique(array_map('intval', $ids)) as $docId) {
            $docs[] = doc_find($cfg, $srcType, $docId, true);
        }
        $premier = $docs[0];
        foreach ($docs as $d) {
            if ((int) $d['tiers_id'] !== (int) $premier['tiers_id']) {
                throw biz('GROUPING_INVALID', $cfg['achat']
                    ? 'Les réceptions à regrouper doivent concerner le même fournisseur'
                    : 'Les bons de livraison à regrouper doivent concerner le même client');
            }
        }
        $header = doc_nouveau_depuis($premier, $factType, $date);
        $lignes = [];
        $ordre = 1;
        foreach ($docs as $d) {
            if (!statut_transformable($d['statut'])) {
                throw biz('DOCUMENT_INVALID_STATE', ($cfg['achat'] ? 'La réception ' : 'Le bon de livraison ') . $d['numero'] . " n'est pas facturable");
            }
            foreach (doc_lignes($cfg, (int) $d['id']) as $l) {
                if ((float) $l['quantite_restante'] > 0) {
                    $lignes[] = ligne_copie($l, (float) $l['quantite_restante'], $ordre++);
                }
            }
        }
        if (!$lignes) {
            throw biz('DOCUMENT_EMPTY', 'Aucune quantité restant à facturer');
        }
        return doc_enregistrer($cfg, $header, $lignes);
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// Factures : encours, règlements, non soldées
// ---------------------------------------------------------------------------------------------------------------------

function doc_encours(array $cfg, int $tiersId): array
{
    $fact = $cfg['achat'] ? 'FACTURE_FOURNISSEUR' : 'FACTURE';
    $avoir = $cfg['achat'] ? 'AVOIR_FOURNISSEUR' : 'AVOIR';
    $in = "('VALIDE','TRANSFORME_PARTIEL','TRANSFORME')";
    $sql = 'SELECT COALESCE(SUM(total_ttc), 0) AS ttc, COALESCE(SUM(montant_regle), 0) AS regle FROM ' . $cfg['table']
        . ' WHERE tiers_id = ? AND type = ? AND statut IN ' . $in;
    $f = DB::one($sql, [$tiersId, $fact]);
    $a = DB::one($sql, [$tiersId, $avoir]);
    return ['factures' => (float) $f['ttc'], 'avoirs' => (float) $a['ttc'], 'regle' => (float) $f['regle']];
}

function facture_type(array $cfg): string
{
    return $cfg['achat'] ? 'FACTURE_FOURNISSEUR' : 'FACTURE';
}

function facture_find(array $cfg, int $id): array
{
    $type = facture_type($cfg);
    $d = DB::one('SELECT * FROM ' . $cfg['table'] . ' WHERE id = ? AND type = ? FOR UPDATE', [$id, $type]);
    if (!$d) {
        throw notFound(type_libelle($type), $id);
    }
    return $d;
}

function facture_appliquer_reglement(array $cfg, int $factureId, float $delta): void
{
    $f = facture_find($cfg, $factureId);
    if (!in_array($f['statut'], STATUTS_VALIDES, true)) {
        throw biz('PAYMENT_ALLOCATION_INVALID', 'La facture ' . $f['numero'] . " n'est pas validée");
    }
    $nouveau = money((float) $f['montant_regle'] + $delta);
    if ($nouveau < 0 || $nouveau > (float) $f['total_ttc'] + 1e-9) {
        throw biz('PAYMENT_ALLOCATION_INVALID', 'Le montant affecté dépasse le reste à payer de la facture ' . $f['numero']);
    }
    DB::update($cfg['table'], $factureId, ['montant_regle' => $nouveau, 'statut_paiement' => statut_paiement($nouveau, (float) $f['total_ttc'])]);
}

function factures_non_soldees(array $cfg, int $tiersId): array
{
    [$where, $params] = doc_filters(facture_type($cfg), ['tiersId' => $tiersId, 'nonSoldee' => true]);
    return array_map('map_doc_summary', DB::all('SELECT * FROM ' . $cfg['table'] . where_sql($where)
        . ' ORDER BY (date_echeance IS NULL), date_echeance, date_document, id', $params));
}
