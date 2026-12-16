<?php
/**
 * Routeur pour le serveur PHP intégré (tests en local uniquement, inutile sur IONOS) :
 *   php -S localhost:8080 -t <dossier-du-site> tools/dev-router.php
 */
$root = $_SERVER['DOCUMENT_ROOT'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($path, '/api/') === 0) {
    if (preg_match('#^/api/(src|lib|config\.php)#', $path)) {
        http_response_code(403);
        return true;
    }
    require $root . '/api/index.php';
    return true;
}
$file = $root . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
foreach ([rtrim($file, '/') . '/index.html', rtrim($file, '/') . '.html'] as $candidate) {
    if (is_file($candidate)) {
        $ext = pathinfo($candidate, PATHINFO_EXTENSION);
        header('Content-Type: text/html; charset=utf-8');
        readfile($candidate);
        return true;
    }
}
http_response_code(404);
if (is_file($root . '/404.html')) {
    readfile($root . '/404.html');
}
return true;
