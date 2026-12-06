<?php
/**
 * Osnovni alati: pristup bazi, greške, vreme i adrese aplikacije.
 */

namespace CrmPlatforma;

defined('ABSPATH') || exit;

/** Greška čija je poruka namenjena korisniku. Sve ostale greške su interne. */
class AppError extends \Exception
{
    /** @param array<string,mixed> $details */
    public function __construct(public string $kind, string $message, public array $details = [])
    {
        parent::__construct($message);
    }
}

function forbidden(string $message = 'Nemate dozvolu za ovu radnju.'): AppError
{
    return new AppError('forbidden', $message);
}

function not_found(string $message = 'Traženi zapis ne postoji.'): AppError
{
    return new AppError('not_found', $message);
}

/** @param array<string,string> $fields Poruke po poljima formulara. */
function invalid(string $message, array $fields = []): AppError
{
    return new AppError('invalid', $message, ['fields' => $fields]);
}

/** @param array<string,mixed> $details */
function conflict(string $message, array $details = []): AppError
{
    return new AppError('conflict', $message, $details);
}

/** Greška baze sa MySQL kodom (npr. 1062 za narušenu jedinstvenost). */
class DbError extends \RuntimeException
{
}

function wpdb(): \wpdb
{
    global $wpdb;
    return $wpdb;
}

/** Puno ime tabele plugina, npr. wp_crm_clients. */
function table(string $name): string
{
    return wpdb()->prefix . 'crm_' . $name;
}

/**
 * Upit sa parametrima `?`. Vrednosti se bezbedno escape-uju; null postaje NULL,
 * a niz se razvija u listu za IN (...). U samom SQL tekstu ne pišite `?`.
 *
 * @param array<int,mixed> $params
 */
function sql(string $query, array $params = []): string
{
    $dbh = wpdb()->dbh;
    $index = 0;
    $quote = static function ($value) use ($dbh): string {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        return "'" . mysqli_real_escape_string($dbh, (string) $value) . "'";
    };
    $result = preg_replace_callback('/\?/', static function () use (&$index, $params, $quote): string {
        if (!array_key_exists($index, $params)) {
            throw new \LogicException('SQL: nedostaje parametar ' . ($index + 1) . '.');
        }
        $value = $params[$index++];
        if (is_array($value)) {
            return $value ? implode(', ', array_map($quote, $value)) : 'NULL';
        }
        return $quote($value);
    }, $query);
    if ($index !== count($params)) {
        throw new \LogicException('SQL: višak parametara.');
    }
    return $result;
}

function check_db(): void
{
    $db = wpdb();
    if ($db->last_error !== '') {
        $errno = $db->dbh instanceof \mysqli ? mysqli_errno($db->dbh) : 0;
        throw new DbError($db->last_error, $errno);
    }
}

/** @return array<int,array<string,mixed>> */
function rows(string $query, array $params = []): array
{
    $result = wpdb()->get_results(sql($query, $params), ARRAY_A);
    check_db();
    return $result ?: [];
}

/** @return array<string,mixed>|null */
function row(string $query, array $params = []): ?array
{
    $result = wpdb()->get_row(sql($query, $params), ARRAY_A);
    check_db();
    return $result ?: null;
}

function val(string $query, array $params = []): mixed
{
    $result = wpdb()->get_var(sql($query, $params));
    check_db();
    return $result;
}

/** Izmena; vraća broj obuhvaćenih redova. */
function exec_sql(string $query, array $params = []): int
{
    $result = wpdb()->query(sql($query, $params));
    check_db();
    return (int) $result;
}

/** @param array<string,mixed> $data */
function insert(string $table, array $data): int
{
    $columns = implode(', ', array_map(static fn($c) => "`$c`", array_keys($data)));
    $marks = implode(', ', array_fill(0, count($data), '?'));
    exec_sql("INSERT INTO " . table($table) . " ($columns) VALUES ($marks)", array_values($data));
    return (int) wpdb()->insert_id;
}

/** Transakcija; ugnežđeni poziv koristi tačku vraćanja (savepoint). */
function tx(callable $fn): mixed
{
    static $depth = 0;
    $savepoint = 'crm_sp' . $depth;
    exec_sql($depth === 0 ? 'START TRANSACTION' : "SAVEPOINT $savepoint");
    $depth++;
    try {
        $result = $fn();
        $depth--;
        exec_sql($depth === 0 ? 'COMMIT' : "RELEASE SAVEPOINT $savepoint");
        return $result;
    } catch (\Throwable $e) {
        $depth--;
        wpdb()->query($depth === 0 ? 'ROLLBACK' : "ROLLBACK TO SAVEPOINT $savepoint");
        throw $e;
    }
}

function is_duplicate_key(\Throwable $e): bool
{
    return $e instanceof DbError && $e->getCode() === 1062;
}

function is_fk_error(\Throwable $e): bool
{
    return $e instanceof DbError && in_array($e->getCode(), [1216, 1452], true);
}

/** Trenutno vreme u vremenskoj zoni sajta (format baze). */
function now(): string
{
    return current_time('mysql');
}

/** Adresa unutar aplikacije, npr. url('klijenti', ['q' => 'x']). */
function url(string $path = '', array $query = []): string
{
    $path = trim($path, '/');
    $query = array_filter($query, static fn($v) => $v !== '' && $v !== null);
    // Bez „lepih“ adresa (Podešavanja → Stalne veze → Obično) koristi se parametar.
    if (get_option('permalink_structure') === '') {
        // http_build_query kodira vrednosti, pa npr. adresa u parametru „next“ ne menja crm_route.
        return home_url('/') . '?' . http_build_query(array_merge(['crm_app' => 1, 'crm_route' => $path], $query));
    }
    $base = home_url('/' . app_slug() . ($path !== '' ? '/' . $path : '') . '/');
    return $query ? $base . '?' . http_build_query($query) : $base;
}

/** Putanja aplikacije na sajtu; podrazumevano /crm. */
function app_slug(): string
{
    return trim((string) apply_filters('crm_platforma_slug', 'crm'), '/');
}

/** Ulaz iz zahteva, bez magičnih navodnika koje WordPress dodaje. */
function req(string $key, mixed $default = ''): mixed
{
    $source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
    if (!isset($source[$key])) {
        return $default;
    }
    $value = wp_unslash($source[$key]);
    return is_string($value) ? trim($value) : $value;
}

function query_arg(string $key): string
{
    $value = isset($_GET[$key]) ? wp_unslash($_GET[$key]) : '';
    return is_string($value) ? trim($value) : '';
}

function positive_int(mixed $value): ?int
{
    return is_numeric($value) && (int) $value > 0 && (string) (int) $value === ltrim((string) $value, '0') ? (int) $value : null;
}
