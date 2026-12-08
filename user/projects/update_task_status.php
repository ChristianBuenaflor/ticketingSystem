<?php
session_start();
include('../../includes/connections.php');
require_once __DIR__ . '/../../includes/task_status_notifications.php';

header('Content-Type: application/json; charset=utf-8');

$userRole = normalizeUserRole((string) ($_SESSION['role'] ?? ''));
$userId = (int) ($_SESSION['user_id'] ?? 0);
if (empty($_SESSION['logged_in']) || !in_array($userRole, ['admin', 'director', 'head', 'clerk'], true)) {
    http_response_code(403);
    echo json_encode(['message' => 'Forbidden.']);
    exit;
}

if (!isset($_POST['task_id'], $_POST['new_status'])) {
    http_response_code(400);
    echo json_encode(['message' => 'Task ID or new status not provided.']);
    exit;
}

$taskId = (int) $_POST['task_id'];
$newStatus = (string) $_POST['new_status'];
$validStatuses = ['To do', 'In progress', 'On hold', 'For Checking', 'Completed', 'Cancelled'];
if ($taskId <= 0 || !in_array($newStatus, $validStatuses, true)) {
    http_response_code(400);
    echo json_encode(['message' => 'Invalid task ID or status.']);
    exit;
}
if ($userId <= 0) {
    http_response_code(403);
    echo json_encode(['message' => 'Forbidden.']);
    exit;
}
if (!mysqli_begin_transaction($con)) {
    http_response_code(500);
    echo json_encode(['message' => 'Unable to update task status.']);
    exit;
}

$statusStmt = mysqli_prepare($con, 'SELECT status, project_id FROM projects_task WHERE task_id = ? FOR UPDATE');
if (!$statusStmt) {
    mysqli_rollback($con);
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load task status.']);
    exit;
}
mysqli_stmt_bind_param($statusStmt, 'i', $taskId);
if (!mysqli_stmt_execute($statusStmt)) {
    mysqli_stmt_close($statusStmt);
    mysqli_rollback($con);
    http_response_code(500);
    echo json_encode(['message' => 'Unable to load task status.']);
    exit;
}
$taskResult = mysqli_stmt_get_result($statusStmt);
$task = $taskResult ? mysqli_fetch_assoc($taskResult) : null;
mysqli_stmt_close($statusStmt);
if (!$task) {
    mysqli_rollback($con);
    http_response_code(404);
    echo json_encode(['message' => 'Task not found.']);
    exit;
}

$projectId = (int) $task['project_id'];
$canAccess = in_array($userRole, ['head', 'clerk'], true)
    ? canAccessProject($con, $projectId, $userRole, $userId)
    : canEditProject($con, $projectId, $userRole, $userId);
if (!$canAccess || !canMoveTaskStatus($userRole, (string) $task['status'], $newStatus)) {
    mysqli_rollback($con);
    http_response_code(403);
    echo json_encode(['message' => 'You cannot move this task to that status.']);
    exit;
}

$previousStatus = (string) $task['status'];
$notificationError = null;
if ($newStatus !== $previousStatus) {
    date_default_timezone_set('Asia/Manila');
    $description = 'Moved this card to ' . $newStatus;
    $dateStamp = date('m/d/Y h:i a');
    $commentStmt = mysqli_prepare(
        $con,
        "INSERT INTO task_comments (task_id, user_id, description, files, date_stamp) VALUES (?, ?, ?, '', ?)"
    );
    if (!$commentStmt) {
        mysqli_rollback($con);
        http_response_code(500);
        echo json_encode(['message' => 'Unable to record task activity.']);
        exit;
    }
    mysqli_stmt_bind_param($commentStmt, 'iiss', $taskId, $userId, $description, $dateStamp);
    if (!mysqli_stmt_execute($commentStmt)) {
        mysqli_stmt_close($commentStmt);
        mysqli_rollback($con);
        http_response_code(500);
        echo json_encode(['message' => 'Unable to record task activity.']);
        exit;
    }
    mysqli_stmt_close($commentStmt);
}

$updateStmt = mysqli_prepare($con, 'UPDATE projects_task SET status = ? WHERE task_id = ?');
if (!$updateStmt) {
    mysqli_rollback($con);
    http_response_code(500);
    echo json_encode(['message' => 'Unable to update task status.']);
    exit;
}
mysqli_stmt_bind_param($updateStmt, 'si', $newStatus, $taskId);
$updated = mysqli_stmt_execute($updateStmt);
mysqli_stmt_close($updateStmt);
if (!$updated || !mysqli_commit($con)) {
    mysqli_rollback($con);
    http_response_code(500);
    echo json_encode(['message' => 'Unable to update task status.']);
    exit;
}

$response = ['status' => 'updated'];
if (shouldSendTaskForCheckingNotification($userRole, $previousStatus, $newStatus)) {
    $notificationError = sendTaskForCheckingNotification($con, $taskId, $projectId, $userId);
    if ($notificationError !== null) {
        error_log('Task status notification failed: ' . preg_replace('/[\r\n]+/', ' ', $notificationError));
        $response['notification_sent'] = false;
        $response['notification_message'] = $notificationError;
    } else {
        $response['notification_sent'] = true;
    }
}

echo json_encode($response);
