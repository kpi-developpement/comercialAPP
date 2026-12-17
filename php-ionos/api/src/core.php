<?php
/**
 * Socle technique : erreurs JSON, accès base de données (PDO MySQL), requête HTTP, validation,
 * pagination/tri, arrondis monétaires et formats.
 */

// ---------------------------------------------------------------------------------------------------------------------
// Erreurs
// ---------------------------------------------------------------------------------------------------------------------

class ApiException extends Exception
{
    public int $status;
    public string $errorCode;
    public array $fieldErrors;

    public function __construct(int $status, string $code, string $message, array $fieldErrors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errorCode = $code;
        $this->fieldErrors = $fieldErrors;
    }
}

/** Violation d'une règle métier (HTTP 422). */
function biz(string $code, string $message): ApiException
{
    return new ApiException(422, $code, $message);
}

function notFound(string $resource, $id = null): ApiException
{
    $msg = $id === null ? $resource : $resource . ' introuvable (id=' . $id . ')';
    return new ApiException(404, 'NOT_FOUND', $msg);
}

function badRequest(string $message): ApiException
{
    return new ApiException(400, 'VALIDATION_ERROR', 'Requête invalide : ' . $message);
}

// ---------------------------------------------------------------------------------------------------------------------
// Base de données
// ---------------------------------------------------------------------------------------------------------------------

final class DB
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) ($c['port'] ?? 3306), $c['name']);
            self::$pdo = new PDO($dsn, $c['user'], $c['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_STRINGIFY_FETCHES => true,
            ]);
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach (array_values($params) as $i => $v) {
            if (is_bool($v)) {
                $st->bindValue($i + 1, $v ? 1 : 0, PDO::PARAM_INT);
            } elseif (is_int($v)) {
                $st->bindValue($i + 1, $v, PDO::PARAM_INT);
            } elseif ($v === null) {
                $st->bindValue($i + 1, null, PDO::PARAM_NULL);
            } else {
                $st->bindValue($i + 1, (string) $v, PDO::PARAM_STR);
            }
        }
        $st->execute();
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Insère une ligne (colonnes d'audit remplies automatiquement) et renvoie son id. */
    public static function insert(string $table, array $data): int
    {
        $now = now_utc();
        $user = current_username();
        $data += ['created_at' => $now, 'updated_at' => $now, 'created_by' => $user, 'updated_by' => $user, 'version' => 0];
        $cols = array_keys($data);
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** Met à jour une ligne par id (audit + version). */
    public static function update(string $table, int $id, array $data): void
    {
        $data['updated_at'] = now_utc();
        $data['updated_by'] = current_username();
        $sets = [];
        foreach (array_keys($data) as $c) {
            $sets[] = '`' . $c . '` = ?';
        }
        $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ', version = version + 1 WHERE id = ?';
        $params = array_values($data);
        $params[] = $id;
        self::run($sql, $params);
    }

    public static function delete(string $table, int $id): void
    {
        self::run('DELETE FROM `' . $table . '` WHERE id = ?', [$id]);
    }

    /** Exécute $fn dans une transaction (réentrant). */
    public static function tx(callable $fn)
    {
        $pdo = self::pdo();
        if (self::$depth > 0) {
            return $fn();
        }
        self::$depth++;
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            self::$depth--;
        }
    }

    /** "?, ?, ?" pour une clause IN. */
    public static function in(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Configuration, dates, nombres
// ---------------------------------------------------------------------------------------------------------------------

function config(string $key)
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/../config.php';
        $config = is_file($file) ? require $file : [];
        if (!is_array($config)) {
            $config = [];
        }
    }
    return $config[$key] ?? null;
}

/** Vérifie que api/config.php existe et contient la base de données et le secret. */
function require_config(): void
{
    if (!is_array(config('db')) || blank(config('jwt_secret'))) {
        throw new ApiException(500, 'CONFIGURATION_MANQUANTE',
            'Configuration manquante : copiez api/config.sample.php en api/config.php et renseignez la base de données (voir le guide, étape 4.4)');
    }
    $secret = (string) config('jwt_secret');
    if (strlen($secret) < 32 || strpos($secret, 'A_REMPLACER') === 0) {
        throw new ApiException(500, 'CONFIGURATION_MANQUANTE',
            'Configuration : jwt_secret de api/config.php doit être remplacé par 64 caractères aléatoires (voir le guide, étape 4.4)');
    }
}

