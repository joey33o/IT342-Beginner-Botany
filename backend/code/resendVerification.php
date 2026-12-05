<?php
require_once __DIR__ . '/emailVerification.php';
require_once "/var/www/private/logging.php";

verificationPost();
verificationStartSession();
$draft = $_SESSION['pending_registration'] ?? [];
if (!$draft || time() >= ($draft['expires_at'] ?? 0) || ($draft['attempts'] ?? 0) >= VERIFICATION_MAX_ATTEMPTS) {
    unset($_SESSION['pending_registration']);
    verificationJson(400, ['success' => false, 'restartRequired' => true, 'message' => 'Please register again to request a new code.']);
}
try {
    require '/var/www/private/connection.php';
    if (!verificationRequestLimit($pdo) || !verificationCanSend($_SESSION, time())) {
        verificationJson(429, ['success' => false, 'message' => 'Wait at least a minute between emails. You can request up to 5 per hour.']);
    }
    $code = verificationGenerateCode();
    verificationSendMail(verificationMailConfig(), $draft['email'], $code);
    // Failed delivery leaves the previous code usable; attempts do not reset.
    $_SESSION['pending_registration']['code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['pending_registration']['expires_at'] = time() + VERIFICATION_TTL;
    verificationRememberSend($_SESSION, time());
    verificationJson(200, ['success' => true, 'message' => 'A new code was sent. Check your inbox and spam folder. The previous code no longer works.']);
} catch (Throwable $error) {
    error_log('Verification resend failed; check private mail configuration and service availability.');
    verificationJson(503, ['success' => false, 'message' => 'Could not send a new code. Your previous unexpired code still works. Try again later.']);
}
