<?php
session_start();
require_once __DIR__ . '/connections.php';
date_default_timezone_set('Asia/Manila');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userRole = normalizeUserRole((string) ($_SESSION['role'] ?? ''));
if (empty($_SESSION['logged_in']) || $userId <= 0 || $userRole === '') {
    http_response_code(401);
    echo json_encode(['message' => 'Authentication required.']);
    exit;
}

$initialLoad = !isset($_GET['after_comment_id'], $_GET['after_project_comment_id'], $_GET['after_share_date']);
$rawCommentId = $_GET['after_comment_id'] ?? 0;
$validCommentId = is_scalar($rawCommentId) ? filter_var($rawCommentId, FILTER_VALIDATE_INT) : false;
$afterCommentId = $validCommentId === false ? 0 : max(0, $validCommentId);
$rawProjectCommentId = $_GET['after_project_comment_id'] ?? 0;
$validProjectCommentId = is_scalar($rawProjectCommentId) ? filter_var($rawProjectCommentId, FILTER_VALIDATE_INT) : false;
$afterProjectCommentId = $validProjectCommentId === false ? 0 : max(0, $validProjectCommentId);
$rawShareDate = $_GET['after_share_date'] ?? '1970-01-01 00:00:00';
$afterShareDate = is_string($rawShareDate) ? $rawShareDate : '';
if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $afterShareDate)) {
    $afterShareDate = '1970-01-01 00:00:00';
}

$projectIds = getAccessibleProjectIds($con, $userRole, $userId);
if ($projectIds === false) {
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load project activity.']);
    exit;
}
$projectIdList = $projectIds ? implode(',', array_map('intval', $projectIds)) : '0';
$commentLimit = $initialLoad ? 10 : 50;
$commentCondition = $initialLoad ? '' : ' AND task_comments.comment_id > ?';
$commentOrder = $initialLoad ? 'DESC' : 'ASC';
$commentStmt = $con->prepare(
    "SELECT task_comments.comment_id, task_comments.task_id, task_comments.user_id,
            task_comments.description, task_comments.files, task_comments.date_stamp, projects_task.project_id,
            projects_task.task_title, projects.project_title, users.email,
            users_info.first_name, users_info.last_name
     FROM task_comments
     INNER JOIN projects_task ON projects_task.task_id = task_comments.task_id
     INNER JOIN projects ON projects.project_id = projects_task.project_id
     INNER JOIN users ON users.user_id = task_comments.user_id
     LEFT JOIN users_info ON users_info.user_id = users.user_id
     WHERE projects_task.project_id IN ($projectIdList)
       AND (task_comments.description <> '' OR task_comments.files <> '')$commentCondition
     ORDER BY task_comments.comment_id $commentOrder
     LIMIT $commentLimit"
);
if (!$commentStmt || (!$initialLoad && !$commentStmt->bind_param('i', $afterCommentId))
    || !$commentStmt->execute()) {
    if ($commentStmt) {
        $commentStmt->close();
    }
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load task activity.']);
    exit;
}
$commentResult = $commentStmt->get_result();
if (!$commentResult) {
    $commentStmt->close();
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load task activity.']);
    exit;
}
$activities = [];
$nextCommentId = $afterCommentId;
while ($row = $commentResult->fetch_assoc()) {
    $commentId = (int) $row['comment_id'];
    $nextCommentId = max($nextCommentId, $commentId);
    $actorId = (int) $row['user_id'];
    if ($actorId === $userId) {
        $actorName = 'You';
    } else {
        $actorName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        $actorName = $actorName ?: ((string) ($row['email'] ?? '') ?: 'A teammate');
    }
    $description = trim((string) $row['description']);
    $taskTitle = (string) $row['task_title'];
    $projectTitle = (string) $row['project_title'];
    if (strpos($description, 'Moved this card to ') === 0) {
        $message = sprintf(
            '%s moved "%s" to %s in %s.',
            $actorName,
            $taskTitle,
            substr($description, strlen('Moved this card to ')),
            $projectTitle
        );
    } elseif ($description === 'Created this task') {
        $message = sprintf('%s created task "%s" in %s.', $actorName, $taskTitle, $projectTitle);
    } elseif ($description === 'Updated task details') {
        $message = sprintf('%s updated task "%s" in %s.', $actorName, $taskTitle, $projectTitle);
    } elseif ($description === 'Added files to this task' || $description === '') {
        $message = sprintf('%s attached files to "%s" in %s.', $actorName, $taskTitle, $projectTitle);
    } else {
        $message = sprintf('%s commented on "%s": %s', $actorName, $taskTitle, $description);
    }
    $dateStamp = (string) $row['date_stamp'];
    $timestamp = DateTime::createFromFormat(
        'm/d/Y h:i a',
        $dateStamp,
        new DateTimeZone('Asia/Manila')
    );
    $activities[] = [
        'id' => 'task-' . $commentId,
        'type' => 'task',
        'action' => strpos($description, 'Moved this card to ') === 0 ? 'status-moved' : 'task-activity',
        'message' => $message,
        'timestamp' => $dateStamp,
        'sort_at' => $timestamp ? $timestamp->getTimestamp() : 0,
        'project_id' => (int) $row['project_id'],
        'task_id' => (int) $row['task_id'],
        'is_current_user' => $actorId === $userId,
    ];
}
$commentStmt->close();