function now_utc(): string
{
    $d = new DateTime('now', new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s.u');
}

/** Date du jour (fuseau de l'entreprise), format Y-m-d. */
function today(): string
{
    return date('Y-m-d');
}

function date_add_days(string $date, int $days): string
{
    $d = new DateTime($date);
    $d->modify(($days >= 0 ? '+' : '') . $days . ' days');
    return $d->format('Y-m-d');
}

/** DATETIME UTC stocké -> Instant ISO-8601 ("2026-12-16T10:15:30.123Z"). */
function iso_instant(?string $v): ?string
{
    if ($v === null || $v === '') {
        return null;
    }
    $d = new DateTime($v, new DateTimeZone('UTC'));
    return $d->format('Y-m-d\TH:i:s.v\Z');
}

/** Arrondi monétaire HALF_UP à 2 décimales. */
function money($v): float
{
    return round((float) ($v ?? 0), 2) + 0.0;
}

/** Arrondi quantité / prix unitaire HALF_UP à 3 décimales. */
function qty($v): float
{
    return round((float) ($v ?? 0), 3) + 0.0;
}

function percent($base, $pct): float
{
    return money(((float) $base) * ((float) $pct) / 100);
}

function n($v): ?float
{
    return $v === null ? null : (float) $v + 0.0;
}

function i($v): ?int
{
    return $v === null ? null : (int) $v;
}

function b($v): bool
{
    return (bool) (int) $v;
}

/** Nombre sans zéros inutiles (équivalent stripTrailingZeros().toPlainString()). */
function plain($v): string
{
    $s = number_format((float) $v, 3, '.', '');
    $s = rtrim(rtrim($s, '0'), '.');
    return $s === '-0' ? '0' : $s;
}

/** "1 234,56" */
function fmt_montant($v): string
{
    return number_format(money($v), 2, ',', ' ');
}

/** "10" / "2,5" / "0,125" */
function fmt_quantite($v): string
{
    $s = number_format((float) $v, 3, ',', ' ');
    if (strpos($s, ',') !== false) {
        $s = rtrim(rtrim($s, '0'), ',');
    }
    return $s;
}

function fmt_date(?string $d): string
{
    if (!$d) {
        return '';
    }
    $p = explode('-', substr($d, 0, 10));
    return count($p) === 3 ? $p[2] . '/' . $p[1] . '/' . $p[0] : $d;
}

function blank($s): bool
{
    return $s === null || trim((string) $s) === '';
}

function trim_or_null($s): ?string
{
    return blank($s) ? null : trim((string) $s);
}

// ---------------------------------------------------------------------------------------------------------------------
// Requête HTTP
// ---------------------------------------------------------------------------------------------------------------------

function request_body(): array
{
    static $body = null;
    if ($body === null) {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            $body = [];
        } else {
            $body = json_decode($raw, true);
            if (!is_array($body)) {
                throw badRequest('corps JSON illisible');
            }
        }
    }
    return $body;
}

function q_str(string $key): ?string
{
    $v = $_GET[$key] ?? null;
    if (is_array($v)) {
        $v = reset($v);
    }
    return blank($v) ? null : trim((string) $v);
}

function q_int(string $key): ?int
{
    $v = q_str($key);
    if ($v === null) {
        return null;
    }
    if (!preg_match('/^-?\d+$/', $v)) {
        throw badRequest("paramètre $key invalide");
    }
    return (int) $v;
}

