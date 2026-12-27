<?php
require "auth.php";
require "db.php";

$stmt = $db->prepare("SELECT file_path FROM assets WHERE id = ?");
$stmt->execute([(int) ($_GET["id"] ?? 0)]);
$value = (string) $stmt->fetchColumn();

$path = realpath(__DIR__ . "/" . ltrim($value, "/"));
$root = realpath(__DIR__ . "/uploads");

// نتأكد إن الملف داخل uploads بس
if (!$path || !$root || strpos($path, $root) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit;
}
header("Content-Type: " . mime_content_type($path));
readfile($path);