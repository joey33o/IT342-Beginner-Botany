<?php

header("Content-Type: application/json");
require_once "/var/www/private/connection.php";
require_once "/var/www/private/logging.php";


// This endpoint looks up one blog post and does not accept writes.
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Send a GET request.",
    ]);
    log_event('INVALID_HTTP', 'User attempted to use wrong request');
    exit;
}

// Validate the ID before using it in the database lookup.
$blogId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if ($blogId === false || $blogId === null || $blogId < 1) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "A valid blog ID is required.",
    ]);
    exit;
}

try {
    // A prepared statement safely binds the ID and includes the author's display name.
    $stmt = $pdo->prepare(
        "SELECT b.id, b.header, b.description, b.image_path, b.created_at, u.username
         FROM blogs b
         JOIN users u ON b.user_id = u.id
         WHERE b.id = :id
         LIMIT 1"
    );
    $stmt->execute([":id" => $blogId]);
    $blog = $stmt->fetch(PDO::FETCH_ASSOC);

    // Distinguish a valid request for a missing post from a server/database error.
    if (!$blog) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Blog post not found.",
        ]);
        exit;
    }

    echo json_encode([
        "status" => "success",
        "blog" => $blog,
    ], JSON_UNESCAPED_SLASHES);
} catch (PDOException $error) {
    // Keep internal database details in server logs, not in the public response.
    error_log("Blog lookup failed: " . $error->getMessage());
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Could not load blog post.",
    ]);
}
