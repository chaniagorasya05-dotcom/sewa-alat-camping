<?php
declare(strict_types=1);

function load_environment(string $file): void
{
    $values = [];
    if (is_file($file)) {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }

            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key === '') {
                continue;
            }
            if (strlen($value) >= 2 && (
                ($value[0] === '"' && substr($value, -1) === '"')
                || ($value[0] === "'" && substr($value, -1) === "'")
            )) {
                $value = substr($value, 1, -1);
            }
            $values[$key] = $value;
        }
    }

    $GLOBALS['app_environment'] = $values;
}

function app_config(string $key, string $default = ''): string
{
    $processValue = getenv($key);
    if ($processValue !== false) {
        return (string) $processValue;
    }

    $environment = isset($GLOBALS['app_environment']) ? $GLOBALS['app_environment'] : [];
    if (isset($environment[$key])) {
        return (string) $environment[$key];
    }

    $defaults = isset($GLOBALS['app_defaults']) ? $GLOBALS['app_defaults'] : [];
    return isset($defaults[$key]) ? (string) $defaults[$key] : $default;
}

$GLOBALS['app_defaults'] = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
load_environment(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
date_default_timezone_set(app_config('APP_TIMEZONE'));

ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
session_name('sewa_camping_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Strict',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

final class ApiException extends RuntimeException
{
    public $httpStatus;
    public $apiCode;
    public $details;

    public function __construct(int $httpStatus, string $apiCode, string $message, $details = null)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->apiCode = $apiCode;
        $this->details = $details;
    }
}

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = app_config('DB_HOST', '127.0.0.1');
    $port = app_config('DB_PORT', '3306');
    $name = app_config('DB_NAME', 'sewa_camping');
    $user = app_config('DB_USER', 'root');
    $password = app_config('DB_PASS');
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';

    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function api_error(int $status, string $code, string $message, $details = null): void
{
    throw new ApiException($status, $code, $message, $details);
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function success_response($data, int $status = 200): void
{
    json_response(['success' => true, 'data' => $data], $status);
}

function request_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 65536) {
        api_error(413, 'REQUEST_TOO_LARGE', 'Ukuran request terlalu besar.');
    }
    $decoded = json_decode($raw);
    if (!is_object($decoded)) {
        api_error(400, 'INVALID_JSON', 'Body request harus berupa objek JSON yang valid.');
    }
    return get_object_vars($decoded);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $provided = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string) $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    $expected = isset($_SESSION['csrf_token']) ? (string) $_SESSION['csrf_token'] : '';
    if ($provided === '' || $expected === '' || !hash_equals($expected, $provided)) {
        api_error(403, 'CSRF_INVALID', 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba kembali.');
    }
}

function require_employee(): array
{
    if (empty($_SESSION['employee']) || !is_array($_SESSION['employee'])) {
        api_error(401, 'AUTH_REQUIRED', 'Silakan login sebagai pegawai.');
    }
    return $_SESSION['employee'];
}

function required_string(array $input, string $key, string $label, int $maxLength): string
{
    $value = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
    if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
        api_error(422, 'VALIDATION_ERROR', $label . ' wajib diisi dan maksimal ' . $maxLength . ' karakter.');
    }
    return $value;
}

function valid_date_value($value, string $label): string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        api_error(422, 'VALIDATION_ERROR', $label . ' harus berformat YYYY-MM-DD.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
        api_error(422, 'VALIDATION_ERROR', $label . ' bukan tanggal yang valid.');
    }
    return $value;
}

function rental_period($startDate, $dueDate): array
{
    $startDate = valid_date_value($startDate, 'Tanggal sewa');
    $dueDate = valid_date_value($dueDate, 'Tanggal pengembalian');
    if ($startDate < date('Y-m-d')) {
        api_error(422, 'VALIDATION_ERROR', 'Tanggal sewa tidak boleh sebelum hari ini.');
    }
    if ($dueDate < $startDate) {
        api_error(422, 'VALIDATION_ERROR', 'Tanggal pengembalian tidak boleh sebelum tanggal sewa.');
    }
    return [$startDate, $dueDate];
}

function normalize_phone($value): string
{
    if (!is_string($value)) {
        api_error(422, 'VALIDATION_ERROR', 'Nomor telepon tidak valid.');
    }
    $phone = preg_replace('/[\s().-]/', '', trim($value));
    if (!is_string($phone) || !preg_match('/^\+?[0-9]{8,15}$/', $phone)) {
        api_error(422, 'VALIDATION_ERROR', 'Nomor telepon harus berisi 8 sampai 15 digit, boleh diawali tanda +.');
    }
    return $phone;
}

