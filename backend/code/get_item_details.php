<?php
header('Content-Type: application/json; charset=utf-8');
require_once "/var/www/private/connection.php";
require_once "/var/www/private/logging.php";

//Grab GET parameter from URL
$query = trim($_GET['q'] ?? '');

//Send back error if there is no GET
if ($query === '') {
http_response_code(400);
echo json_encode(['error' => 'Search query is required']);
exit;
}

//Try and look for things from DB where the header = what you searched
try {
// Use LIMIT 1 since you are populating a single item's detail view
$stmt = $pdo->prepare("SELECT * FROM blogs WHERE header = :query LIMIT 1");
$stmt->execute([':query' => $query]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

//If no item found return an error
if (!$item) {
        http_response_code(404);
        echo json_encode(['error' => 'Item not found']);
        exit;
}

//Return proper response if item found
echo json_encode($item);

} catch (PDOException $e) {
//Handle error
http_response_code(500);
echo json_encode(['error' => 'Database error']);
}