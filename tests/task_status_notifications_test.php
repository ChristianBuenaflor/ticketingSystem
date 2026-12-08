<?php

require_once __DIR__ . '/../includes/task_status_notifications.php';

$cases = [
    ['clerk', 'In progress', 'For Checking', true],
    ['technician', 'To do', 'For Checking', true],
    ['clerk', 'For Checking', 'For Checking', false],
    ['clerk', 'For Checking', 'Completed', false],
    ['head', 'In progress', 'For Checking', false],
    ['admin', 'To do', 'For Checking', false],
];

foreach ($cases as [$role, $previousStatus, $newStatus, $expected]) {
    $actual = shouldSendTaskForCheckingNotification($role, $previousStatus, $newStatus);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: unexpected For Checking notification for $role: $previousStatus -> $newStatus\n");
        exit(1);
    }
}

echo "PASS: For Checking notification conditions\n";
