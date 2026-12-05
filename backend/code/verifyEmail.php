<?php
require_once __DIR__ . '/emailVerification.php';
require_once "/var/www/private/logging.php";

$data = verificationPost();
verificationStartSession();
if (empty($_SESSION['pending_registration'])) {
    verificationJson(400, ['success' => false, 'message' => 'No pending registration in this browser. Please register again.']);
}
if (empty($_SESSION['pending_registration']['login_verified'])) {
    verificationJson(403, ['success' => false, 'message' => 'Enter your registration username and password on the login page first.']);
}
try {
    require '/var/www/private/connection.php';
    if (!verificationRequestLimit($pdo)) {
        verificationJson(429, ['success' => false, 'message' => 'Too many requests. Please try again later.']);
    }
    $result = verificationCheck($_SESSION['pending_registration'], $data['code'] ?? null, time());
    if ($result === 'expired' || $result === 'exhausted') {
        unset($_SESSION['pending_registration']);
        verificationJson(400, ['success' => false, 'restartRequired' => true,
            'message' => $result === 'expired' ? 'Code expired. Please register again.' : 'Too many incorrect codes. Please register again.']);
    }
    if ($result !== 'valid') {
        verificationJson(400, ['success' => false, 'message' => $result === 'format'
            ? 'Enter the 6-digit code from your email.' : 'Incorrect code. Check your email and try again.']);
    }
    if (!verificationCreateUser($pdo, $_SESSION['pending_registration'])) {
        unset($_SESSION['pending_registration']);
        verificationJson(409, ['success' => false, 'restartRequired' => true,
            'message' => 'That username or email was already registered. Log in or register with different details.']);
    }
    // The session lock prevents racing requests; clearing the draft prevents replay.
    $username = $_SESSION['pending_registration']['username'];
    unset($_SESSION['pending_registration']);
    session_regenerate_id(true);
    $_SESSION['username'] = $username;
    $_SESSION['logged_in'] = true;
    verificationJson(201, ['success' => true, 'message' => 'Email verified. Your account is created and you are signed in.',
        'redirect' => '/html/map.html']);
} catch (Throwable $error) {
    error_log('Verified registration failed; check database availability.');
    verificationJson(503, ['success' => false, 'message' => 'Could not finish registration. Please try again.']);
}
