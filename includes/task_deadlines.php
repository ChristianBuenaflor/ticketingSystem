<?php

function getTaskDeadlineStatus(string $deadline, ?int &$hoursRemaining = null): string
{
    $hoursRemaining = null;
    $deadline = trim($deadline);
    if ($deadline === '') {
        return '';
    }

    $timezone = new DateTimeZone('Asia/Manila');
    $dueDate = null;
    $dateOnlyFormats = ['!m/d/Y', '!Y-m-d', '!F j, Y', '!M j, Y'];
    foreach (array_merge(
        ['!m/d/Y h:i a', '!Y-m-d H:i:s', '!Y-m-d H:i'],
        $dateOnlyFormats
    ) as $format) {
        $parsedDate = DateTimeImmutable::createFromFormat($format, $deadline, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsedDate !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            $dueDate = in_array($format, $dateOnlyFormats, true)
                ? $parsedDate->setTime(23, 59, 59)
                : $parsedDate;
            break;
        }
    }

    if ($dueDate === null) {
        return '';
    }

    $secondsUntilDue = $dueDate->getTimestamp() - (new DateTimeImmutable('now', $timezone))->getTimestamp();
    if ($secondsUntilDue <= 0) {
        return 'overdue';
    }

    if ($secondsUntilDue <= 86400) {
        $hoursRemaining = (int) ceil($secondsUntilDue / 3600);
        return 'due-soon';
    }

    return '';
}
