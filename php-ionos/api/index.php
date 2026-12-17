<?php
/**
 * GestCom — API REST en PHP natif.
 * Point d'entrée unique : toutes les URL /api/v1/... sont redirigées ici par .htaccess.
 */

declare(strict_types=0);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require __DIR__ . '/src/core.php';
date_default_timezone_set(config('timezone') ?: 'Africa/Casablanca');

require __DIR__ . '/src/auth.php';
require __DIR__ . '/src/parametres.php';
require __DIR__ . '/src/articles.php';
require __DIR__ . '/src/tiers.php';
require __DIR__ . '/src/stock.php';
require __DIR__ . '/src/documents.php';
require __DIR__ . '/src/reglements.php';
require __DIR__ . '/src/dashboard.php';
require __DIR__ . '/src/pdf.php';

/** Chemin demandé, relatif à /api/v1 (ex. "/articles/5"). */
function api_path(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $uri = rawurldecode($uri);
    $pos = strpos($uri, '/api/v1');
    $path = $pos === false ? $uri : substr($uri, $pos + 7);
    $path = '/' . trim($path, '/');
    return $path;
}

function send_json(int $status, $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
}

function send_error(int $status, string $code, string $message, array $errors = []): void
{
    send_json($status, [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'status' => $status,
        'code' => $code,
        'message' => $message,
        'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
        'errors' => $errors,
    ]);
}

/**
 * Table de routage : [méthode, motif, rôles (null = tout utilisateur connecté, false = public), handler].
 * Les groupes nommés du motif sont passés au handler.
 */
