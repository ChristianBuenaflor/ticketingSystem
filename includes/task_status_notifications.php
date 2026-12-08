<?php

require_once __DIR__ . '/phpmailer/src/Exception.php';
require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/phpmailer/src/SMTP.php';
require_once __DIR__ . '/role_permissions.php';
require_once __DIR__ . '/smtp_config.php';

function shouldSendTaskForCheckingNotification(string $role, string $previousStatus, string $newStatus): bool
{
    return normalizeUserRole($role) === 'clerk'
        && $previousStatus !== 'For Checking'
        && $newStatus === 'For Checking';
}

function sendTaskForCheckingNotification(mysqli $connection, int $taskId, int $projectId, int $clerkId): ?string
{
    $stmt = $connection->prepare(
        'SELECT projects.project_title, projects_task.task_title,
                clerk.email AS clerk_email, clerk_info.first_name, clerk_info.last_name,
                sharer.email AS sharer_email, sharer.role AS sharer_role
         FROM projects_task
         INNER JOIN projects ON projects.project_id = projects_task.project_id
         INNER JOIN users AS clerk ON clerk.user_id = ?
         LEFT JOIN users_info AS clerk_info ON clerk_info.user_id = clerk.user_id
         LEFT JOIN project_shares
           ON project_shares.project_id = projects.project_id
          AND project_shares.user_id = clerk.user_id
         LEFT JOIN users AS sharer ON sharer.user_id = project_shares.shared_by
         WHERE projects_task.task_id = ? AND projects_task.project_id = ?'
    );
    if (!$stmt) {
        return 'Unable to load task details for the notification.';
    }
    $stmt->bind_param('iii', $clerkId, $taskId, $projectId);
    if (!$stmt->execute()) {
        $stmt->close();
        return 'Unable to load task details for the notification.';
    }
    $notification = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$notification) {
        return 'Unable to load task details for the notification.';
    }

    $sharerEmail = trim((string) ($notification['sharer_email'] ?? ''));
    if (!isManagementRole((string) ($notification['sharer_role'] ?? ''))) {
        return 'The direct project sharer is not a head, director, or admin.';
    }
    if (!filter_var($sharerEmail, FILTER_VALIDATE_EMAIL)) {
        return 'The direct project sharer does not have a valid email address.';
    }

    $clerkEmail = trim((string) ($notification['clerk_email'] ?? ''));
    $clerkName = trim((string) ($notification['first_name'] ?? '') . ' ' . (string) ($notification['last_name'] ?? ''));
    $clerkName = $clerkName !== '' ? $clerkName : ($clerkEmail ?: 'A clerk');
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);

    try {
        if (!configureTicketingMailer($mailer)) {
            return 'Task moved to For Checking, but email notifications are not configured.';
        }
        $mailer->addAddress($sharerEmail);
        if (filter_var($clerkEmail, FILTER_VALIDATE_EMAIL)) {
            $mailer->addReplyTo($clerkEmail, $clerkName);
        }
        $mailer->isHTML(true);
        $projectTitle = (string) $notification['project_title'];
        $taskTitle = (string) $notification['task_title'];
        $loginUrl = getenv('TICKETING_LOGIN_URL') ?: 'https://ticketing.slarenasitsolutions.com/index.php';
        $mailer->Subject = 'A task is ready for checking';
        $mailer->Body = '<p>' . htmlspecialchars($clerkName, ENT_QUOTES, 'UTF-8')
            . ' moved the task <strong>' . htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8')
            . '</strong> to <strong>For Checking</strong> in the project <strong>'
            . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8')
            . '</strong>.</p><p><a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8')
            . '">Sign in to review the task</a>.</p>';
        $mailer->AltBody = sprintf(
            '%s moved the task "%s" to For Checking in the project "%s". Sign in at %s to review it.',
            $clerkName,
            $taskTitle,
            $projectTitle,
            $loginUrl
        );
        $mailer->send();
        return null;
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        $error = preg_replace('/[\r\n]+/', ' ', $mailer->ErrorInfo);
        error_log('Task status notification failed: ' . $error);
        return 'Task moved to For Checking, but its email notification could not be sent.';
    }
}
