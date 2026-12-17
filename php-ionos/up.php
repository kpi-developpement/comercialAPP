<?php
/**
 * GestCom – page de vérification de l'installation (https://votre-domaine/up.php).
 * N'affiche aucun mot de passe ni aucune donnée : seulement l'état de chaque prérequis.
 */
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$lignes = [];
$ok = function (bool $cond, string $libelle, string $detail = '', bool $bloquant = true) use (&$lignes): bool {
    $lignes[] = [$cond ? 'OK' : ($bloquant ? 'ERREUR' : 'ATTENTION'), $libelle, $detail];
    return $cond;
};

// 1. PHP et extensions
$ok(PHP_VERSION_ID >= 70000, 'PHP ' . PHP_VERSION, PHP_VERSION_ID >= 70000 ? '' : 'PHP 7.0 minimum : IONOS > Hébergement > Réglages PHP');
$manquantes = array_values(array_filter(['pdo_mysql', 'json', 'mbstring', 'iconv'], function ($x) { return !extension_loaded($x); }));
$ok(!$manquantes, 'Extensions pdo_mysql, json, mbstring, iconv', $manquantes ? 'manquante(s) : ' . implode(', ', $manquantes) : '');

// 2. Configuration
$fichier = __DIR__ . '/api/config.php';
$config = is_file($fichier) ? (require $fichier) : null;
$configOk = $ok(is_array($config) && is_array($config['db'] ?? null), 'Fichier api/config.php',
    is_file($fichier) ? 'contenu invalide' : 'absent : copier api/config.sample.php en api/config.php (étape 4.4)');
$secret = (string) ($config['jwt_secret'] ?? '');
$ok($configOk && strlen($secret) >= 32 && strpos($secret, 'A_REMPLACER') !== 0, 'Clé secrète jwt_secret',
    'à remplacer par 64 caractères aléatoires (étape 4.4)');

// 3. Base de données
$pdo = null;
if ($configOk) {
    $db = $config['db'];
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'] ?? '', (int) ($db['port'] ?? 3306), $db['name'] ?? ''),
            (string) ($db['user'] ?? ''), (string) ($db['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $ok(true, 'Connexion à la base de données');
    } catch (Throwable $e) {
        $code = $e instanceof PDOException ? (string) ($e->errorInfo[1] ?? $e->getCode()) : '';
        $ok(false, 'Connexion à la base de données', 'impossible (code ' . $code . ') : vérifier host, name, user, password dans api/config.php');
    }
} else {
    $ok(false, 'Connexion à la base de données', 'configuration à compléter d\'abord');
}

// 4. Tables et données de référence
$attendues = ['article', 'client', 'depot', 'document_achat', 'document_achat_ligne', 'document_vente', 'document_vente_ligne',
    'famille', 'fournisseur', 'fournisseur_contact', 'client_article_suggere', 'inventaire', 'inventaire_ligne', 'mode_reglement',
    'numerotation_config', 'reglement', 'reglement_affectation', 'sequence_document', 'societe', 'stock_article_depot',
    'stock_mouvement', 'taux_tva', 'transfert', 'transfert_ligne', 'utilisateur'];
if ($pdo) {
    $presentes = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $absentes = array_values(array_diff($attendues, $presentes));
    $tablesOk = $ok(!$absentes, 'Tables (' . (count($attendues) - count($absentes)) . ' / ' . count($attendues) . ')',
        $absentes ? 'importer database/schema.sql dans phpMyAdmin (étape 4.2)' : '');
    if ($tablesOk) {
        $comptes = (int) $pdo->query('SELECT COUNT(*) FROM utilisateur WHERE actif = 1')->fetchColumn();
        $societe = (int) $pdo->query('SELECT COUNT(*) FROM societe')->fetchColumn();
        $ok($comptes > 0 && $societe > 0, 'Données de référence — comptes actifs : ' . $comptes . ', société : ' . $societe,
            'réimporter database/schema.sql');
        $hash = (string) $pdo->query("SELECT password_hash FROM utilisateur WHERE username = 'admin' AND actif = 1")->fetchColumn();
        $ok($hash === '' || !password_verify('admin123', $hash), 'Mot de passe du compte admin changé',
            'encore « admin123 » : le changer après la 1re connexion (menu Administration > Utilisateurs)', false);
    }
} else {
    $ok(false, 'Tables', 'base de données inaccessible');
}

// 5. Divers
$ok(is_writable(sys_get_temp_dir()), 'Dossier temporaire PHP accessible en écriture', 'nécessaire pour le logo des PDF', false);
$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$ok($https, 'HTTPS', 'activer le certificat SSL IONOS sur le domaine (étape 4.5)', false);

$erreurs = count(array_filter($lignes, function ($l) { return $l[0] === 'ERREUR'; }));
$e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>GestCom – vérification de l'installation</title>
<style>
  body { font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #0f172a; background: #f8fafc; margin: 0; padding: 32px 16px; }
  main { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 28px 32px; }
  h1 { font-size: 22px; margin: 0 0 4px; } p { margin: 0 0 18px; color: #475569; }
  ul { list-style: none; padding: 0; margin: 0; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; }
  li { padding: 7px 0; border-top: 1px solid #f1f5f9; display: grid; grid-template-columns: 110px 1fr; gap: 8px; }
  .s { font-weight: 700; } .OK { color: #15803d; } .ERREUR { color: #b91c1c; } .ATTENTION { color: #b45309; } .ATTENTE { color: #64748b; }
  small { grid-column: 2; color: #64748b; font-family: system-ui, sans-serif; }
  .bilan { margin-top: 20px; padding: 12px 16px; border-radius: 8px; font-weight: 600; }
  .bilan.ok { background: #f0fdf4; color: #166534; } .bilan.ko { background: #fef2f2; color: #991b1b; }
</style>
</head>
<body>
<main>
  <h1>GestCom — vérification de l'installation</h1>
  <p><?= $e(date('d/m/Y H:i')) ?> · <?= $e($_SERVER['HTTP_HOST'] ?? '') ?></p>
  <ul>
<?php foreach ($lignes as list($statut, $libelle, $detail)): ?>
    <li><span class="s <?= $statut ?>">[<?= $statut ?>]</span><span><?= $e($libelle) ?></span><?php if ($statut !== 'OK' && $detail !== ''): ?><small><?= $e($detail) ?></small><?php endif ?></li>
<?php endforeach ?>
    <li id="api"><span class="s ATTENTE">[…]</span><span>API /api/v1/health (réécriture d'URL .htaccess)</span></li>
  </ul>
  <div class="bilan <?= $erreurs ? 'ko' : 'ok' ?>">
    <?= $erreurs ? $erreurs . ' point(s) à corriger avant d\'utiliser l\'application.' : 'Installation prête : ouvrez la page d\'accueil et connectez-vous.' ?>
  </div>
</main>
<script>
  (function () {
    var li = document.getElementById('api'), s = li.firstElementChild;
    function res(ok, detail) {
      s.className = 's ' + (ok ? 'OK' : 'ERREUR'); s.textContent = ok ? '[OK]' : '[ERREUR]';
      if (!ok) { var m = document.createElement('small'); m.textContent = detail; li.appendChild(m); }
    }
    fetch('/api/v1/health', { cache: 'no-store' }).then(function (r) {
      return r.json().then(function (j) { res(r.ok && j.status === 'UP', j.message || ('réponse HTTP ' + r.status)); });
    }).catch(function () { res(false, 'pas de réponse JSON : le fichier .htaccess de la racine n\'a pas été envoyé ou mod_rewrite est inactif'); });
  })();
</script>
</body>
</html>