function routes(): array
{
    $id = '(?P<id>\d+)';
    $vt = '(?P<t>devis|commandes|livraisons|factures|avoirs)';
    $at = '(?P<t>commandes|receptions|factures|avoirs)';
    $sens = '(?P<s>clients|fournisseurs)';
    return [
        // Authentification
        ['POST', '/auth/login', false, function () { return auth_login(); }],
        ['GET', '/auth/me', null, function () { return auth_me(); }],
        ['PUT', '/auth/mot-de-passe', null, function () { auth_change_password(); http_response_code(204); }],

        // Utilisateurs (ADMIN)
        ['GET', '/utilisateurs', R_ADMIN, function () { return utilisateurs_search(); }],
        ['GET', "/utilisateurs/$id", R_ADMIN, function ($m) { return utilisateurs_get((int) $m['id']); }],
        ['POST', '/utilisateurs', R_ADMIN, function () { return utilisateurs_create(); }],
        ['PUT', "/utilisateurs/$id", R_ADMIN, function ($m) { return utilisateurs_update((int) $m['id']); }],
        ['PUT', "/utilisateurs/$id/mot-de-passe", R_ADMIN, function ($m) { utilisateurs_reset_password((int) $m['id']); }],

        // Paramètres
        ['GET', '/parametres/societe', null, function () { return societe_get(); }],
        ['PUT', '/parametres/societe', R_ADMIN, function () { return societe_update(); }],
        ['GET', '/parametres/taux-tva', null, function () { return taux_list(); }],
        ['POST', '/parametres/taux-tva', R_ADMIN, function () { return taux_create(); }],
        ['PUT', "/parametres/taux-tva/$id", R_ADMIN, function ($m) { return taux_update((int) $m['id']); }],
        ['DELETE', "/parametres/taux-tva/$id", R_ADMIN, function ($m) { taux_delete((int) $m['id']); }],
        ['GET', '/parametres/modes-reglement', null, function () { return modes_list(); }],
        ['PUT', "/parametres/modes-reglement/$id", R_ADMIN, function ($m) { return modes_update((int) $m['id']); }],
        ['GET', '/parametres/numerotation', R_ADMIN, function () { return numerotation_list(); }],
        ['PUT', '/parametres/numerotation/(?P<type>[A-Z_]+)', R_ADMIN, function ($m) { return numerotation_update($m['type']); }],

        // Articles et familles
        ['GET', '/articles', null, function () { return articles_search(); }],
        ['GET', '/articles/scan', null, function () { return articles_scan(); }],
        ['GET', "/articles/$id", null, function ($m) { return articles_get((int) $m['id']); }],
        ['POST', '/articles', R_ARTICLE_WRITE, function () { return articles_create(); }],
        ['PUT', "/articles/$id", R_ARTICLE_WRITE, function ($m) { return articles_update((int) $m['id']); }],
        ['DELETE', "/articles/$id", R_ARTICLE_WRITE, function ($m) { articles_delete((int) $m['id']); }],
        ['GET', '/familles', null, function () { return familles_search(); }],
        ['GET', '/familles/toutes', null, function () { return familles_all(); }],
        ['GET', "/familles/$id", null, function ($m) { return familles_get((int) $m['id']); }],
        ['POST', '/familles', R_ARTICLE_WRITE, function () { return familles_create(); }],
        ['PUT', "/familles/$id", R_ARTICLE_WRITE, function ($m) { return familles_update((int) $m['id']); }],
        ['DELETE', "/familles/$id", R_ARTICLE_WRITE, function ($m) { familles_delete((int) $m['id']); }],

        // Clients, fournisseurs, suggestions
        ['GET', '/clients', null, function () { return tiers_search('clients'); }],
        ['GET', "/clients/$id", null, function ($m) { return tiers_get('clients', (int) $m['id']); }],
        ['POST', '/clients', R_TIERS_WRITE, function () { return tiers_save('clients', null); }],
        ['PUT', "/clients/$id", R_TIERS_WRITE, function ($m) { return tiers_save('clients', (int) $m['id']); }],
        ['DELETE', "/clients/$id", R_TIERS_WRITE, function ($m) { tiers_delete('clients', (int) $m['id']); }],
        ['GET', "/clients/$id/suggestions", null, function ($m) { return suggestions_list((int) $m['id']); }],
        ['POST', "/clients/$id/suggestions", R_TIERS_WRITE, function ($m) { return suggestions_add((int) $m['id']); }],
        ['DELETE', "/clients/$id/suggestions/(?P<sid>\d+)", R_TIERS_WRITE, function ($m) { suggestions_remove((int) $m['id'], (int) $m['sid']); }],
        ['GET', '/fournisseurs', null, function () { return tiers_search('fournisseurs'); }],
        ['GET', "/fournisseurs/$id", null, function ($m) { return tiers_get('fournisseurs', (int) $m['id']); }],
        ['POST', '/fournisseurs', R_FOURNISSEUR_WRITE, function () { return tiers_save('fournisseurs', null); }],
        ['PUT', "/fournisseurs/$id", R_FOURNISSEUR_WRITE, function ($m) { return tiers_save('fournisseurs', (int) $m['id']); }],
        ['DELETE', "/fournisseurs/$id", R_FOURNISSEUR_WRITE, function ($m) { tiers_delete('fournisseurs', (int) $m['id']); }],

        // Statistiques de vente par client
        ['GET', "/ventes/clients/$id/produits", R_VENTE_READ, function ($m) { return stats_produits_vendus((int) $m['id']); }],
        ['GET', "/ventes/clients/$id/produits/(?P<aid>\d+)/factures", R_VENTE_READ, function ($m) { return stats_factures_produit((int) $m['id'], (int) $m['aid']); }],
        ['GET', "/ventes/clients/$id/ca-annuel", R_VENTE_READ, function ($m) { return stats_ca_annuel((int) $m['id']); }],

        // Documents de vente
        ['POST', '/ventes/factures/grouper', null, function () { return docs_grouper('ventes'); }],
        ['GET', "/ventes/$vt", R_VENTE_READ, function ($m) { return docs_search('ventes', $m['t']); }],
        ['GET', "/ventes/$vt/$id", R_VENTE_READ, function ($m) { return docs_get('ventes', $m['t'], (int) $m['id']); }],
        ['GET', "/ventes/$vt/$id/pdf", R_VENTE_READ, function ($m) { docs_pdf('ventes', $m['t'], (int) $m['id']); return RAW; }],
        ['POST', "/ventes/$vt", null, function ($m) { return docs_create('ventes', $m['t']); }],
        ['PUT', "/ventes/$vt/$id", null, function ($m) { return docs_update('ventes', $m['t'], (int) $m['id']); }],
        ['DELETE', "/ventes/$vt/$id", null, function ($m) { docs_delete('ventes', $m['t'], (int) $m['id']); }],
        ['POST', "/ventes/$vt/$id/valider", null, function ($m) { return docs_valider('ventes', $m['t'], (int) $m['id']); }],
        ['POST', "/ventes/$vt/$id/annuler", null, function ($m) { return docs_annuler('ventes', $m['t'], (int) $m['id']); }],
        ['POST', "/ventes/$vt/$id/transformer", null, function ($m) { return docs_transformer('ventes', $m['t'], (int) $m['id']); }],

        // Documents d'achat
        ['POST', '/achats/factures/grouper', null, function () { return docs_grouper('achats'); }],
        ['GET', "/achats/$at", R_ACHAT_READ, function ($m) { return docs_search('achats', $m['t']); }],
        ['GET', "/achats/$at/$id", R_ACHAT_READ, function ($m) { return docs_get('achats', $m['t'], (int) $m['id']); }],
        ['GET', "/achats/$at/$id/pdf", R_ACHAT_READ, function ($m) { docs_pdf('achats', $m['t'], (int) $m['id']); return RAW; }],
        ['POST', "/achats/$at", null, function ($m) { return docs_create('achats', $m['t']); }],
        ['PUT', "/achats/$at/$id", null, function ($m) { return docs_update('achats', $m['t'], (int) $m['id']); }],
        ['DELETE', "/achats/$at/$id", null, function ($m) { docs_delete('achats', $m['t'], (int) $m['id']); }],
        ['POST', "/achats/$at/$id/valider", null, function ($m) { return docs_valider('achats', $m['t'], (int) $m['id']); }],
        ['POST', "/achats/$at/$id/annuler", null, function ($m) { return docs_annuler('achats', $m['t'], (int) $m['id']); }],
        ['POST', "/achats/$at/$id/transformer", null, function ($m) { return docs_transformer('achats', $m['t'], (int) $m['id']); }],

        // Règlements
        ['GET', "/reglements/$sens/echeancier", R_REGLEMENT_READ, function ($m) { return reglements_echeancier($m['s']); }],
        ['GET', "/reglements/$sens/soldes/(?P<tid>\d+)", R_REGLEMENT_READ, function ($m) { return reglements_solde($m['s'], (int) $m['tid']); }],
        ['GET', "/reglements/$sens", R_REGLEMENT_READ, function ($m) { return reglements_search($m['s']); }],
        ['GET', "/reglements/$sens/$id", R_REGLEMENT_READ, function ($m) { return reglements_get($m['s'], (int) $m['id']); }],
        ['POST', "/reglements/$sens", R_REGLEMENT_WRITE, function ($m) { return reglements_create($m['s']); }],
        ['POST', "/reglements/$sens/$id/affectations", R_REGLEMENT_WRITE, function ($m) { return reglements_affecter($m['s'], (int) $m['id']); }],
        ['PUT', "/reglements/$sens/$id/statut", R_REGLEMENT_WRITE, function ($m) { return reglements_statut($m['s'], (int) $m['id']); }],
        ['DELETE', "/reglements/$sens/$id", R_REGLEMENT_WRITE, function ($m) { reglements_delete($m['s'], (int) $m['id']); }],

        // Stock
        ['GET', '/stock/etat', R_STOCK_READ, function () { return stock_etat(); }],
        ['GET', '/stock/alertes', R_STOCK_READ, function () { return stock_etat(true); }],
        ['GET', '/stock/valorisation', R_STOCK_READ, function () { return stock_valorisation(); }],
        ['GET', "/stock/articles/$id", R_STOCK_READ, function ($m) { return stock_par_depot((int) $m['id']); }],
        ['GET', '/stock/mouvements', R_STOCK_READ, function () { return stock_mouvements(); }],
        ['GET', '/stock/depots', null, function () { return depots_search(); }],
        ['GET', '/stock/depots/tous', null, function () { return depots_all(); }],
        ['GET', "/stock/depots/$id", null, function ($m) { return depots_get((int) $m['id']); }],
        ['POST', '/stock/depots', R_STOCK_WRITE, function () { return depots_save(null); }],
        ['PUT', "/stock/depots/$id", R_STOCK_WRITE, function ($m) { return depots_save((int) $m['id']); }],
        ['DELETE', "/stock/depots/$id", R_STOCK_WRITE, function ($m) { depots_delete((int) $m['id']); }],
        ['GET', '/stock/inventaires', R_STOCK_READ, function () { return inventaires_search(); }],
        ['GET', "/stock/inventaires/$id", R_STOCK_READ, function ($m) { return inventaires_get((int) $m['id']); }],
        ['POST', '/stock/inventaires', R_STOCK_WRITE, function () { return inventaires_create(); }],
        ['PUT', "/stock/inventaires/$id/comptage", R_STOCK_WRITE, function ($m) { return inventaires_comptage((int) $m['id']); }],
        ['POST', "/stock/inventaires/$id/valider", R_STOCK_WRITE, function ($m) { return inventaires_valider((int) $m['id']); }],
        ['DELETE', "/stock/inventaires/$id", R_STOCK_WRITE, function ($m) { inventaires_delete((int) $m['id']); }],
        ['GET', '/stock/transferts', R_STOCK_READ, function () { return transferts_search(); }],
        ['GET', "/stock/transferts/$id", R_STOCK_READ, function ($m) { return transferts_get((int) $m['id']); }],
        ['POST', '/stock/transferts', R_STOCK_WRITE, function () { return transferts_save(null); }],
        ['PUT', "/stock/transferts/$id", R_STOCK_WRITE, function ($m) { return transferts_save((int) $m['id']); }],
        ['POST', "/stock/transferts/$id/valider", R_STOCK_WRITE, function ($m) { return transferts_valider((int) $m['id']); }],
        ['DELETE', "/stock/transferts/$id", R_STOCK_WRITE, function ($m) { transferts_delete((int) $m['id']); }],

        // Tableau de bord
        ['GET', '/dashboard', R_DASHBOARD, function () { return dashboard_get(); }],

        // Santé (vérification de l'installation)
        ['GET', '/health', false, function () { DB::val('SELECT 1'); return ['status' => 'UP']; }],
    ];
}

