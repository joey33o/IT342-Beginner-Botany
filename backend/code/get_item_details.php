<?php
header('Content-Type: application/json; charset=utf-8');
require_once "/var/www/private/connection.php";// Adjust path to your connection file containing $pdo

$query = trim($_GET['q'] ?? '');

if ($query === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Search query is required']);
    exit;
}

try {
    // Use LIMIT 1 since you are populating a single item's detail view
    $stmt = $pdo->prepare("SELECT * FROM blogs WHERE header = :query LIMIT 1");
    $stmt->execute([':query' => $query]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        http_response_code(404);
        echo json_encode(['error' => 'Item not found']);
        exit;
    }

    echo json_encode($item);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}