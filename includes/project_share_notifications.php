<?php

require_once __DIR__ . '/phpmailer/src/Exception.php';
require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/phpmailer/src/SMTP.php';
require_once __DIR__ . '/smtp_config.php';

function sendProjectShareNotification(mysqli $connection, int $projectId, int $actorId, array $recipientIds): ?string
{
    $projectStmt = $connection->prepare('SELECT project_title FROM projects WHERE project_id = ?');
    if (!$projectStmt) {
        return 'Unable to load project details for the share notification.';
    }
    $projectStmt->bind_param('i', $projectId);
    if (!$projectStmt->execute()) {
        $projectStmt->close();
        return 'Unable to load project details for the share notification.';
    }
    $project = $projectStmt->get_result()->fetch_assoc();
    $projectStmt->close();
    if (!$project) {
        return 'Unable to load project details for the share notification.';
    }

    $actorStmt = $connection->prepare(
        'SELECT users.email, users_info.first_name, users_info.last_name
         FROM users
         LEFT JOIN users_info ON users_info.user_id = users.user_id
         WHERE users.user_id = ?'
    );
    if (!$actorStmt) {
        return 'Unable to load the sharing account details.';
    }
    $actorStmt->bind_param('i', $actorId);
    if (!$actorStmt->execute()) {
        $actorStmt->close();
        return 'Unable to load the sharing account details.';
    }
    $actor = $actorStmt->get_result()->fetch_assoc();
    $actorStmt->close();
    $actorEmail = trim((string) ($actor['email'] ?? ''));
    $actorName = trim((string) ($actor['first_name'] ?? '') . ' ' . (string) ($actor['last_name'] ?? ''));
    if (!filter_var($actorEmail, FILTER_VALIDATE_EMAIL)) {
        return 'The sharing account does not have a valid email address.';
    }
    $actorName = $actorName !== '' ? $actorName : $actorEmail;

    $recipientStmt = $connection->prepare('SELECT email FROM users WHERE user_id = ?');
    if (!$recipientStmt) {
        return 'Unable to load the shared accounts.';
    }
    $recipients = [];
    $invalidRecipient = false;
    foreach (array_unique(array_map('intval', $recipientIds)) as $recipientId) {
        $recipientStmt->bind_param('i', $recipientId);
        if (!$recipientStmt->execute()) {
            $recipientStmt->close();
            return 'Unable to load the shared accounts.';
        }
        $recipient = $recipientStmt->get_result()->fetch_assoc();
        $email = trim((string) ($recipient['email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $recipients[strtolower($email)] = $email;
        } else {
            $invalidRecipient = true;
        }
    }
    $recipientStmt->close();
    if (!$recipients) {
        return 'The shared accounts do not have valid email addresses.';
    }

    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        if (!configureTicketingMailer($mailer)) {
            return 'Email notification could not be sent because SMTP is not configured.';
        }
        foreach ($recipients as $recipient) {
            $mailer->addBCC($recipient);
        }
        $mailer->addReplyTo($actorEmail, $actorName);
        $mailer->isHTML(true);
        $projectTitle = (string) $project['project_title'];
        $loginUrl = getenv('TICKETING_LOGIN_URL') ?: 'https://ticketing.slarenasitsolutions.com/index.php';
        $mailer->Subject = 'A project has been shared with you';
        $mailer->Body = '<p>' . htmlspecialchars($actorName, ENT_QUOTES, 'UTF-8')
            . ' shared the project <strong>' . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8')
            . '</strong> with you.</p><p><a href="' . htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8')
            . '">Sign in to view the project</a>.</p>';
        $mailer->AltBody = sprintf(
            '%s shared the project "%s" with you. Sign in at %s to view it.',
            $actorName,
            $projectTitle,
            $loginUrl
        );
        $mailer->send();
        return $invalidRecipient
            ? 'Some shared accounts have invalid email addresses; their notifications could not be sent.'
            : null;
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        $error = preg_replace('/[\r\n]+/', ' ', $mailer->ErrorInfo);
        error_log('Project share notification failed: ' . $error);
        return 'Project sharing succeeded, but its email notification could not be sent.';
    }
}
