<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../RequestSecurity.php';

$response = ['status' => 'error', 'message' => 'Invalid request.'];

if ($auth->getUserRole() !== 'admin') {
    $response['message'] = 'You do not have permission to send user emails.';
    return;
}

if (!RequestSecurity::validToken($data['csrf_token'] ?? null)) {
    $response['message'] = 'The form expired. Reload the page and try again.';
    return;
}

$userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$subject = trim((string) ($data['subject'] ?? ''));
$message = trim((string) ($data['message'] ?? ''));

if ($userId === false) {
    $response['message'] = 'Invalid user ID.';
    return;
}
if ($subject === '' || $message === '') {
    $response['message'] = 'The subject and message are required.';
    return;
}
if (str_contains($subject, "\r") || str_contains($subject, "\n") || strlen($subject) > 255) {
    $response['message'] = 'The subject must be one line and no more than 255 characters.';
    return;
}
if (strlen($message) > 20000) {
    $response['message'] = 'The message is too long. Keep it under 20,000 bytes.';
    return;
}

$user = $db->fetchOne(
    "SELECT first_name, last_name, email FROM users WHERE id = ? AND role != 'deleted'",
    [$userId]
);
if (!$user || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
    $response['message'] = 'The selected user does not have a valid email address.';
    return;
}

$siteSettings = $db->getSiteSettings();
$smtpServer = trim((string) ($siteSettings['email_server'] ?? ''));
$smtpPort = filter_var($siteSettings['email_port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
$smtpUsername = trim((string) ($siteSettings['email_username'] ?? ''));
$smtpPassword = (string) ($siteSettings['email_password'] ?? '');
$siteName = trim((string) ($siteSettings['site_name'] ?? 'NodaVuvale')) ?: 'NodaVuvale';

if ($smtpServer === '' || $smtpPort === false || $smtpUsername === '' || $smtpPassword === '') {
    $response['message'] = 'Email server settings are missing or invalid.';
    return;
}

try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $smtpServer;
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUsername;
    $mail->Password = $smtpPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $smtpPort;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($smtpUsername, $siteName . ' Admin');
    $mail->addAddress($user['email'], trim($user['first_name'] . ' ' . $user['last_name']));

    $notificationsEmail = trim((string) ($siteSettings['notifications_email'] ?? ''));
    if (filter_var($notificationsEmail, FILTER_VALIDATE_EMAIL)) {
        $mail->addReplyTo($notificationsEmail, $siteName . ' Admin');
    }
    if (($siteSettings['bcc_allemails'] ?? null) == 1 && filter_var($notificationsEmail, FILTER_VALIDATE_EMAIL)) {
        $mail->addBCC($notificationsEmail);
    }

    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $mail->AltBody = $message;
    $mail->send();

    $recipientName = trim($user['first_name'] . ' ' . $user['last_name']);
    $response = [
        'status' => 'success',
        'message' => 'Email sent to ' . ($recipientName !== '' ? $recipientName : $user['email']) . '.',
    ];
} catch (Exception $error) {
    error_log('Administrator user email failed: ' . $error->getMessage());
    $response['message'] = 'The email could not be sent. Check the email settings and server log.';
}
