<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/system/UserMailer.php';

use PHPMailer\PHPMailer\PHPMailer;

function userMailerAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class UserMailerTestDatabase
{
    public function fetchOne(string $sql, array $params): array
    {
        userMailerAssert($params === [42], 'The requested user ID is passed to the database.');
        return [
            'first_name' => '<Test>',
            'last_name' => 'Person',
            'email' => 'person@example.test',
        ];
    }

    public function getSiteSettings(): array
    {
        return [
            'site_name' => 'Family & Friends',
            'email_server' => 'smtp.example.test',
            'email_port' => '587',
            'email_username' => 'admin@example.test',
            'email_password' => 'test-password',
            'notifications_email' => 'notifications@example.test',
            'bcc_allemails' => '1',
        ];
    }
}

final class UserMailerTestMessage extends PHPMailer
{
    public bool $sentForTest = false;

    public function send()
    {
        $this->sentForTest = true;
        return true;
    }
}

$message = new UserMailerTestMessage(true);
$mailer = new UserMailer(new UserMailerTestDatabase(), static fn () => $message);
$user = $mailer->sendLoginDetails(42, [
    'HTTPS' => 'on',
    'HTTP_HOST' => 'family.example.test',
    'REQUEST_URI' => '/nodavuvale/ajax.php',
]);

userMailerAssert($user['email'] === 'person@example.test', 'The sent-to user is returned.');
userMailerAssert($message->sentForTest, 'The email is sent.');
userMailerAssert($message->Host === 'smtp.example.test' && $message->Port === 587, 'SMTP settings are applied.');
userMailerAssert($message->Subject === 'Welcome to Family & Friends. This is your account information.', 'The login-details subject is rendered.');
userMailerAssert(
    str_contains($message->Body, 'Hi &lt;Test&gt;,')
        && str_contains($message->Body, 'https://family.example.test/nodavuvale/?to=login'),
    'The HTML template safely renders the user and login URL.'
);
userMailerAssert(str_contains($message->AltBody, 'The password you created when you registered.'), 'A plain-text alternative is included.');
userMailerAssert($message->getToAddresses()[0][0] === 'person@example.test', 'The database email is the recipient.');
userMailerAssert(isset($message->getReplyToAddresses()['notifications@example.test']), 'Replies go to the notifications address.');
userMailerAssert($message->getBccAddresses()[0][0] === 'notifications@example.test', 'The site BCC preference is honoured.');
userMailerAssert(
    UserMailer::loginUrl(['HTTP_HOST' => 'family.example.test', 'REQUEST_URI' => '/ajax.php'])
        === 'http://family.example.test/?to=login',
    'Root installations produce a normalized login URL.'
);

echo "User mailer tests passed.\n";
