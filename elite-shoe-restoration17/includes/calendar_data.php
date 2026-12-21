<?php
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json');

$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';

if (!$start || !$end) {
    echo json_encode([]);
    exit;
}

$conn = db();

// Count bookings per date
$bookings = fetch_all(
    "SELECT appointment_date, COUNT(*) as cnt FROM shoe_bookings WHERE appointment_date BETWEEN ? AND ? GROUP BY appointment_date",
    'ss', [$start, $end]
);
$counts = [];
foreach ($bookings as $b) {
    $counts[$b['appointment_date']] = (int)$b['cnt'];
}

// Fetch calendar overrides
$calendar = fetch_all("SELECT * FROM shop_calendar WHERE date BETWEEN ? AND ?", 'ss', [$start, $end]);
$calMap = [];
foreach ($calendar as $c) {
    $calMap[$c['date']] = $c;
}

// Build status for each day in range
$result = [];
$startTs = strtotime($start);
$endTs = strtotime($end);
for ($ts = $startTs; $ts <= $endTs; $ts += 86400) {
    $ds = date('Y-m-d', $ts);
    $cal = $calMap[$ds] ?? null;
    $maxBookings = $cal ? (int)$cal['max_bookings'] : DEFAULT_MAX_DAILY_BOOKINGS;
    $isClosed = $cal ? (bool)$cal['is_closed'] : false;
    $count = $counts[$ds] ?? 0;

    $result[$ds] = [
        'closed' => $isClosed,
        'full' => $count >= $maxBookings,
        'count' => $count,
        'maxBookings' => $maxBookings,
        'note' => $cal ? $cal['note'] : null
    ];
}

echo json_encode($result);