$projectCommentLimit = $initialLoad ? 10 : 50;
$projectCommentCondition = $initialLoad ? '' : ' AND project_comments.comment_id > ?';
$projectCommentOrder = $initialLoad ? 'DESC' : 'ASC';
$projectCommentStmt = $con->prepare(
    "SELECT project_comments.comment_id, project_comments.project_id, project_comments.user_id,
            project_comments.description, project_comments.files, project_comments.date_stamp,
            projects.project_title, users.email, users_info.first_name, users_info.last_name
     FROM project_comments
     INNER JOIN projects ON projects.project_id = project_comments.project_id
     INNER JOIN users ON users.user_id = project_comments.user_id
     LEFT JOIN users_info ON users_info.user_id = users.user_id
     WHERE project_comments.project_id IN ($projectIdList)
       AND (project_comments.description <> '' OR project_comments.files <> '')$projectCommentCondition
     ORDER BY project_comments.comment_id $projectCommentOrder
     LIMIT $projectCommentLimit"
);
if (!$projectCommentStmt || (!$initialLoad && !$projectCommentStmt->bind_param('i', $afterProjectCommentId))
    || !$projectCommentStmt->execute()) {
    if ($projectCommentStmt) {
        $projectCommentStmt->close();
    }
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load project comments.']);
    exit;
}
$projectCommentResult = $projectCommentStmt->get_result();
if (!$projectCommentResult) {
    $projectCommentStmt->close();
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load project comments.']);
    exit;
}
$nextProjectCommentId = $afterProjectCommentId;
while ($row = $projectCommentResult->fetch_assoc()) {
    $commentId = (int) $row['comment_id'];
    $nextProjectCommentId = max($nextProjectCommentId, $commentId);
    $actorId = (int) $row['user_id'];
    if ($actorId === $userId) {
        $actorName = 'You';
    } else {
        $actorName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        $actorName = $actorName ?: ((string) ($row['email'] ?? '') ?: 'A teammate');
    }
    $description = trim((string) $row['description']);
    if ($description === '') {
        $message = sprintf('%s attached files to project "%s".', $actorName, (string) $row['project_title']);
    } else {
        $message = sprintf(
            '%s commented on project "%s": %s',
            $actorName,
            (string) $row['project_title'],
            $description
        );
    }
    $dateStamp = (string) $row['date_stamp'];
    $timestamp = DateTime::createFromFormat(
        'm/d/Y h:i a',
        $dateStamp,
        new DateTimeZone('Asia/Manila')
    );
    $activities[] = [
        'id' => 'project-comment-' . $commentId,
        'type' => 'project-comment',
        'message' => $message,
        'timestamp' => $dateStamp,
        'sort_at' => $timestamp ? $timestamp->getTimestamp() : 0,
        'project_id' => (int) $row['project_id'],
        'task_id' => null,
    ];
}
$projectCommentStmt->close();

