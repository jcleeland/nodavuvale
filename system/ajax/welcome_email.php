<?php

require_once __DIR__ . '/../UserMailer.php';
require_once __DIR__ . '/../RequestSecurity.php';

$response = ['status' => 'error', 'message' => 'Invalid request.'];

if ($auth->getUserRole() !== 'admin') {
    $response['message'] = 'You do not have permission to send login details.';
    return;
}
if (!RequestSecurity::validToken($data['csrf_token'] ?? null)) {
    $response['message'] = 'The form expired. Reload the page and try again.';
    return;
}

try {
    $userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($userId === false) {
        throw new RuntimeException('Invalid user ID.');
    }
    (new UserMailer($db))->sendLoginDetails($userId);
    $response = ['status' => 'success', 'message' => 'Login details email sent.'];
} catch (Throwable $error) {
    error_log('Login details email failed: ' . $error->getMessage());
    $response['message'] = 'The login details email could not be sent. Check the email settings and server log.';
}
