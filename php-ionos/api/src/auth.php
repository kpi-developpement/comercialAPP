<?php
/**
 * Authentification JWT (HS256), matrice des rôles et endpoints /auth.
 */

const ROLES = ['ADMIN', 'COMMERCIAL', 'MAGASINIER', 'COMPTABLE'];

// Matrice des droits (miroir de security/Roles.java et frontend/src/lib/permissions.ts)
const R_ADMIN = ['ADMIN'];
const R_ARTICLE_WRITE = ['ADMIN', 'COMMERCIAL', 'MAGASINIER'];
const R_TIERS_WRITE = ['ADMIN', 'COMMERCIAL', 'COMPTABLE'];
const R_FOURNISSEUR_WRITE = ['ADMIN', 'COMMERCIAL', 'MAGASINIER', 'COMPTABLE'];
const R_VENTE_READ = ['ADMIN', 'COMMERCIAL', 'COMPTABLE', 'MAGASINIER'];
const R_VENTE_WRITE = ['ADMIN', 'COMMERCIAL'];
const R_LOGISTIQUE = ['ADMIN', 'COMMERCIAL', 'MAGASINIER'];
const R_ACHAT_READ = ['ADMIN', 'COMMERCIAL', 'COMPTABLE', 'MAGASINIER'];
const R_ACHAT_WRITE = ['ADMIN', 'COMMERCIAL', 'MAGASINIER'];
const R_STOCK_READ = ['ADMIN', 'COMMERCIAL', 'MAGASINIER', 'COMPTABLE'];
const R_STOCK_WRITE = ['ADMIN', 'MAGASINIER'];
const R_REGLEMENT_READ = ['ADMIN', 'COMPTABLE', 'COMMERCIAL'];
const R_REGLEMENT_WRITE = ['ADMIN', 'COMPTABLE'];
const R_DASHBOARD = ['ADMIN', 'COMMERCIAL', 'COMPTABLE'];

final class Auth
{
    public static ?array $user = null;
}

function current_username(): string
{
    return Auth::$user['username'] ?? 'system';
}

function current_role(): ?string
{
    return Auth::$user['role'] ?? null;
}

/** Refuse la requête (403) si l'utilisateur n'a aucun des rôles. */
function require_roles(array $roles): void
{
    if (!in_array(current_role(), $roles, true)) {
        throw new ApiException(403, 'ACCESS_DENIED', "Vous n'avez pas les droits pour cette opération");
    }
}

function has_role(array $roles): bool
{
    return in_array(current_role(), $roles, true);
}

// ---------------------------------------------------------------------------------------------------------------------
// JWT
// ---------------------------------------------------------------------------------------------------------------------

function b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string
{
    $pad = strlen($data) % 4;
    if ($pad) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return (string) base64_decode(strtr($data, '-_', '+/'));
}

function jwt_secret(): string
{
    $secret = (string) config('jwt_secret');
    if (strlen($secret) < 32) {
        throw new ApiException(500, 'INTERNAL_ERROR', 'Configuration : jwt_secret doit contenir au moins 32 caractères (api/config.php)');
    }
    return $secret;
}

/** @return array{0:string,1:int} [token, expiration timestamp] */
function jwt_generate(string $username, string $role): array
{
    $now = time();
    $exp = $now + 60 * (int) (config('jwt_expiration_minutes') ?: 720);
    $header = b64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload = b64url_encode(json_encode(['sub' => $username, 'role' => $role, 'iat' => $now, 'exp' => $exp]));
    $sig = b64url_encode(hash_hmac('sha256', $header . '.' . $payload, jwt_secret(), true));
    return [$header . '.' . $payload . '.' . $sig, $exp];
}

function jwt_username(string $token): ?string
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    $expected = b64url_encode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], jwt_secret(), true));
    if (!hash_equals($expected, $parts[2])) {
        return null;
    }
    $payload = json_decode(b64url_decode($parts[1]), true);
    if (!is_array($payload) || !isset($payload['sub']) || (int) ($payload['exp'] ?? 0) < time()) {
        return null;
    }
    return (string) $payload['sub'];
}