function positive_integer($value, string $label, int $maximum = 1000000): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || $number < 1 || $number > $maximum) {
        api_error(422, 'VALIDATION_ERROR', $label . ' harus berupa bilangan bulat positif.');
    }
    return (int) $number;
}

function equipment_input(array $input): array
{
    $name = required_string($input, 'name', 'Nama peralatan', 120);
    $type = required_string($input, 'type', 'Jenis peralatan', 80);
    if (!array_key_exists('stock', $input) || filter_var($input['stock'], FILTER_VALIDATE_INT) === false
        || (int) $input['stock'] < 0 || (int) $input['stock'] > 1000000) {
        api_error(422, 'VALIDATION_ERROR', 'Stok harus berupa bilangan bulat dari 0 sampai 1.000.000.');
    }
    $capacity = isset($input['capacity']) && is_string($input['capacity']) ? trim($input['capacity']) : '';
    if (mb_strlen($capacity, 'UTF-8') > 100) {
        api_error(422, 'VALIDATION_ERROR', 'Kapasitas maksimal 100 karakter.');
    }
    return [$name, $type, (int) $input['stock'], $capacity !== '' ? $capacity : null];
}

function rental_items_input($value): array
{
    if (!is_array($value) || count($value) < 1 || count($value) > 30) {
        api_error(422, 'VALIDATION_ERROR', 'Pilih antara 1 sampai 30 jenis peralatan.');
    }

    $items = [];
    foreach ($value as $item) {
        if (!is_object($item) && !is_array($item)) {
            api_error(422, 'VALIDATION_ERROR', 'Format daftar peralatan tidak valid.');
        }
        $item = (array) $item;
        $id = positive_integer(isset($item['equipment_id']) ? $item['equipment_id'] : null, 'ID peralatan');
        $quantity = positive_integer(isset($item['quantity']) ? $item['quantity'] : null, 'Jumlah sewa', 1000000);
        if (isset($items[$id])) {
            api_error(422, 'VALIDATION_ERROR', 'Peralatan yang sama tidak boleh dicantumkan lebih dari sekali.');
        }
        $items[$id] = $quantity;
    }
    return $items;
}

function availability(PDO $pdo, string $startDate, string $dueDate): array
{
    $equipmentStatement = $pdo->query(
        'SELECT id, name, type, stock, capacity FROM equipment ORDER BY type, name, id'
    );
    $equipmentRows = $equipmentStatement->fetchAll();
    $reservationEvents = [];
    foreach ($equipmentRows as $row) {
        $reservationEvents[(int) $row['id']] = [];
    }

    $reservationStatement = $pdo->prepare(
        "SELECT ri.equipment_id, ri.quantity, r.start_date, r.due_date, r.status
        FROM rental_items ri
        INNER JOIN rentals r ON r.id = ri.rental_id
        WHERE r.status IN ('ordered', 'taken')
            AND r.start_date <= ?
            AND (r.due_date >= ? OR r.status = 'taken')"
    );
    $reservationStatement->execute([$dueDate, $startDate]);
    foreach ($reservationStatement->fetchAll() as $reservation) {
        $equipmentId = (int) $reservation['equipment_id'];
        if (!isset($reservationEvents[$equipmentId])) {
            continue;
        }

        $eventStart = max($startDate, $reservation['start_date']);
        $eventEnd = $reservation['status'] === 'taken'
            ? $dueDate
            : min($dueDate, $reservation['due_date']);
        if ($eventStart > $eventEnd) {
            continue;
        }

        if (!isset($reservationEvents[$equipmentId][$eventStart])) {
            $reservationEvents[$equipmentId][$eventStart] = ['starts' => 0, 'ends' => 0];
        }
        $reservationEvents[$equipmentId][$eventStart]['starts'] += (int) $reservation['quantity'];

        if (!isset($reservationEvents[$equipmentId][$eventEnd])) {
            $reservationEvents[$equipmentId][$eventEnd] = ['starts' => 0, 'ends' => 0];
        }
        $reservationEvents[$equipmentId][$eventEnd]['ends'] += (int) $reservation['quantity'];
    }

    $result = [];
    foreach ($equipmentRows as $row) {
        $stock = (int) $row['stock'];
        $events = $reservationEvents[(int) $row['id']];
        ksort($events, SORT_STRING);
        $currentReservations = 0;
        $reserved = 0;
        foreach ($events as $event) {
            $currentReservations += $event['starts'];
            $reserved = max($reserved, $currentReservations);
            $currentReservations -= $event['ends'];
        }

        $result[] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'type' => $row['type'],
            'stock' => $stock,
            'capacity' => $row['capacity'],
            'reserved' => $reserved,
            'available' => max(0, $stock - $reserved),
        ];
    }
    return $result;
}

