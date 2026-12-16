<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

function approvalAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class ApprovalTestAuth
{
    public function getUserRole(): string
    {
        return 'admin';
    }
}

final class ApprovalTestDatabase
{
    public array $updates = [];
    public int $settingsReads = 0;
    private array $user;

    public function __construct(array $user)
    {
        $this->user = $user;
    }

    public function fetchOne(string $sql, array $params): array
    {
        if (str_contains($sql, 'SELECT id, approved')) {
            return $this->user;
        }

        return [
            'first_name' => 'Test',
            'last_name' => 'Person',
            'email' => 'person@example.test',
        ];
    }

    public function query(string $sql, array $params)
    {
        $this->updates[] = [$sql, $params];
        return true;
    }

    public function getSiteSettings(): array
    {
        $this->settingsReads++;
        return [];
    }
}

function runApprovalTestCase(array $user, array $request): array
{
    $_SESSION['administration_csrf'] = 'approval-test-token';
    $auth = new ApprovalTestAuth();
    $db = new ApprovalTestDatabase($user);
    $data = array_merge([
        'csrf_token' => 'approval-test-token',
        'user_id' => 42,
        'unapprove' => false,
    ], $request);

    include dirname(__DIR__) . '/system/ajax/approve_user.php';
    return [$response, $db];
}

$selfRegistered = [
    'id' => 42,
    'approved' => 0,
    'relative_name' => 'Example Relative',
    'relationship' => 'Cousin',
];
[$response, $database] = runApprovalTestCase($selfRegistered, []);
approvalAssert($response['status'] === 'success' && $response['email_sent'] === false, 'Approval remains successful when SMTP configuration fails.');
approvalAssert(str_contains($response['message'], 'confirmation email could not be sent'), 'The administrator is told that confirmation failed.');
approvalAssert(count($database->updates) === 1 && str_contains($database->updates[0][0], 'approved = 1'), 'Access is approved before email is attempted.');
approvalAssert($database->settingsReads === 1, 'Self-registration approval attempts a confirmation email.');

$administratorCreated = [
    'id' => 42,
    'approved' => 0,
    'relative_name' => '',
    'relationship' => '',
];
[$response, $database] = runApprovalTestCase($administratorCreated, []);
approvalAssert($response['status'] === 'success' && str_contains($response['message'], 'created by an administrator'), 'Administrator-created accounts receive the appropriate result.');
approvalAssert($database->settingsReads === 0, 'Administrator-created accounts do not receive the self-registration email.');

[$response, $database] = runApprovalTestCase($selfRegistered, ['unapprove' => true]);
approvalAssert($response['message'] === 'User has been unapproved.' && $database->settingsReads === 0, 'Unapproval does not send email.');

[$response, $database] = runApprovalTestCase($selfRegistered, ['csrf_token' => 'wrong-token']);
approvalAssert($response['status'] === 'error' && $database->updates === [], 'Invalid CSRF tokens cannot change approval.');

echo "User approval tests passed.\n";
