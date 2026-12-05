<?php

ini_set("pcre.jit", "0");
header("Content-Type: application/json");

require_once __DIR__ . "/emailVerification.php";
require_once "/var/www/private/logging.php";
$data = verificationPost();
try {
    require_once "/var/www/private/connection.php";
    verificationStartSession();

//1) decide if the HTTP method is POSt and if not send them out 
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            header("Allow: POST");
            rejectRegistrationInput(405, "Send a POST request.");
        }

//2) Validate client input and exit script with error code if not
//3) Set up dat we need to work with
        $username = $data["username"] ?? null;
        $email = $data["email"] ?? null;
        $password = $data["password"] ?? null;
        $zip = $data["zip"] ?? null;

        if (!is_string($username) || preg_match('/\A[A-Za-z0-9_.]{3,30}\z/', $username) !== 1) {
            rejectRegistrationInput(400, "Use 3–30 letters, numbers, _ or . in your username.");
        }

//4) Validate the data submitted using RegEx
        $emailPart = '[^\p{Zs}\x{0009}-\x{000D}\x{2028}\x{2029}\x{FEFF}@]';
        // A single supplementary character counts as two in JavaScript.
        $emailSuffix = '(?:' . $emailPart . '{2,}|[\x{10000}-\x{10FFFF}])';
        $emailRegex = '/\A' . $emailPart . '+@' . $emailPart . '+\.' . $emailSuffix . '\z/u';
        if (!is_string($email) || strlen($email) > 254 || preg_match($emailRegex, $email) !== 1
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            rejectRegistrationInput(400, "Enter a valid email address.");
        }

        if (!is_string($password) || !validRegistrationPassword($password)) {
            rejectRegistrationInput(400, "Use at least 8 characters with a letter and a number.");
        }

        if (!is_string($zip) || preg_match('/\A[0-9]{5}\z/', $zip) !== 1) {
            rejectRegistrationInput(400, "Enter a 5-digit US ZIP code.");
        }

//5) Check for duplicate email within database and send back response 
        if (!verificationRequestLimit($pdo)) {
            rejectRegistrationInput(429, "Too many requests. Please try again later.");
        }
        checkEmailExists($pdo, $email);
        checkUsernameExists($pdo, $username);
        if (!verificationCanSend($_SESSION, time())) {
            rejectRegistrationInput(429, "Wait at least a minute between emails. You can request up to 5 per hour.");
        }
        $code = verificationGenerateCode();
        $draft = verificationDraft([
            "username" => $username, "email" => $email, "password" => $password, "zip" => $zip,
        ], $code, time());
        // No INSERT into users yet. Mail must be accepted before saving a draft.
        verificationSendMail(verificationMailConfig(), $email, $code);
        session_regenerate_id(true);
        $_SESSION["pending_registration"] = $draft;
        verificationRememberSend($_SESSION, time());
        log_event('REGISTER_CODE_SENT', "Verification code sent for username: $username ($email)");
        verificationJson(200, ["success" => true, "verificationRequired" => true,
            "message" => "We sent a 6-digit code. Enter your registration details on the login page, then verify the code to finish creating your account.",
            "redirect" => "/html/login.html"]);
} catch (Throwable $error) {
    error_log("Registration verification failed; check private mail setup and database availability.");
    log_event('REGISTER_SYSTEM_ERROR', $error->getMessage());
    rejectRegistrationInput(503, "Could not send the verification code. Your account has not been created. Please try again later.");
}


/*
=========================================== FUNCTIONS USED ===================================================================
*/

//check if the data is valid from JS input
function validRegistrationPassword($password){
    // JavaScript counts UTF-16 units. Supplementary characters count twice.
    $length = preg_match_all('/./us', $password)
        + preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $password);

    return $length >= 8
        && preg_match('/[A-Za-z]/', $password) === 1
        && preg_match('/[0-9]/', $password) === 1;
}

//Functions to send back response 
function rejectRegistrationInput($status, $message){
    http_response_code($status);
    log_event('INVALID_REGISTER', $message);
    echo json_encode(["success" => false, "message" => $message]);
    exit;
}

//check if the email already exists
function checkEmailExists($pdo, $email) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([":email" => $email]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        rejectRegistrationInput(409, "That email is already taken. Please choose another.");
    }
}

//check if the email already exists
function checkUsernameExists($pdo, $username) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username LIMIT 1");
    $stmt->execute([":username" => $username]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
       rejectRegistrationInput(409, "That username is already taken. Please choose another.");
    }
}
?>
