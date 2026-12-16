<?php

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/EmailTemplate.php';

/**
 * Sends account-related emails using the site's configured SMTP account.
 */
final class UserMailer
{
    private $db;
    private $mailerFactory;

    public function __construct($db, ?callable $mailerFactory = null)
    {
        $this->db = $db;
        $this->mailerFactory = $mailerFactory;
    }

    public function sendLoginDetails(int $userId, ?array $server = null): array
    {
        $user = $this->db->fetchOne(
            "SELECT first_name, last_name, email FROM users WHERE id = ? AND role != 'deleted'",
            [$userId]
        );
        if (!$user || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The selected user does not have a valid email address.');
        }

        $settings = $this->db->getSiteSettings();
        $smtpServer = trim((string) ($settings['email_server'] ?? ''));
        $smtpPort = filter_var(
            $settings['email_port'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]
        );
        $smtpUsername = trim((string) ($settings['email_username'] ?? ''));
        $smtpPassword = (string) ($settings['email_password'] ?? '');
        $siteName = trim((string) ($settings['site_name'] ?? 'NodaVuvale')) ?: 'NodaVuvale';
        $siteName = trim((string) preg_replace('/[\r\n]+/', ' ', $siteName));

        if ($smtpServer === '' || $smtpPort === false || !filter_var($smtpUsername, FILTER_VALIDATE_EMAIL) || $smtpPassword === '') {
            throw new RuntimeException('Email server settings are missing or invalid.');
        }

        $renderedEmail = EmailTemplate::render($settings, 'login_details', [
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'email' => $user['email'],
            'site_name' => $siteName,
            'login_url' => self::loginUrl($server ?? $_SERVER),
        ]);

        $mail = $this->mailerFactory !== null
            ? ($this->mailerFactory)()
            : new PHPMailer(true);
        if (!$mail instanceof PHPMailer) {
            throw new RuntimeException('The email service could not be initialized.');
        }

        $mail->isSMTP();
        $mail->Host = $smtpServer;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUsername;
        $mail->Password = $smtpPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $smtpPort;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Timeout = 20;
        $mail->setFrom($smtpUsername, $siteName . ' Admin');
        $mail->addAddress($user['email'], trim($user['first_name'] . ' ' . $user['last_name']));

        $notificationsEmail = trim((string) ($settings['notifications_email'] ?? ''));
        if (filter_var($notificationsEmail, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($notificationsEmail, $siteName . ' Admin');
        }
        if (($settings['bcc_allemails'] ?? null) == 1 && filter_var($notificationsEmail, FILTER_VALIDATE_EMAIL)) {
            $mail->addBCC($notificationsEmail);
        }

        $mail->isHTML(true);
        $mail->Subject = $renderedEmail['subject'];
        $mail->Body = $renderedEmail['body'];
        $mail->AltBody = trim(html_entity_decode(strip_tags(
            preg_replace('/<\s*br\s*\/?>/i', "\n", $renderedEmail['body'])
        ), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $mail->send();

        return $user;
    }

    public static function loginUrl(array $server): string
    {
        $host = preg_replace('/[\r\n]+/', '', (string) ($server['HTTP_HOST'] ?? 'localhost'));
        $scheme = isset($server['HTTPS']) && strtolower((string) $server['HTTPS']) === 'on' ? 'https' : 'http';
        $requestPath = (string) (parse_url((string) ($server['REQUEST_URI'] ?? '/ajax.php'), PHP_URL_PATH) ?: '/ajax.php');
        $basePath = str_replace('\\', '/', dirname($requestPath));
        if ($basePath === '/' || $basePath === '.' || $basePath === '\\') {
            $basePath = '';
        }

        return $scheme . '://' . $host . rtrim($basePath, '/') . '/?to=login';
    }
}
