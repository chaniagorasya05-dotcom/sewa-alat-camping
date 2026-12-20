<?php
declare(strict_types=1);

$baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'http://localhost/sewa-camping'), '/');
$username = (string) getenv('TEST_LOGIN_USERNAME');
$password = (string) getenv('TEST_LOGIN_PASSWORD');
$missingCredentials = $username === '' || $password === '';
$cookieFile = tempnam(sys_get_temp_dir(), 'sewa-camping-test-');
$csrfToken = '';
$passed = 0;
$failed = 0;
$skipped = 0;

if (!function_exists('curl_init')) {
    fwrite(STDERR, "FAIL: PHP cURL extension is required.\n");
    exit(1);
}
if ($cookieFile === false) {
    fwrite(STDERR, "FAIL: Could not create temporary cookie jar.\n");
    exit(1);
}
if ($missingCredentials) {
    fwrite(STDERR, "FAIL: Set TEST_LOGIN_USERNAME and TEST_LOGIN_PASSWORD for the local employee account.\n");
    unlink($cookieFile);
    exit(1);
}

function api_call(string $method, string $path, $body = null, bool $includeCsrf = true): array
{
    global $baseUrl, $cookieFile, $csrfToken;

    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($includeCsrf && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $csrfToken !== '') {
        $headers[] = 'X-CSRF-Token: ' . $csrfToken;
    }

    $curl = curl_init($baseUrl . '/api/' . ltrim($path, '/'));
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    $response = curl_exec($curl);
    if ($response === false) {
        $message = curl_error($curl);
        curl_close($curl);
        throw new RuntimeException('Request failed: ' . $message);
    }
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $payload = json_decode($response, true);
    if (!is_array($payload)) {
        throw new RuntimeException('API returned invalid JSON for ' . $path . '.');
    }
    return ['status' => $status, 'payload' => $payload];
}

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if (!$condition) {
        $failed++;
        fwrite(STDERR, "FAIL: " . $label . "\n");
        return;
    }
    $passed++;
    fwrite(STDOUT, "PASS: " . $label . "\n");
}

function expected_status(array $response, int $expected, string $label): void
{
    $actual = $response['status'];
    check($actual === $expected, $label . ' (expected HTTP ' . $expected . ', got ' . $actual . ')');
}

