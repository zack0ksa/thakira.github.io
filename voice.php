<?php
require "auth.php";
require "db.php";

$id = (int) ($_GET["id"] ?? 0);
$stmt = $db->prepare("SELECT file_name, mime_type FROM voices WHERE id = ?");
$stmt->execute([$id]);
$voice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$voice) {
    http_response_code(404);
    exit;
}

$base = basename($voice["file_name"]);
$folder = realpath(__DIR__ . "/uploads/voices");
$path = $folder ? realpath($folder . "/" . $base) : false;

if ($path === false || $folder === false || strpos($path, $folder . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit;
}

$size = filesize($path);
$mime = $voice["mime_type"] ?: "application/octet-stream";

header("X-Content-Type-Options: nosniff");
header("Accept-Ranges: bytes");
header("Content-Type: " . $mime);

if (isset($_SERVER["HTTP_RANGE"]) && preg_match('/bytes=(\d+)-(\d*)/', $_SERVER["HTTP_RANGE"], $m)) {
    $start = (int) $m[1];
    $end = ($m[2] !== "") ? (int) $m[2] : ($size - 1);
    if ($start > $end || $end >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */" . $size);
        exit;
    }
    $length = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
    header("Content-Length: " . $length);

    $fp = fopen($path, "rb");
    fseek($fp, $start);
    $remaining = $length;
    while ($remaining > 0 && !feof($fp)) {
        $chunk = fread($fp, min(8192, $remaining));
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($fp);
    exit;
}

header("Content-Length: " . $size);
readfile($path);