$shareOrder = $initialLoad ? 'DESC' : 'ASC';
$shareLimit = $initialLoad ? ' LIMIT 10' : '';
$shareCondition = $initialLoad ? '' : ' AND project_shares.date_shared >= ?';
$shareStmt = $con->prepare(
    "SELECT project_shares.project_id, project_shares.user_id, project_shares.shared_by,
            project_shares.date_shared, projects.project_title,
            actor.email AS actor_email, actor_info.first_name AS actor_first_name,
            actor_info.last_name AS actor_last_name, recipient.email AS recipient_email,
            recipient_info.first_name AS recipient_first_name,
            recipient_info.last_name AS recipient_last_name
     FROM project_shares
     INNER JOIN projects ON projects.project_id = project_shares.project_id
     LEFT JOIN users AS actor ON actor.user_id = project_shares.shared_by
     LEFT JOIN users_info AS actor_info ON actor_info.user_id = actor.user_id
     LEFT JOIN users AS recipient ON recipient.user_id = project_shares.user_id
     LEFT JOIN users_info AS recipient_info ON recipient_info.user_id = recipient.user_id
     WHERE project_shares.project_id IN ($projectIdList)
       AND (project_shares.user_id = ? OR project_shares.shared_by = ?)$shareCondition
     ORDER BY project_shares.date_shared $shareOrder, project_shares.project_id $shareOrder
     $shareLimit"
);
if (!$shareStmt || (!$initialLoad && !$shareStmt->bind_param('iis', $userId, $userId, $afterShareDate))
    || ($initialLoad && !$shareStmt->bind_param('ii', $userId, $userId))
    || !$shareStmt->execute()) {
    if ($shareStmt) {
        $shareStmt->close();
    }
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load share activity.']);
    exit;
}
$shareResult = $shareStmt->get_result();
if (!$shareResult) {
    $shareStmt->close();
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load share activity.']);
    exit;
}
$nextShareDate = $afterShareDate;
while ($row = $shareResult->fetch_assoc()) {
    $dateShared = (string) $row['date_shared'];
    if ($dateShared > $nextShareDate) {
        $nextShareDate = $dateShared;
    }
    $actorId = (int) $row['shared_by'];
    if ($actorId === $userId) {
        $recipientName = trim((string) ($row['recipient_first_name'] ?? '') . ' ' . (string) ($row['recipient_last_name'] ?? ''));
        $recipientName = $recipientName ?: ((string) ($row['recipient_email'] ?? '') ?: 'a teammate');
        $message = sprintf(
            'You shared "%s" with %s.',
            (string) $row['project_title'],
            (int) $row['user_id'] === $userId ? 'yourself' : $recipientName
        );
    } else {
        $actorName = trim((string) ($row['actor_first_name'] ?? '') . ' ' . (string) ($row['actor_last_name'] ?? ''));
        $actorName = $actorName ?: ((string) ($row['actor_email'] ?? '') ?: 'A teammate');
        $message = sprintf('%s shared "%s" with you.', $actorName, (string) $row['project_title']);
    }
    $timestamp = strtotime($dateShared);
    $activities[] = [
        'id' => sprintf('share-%s-%d-%d', $dateShared, (int) $row['project_id'], (int) $row['user_id']),
        'type' => 'share',
        'message' => $message,
        'timestamp' => $timestamp ? date('m/d/Y h:i a', $timestamp) : $dateShared,
        'sort_at' => $timestamp ?: 0,
        'project_id' => (int) $row['project_id'],
        'task_id' => null,
    ];
}
$shareStmt->close();

usort($activities, static fn($left, $right) => $right['sort_at'] <=> $left['sort_at']);
if ($initialLoad) {
    $activities = array_slice($activities, 0, 10);
}

echo json_encode([
    'activities' => $activities,
    'cursor' => [
        'comment_id' => $nextCommentId,
        'project_comment_id' => $nextProjectCommentId,
        'share_date' => $nextShareDate,
    ],
], JSON_INVALID_UTF8_SUBSTITUTE);
