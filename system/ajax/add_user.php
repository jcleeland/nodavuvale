<?php
$response=[
    'status'=>'error',
    'message'=>'Invalid request'
];
if (!filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL) || (trim($data['first_name'] ?? '') === '' && trim($data['last_name'] ?? '') === '')) {
    $response['message']='You must supply at least an email & a first or last name';
    return $response;
}

//Check that admin
if($auth->getUserRole() !== 'admin') {
    $response['message']='You do not have permission to add users';
    return $response;
}

//Check if the user already exists
$user = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$data['email']]);
if($user) {
    $response['message']='User already exists';
    return $response;
}

//If there is a password, hash it
if(isset($data['password']) && $data['password'] !== '') {
    $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
} else {
    $randomString = bin2hex(random_bytes(8));
    $hashed_password = password_hash($randomString, PASSWORD_DEFAULT);
}

$data['first_name'] = $data['first_name'] ?? 'New';
$data['last_name'] = $data['last_name'] ?? 'User';
$data['role'] = $data['role'] ?? 'unconfirmed';
$data['approved'] = $data['approved'] ?? 0;
$data['password'] = $hashed_password;


//Create a new user
try {
    $saved = $db->query("INSERT INTO users (email, first_name, last_name, role, approved, password, relative_name, relationship, individuals_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", 
        [$data['email'], $data['first_name'], $data['last_name'], $data['role'], $data['approved'], $hashed_password, '', '', empty($data['individuals_id']) ? null : $data['individuals_id']]);
    if ($saved === false) {
        $response['message'] = 'Unable to save the user. Please check the server error log.';
        return $response;
    }
    $response['status']='success';
    $response['message']='User added';
} catch (Exception $e) {
    $response['message']='Error adding user: '.$e->getMessage();
}