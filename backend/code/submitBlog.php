<?php

ini_set("pcre.jit", "0");
header("Content-Type: application/json");

// Connect to the database using PDO ($pdo) and start/resume the user's PHP session
require_once "/var/www/private/connection.php";
session_start();

require_once "/var/www/private/logging.php";

// 1) Decide if the HTTP method is POST and if not send them out
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    rejectBlogInput(405, "Send a POST request.");
}

// 2) Verify the user is logged in on the server before touching files or the DB
if (empty($_SESSION["logged_in"])) {
    rejectBlogInput(401, "You must be logged in to create a blog.");
}

// Grab user_id from session; if only username was stored at login, look up id in users
$userId = $_SESSION["user_id"] ?? null;
if ($userId === null && !empty($_SESSION["username"])) {
    $lookupStmt = $pdo->prepare("SELECT id FROM users WHERE username = :username LIMIT 1");
    $lookupStmt->execute([":username" => $_SESSION["username"]]);
    $foundUser = $lookupStmt->fetch(PDO::FETCH_ASSOC);

    if ($foundUser) {
        $userId = (int) $foundUser["id"];
        $_SESSION["user_id"] = $userId;
    }
}

// Make sure the resolved user ID is a clean integer before casting to int
if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
    rejectBlogInput(401, "Could not verify user account. Please log in again.");
}
$userId = (int) $userId;

// 3) Read and validate the text fields sent in the form submission
$header = $_POST["blog_header"] ?? null;
$description = $_POST["blog_description"] ?? null;

// Trim whitespace and check header length so it fits cleanly in VARCHAR(255)
if (!is_string($header)) {
    rejectBlogInput(400, "Enter a valid blog header.");
}
$header = trim($header);

// if (mb_strlen($header) < 3 || mb_strlen($header) > 255) {
//     rejectBlogInput(400, "Header must be between 3 and 255 characters.");
// }

// Trim whitespace and make sure description isn't blank
if (!is_string($description)) {
    rejectBlogInput(400, "Enter a valid blog description.");
}
$description = trim($description);

if ($description === "") {
    rejectBlogInput(400, "Description cannot be empty.");
}

// 4) Validate the uploaded photo and move it into /var/www/html/uploads
if (!isset($_FILES["blog_photo"]) || !is_array($_FILES["blog_photo"])) {
    rejectBlogInput(400, "Attach a blog photo.");
}

$photo = $_FILES["blog_photo"];
if (($photo["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    rejectBlogInput(400, "Photo upload failed. Choose a valid image file.");
}

// Enforce a 5 MB file size cap
$maxBytes = 5 * 1024 * 1024;
if (($photo["size"] ?? 0) <= 0 || $photo["size"] > $maxBytes) {
    rejectBlogInput(400, "Photo must be 5 MB or smaller.");
}

// Inspect real file contents (not just the file extension) to allow only safe image types
$allowedMimeToExt = [
    "image/jpeg" => "jpg",
    "image/png"  => "png",
    "image/webp" => "webp",
    "image/gif"  => "gif",
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMime = $finfo->file($photo["tmp_name"]);

if (!is_string($detectedMime) || !array_key_exists($detectedMime, $allowedMimeToExt)) {
    rejectBlogInput(400, "Only JPG, PNG, WEBP, and GIF images are allowed.");
}

// Create the public uploads directory under /var/www/html if it doesn't exist yet
$uploadDir = "/var/www/html/uploads";
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    error_log("Failed to create upload directory: " . $uploadDir);
    rejectBlogInput(500, "Could not prepare upload folder.");
}

// Generate a unique filename so uploads never collide or overwrite existing files
$fileName = uniqid("blog_", true) . "." . $allowedMimeToExt[$detectedMime];
$diskPath = $uploadDir . "/" . $fileName;
$publicPath = "/uploads/" . $fileName;

// Move from PHP's temporary upload folder into its permanent public location
if (!move_uploaded_file($photo["tmp_name"], $diskPath)) {
    error_log("Failed to move uploaded file to: " . $diskPath);
    rejectBlogInput(500, "Could not save uploaded photo.");
}

// 5) Insert the new blog row linked to users.id and return JSON response
$createdBlog = attemptCreateBlog($pdo, [
    "user_id"     => $userId,
    "header"      => $header,
    "description" => $description,
    "image_path"  => $publicPath,
]);

if ($createdBlog) {
    http_response_code(201);
    echo json_encode([
        "success" => true,
        "message" => "Blog created successfully.",
        "blog"    => $createdBlog,
    ]);
    exit;
}

// If the database insert failed, delete the uploaded image so no orphaned file is left behind
if (is_file($diskPath)) {
    @unlink($diskPath);
}
rejectBlogInput(500, "Could not save blog to database.");


/*
=========================================== FUNCTIONS USED ===================================================================
*/

// Send back a consistent JSON error response with an HTTP status code and stop execution
function rejectBlogInput($status, $message) {
    http_response_code($status);
    log_event('INVALID_BLOG_INPUT', $message);
    echo json_encode([
        "success" => false,
        "message" => $message,
    ]);
    exit;
}

// Insert the blog using a prepared statement and return the saved row joined with username
function attemptCreateBlog($pdo, $cleanData) {
    $sql = "INSERT INTO blogs (user_id, header, description, image_path)
            VALUES (:user_id, :header, :description, :image_path)";

    try {
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([
            ":user_id"     => $cleanData["user_id"],
            ":header"      => $cleanData["header"],
            ":description" => $cleanData["description"],
            ":image_path"  => $cleanData["image_path"],
        ]);

        if (!$result) {
            return false;
        }

        // Fetch the newly inserted blog along with the author's username from users
        $newBlogId = $pdo->lastInsertId();
        $blogStmt = $pdo->prepare(
            "SELECT b.id, b.user_id, u.username, b.header, b.description, b.image_path, b.created_at
             FROM blogs b
             JOIN users u ON b.user_id = u.id
             WHERE b.id = :id"
        );
        $blogStmt->execute([":id" => $newBlogId]);

        return $blogStmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Blog creation SQL error: " . $e->getMessage());
        return false;
    }
}
?>