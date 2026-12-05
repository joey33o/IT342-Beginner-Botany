<?php
// Drafts and code hashes live in server-side PHP sessions, not the users table.
const VERIFICATION_TTL = 600;
const VERIFICATION_COOLDOWN = 60;
const VERIFICATION_HOURLY_LIMIT = 5;
const VERIFICATION_MAX_ATTEMPTS = 5;

require_once "/var/www/private/logging.php";

function verificationJson(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body);
    exit;
}

function verificationStartSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'httponly' => true, 'samesite' => 'Lax', 'path' => '/',
            'secure' => getenv('BOTANY_SECURE_COOKIES') === '1'
                || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
        session_start();
    }
}

function verificationPost(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        verificationJson(405, ['success' => false, 'message' => 'Send a POST request.']);
    }
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') verificationJson(415, ['success' => false, 'message' => 'Send JSON.']);
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if ($raw === false || strlen($raw) > 4096) verificationJson(413, ['success' => false, 'message' => 'Request is too large.']);
    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Object required');
        return $data;
    } catch (Throwable $error) {
        verificationJson(400, ['success' => false, 'message' => 'Send valid JSON.']);
    }
}

function verificationValidCode(mixed $code): bool
{
    return is_string($code) && preg_match('/\A[0-9]{6}\z/', $code) === 1;
}

// Pending registrations are authenticated here without granting account access.
function verificationLoginMatches(array &$draft, string $username, string $password, int $now): bool
{
    if ($now >= ($draft['expires_at'] ?? 0) || ($draft['login_attempts'] ?? 0) >= 5) return false;
    if ($username !== ($draft['username'] ?? '') || !password_verify($password, $draft['password_hash'] ?? '')) {
        $draft['login_attempts'] = ($draft['login_attempts'] ?? 0) + 1;
        return false;
    }
    $draft['login_verified'] = true;
    return true;
}

function verificationGenerateCode(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function verificationMailConfig(?string $path = null): array
{
    $path ??= '/var/www/private/mail.php';
    if (!is_file($path)) throw new RuntimeException('Mail is not configured');
    $config = require $path;
    if (!is_array($config) || !is_string($config['from_email'] ?? null)
        || !filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)
        || !in_array($config['transport'] ?? '', ['mail', 'smtp'], true)) {
        throw new RuntimeException('Set the sender address and mail transport');
    }
    if ($config['transport'] === 'smtp') {
        foreach (['smtp_host', 'smtp_user', 'smtp_password'] as $key) {
            if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                throw new RuntimeException('SMTP configuration is incomplete');
            }
        }
        if (!in_array($config['smtp_encryption'] ?? '', ['tls', 'ssl'], true)
            || !is_int($config['smtp_port'] ?? null)
            || $config['smtp_port'] < 1 || $config['smtp_port'] > 65535) {
            throw new RuntimeException('Use a TLS SMTP connection');
        }
    }
    return $config;
}

function verificationSendMail(array $config, string $email, string $code): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !verificationValidCode($code)) {
        throw new RuntimeException('Invalid mail input');
    }
    $subject = 'Your Beginner Botany verification code';
    $body = "Your verification code is: " . $code
        . "\n\nEnter it on the registration verification page in the same browser."
        . "\nIt expires in 10 minutes and works once."
        . "\nIf you did not request this, ignore this email.\n";
    if ($config['transport'] === 'mail') {
        if (!mail($email, $subject, $body, [
            'From' => $config['from_email'], 'Content-Type' => 'text/plain; charset=UTF-8',
        ])) throw new RuntimeException('Local mail service did not accept the message');
        return;
    }
    require_once '/var/www/private/vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['smtp_host'];
    $mail->Port = $config['smtp_port'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['smtp_user'];
    $mail->Password = $config['smtp_password'];
    $mail->SMTPSecure = $config['smtp_encryption'];
    $mail->SMTPDebug = 0;
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['from_email'], $config['from_name'] ?? 'Beginner Botany');
    $mail->addAddress($email);
    $mail->Subject = $subject;
    $mail->Body = $body;
    if (!$mail->send()) throw new RuntimeException('SMTP did not accept the message');
}

function verificationRequestLimit(PDO $pdo): bool
{
    // Do not trust arbitrary forwarded IPs; the frontend shares this conservative budget.
    $bucket = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local');
    $window = intdiv(time(), 3600) * 3600;
    $stmt = $pdo->prepare('INSERT INTO email_verification_limits (bucket, window_start, attempts)
        VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE attempts = attempts + 1');
    $stmt->execute([$bucket, $window]);
    $stmt = $pdo->prepare('SELECT attempts FROM email_verification_limits WHERE bucket = ? AND window_start = ?');
    $stmt->execute([$bucket, $window]);
    $allowed = (int) $stmt->fetchColumn() <= 30;
    $pdo->prepare('DELETE FROM email_verification_limits WHERE window_start < ?')->execute([$window - 86400]);
    return $allowed;
}

function verificationCanSend(array $session, int $now): bool
{
    $times = array_values(array_filter($session['verification_send_times'] ?? [],
        static fn($time) => is_int($time) && $time > $now - 3600));
    return count($times) < VERIFICATION_HOURLY_LIMIT
        && (!$times || $now - max($times) >= VERIFICATION_COOLDOWN);
}

function verificationRememberSend(array &$session, int $now): void
{
    $session['verification_send_times'] = array_values(array_filter($session['verification_send_times'] ?? [],
        static fn($time) => is_int($time) && $time > $now - 3600));
    $session['verification_send_times'][] = $now;
}

function verificationDraft(array $details, string $code, int $now): array
{
    return [
        'username' => $details['username'], 'email' => $details['email'], 'zip' => $details['zip'],
        'password_hash' => password_hash($details['password'], PASSWORD_DEFAULT),
        'code_hash' => password_hash($code, PASSWORD_DEFAULT),
        'expires_at' => $now + VERIFICATION_TTL, 'attempts' => 0,
    ];
}

function verificationCheck(array &$draft, mixed $code, int $now): string
{
    if (!$draft) return 'missing';
    if ($now >= ($draft['expires_at'] ?? 0)) return 'expired';
    if (($draft['attempts'] ?? 0) >= VERIFICATION_MAX_ATTEMPTS) return 'exhausted';
    if (!verificationValidCode($code)) return 'format';
    if (!password_verify($code, $draft['code_hash'] ?? '')) {
        ++$draft['attempts'];
        return 'wrong';
    }
    return 'valid';
}

// The caller holds the PHP session lock. A MySQL named lock serializes inserts
// across browsers/replicas even if the existing users table lacks unique indexes.
function verificationCreateUser(PDO $pdo, array $draft): bool
{
    $locked = false;
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            $lockName = 'botany-signup-' . substr(hash('sha256', $database), 0, 32);
            $stmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
            $stmt->execute([$lockName]);
            if ((int) $stmt->fetchColumn() !== 1) throw new RuntimeException('Registration is busy');
            $locked = true;
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$draft['username'], $draft['email']]);
        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->rollBack();
            return false;
        }
        $stmt = $pdo->prepare('INSERT INTO users (username, email, password, zip) VALUES (?, ?, ?, ?)');
        $stmt->execute([$draft['username'], $draft['email'], $draft['password_hash'], $draft['zip']]);
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    } finally {
        if ($locked) $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}
