<?php

require_once __DIR__ . '/../includes/role_permissions.php';

$cases = [
    ['clerk', 'In progress', 'For Checking', true],
    ['clerk', 'For Checking', 'For Checking', true],
    ['clerk', 'For Checking', 'Completed', false],
    ['clerk', 'To do', 'Cancelled', false],
];

foreach ($cases as [$role, $currentStatus, $newStatus, $expected]) {
    $actual = canMoveTaskStatus($role, $currentStatus, $newStatus);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: $role cannot make expected transition $currentStatus -> $newStatus\n");
        exit(1);
    }
}

echo "PASS: task status transitions\n";

$creationCases = [
    ['admin', true],
    ['director', true],
    ['clerk', true],
    ['head', false],
    ['technician', true],
    ['unknown', false],
];

foreach ($creationCases as [$role, $expected]) {
    if (canCreateTask($role) !== $expected) {
        fwrite(STDERR, "FAIL: unexpected task creation permission for $role\n");
        exit(1);
    }
}

echo "PASS: task creation permissions\n";
