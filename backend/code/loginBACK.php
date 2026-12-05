<?php

header("Content-Type: application/json");

require_once "/var/www/private/logging.php";
require_once "/var/www/private/connection.php";
require_once __DIR__ . "/emailVerification.php";
verificationStartSession();

//1) Check if Valid HTTP request 
        if ($_SERVER["REQUEST_METHOD"] !== "POST") {
            header("Allow: POST");
            rejectLoginInput(405, "Send a POST request.");
        }
//2) Validate client input and exit script with error code if not
        try {
            $data = json_decode(file_get_contents("php://input"), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            rejectLoginInput(400, "Send valid JSON.");
        }
//3) Set up dat we need to work with
        $username = $data["username"] ?? null;
        $password = $data["password"] ?? null;

//4) Validate the data submitted using RegEx
        if (!is_string($username) || preg_match('/\A[A-Za-z0-9_.]{3,30}\z/', $username) !== 1) {
            rejectLoginInput(400, "Use 3–30 letters, numbers, _ or . in your username.");
        }
        if (!is_string($password) || $password === "") {
            rejectLoginInput(400, "Enter your password.");
        }
// A pending registration is not a users row and cannot grant login access yet.
        if (!empty($_SESSION['pending_registration'])
            && $username === ($_SESSION['pending_registration']['username'] ?? null)) {
            if (!verificationRequestLimit($pdo)) {
                rejectLoginInput(429, "Too many requests. Please try again later.");
            }
            if (!verificationLoginMatches($_SESSION['pending_registration'], $username, $password, time())) {
                rejectLoginInput(401, "Wrong details or registration expired. Check your details or register again.");
            }
            session_regenerate_id(true);
            verificationJson(200, ['success' => true, 'verificationRequired' => true,
                'message' => 'Enter the code sent to your email to finish registration.',
                'redirect' => '/html/verify-email.html']);
        }
//5) Attempt to Log the user In 
        $databaseInfo = attemptLogIn($pdo, [
            "username" => $username,
            "password" => $password,
        ]);

        if ($databaseInfo) {
            $_SESSION["username"] = $databaseInfo["username"];
            $_SESSION["logged_in"] = true;
            echo json_encode([
                "success" => true,
                "message" => "Login successful",
                "redirect" => "/html/map.html",
            ]);
        } else {
            echo json_encode(["success" => "Invalid Username or Password"]);
        }


/*
============================= FUNCTIONS ============================================================
*/
function rejectLoginInput($status, $message)
{
        log_event('INVALID_DATA', $message);
    http_response_code($status);
    echo json_encode(["success" => false, "message" => $message]);
    exit;
}

//function for checking if user exists
function attemptLogIn($pdo, $cleanJSON){
        //prepare SQL to grab everything where email matches
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        //execute the PDO request
        $stmt->execute([$cleanJSON["username"]]);
        //Get the result as an associative array and store it in a variable
        $dbresponse = $stmt->fetch(PDO::FETCH_ASSOC);

        //check if the database responded with something
        //ALSO check if password hash matches the hash on the database
        if ($dbresponse && password_verify($cleanJSON["password"], $dbresponse["password"])){
                //the database responded and its valid return the data from DB
                return $dbresponse;
        }
        else{
            error_log("Database Error Custom thing");
        }

}
?>