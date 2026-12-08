<?php

function recordTaskActivity(mysqli $connection, int $taskId, int $actorId, string $description, string $dateStamp): bool
{
    $statement = $connection->prepare(
        "INSERT INTO task_comments (task_id, user_id, description, files, date_stamp) VALUES (?, ?, ?, '', ?)"
    );
    if (!$statement) {
        error_log('Unable to prepare task activity: ' . $connection->error);
        return false;
    }

    $statement->bind_param('iiss', $taskId, $actorId, $description, $dateStamp);
    $saved = $statement->execute();
    if (!$saved) {
        error_log('Unable to record task activity: ' . $statement->error);
    }
    $statement->close();

    return $saved;
}
