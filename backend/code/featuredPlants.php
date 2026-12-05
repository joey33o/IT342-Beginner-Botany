<?php

header("Content-Type: application/json");
require_once "/var/www/private/connection.php";
require_once "/var/www/private/logging.php";

// This endpoint only serves carousel data; reject other request methods.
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

try {
    // Return up to five random posts that have an image, along with each author's name.
    $sql = "SELECT b.id, b.header, b.description, b.image_path, u.username, b.created_at
            FROM blogs b
            JOIN users u ON b.user_id = u.id
            WHERE b.image_path IS NOT NULL AND TRIM(b.image_path) <> ''
            ORDER BY RAND()
            LIMIT 5";

    $blogs = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    // Keep the response shape consistent even when no matching posts are found.
    echo json_encode([
        "status" => "success",
        "blogs" => $blogs,
    ], JSON_UNESCAPED_SLASHES);
} catch (PDOException $error) {
    // Log database details on the server while returning a generic message to clients.
    error_log("Featured blogs query failed: " . $error->getMessage());
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Could not load featured blogs.",
    ]);
}
