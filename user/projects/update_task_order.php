<?php
session_start();
include('../../includes/connections.php');

$userRole = normalizeUserRole((string) ($_SESSION['role'] ?? ''));
$userId = (int) ($_SESSION['user_id'] ?? 0);
if (empty($_SESSION['logged_in']) || !in_array($userRole, ['admin', 'director', 'head', 'clerk'], true)) {
    http_response_code(403);
    exit('Forbidden');
}
if (!isset($_POST['taskId'], $_POST['newOrder'])) {
    http_response_code(400);
    exit('Invalid request');
}

$taskId = (int) $_POST['taskId'];
if ($taskId <= 0) {
    http_response_code(400);
    exit('Invalid task');
}
$taskStmt = mysqli_prepare($con, 'SELECT status, project_id FROM projects_task WHERE task_id = ?');
if (!$taskStmt) {
    http_response_code(500);
    exit('Unable to load task');
}
mysqli_stmt_bind_param($taskStmt, 'i', $taskId);
if (!mysqli_stmt_execute($taskStmt)) {
    mysqli_stmt_close($taskStmt);
    http_response_code(500);
    exit('Unable to load task');
}
$taskResult = mysqli_stmt_get_result($taskStmt);
$task = $taskResult ? mysqli_fetch_assoc($taskResult) : null;
mysqli_stmt_close($taskStmt);
if (!$task) {
    http_response_code(404);
    exit('Task not found');
}

$projectId = (int) $task['project_id'];
$canAccess = in_array($userRole, ['head', 'clerk'], true)
    ? canAccessProject($con, $projectId, $userRole, $userId)
    : canEditProject($con, $projectId, $userRole, $userId);
if (!$canAccess || !canMoveTaskStatus($userRole, (string) $task['status'], (string) $task['status'])) {
    http_response_code(403);
    exit('Forbidden');
}

date_default_timezone_set('Asia/Manila');
$newOrder = date('m-d-Y H:i:s');
$updateStmt = mysqli_prepare($con, 'UPDATE projects_task SET orders = ? WHERE task_id = ?');
if (!$updateStmt) {
    http_response_code(500);
    exit('Unable to update task order');
}
mysqli_stmt_bind_param($updateStmt, 'si', $newOrder, $taskId);
$updated = mysqli_stmt_execute($updateStmt);
mysqli_stmt_close($updateStmt);
if (!$updated) {
    http_response_code(500);
    exit('Unable to update task order');
}

echo 'Task order updated successfully!';
