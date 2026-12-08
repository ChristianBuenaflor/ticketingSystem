<?php

require_once __DIR__ . '/phpmailer/src/Exception.php';
require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/phpmailer/src/SMTP.php';
require_once __DIR__ . '/smtp_config.php';

function sendTaskCreationNotification(mysqli $connection, int $taskId, int $projectId, int $actorId): ?string
{
    $taskStmt = $connection->prepare(
        'SELECT projects.project_title, projects_task.task_title
         FROM projects_task
         INNER JOIN projects ON projects.project_id = projects_task.project_id
         WHERE projects_task.task_id = ? AND projects_task.project_id = ?'
    );
    if (!$taskStmt) {
        return 'Unable to load task details for the notification.';
    }
    $taskStmt->bind_param('ii', $taskId, $projectId);
    if (!$taskStmt->execute()) {
        $taskStmt->close();
        return 'Unable to load task details for the notification.';
    }
    $task = $taskStmt->get_result()->fetch_assoc();
    $taskStmt->close();
    if (!$task) {
        return 'Unable to load task details for the notification.';
    }

    $actorStmt = $connection->prepare(
        'SELECT users.email, users_info.first_name, users_info.last_name
         FROM users
         LEFT JOIN users_info ON users_info.user_id = users.user_id
         WHERE users.user_id = ?'
    );
    if (!$actorStmt) {
        return 'Unable to load task creator details.';
    }
    $actorStmt->bind_param('i', $actorId);
    if (!$actorStmt->execute()) {
        $actorStmt->close();
        return 'Unable to load task creator details.';
    }
    $actor = $actorStmt->get_result()->fetch_assoc();
    $actorStmt->close();
    $actorEmail = trim((string) ($actor['email'] ?? ''));
    if (!filter_var($actorEmail, FILTER_VALIDATE_EMAIL)) {
        return 'The task creator does not have a valid email address.';
    }
    $actorName = trim((string) ($actor['first_name'] ?? '') . ' ' . (string) ($actor['last_name'] ?? ''));
    $actorName = $actorName !== '' ? $actorName : $actorEmail;

    $recipientStmt = $connection->prepare(
        'SELECT DISTINCT users.email
         FROM project_shares
         INNER JOIN users ON users.user_id = project_shares.user_id
         WHERE project_shares.project_id = ? AND project_shares.user_id <> ?'
    );
    if (!$recipientStmt) {
        return 'Unable to load the project shared accounts.';
    }
    $recipientStmt->bind_param('ii', $projectId, $actorId);
    if (!$recipientStmt->execute()) {
        $recipientStmt->close();
        return 'Unable to load the project shared accounts.';
    }
    $result = $recipientStmt->get_result();
    $recipients = [];
    $invalidRecipient = false;
    while ($row = $result->fetch_assoc()) {
        $email = trim((string) $row['email']);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $recipients[strtolower($email)] = $email;
        } else {
            $invalidRecipient = true;
        }
    }
    $recipientStmt->close();
    if (!$recipients) {
        return $invalidRecipient ? 'Shared accounts have no valid email addresses.' : null;
    }

    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        if (!configureTicketingMailer($mailer)) {
            return 'Task was created, but email notifications could not be sent because SMTP is not configured.';
        }
        foreach ($recipients as $recipient) {
            $mailer->addBCC($recipient);
        }
        $mailer->addReplyTo($actorEmail, $actorName);
        $mailer->isHTML(true);
        $projectTitle = (string) $task['project_title'];
        $taskTitle = (string) $task['task_title'];
        $loginUrl = getenv('TICKETING_LOGIN_URL') ?: 'https://ticketing.slarenasitsolutions.com/index.php';
        $mailer->Subject = 'A task has been created in a shared project';
        $mailer->Body = '<p>' . htmlspecialchars($actorName, ENT_QUOTES, 'UTF-8')
            . ' created the task <strong>' . htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8')
            . '</strong> in the shared project <strong>' . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8')
            . '</strong>.</p><p><a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8')
            . '">Sign in to view the project</a>.</p>';
        $mailer->AltBody = sprintf(
            '%s created the task "%s" in the shared project "%s". Sign in at %s to view the project.',
            $actorName,
            $taskTitle,
            $projectTitle,
            $loginUrl
        );
        $mailer->send();
        return $invalidRecipient ? 'Some shared accounts have invalid email addresses.' : null;
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        $error = preg_replace('/[\r\n]+/', ' ', $mailer->ErrorInfo);
        error_log('Task creation notification failed: ' . $error);
        return 'Task was created, but its email notification could not be sent.';
    }
}
