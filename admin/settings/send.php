<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../includes/phpmailer/src/Exception.php';
require_once __DIR__ . '/../../includes/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../../includes/phpmailer/src/SMTP.php';
require_once __DIR__ . '/../../includes/smtp_config.php';

$recipient = filter_var($new_email ?? '', FILTER_VALIDATE_EMAIL);
if (!$recipient) {
    $emailError = 'Invalid recipient email address.';
    error_log('Account email has an invalid recipient.');
    return false;
}

$email = new PHPMailer(true);
try {
    if (!configureTicketingMailer($email)) {
        $emailError = 'SMTP configuration is missing or invalid.';
        return false;
    }
    $email->addAddress($recipient);
    $email->isHTML(true);
    $email->Subject = (string) ($subject ?? '');
    $email->Body = (string) ($message ?? '');
    $email->send();
    $emailError = null;
    return true;
} catch (Exception $exception) {
    $emailError = preg_replace('/[\r\n]+/', ' ', $email->ErrorInfo);
    error_log('Account email delivery failed: ' . $emailError);
    return false;
}
