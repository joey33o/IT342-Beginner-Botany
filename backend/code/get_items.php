<?php
header('Content-Type: application/json; charset=utf-8');
require_once "/var/www/private/connection.php"; // Adjust path to your connection file containing $pdo

try {
    // Replace 'your_table' with your actual table name
    $stmt = $pdo->query("SELECT id, header, description FROM blogs");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($items);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch items']);
}