function bearer_token(): ?string
{
    $candidates = [
        $_SERVER['HTTP_AUTHORIZATION'] ?? null,
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
        $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] ?? null,
    ];
    if (function_exists('apache_request_headers')) {
        $h = apache_request_headers();
        foreach ($h as $k => $v) {
            if (strtolower($k) === 'authorization') {
                $candidates[] = $v;
            }
        }
    }
    foreach ($candidates as $c) {
        if ($c && stripos($c, 'Bearer ') === 0) {
            return trim(substr($c, 7));
        }
    }
    // En-tête de secours (certains hébergements suppriment "Authorization")
    $alt = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? null;
    return $alt ? trim($alt) : null;
}

/** Renseigne Auth::$user à partir du jeton (utilisateur actif uniquement). */
function authenticate_request(): void
{
    $token = bearer_token();
    if (!$token) {
        return;
    }
    $username = jwt_username($token);
    if ($username === null) {
        return;
    }
    $u = DB::one('SELECT * FROM utilisateur WHERE username = ?', [$username]);
    if ($u && b($u['actif'])) {
        Auth::$user = $u;
    }
}

function map_utilisateur(array $u): array
{
    return [
        'id' => (int) $u['id'],
        'username' => $u['username'],
        'nomComplet' => $u['nom_complet'],
        'email' => $u['email'],
        'role' => $u['role'],
        'actif' => b($u['actif']),
        'createdAt' => iso_instant($u['created_at']),
    ];
}

/** Garantit au moins un compte par rôle si la table est vide (équivalent AccountBootstrap). */
function bootstrap_accounts(): void
{
    if ((int) DB::val('SELECT COUNT(*) FROM utilisateur') > 0) {
        return;
    }
    $defaults = [
        ['admin', 'admin123', 'Administrateur', 'ADMIN'],
        ['commercial', 'demo1234', 'Commercial', 'COMMERCIAL'],
        ['magasinier', 'demo1234', 'Magasinier', 'MAGASINIER'],
        ['comptable', 'demo1234', 'Comptable', 'COMPTABLE'],
    ];
    foreach ($defaults as [$username, $pwd, $nom, $role]) {
        DB::insert('utilisateur', [
            'username' => $username,
            'password_hash' => password_hash($pwd, PASSWORD_BCRYPT),
            'nom_complet' => $nom,
            'role' => $role,
            'actif' => 1,
        ]);
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Endpoints
// ---------------------------------------------------------------------------------------------------------------------

function auth_login(): array
{
    $v = new V(request_body());
    $username = $v->str('username', ['required' => true, 'requiredMessage' => "L'identifiant est obligatoire"]);
    $password = $v->str('password', ['required' => true, 'requiredMessage' => 'Le mot de passe est obligatoire']);
    $v->check();
    bootstrap_accounts();
    $u = DB::one('SELECT * FROM utilisateur WHERE username = ?', [trim($username)]);
    if (!$u || !b($u['actif']) || !password_verify($password, $u['password_hash'])) {
        throw new ApiException(401, 'UNAUTHORIZED', 'Identifiant ou mot de passe incorrect');
    }
    [$token, $exp] = jwt_generate($u['username'], $u['role']);
    return [
        'token' => $token,
        'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $exp),
        'user' => map_utilisateur($u),
    ];
}

function auth_me(): array
{
    return map_utilisateur(Auth::$user);
}

function auth_change_password(): void
{
    $v = new V(request_body());
    $ancien = $v->str('ancienMotDePasse', ['required' => true]);
    $nouveau = $v->str('nouveauMotDePasse', ['required' => true, 'min' => 8, 'minMessage' => '8 caractères minimum']);
    $v->check();
    $u = Auth::$user;
    if (!password_verify($ancien, $u['password_hash'])) {
        throw biz('INVALID_PASSWORD', "L'ancien mot de passe est incorrect");
    }
    DB::update('utilisateur', (int) $u['id'], ['password_hash' => password_hash($nouveau, PASSWORD_BCRYPT)]);
}
