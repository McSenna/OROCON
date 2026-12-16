<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__)) {
    return;
}

$pdo = MaintenanceScript::database();

echo "document_types:\n";
$stmt = $pdo->query('SELECT id, name, is_active FROM document_types ORDER BY id');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

echo "\nuser 4:\n";
$stmt = $pdo->prepare('SELECT id, name, verification_status, role FROM users WHERE id = 4');
$stmt->execute();
print_r($stmt->fetch(PDO::FETCH_ASSOC));

echo "\nrecent document_requests for user 4:\n";
$stmt = $pdo->prepare('SELECT id, document_type, purpose, status, created_at FROM document_requests WHERE user_id = 4 ORDER BY created_at DESC LIMIT 5');
$stmt->execute();
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
