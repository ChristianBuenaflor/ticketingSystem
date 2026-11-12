<?php
function configureTicketingMailer(\PHPMailer\PHPMailer\PHPMailer $mailer): bool
{
    $localConfigPath = __DIR__ . '/smtp_credentials.local.php';
    $localConfig = [];
    if (is_file($localConfigPath)) {
        $loadedConfig = require $localConfigPath;
        if (!is_array($loadedConfig)) {
            error_log('Local SMTP configuration must return an array.');
            return false;
        }
        $localConfig = $loadedConfig;
    }

    $host = (string) (getenv('TICKETING_SMTP_HOST') ?: ($localConfig['host'] ?? 'smtp.hostinger.com'));
    $username = trim((string) (getenv('TICKETING_SMTP_USERNAME') ?: ($localConfig['username'] ?? '')));
    $password = (string) (getenv('TICKETING_SMTP_PASSWORD') ?: ($localConfig['password'] ?? ''));
    $portValue = getenv('TICKETING_SMTP_PORT');
    $port = filter_var($portValue === false ? (string) ($localConfig['port'] ?? '587') : $portValue, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $encryption = strtolower((string) (getenv('TICKETING_SMTP_ENCRYPTION') ?: ($localConfig['encryption'] ?? 'tls')));
    $fromAddress = trim((string) (getenv('TICKETING_SMTP_FROM') ?: ($localConfig['from'] ?? $username)));
    $fromName = (string) (getenv('TICKETING_SMTP_FROM_NAME') ?: ($localConfig['from_name'] ?? 'Ticketing System'));

    if ($username === '' || $password === '' || $port === false || !in_array($encryption, ['tls', 'ssl'], true)) {
        error_log('SMTP configuration is missing or invalid. Configure TICKETING_SMTP_USERNAME and TICKETING_SMTP_PASSWORD.');
        return false;
    }

    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->SMTPAuth = true;
    $mailer->Username = $username;
    $mailer->Password = $password;
    $mailer->SMTPSecure = $encryption === 'ssl'
        ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->Port = $port;
    $mailer->setFrom($fromAddress, $fromName);

    return true;
}
