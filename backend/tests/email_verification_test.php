<?php
// Offline checks: no SMTP delivery and no changes to the real project database.
require __DIR__ . '/../code/emailVerification.php';
$checks = 0;
function check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, email TEXT, password TEXT, zip TEXT)');
$now = time();
$details = ['username' => 'test_signup', 'email' => 'recipient@example.test', 'password' => 'TestPassword42', 'zip' => '08820'];
$draft = verificationDraft($details, '012345', $now);
check($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() == 0, 'draft does not insert a user');
check(!isset($draft['password']) && !isset($draft['code']), 'no plaintext password or code stored');
check(password_verify($details['password'], $draft['password_hash']), 'password hash is valid');
check(password_verify('012345', $draft['code_hash']), 'code hash preserves leading zero');
foreach ([null, 123456, [], '', '12345', '1234567', 'abcdef', "123456\n"] as $invalid) {
    check(!verificationValidCode($invalid), 'invalid code input rejected');
}
check(verificationValidCode('000000'), 'all numeric leading-zero code accepted');
for ($i = 0; $i < 20; ++$i) check(verificationValidCode(verificationGenerateCode()), 'generated code is six digits');
$missing = [];
check(verificationCheck($missing, '012345', $now) === 'missing', 'no draft cannot verify');
check(verificationCheck($draft, '123', $now) === 'format', 'invalid format cannot verify');
check(verificationCheck($draft, '999999', $now) === 'wrong', 'wrong code rejected');
check($draft['attempts'] === 1, 'wrong attempt recorded');
check($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() == 0, 'wrong code leaves users empty');
check(verificationCheck($draft, '012345', $now) === 'valid', 'correct code accepted');
check(verificationCreateUser($pdo, $draft), 'verified draft inserts a user');
$record = $pdo->query('SELECT * FROM users')->fetch(PDO::FETCH_ASSOC);
check($record['username'] === $details['username'] && $record['email'] === $details['email'], 'correct account details stored');
check(password_verify($details['password'], $record['password']), 'password is not double hashed');
$draft = []; // endpoint clears the server-side draft on success.
check(verificationCheck($draft, '012345', $now) === 'missing', 'cleared session prevents replay');
$duplicate = verificationDraft($details, '222222', $now);
check(!verificationCreateUser($pdo, $duplicate), 'duplicate username rejected');
$duplicate['username'] = 'other_user';
check(!verificationCreateUser($pdo, $duplicate), 'duplicate email rejected');
check($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() == 1, 'duplicates do not insert extra users');
$expired = verificationDraft($details, '123456', $now - 600);
check(verificationCheck($expired, '123456', $now) === 'expired', 'exact expiry rejected');
$blocked = verificationDraft($details, '123456', $now);
for ($i = 0; $i < 5; ++$i) check(verificationCheck($blocked, '000000', $now) === 'wrong', 'wrong guess counted');
check(verificationCheck($blocked, '123456', $now) === 'exhausted', 'correct code blocked after five wrong guesses');
$blocked['code_hash'] = password_hash('777777', PASSWORD_DEFAULT);
check(verificationCheck($blocked, '777777', $now) === 'exhausted', 'resending cannot reset attempt limit');
$replaced = verificationDraft($details, '111111', $now);
$replaced['code_hash'] = password_hash('222222', PASSWORD_DEFAULT);
check(verificationCheck($replaced, '111111', $now) === 'wrong', 'previous code rejected after resend');
check(verificationCheck($replaced, '222222', $now) === 'valid', 'replacement code accepted');
$session = [];
check(verificationCanSend($session, $now), 'first email allowed');
verificationRememberSend($session, $now);
check(!verificationCanSend($session, $now + 59), 'resend cooldown enforced');
check(verificationCanSend($session, $now + 60), 'cooldown boundary allowed');
$session['verification_send_times'] = [$now - 300, $now - 240, $now - 180, $now - 120, $now - 60];
check(!verificationCanSend($session, $now), 'five emails per hour limit');
check(verificationCanSend($session, $now + 3600), 'hourly send budget expires');
$file = tempnam(sys_get_temp_dir(), 'botany-mail-test-');
try {
    $native = ['transport' => 'mail', 'from_email' => 'sender@example.test'];
    file_put_contents($file, '<?php return ' . var_export($native, true) . ';');
    check(verificationMailConfig($file)['transport'] === 'mail', 'native PHP mail configuration accepted');
    foreach ([['transport' => 'other', 'from_email' => 'sender@example.test'], ['transport' => 'mail', 'from_email' => "sender@example.test\r\nBcc: victim@example.test"], ['transport' => 'smtp', 'from_email' => 'sender@example.test']] as $bad) {
        file_put_contents($file, '<?php return ' . var_export($bad, true) . ';');
        $rejected = false;
        try { verificationMailConfig($file); } catch (RuntimeException $error) { $rejected = true; }
        check($rejected, 'unsafe or incomplete mail configuration rejected');
    }
} finally { unlink($file); }
$pendingLogin = verificationDraft($details, '001234', $now);
check(!verificationLoginMatches($pendingLogin, 'other-user', $details['password'], $now), 'wrong pending username blocked');
check(!verificationLoginMatches($pendingLogin, $details['username'], 'wrong-password', $now), 'wrong pending password blocked');
check(empty($pendingLogin['login_verified']), 'failed credentials do not authorize verification');
check(verificationLoginMatches($pendingLogin, $details['username'], $details['password'], $now), 'correct pending credentials authorize verification');
check($pendingLogin['login_verified'] === true, 'verification authorization recorded');
check(!verificationLoginMatches($pendingLogin, $details['username'], $details['password'], $now + 600), 'expired pending credentials blocked');
$lockedLogin = verificationDraft($details, '001234', $now);
for ($i = 0; $i < 5; $i++) verificationLoginMatches($lockedLogin, $details['username'], 'wrong-password', $now);
check(!verificationLoginMatches($lockedLogin, $details['username'], $details['password'], $now), 'five wrong pending login guesses lock draft');
echo "$checks code-verification checks passed. Real mail delivery and MySQL/HTTP integration still need VM testing.\n";