const RAW = '__raw_response__';

function dispatch(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'OPTIONS') {
        http_response_code(204);
        return;
    }
    require_config();
    $path = api_path();
    $allowed = false;
    foreach (routes() as [$m, $pattern, $roles, $handler]) {
        if (!preg_match('#^' . $pattern . '$#', $path, $matches)) {
            continue;
        }
        if ($m !== $method) {
            $allowed = true;
            continue;
        }
        if ($roles !== false) {
            authenticate_request();
            if (Auth::$user === null) {
                throw new ApiException(401, 'UNAUTHORIZED', 'Authentification requise');
            }
            if (is_array($roles)) {
                require_roles($roles);
            }
        }
        $result = $handler($matches);
        if ($result === RAW) {
            return;
        }
        if ($result === null) {
            if (http_response_code() === 200) {
                http_response_code(204);
            }
            return;
        }
        send_json(http_response_code() ?: 200, $result);
        return;
    }
    if ($allowed) {
        throw new ApiException(405, 'VALIDATION_ERROR', 'Requête invalide : méthode ' . $method . ' non supportée');
    }
    throw new ApiException(404, 'NOT_FOUND', 'Ressource introuvable : ' . $path);
}

try {
    dispatch();
} catch (ApiException $e) {
    send_error($e->status, $e->errorCode, $e->getMessage(), $e->fieldErrors);
} catch (PDOException $e) {
    error_log('[gestcom] ' . $e->getMessage());
    $sqlState = $e->errorInfo[0] ?? $e->getCode();
    if ((string) $sqlState === '23000') {
        send_error(409, 'DATA_INTEGRITY', "Opération refusée : contrainte d'intégrité (doublon ou donnée liée).");
    } elseif ((string) $sqlState === '40001' || strpos($e->getMessage(), 'Deadlock') !== false) {
        send_error(409, 'CONCURRENT_MODIFICATION', 'La donnée a été modifiée par un autre utilisateur. Rechargez et réessayez.');
    } else {
        send_error(500, 'INTERNAL_ERROR', config('debug') ? $e->getMessage() : 'Une erreur inattendue est survenue');
    }
} catch (Throwable $e) {
    error_log('[gestcom] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    send_error(500, 'INTERNAL_ERROR', config('debug') ? $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : 'Une erreur inattendue est survenue');
}
