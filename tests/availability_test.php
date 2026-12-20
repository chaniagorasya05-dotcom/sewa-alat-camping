<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec(
    "CREATE TABLE equipment (
        id INTEGER PRIMARY KEY,
        name TEXT NOT NULL,
        type TEXT NOT NULL,
        stock INTEGER NOT NULL,
        capacity TEXT NULL
    );
    CREATE TABLE rentals (
        id INTEGER PRIMARY KEY,
        start_date TEXT NOT NULL,
        due_date TEXT NOT NULL,
        status TEXT NOT NULL
    );
    CREATE TABLE rental_items (
        rental_id INTEGER NOT NULL,
        equipment_id INTEGER NOT NULL,
        quantity INTEGER NOT NULL
    );"
);

$equipmentInsert = $pdo->prepare(
    'INSERT INTO equipment (id, name, type, stock, capacity) VALUES (?, ?, ?, ?, ?)'
);
$equipmentInsert->execute([1, 'TEST Barang Berselang', 'TEST', 5, '5 unit']);
$equipmentInsert->execute([2, 'TEST Barang Diambil', 'TEST', 3, null]);
$equipmentInsert->execute([3, 'TEST Barang Status Selesai', 'TEST', 2, null]);
$equipmentInsert->execute([4, 'TEST Barang Bertumpang Tindih', 'TEST', 5, null]);

$rentalInsert = $pdo->prepare(
    'INSERT INTO rentals (id, start_date, due_date, status) VALUES (?, ?, ?, ?)'
);
$itemInsert = $pdo->prepare(
    'INSERT INTO rental_items (rental_id, equipment_id, quantity) VALUES (?, ?, ?)'
);

$rentalInsert->execute([1, '2027-01-10', '2027-01-11', 'ordered']);
$itemInsert->execute([1, 1, 2]);
$rentalInsert->execute([2, '2027-01-13', '2027-01-14', 'ordered']);
$itemInsert->execute([2, 1, 2]);
$rentalInsert->execute([3, '2027-01-10', '2027-01-12', 'ordered']);
$itemInsert->execute([3, 4, 2]);
$rentalInsert->execute([4, '2027-01-12', '2027-01-14', 'ordered']);
$itemInsert->execute([4, 4, 3]);

$rentalInsert->execute([5, '2027-01-01', '2027-01-02', 'taken']);
$itemInsert->execute([5, 2, 2]);

$rentalInsert->execute([6, '2027-01-10', '2027-01-14', 'cancelled']);
$itemInsert->execute([6, 3, 2]);
$rentalInsert->execute([7, '2027-01-10', '2027-01-14', 'returned']);
$itemInsert->execute([7, 3, 2]);

$rows = availability($pdo, '2027-01-10', '2027-01-14');
$byId = [];
foreach ($rows as $row) {
    $byId[$row['id']] = $row;
}

$checks = [
    'separate reservations do not get added as simultaneous stock use' =>
        $byId[1]['reserved'] === 2 && $byId[1]['available'] === 3,
    'reservations sharing an inclusive date are counted together' =>
        $byId[4]['reserved'] === 5 && $byId[4]['available'] === 0,
    'taken items remain reserved after their planned due date' =>
        $byId[2]['reserved'] === 2 && $byId[2]['available'] === 1,
    'cancelled and returned rentals no longer reserve stock' =>
        $byId[3]['reserved'] === 0 && $byId[3]['available'] === 2,
];

$missingDateRejected = false;
try {
    rental_period(null, '2027-01-14');
} catch (ApiException $exception) {
    $missingDateRejected = $exception->httpStatus === 422;
}
$checks['missing rental date returns a validation error'] = $missingDateRejected;

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? 'PASS: ' : 'FAIL: ') . $description . PHP_EOL;
    if (!$passed) {
        $failed = true;
    }
}

if ($failed) {
    exit(1);
}