function lock_equipment_rows(PDO $pdo, array $equipmentIds): void
{
    $ids = array_keys($equipmentIds);
    sort($ids, SORT_NUMERIC);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare('SELECT id FROM equipment WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE');
    $statement->execute($ids);
    if (count($statement->fetchAll()) !== count($ids)) {
        api_error(422, 'EQUIPMENT_NOT_FOUND', 'Satu atau beberapa peralatan tidak ditemukan.');
    }
}

function validate_availability(array $requested, array $availableItems): void
{
    $byId = [];
    foreach ($availableItems as $item) {
        $byId[(int) $item['id']] = $item;
    }

    $shortages = [];
    foreach ($requested as $id => $quantity) {
        if (!isset($byId[$id])) {
            api_error(422, 'EQUIPMENT_NOT_FOUND', 'Satu atau beberapa peralatan tidak ditemukan.');
        }
        if ($quantity > $byId[$id]['available']) {
            $shortages[] = [
                'equipment_id' => $id,
                'name' => $byId[$id]['name'],
                'requested' => $quantity,
                'available' => $byId[$id]['available'],
            ];
        }
    }
    if ($shortages) {
        api_error(409, 'INSUFFICIENT_STOCK', 'Stok tidak mencukupi pada rentang tanggal yang dipilih.', $shortages);
    }
}

function max_reserved_quantity(PDO $pdo, int $equipmentId): int
{
    $statement = $pdo->prepare(
        "SELECT r.start_date, r.due_date, r.status, ri.quantity
        FROM rental_items ri
        INNER JOIN rentals r ON r.id = ri.rental_id
        WHERE ri.equipment_id = ? AND r.status IN ('ordered', 'taken')
        ORDER BY r.start_date, r.due_date"
    );
    $statement->execute([$equipmentId]);
    $today = date('Y-m-d');
    $events = [];
    foreach ($statement->fetchAll() as $row) {
        if ($row['status'] === 'ordered' && $row['due_date'] < $today) {
            continue;
        }
        $start = $row['start_date'];
        $end = $row['status'] === 'taken'
            ? null
            : (new DateTimeImmutable($row['due_date']))->modify('+1 day')->format('Y-m-d');
        $quantity = (int) $row['quantity'];
        $events[] = ['date' => $start, 'delta' => $quantity];
        if ($end !== null) {
            $events[] = ['date' => $end, 'delta' => -$quantity];
        }
    }
    usort($events, function (array $left, array $right): int {
        if ($left['date'] !== $right['date']) {
            return strcmp($left['date'], $right['date']);
        }
        return $left['delta'] <=> $right['delta'];
    });

    $current = 0;
    $maximum = 0;
    foreach ($events as $event) {
        $current += $event['delta'];
        $maximum = max($maximum, $current);
    }
    return $maximum;
}

function rental_details(PDO $pdo, int $rentalId): ?array
{
    $statement = $pdo->prepare(
        'SELECT r.id, r.start_date, r.due_date, r.status, r.created_at, r.taken_at, r.returned_at, r.cancelled_at,
            p.full_name AS renter_name, p.phone AS renter_phone
        FROM rentals r
        INNER JOIN renters p ON p.id = r.renter_id
        WHERE r.id = ?'
    );
    $statement->execute([$rentalId]);
    $rental = $statement->fetch();
    if (!$rental) {
        return null;
    }

    $items = $pdo->prepare(
        'SELECT e.id AS equipment_id, e.name, e.type, e.capacity, ri.quantity
        FROM rental_items ri
        INNER JOIN equipment e ON e.id = ri.equipment_id
        WHERE ri.rental_id = ?
        ORDER BY e.type, e.name'
    );
    $items->execute([$rentalId]);
    $rental['id'] = (int) $rental['id'];
    $rental['items'] = array_map(function (array $item): array {
        return [
            'equipment_id' => (int) $item['equipment_id'],
            'name' => $item['name'],
            'type' => $item['type'],
            'capacity' => $item['capacity'],
            'quantity' => (int) $item['quantity'],
        ];
    }, $items->fetchAll());
    $rental['overdue'] = $rental['status'] === 'taken' && $rental['due_date'] < date('Y-m-d');
    return $rental;
}