function q_bool(string $key): ?bool
{
    $v = q_str($key);
    if ($v === null) {
        return null;
    }
    $v = strtolower($v);
    if (in_array($v, ['true', '1', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($v, ['false', '0', 'no', 'off'], true)) {
        return false;
    }
    throw badRequest("paramètre $key invalide");
}

function q_date(string $key): ?string
{
    $v = q_str($key);
    if ($v === null) {
        return null;
    }
    if (!valid_date($v)) {
        throw badRequest("date $key invalide");
    }
    return $v;
}

function q_enum(string $key, array $allowed): ?string
{
    $v = q_str($key);
    if ($v === null) {
        return null;
    }
    if (!in_array($v, $allowed, true)) {
        throw badRequest("valeur $v invalide pour $key");
    }
    return $v;
}

function valid_date($v): bool
{
    if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

// ---------------------------------------------------------------------------------------------------------------------
// Pagination et tri ("page", "size", "sort=champ,asc|desc")
// ---------------------------------------------------------------------------------------------------------------------

/**
 * @param string   $sql      SELECT ... FROM ... WHERE ... (sans ORDER BY / LIMIT)
 * @param array    $sortMap  champ API -> expression SQL triable
 * @param string   $default  tri par défaut "champ,dir"
 * @param callable $mapper   ligne SQL -> réponse
 */
function paginate(string $sql, array $params, array $sortMap, string $default, callable $mapper, int $defaultSize = 20): array
{
    $page = max(0, q_int('page') ?? 0);
    $size = q_int('size') ?? $defaultSize;
    $size = max(1, min(2000, $size));
    $order = order_by(q_str('sort') ?? $default, $sortMap, $default);
    $total = (int) DB::val('SELECT COUNT(*) FROM (' . $sql . ') t_count', $params);
    $rows = DB::all($sql . ' ORDER BY ' . $order . ' LIMIT ' . $size . ' OFFSET ' . ($page * $size), $params);
    return [
        'content' => array_map($mapper, $rows),
        'page' => $page,
        'size' => $size,
        'totalElements' => $total,
        'totalPages' => (int) ceil($total / $size),
    ];
}

/** Traduit "champ,dir" en ORDER BY (NULL en dernier en ASC comme PostgreSQL) + tri stable. */
function order_by(string $sort, array $sortMap, string $default): string
{
    $parts = explode(',', $sort);
    $field = trim($parts[0]);
    $dir = strtolower(trim($parts[1] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    if (!isset($sortMap[$field])) {
        $parts = explode(',', $default);
        $field = $parts[0];
        $dir = strtolower($parts[1] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    }
    $expr = $sortMap[$field];
    $tie = $sortMap['__id'] ?? null;
    $order = '(' . $expr . ' IS NULL) ' . $dir . ', ' . $expr . ' ' . $dir;
    if ($tie) {
        $order .= ', ' . $tie . ' ' . $dir;
    }
    return $order;
}

/** Ajoute à $where une condition LIKE insensible à la casse sur plusieurs colonnes. */
function where_like(array &$where, array &$params, ?string $term, array $columns): void
{
    if ($term === null || trim($term) === '') {
        return;
    }
    $like = '%' . mb_strtolower(trim($term)) . '%';
    $or = [];
    foreach ($columns as $c) {
        $or[] = 'LOWER(' . $c . ') LIKE ?';
        $params[] = $like;
    }
    $where[] = '(' . implode(' OR ', $or) . ')';
}

function where_eq(array &$where, array &$params, string $column, $value): void
{
    if ($value === null) {
        return;
    }
    $where[] = $column . ' = ?';
    $params[] = $value;
}

function where_between(array &$where, array &$params, string $column, ?string $from, ?string $to): void
{
    if ($from !== null) {
        $where[] = $column . ' >= ?';
        $params[] = $from;
    }
    if ($to !== null) {
        $where[] = $column . ' <= ?';
        $params[] = $to;
    }
}

function where_sql(array $where): string
{
    return $where ? ' WHERE ' . implode(' AND ', $where) : '';
}

// ---------------------------------------------------------------------------------------------------------------------
// Validation des corps JSON (équivalent Bean Validation)
// ---------------------------------------------------------------------------------------------------------------------

final class V
{
    private array $data;
    private array $errors = [];
    private string $prefix;

    public function __construct(array $data, string $prefix = '')
    {
        $this->data = $data;
        $this->prefix = $prefix;
    }

    private function err(string $field, string $message): void
    {
        $this->errors[] = ['field' => $this->prefix . $field, 'message' => $message];
    }

    public function has(string $f): bool
    {
        return array_key_exists($f, $this->data) && $this->data[$f] !== null;
    }

    public function raw(string $f)
    {
        return $this->data[$f] ?? null;
    }

    /** Chaîne : '' devient null (sauf required). Options : required, max, min, pattern, patternMessage, email. */
    public function str(string $f, array $o = []): ?string
    {
        $v = $this->data[$f] ?? null;
        if ($v !== null && !is_scalar($v)) {
            $this->err($f, 'valeur invalide');
            return null;
        }
        $v = $v === null ? null : (string) $v;
        if (!empty($o['required']) && blank($v)) {
            $this->err($f, $o['requiredMessage'] ?? 'ne doit pas être vide');
            return $v;
        }
        if ($v === null) {
            return null;
        }
        $len = mb_strlen($v);
        if (isset($o['max']) && $len > $o['max']) {
            $this->err($f, $o['maxMessage'] ?? ('la taille doit être comprise entre ' . ($o['min'] ?? 0) . ' et ' . $o['max']));
        }
        if (isset($o['min']) && $len < $o['min'] && $v !== '') {
            $this->err($f, $o['minMessage'] ?? ('la taille doit être comprise entre ' . $o['min'] . ' et ' . ($o['max'] ?? '∞')));
        }
        if (isset($o['pattern']) && !preg_match($o['pattern'], $v)) {
            $this->err($f, $o['patternMessage'] ?? 'format invalide');
        }
        if (!empty($o['email']) && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->err($f, 'doit être une adresse électronique syntaxiquement correcte');
        }
        if (!empty($o['emptyToNull']) && trim($v) === '') {
            return null;
        }
        return $v;
    }

    /** Nombre décimal. Options : required, min, max, minExclusive, message. */
    public function num(string $f, array $o = []): ?float
    {
        $v = $this->data[$f] ?? null;
        if ($v === null || $v === '') {
            if (!empty($o['required'])) {
                $this->err($f, $o['requiredMessage'] ?? 'ne doit pas être nul');
            }
            return null;
        }
        if (!is_numeric($v)) {
            $this->err($f, 'doit être un nombre');
            return null;
        }
        $v = (float) $v;
        if (isset($o['min']) && (!empty($o['minExclusive']) ? $v <= $o['min'] : $v < $o['min'])) {
            $this->err($f, $o['message'] ?? ('doit être supérieur ' . (!empty($o['minExclusive']) ? 'à ' : 'ou égal à ') . $o['min']));
        }
        if (isset($o['max']) && $v > $o['max']) {
            $this->err($f, $o['message'] ?? ('doit être inférieur ou égal à ' . $o['max']));
        }
        return $v;
    }

    public function int(string $f, array $o = []): ?int
    {
        $v = $this->num($f, $o);
        if ($v !== null && floor($v) != $v) {
            $this->err($f, 'doit être un entier');
        }
        return $v === null ? null : (int) $v;
    }

    public function id(string $f, array $o = []): ?int
    {
        return $this->int($f, $o);
    }

    public function bool(string $f): bool
    {
        $v = $this->data[$f] ?? false;
        return $v === true || $v === 1 || $v === '1' || $v === 'true';
    }

    public function date(string $f, array $o = []): ?string
    {
        $v = $this->data[$f] ?? null;
        if ($v === null || $v === '') {
            if (!empty($o['required'])) {
                $this->err($f, $o['requiredMessage'] ?? 'ne doit pas être nul');
            }
            return null;
        }
        if (!valid_date($v)) {
            $this->err($f, 'date invalide');
            return null;
        }
        return $v;
    }

    public function enum(string $f, array $allowed, array $o = []): ?string
    {
        $v = $this->data[$f] ?? null;
        if ($v === null || $v === '') {
            if (!empty($o['required'])) {
                $this->err($f, 'ne doit pas être nul');
            }
            return null;
        }
        if (!in_array($v, $allowed, true)) {
            $this->err($f, 'valeur invalide');
            return null;
        }
        return $v;
    }

    public function arr(string $f, array $o = []): array
    {
        $v = $this->data[$f] ?? null;
        if ($v === null) {
            if (!empty($o['required'])) {
                $this->err($f, $o['requiredMessage'] ?? 'ne doit pas être vide');
            }
            return [];
        }
        if (!is_array($v)) {
            $this->err($f, 'doit être une liste');
            return [];
        }
        if (!empty($o['required']) && count($v) === 0) {
            $this->err($f, $o['requiredMessage'] ?? 'ne doit pas être vide');
        }
        return array_values($v);
    }

    /** Valide un sous-objet (ligne d'une liste) : $fn reçoit un V préfixé. */
    public function each(string $f, array $items, callable $fn): array
    {
        $out = [];
        foreach ($items as $idx => $item) {
            $sub = new V(is_array($item) ? $item : [], $this->prefix . $f . '[' . $idx . '].');
            $out[] = $fn($sub);
            $this->errors = array_merge($this->errors, $sub->errors);
        }
        return $out;
    }

    public function check(): void
    {
        if ($this->errors) {
            throw new ApiException(400, 'VALIDATION_ERROR', 'Données invalides', $this->errors);
        }
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Montant en lettres (français)
// ---------------------------------------------------------------------------------------------------------------------

final class AmountInWords
{
    private const UNITS = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf',
        'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize'];
    private const TENS = ['', 'dix', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];

    public static function toWords($amount): string
    {
        $value = money($amount);
        $negative = $value < 0;
        $value = abs($value);
        $cents100 = (int) round($value * 100);
        $integer = intdiv($cents100, 100);
        $cents = $cents100 % 100;
        $s = ($negative ? 'moins ' : '') . self::number($integer) . ' ' . ($integer > 1 ? 'dirhams' : 'dirham');
        if ($cents > 0) {
            $s .= ' et ' . self::number($cents) . ' ' . ($cents > 1 ? 'centimes' : 'centime');
        }
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    public static function number(int $n): string
    {
        if ($n === 0) {
            return self::UNITS[0];
        }
        $parts = [];
        $milliards = intdiv($n, 1000000000);
        $millions = intdiv($n, 1000000) % 1000;
        $milliers = intdiv($n, 1000) % 1000;
        $reste = $n % 1000;
        if ($milliards > 0) {
            $parts[] = self::below1000($milliards, true) . ' milliard' . ($milliards > 1 ? 's' : '');
        }
        if ($millions > 0) {
            $parts[] = self::below1000($millions, true) . ' million' . ($millions > 1 ? 's' : '');
        }
        if ($milliers > 0) {
            $parts[] = $milliers === 1 ? 'mille' : self::below1000($milliers, false) . ' mille';
        }
        if ($reste > 0) {
            $parts[] = self::below1000($reste, true);
        }
        return implode(' ', $parts);
    }

    private static function below1000(int $n, bool $plural): string
    {
        $h = intdiv($n, 100);
        $rest = $n % 100;
        $s = '';
        if ($h > 0) {
            if ($h > 1) {
                $s .= self::UNITS[$h] . ' ';
            }
            $s .= 'cent';
            if ($h > 1 && $rest === 0 && $plural) {
                $s .= 's';
            }
        }
        if ($rest > 0) {
            if ($s !== '') {
                $s .= ' ';
            }
            $s .= self::below100($rest, $plural);
        }
        return $s;
    }

    private static function below100(int $n, bool $plural): string
    {
        if ($n <= 16) {
            return self::UNITS[$n];
        }
        if ($n < 20) {
            return 'dix-' . self::UNITS[$n - 10];
        }
        $tens = intdiv($n, 10);
        $unit = $n % 10;
        if ($tens === 7 || $tens === 9) {
            if ($tens === 7 && $unit === 1) {
                return 'soixante et onze';
            }
            return self::TENS[$tens] . '-' . self::below100(10 + $unit, $plural);
        }
        if ($tens === 8) {
            if ($unit === 0) {
                return $plural ? 'quatre-vingts' : 'quatre-vingt';
            }
            return 'quatre-vingt-' . self::UNITS[$unit];
        }
        if ($unit === 0) {
            return self::TENS[$tens];
        }
        if ($unit === 1) {
            return self::TENS[$tens] . ' et un';
        }
        return self::TENS[$tens] . '-' . self::UNITS[$unit];
    }
}
