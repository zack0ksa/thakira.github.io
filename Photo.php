<?php
require "auth.php"; // بدون دخول ما فيه صور
require "db.php";

$stmt = $db->prepare("SELECT file_name FROM photos WHERE id = ?");
$stmt->execute([(int) ($_GET["id"] ?? 0)]);
$path = __DIR__ . "/uploads/" . $stmt->fetchColumn();

if (!is_file($path)) {
    http_response_code(404);
    exit;
}
header("Content-Type: " . mime_content_type($path));
readfile($path); 