<?php
header('Content-Type: application/json; charset=utf-8');
require_once "/var/www/private/connection.php";
require_once "/var/www/private/logging.php";

try {
    $stmt = $pdo->query("SELECT id, header, description FROM blogs");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($items);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch items']);
}