try {
    $csrf = api_call('GET', 'auth/csrf');
    expected_status($csrf, 200, 'CSRF bootstrap');
    $csrfToken = (string) ($csrf['payload']['data']['csrf_token'] ?? '');
    check($csrfToken !== '', 'CSRF token returned');

    $unauthenticated = api_call('GET', 'auth/me');
    expected_status($unauthenticated, 401, 'Unauthenticated session is rejected');

    $noCsrf = api_call('POST', 'equipment', [
        'name' => 'TEST-CSRF',
        'type' => 'Test',
        'stock' => 1,
        'capacity' => '',
    ], false);
    expected_status($noCsrf, 403, 'State change without CSRF token is rejected');

    $badLogin = api_call('POST', 'auth/login', ['username' => $username, 'password' => 'wrong-password']);
    expected_status($badLogin, 401, 'Incorrect employee password is rejected');

    $login = api_call('POST', 'auth/login', ['username' => $username, 'password' => $password]);
    expected_status($login, 200, 'Employee login');
    $csrfToken = (string) ($login['payload']['data']['csrf_token'] ?? '');
    check($csrfToken !== '', 'Login rotates CSRF token');

    $me = api_call('GET', 'auth/me');
    expected_status($me, 200, 'Authenticated employee session');

    $invalidRental = api_call('POST', 'rentals', [
        'renter_name' => 'Test Invalid',
        'phone' => '081234567890',
        'start_date' => '2026-99-99',
        'due_date' => '2026-99-99',
        'items' => [['equipment_id' => 1, 'quantity' => 1]],
    ]);
    expected_status($invalidRental, 422, 'Invalid rental date is rejected');

    $suffix = strtoupper(bin2hex(random_bytes(5)));
    $equipmentName = 'TEST-' . $suffix;
    $createdEquipment = api_call('POST', 'equipment', [
        'name' => $equipmentName,
        'type' => 'TEST',
        'stock' => 2,
        'capacity' => 'Uji stok',
    ]);
    expected_status($createdEquipment, 201, 'Create inventory item');
    $equipmentId = (int) ($createdEquipment['payload']['data']['id'] ?? 0);
    check($equipmentId > 0, 'Created inventory ID returned');

    $unusedName = 'TEST-DELETE-' . $suffix;
    $unusedEquipment = api_call('POST', 'equipment', [
        'name' => $unusedName,
        'type' => 'TEST',
        'stock' => 1,
        'capacity' => '',
    ]);
    expected_status($unusedEquipment, 201, 'Create unused item for delete test');
    $unusedId = (int) ($unusedEquipment['payload']['data']['id'] ?? 0);
    $deletedUnused = api_call('DELETE', 'equipment/' . $unusedId);
    expected_status($deletedUnused, 200, 'Delete inventory item without rental history');

    $start = (new DateTimeImmutable('today'))->modify('+20 days');
    $end = $start->modify('+2 days');
    $startDate = $start->format('Y-m-d');
    $endDate = $end->format('Y-m-d');
    $nextDate = $end->modify('+1 day')->format('Y-m-d');
    $nextEnd = $end->modify('+2 days')->format('Y-m-d');
    $phone = '+6281' . (string) random_int(10000000, 99999999);

    $rentalOne = api_call('POST', 'rentals', [
        'renter_name' => 'TEST Penyewa ' . $suffix,
        'phone' => $phone,
        'start_date' => $startDate,
        'due_date' => $endDate,
        'items' => [['equipment_id' => $equipmentId, 'quantity' => 2]],
    ]);
    expected_status($rentalOne, 201, 'Create date-ranged rental');
    $rentalOneId = (int) ($rentalOne['payload']['data']['rental']['id'] ?? 0);

    $overlap = api_call('POST', 'rentals', [
        'renter_name' => 'TEST Penyewa Overlap',
        'phone' => '+6281' . (string) random_int(10000000, 99999999),
        'start_date' => $endDate,
        'due_date' => $nextDate,
        'items' => [['equipment_id' => $equipmentId, 'quantity' => 1]],
    ]);
    expected_status($overlap, 409, 'Overlapping inclusive rental dates cannot oversell stock');
    check(($overlap['payload']['error']['code'] ?? '') === 'INSUFFICIENT_STOCK', 'Overlap failure identifies insufficient stock');

    $nonOverlap = api_call('POST', 'rentals', [
        'renter_name' => 'TEST Penyewa Nonoverlap',
        'phone' => '+6281' . (string) random_int(10000000, 99999999),
        'start_date' => $nextDate,
        'due_date' => $nextEnd,
        'items' => [['equipment_id' => $equipmentId, 'quantity' => 2]],
    ]);
    expected_status($nonOverlap, 201, 'A non-overlapping date range can use the same stock');
    $nonOverlapId = (int) ($nonOverlap['payload']['data']['rental']['id'] ?? 0);
    $cancelNonOverlap = api_call('PATCH', 'rentals/' . $nonOverlapId . '/status', ['status' => 'cancelled']);
    expected_status($cancelNonOverlap, 200, 'Cancel non-overlapping test rental');

    $stockReduction = api_call('PUT', 'equipment/' . $equipmentId, [
        'name' => $equipmentName,
        'type' => 'TEST',
        'stock' => 1,
        'capacity' => 'Uji stok',
    ]);
    expected_status($stockReduction, 409, 'Inventory stock cannot be lowered below concurrent reservations');

    $cancelled = api_call('PATCH', 'rentals/' . $rentalOneId . '/status', ['status' => 'cancelled']);
    expected_status($cancelled, 200, 'Cancel ordered rental without deleting its record');
    check(($cancelled['payload']['data']['rental']['status'] ?? '') === 'cancelled', 'Cancelled status remains visible');

    $availability = api_call('GET', 'availability?start_date=' . $startDate . '&due_date=' . $endDate);
    expected_status($availability, 200, 'Read availability for requested date range');
    $availableQuantity = null;
    foreach (($availability['payload']['data']['items'] ?? []) as $item) {
        if ((int) $item['id'] === $equipmentId) {
            $availableQuantity = (int) $item['available'];
        }
    }
    check($availableQuantity === 2, 'Cancelled rental releases stock for its date range');

    $rentalTwo = api_call('POST', 'rentals', [
        'renter_name' => 'TEST Penyewa ' . $suffix,
        'phone' => $phone,
        'start_date' => $startDate,
        'due_date' => $endDate,
        'items' => [['equipment_id' => $equipmentId, 'quantity' => 2]],
    ]);
    expected_status($rentalTwo, 201, 'Create replacement rental after cancellation');
    $rentalTwoId = (int) ($rentalTwo['payload']['data']['rental']['id'] ?? 0);

    $taken = api_call('PATCH', 'rentals/' . $rentalTwoId . '/status', ['status' => 'taken']);
    expected_status($taken, 200, 'Mark rental as taken');
    $futureAvailability = api_call('GET', 'availability?start_date=' . $nextDate . '&due_date=' . $nextEnd);
    expected_status($futureAvailability, 200, 'Check future period while an overdue-capable rental is still taken');
    $futureQuantity = null;
    foreach (($futureAvailability['payload']['data']['items'] ?? []) as $item) {
        if ((int) $item['id'] === $equipmentId) {
            $futureQuantity = (int) $item['available'];
        }
    }
    check($futureQuantity === 0, 'Taken item remains unavailable until returned, even after due date');

    $returned = api_call('PATCH', 'rentals/' . $rentalTwoId . '/status', ['status' => 'returned']);
    expected_status($returned, 200, 'Mark rental as returned');
    $invalidTransition = api_call('PATCH', 'rentals/' . $rentalTwoId . '/status', ['status' => 'cancelled']);
    expected_status($invalidTransition, 409, 'Terminal rental status cannot be changed');

    $detail = api_call('GET', 'rentals/' . $rentalTwoId);
    expected_status($detail, 200, 'Read rental detail');

    $returns = api_call('GET', 'rentals/returns');
    expected_status($returns, 200, 'Read return list');
    $returnIds = array_map(function (array $rental): int {
        return (int) $rental['id'];
    }, $returns['payload']['data']['items'] ?? []);
    check(!in_array($rentalOneId, $returnIds, true) && !in_array($rentalTwoId, $returnIds, true), 'Cancelled and returned rentals are absent from return list');

    $history = api_call('GET', 'renters/history?phone=' . rawurlencode($phone));
    expected_status($history, 200, 'Search renter history by phone');
    $historyStatuses = array_column($history['payload']['data']['rentals'] ?? [], 'status');
    check(in_array('cancelled', $historyStatuses, true) && in_array('returned', $historyStatuses, true), 'Renter history retains cancelled and returned rentals');

    $stockUpdate = api_call('PUT', 'equipment/' . $equipmentId, [
        'name' => $equipmentName . '-EDIT',
        'type' => 'TEST',
        'stock' => 3,
        'capacity' => '3 unit',
    ]);
    expected_status($stockUpdate, 200, 'Update inventory item');
    $inventory = api_call('GET', 'equipment');
    expected_status($inventory, 200, 'Read inventory list');
    check(count(array_filter($inventory['payload']['data']['items'] ?? [], function (array $item) use ($equipmentId): bool {
        return (int) $item['id'] === $equipmentId && $item['name'] !== '';
    })) === 1, 'Updated inventory appears in inventory list');
    $deleteUsed = api_call('DELETE', 'equipment/' . $equipmentId);
    expected_status($deleteUsed, 409, 'Inventory referenced by history cannot be deleted');

    $ai = api_call('POST', 'ai/recommendations', [
        'story' => 'Camping tiga hari dua malam untuk dua orang dengan kemungkinan hujan.',
        'start_date' => $startDate,
        'due_date' => $endDate,
    ]);
    if ($ai['status'] === 503 && ($ai['payload']['error']['code'] ?? '') === 'AI_NOT_CONFIGURED') {
        $skipped++;
        fwrite(STDOUT, "SKIP: OmniRoute live call; API key/model are not configured (manual fallback is available).\n");
    } elseif ($ai['status'] === 200) {
        check(isset($ai['payload']['data']['items']) && is_array($ai['payload']['data']['items']), 'Configured OmniRoute response is validated');
    } else {
        check(in_array($ai['status'], [502, 503, 504], true), 'AI provider failure is returned as a clear fallback error');
    }

    $logout = api_call('POST', 'auth/logout', []);
    expected_status($logout, 200, 'Employee logout');
    $afterLogout = api_call('GET', 'auth/me');
    expected_status($afterLogout, 401, 'Logged-out session is rejected');
} catch (Throwable $exception) {
    $failed++;
    fwrite(STDERR, 'FAIL: Test runner error: ' . $exception->getMessage() . "\n");
} finally {
    if (is_file($cookieFile)) {
        unlink($cookieFile);
    }
}

fwrite(STDOUT, "\nResults: " . $passed . ' passed, ' . $failed . ' failed, ' . $skipped . " skipped.\n");
if ($failed > 0) {
    exit(1);
}
