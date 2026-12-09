<?php

require_once __DIR__ . '/../includes/task_deadlines.php';

$timezone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $timezone);
$today = $now->setTime(0, 0);
$cases = [
    [$today->modify('-1 day')->format('m/d/Y'), 'overdue'],
    [$today->format('m/d/Y'), 'due-soon'],
    [$today->modify('+1 day')->format('m/d/Y'), ''],
    [$now->modify('+23 hours')->format('m/d/Y h:i a'), 'due-soon'],
    [$now->modify('+25 hours')->format('m/d/Y h:i a'), ''],
    [$now->modify('-1 hour')->format('Y-m-d H:i:s'), 'overdue'],
    [$today->format('F j, Y'), 'due-soon'],
    [$today->modify('+2 days')->format('Y-m-d'), ''],
    ['', ''],
    ['not a date', ''],
];

foreach ($cases as [$deadline, $expected]) {
    $actual = getTaskDeadlineStatus($deadline);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: unexpected deadline status for \"$deadline\"\n");
        exit(1);
    }
}

$deadline = $now->modify('+5 hours 15 minutes')->format('m/d/Y h:i a');
$hoursRemaining = null;
getTaskDeadlineStatus($deadline, $hoursRemaining);
if ($hoursRemaining !== 6) {
    fwrite(STDERR, "FAIL: expected 6 hours remaining, got " . var_export($hoursRemaining, true) . "\n");
    exit(1);
}

echo "PASS: task deadline status\n";
