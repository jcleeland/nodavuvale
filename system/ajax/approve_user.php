<?php

require_once __DIR__ . '/../RequestSecurity.php';
require_once __DIR__ . '/../UserMailer.php';

$response = ['status' => 'error', 'message' => 'Invalid request.'];

if ($auth->getUserRole() !== 'admin') {
    $response['message'] = 'You do not have permission to approve users.';
    return;
}
if (!RequestSecurity::validToken($data['csrf_token'] ?? null)) {
    $response['message'] = 'The form expired. Reload the page and try again.';
    return;
}

$userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false) {
    $response['message'] = 'Invalid user ID.';
    return;
}

$unapprove = filter_var($data['unapprove'] ?? false, FILTER_VALIDATE_BOOLEAN);
$user = $db->fetchOne(
    "SELECT id, approved, relative_name, relationship FROM users WHERE id = ? AND role != 'deleted'",
    [$userId]
);
if (!$user) {
    $response['message'] = 'User not found.';
    return;
}

if (!$unapprove && (int) $user['approved'] === 1) {
    $response = ['status' => 'success', 'message' => 'User is already approved.', 'email_sent' => false];
    return;
}

$sql = $unapprove
    ? "UPDATE users SET approved = 0, role = 'unconfirmed' WHERE id = ?"
    : "UPDATE users SET approved = 1, role = 'member' WHERE id = ?";
$updated = $db->query($sql, [$userId]);
if ($updated === false) {
    $response['message'] = $unapprove ? 'The user could not be unapproved.' : 'The user could not be approved.';
    return;
}

if ($unapprove) {
    $response = ['status' => 'success', 'message' => 'User has been unapproved.', 'email_sent' => false];
    return;
}

$selfRegistered = trim((string) ($user['relative_name'] ?? '')) !== ''
    && trim((string) ($user['relationship'] ?? '')) !== '';
if (!$selfRegistered) {
    $response = [
        'status' => 'success',
        'message' => 'User approved. No automatic confirmation was sent because this account was created by an administrator.',
        'email_sent' => false,
    ];
    return;
}

try {
    (new UserMailer($db))->sendLoginDetails($userId);
    $response = [
        'status' => 'success',
        'message' => 'User approved and confirmation email sent.',
        'email_sent' => true,
    ];
} catch (Throwable $error) {
    error_log('User approved, but confirmation email failed: ' . $error->getMessage());
    $response = [
        'status' => 'success',
        'message' => 'User approved, but the confirmation email could not be sent. Check the email settings and server log.',
        'email_sent' => false,
    ];
}
