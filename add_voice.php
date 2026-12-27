<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$members = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$error = false;

$allowedMimes = [
    "audio/mpeg" => "mp3",
    "audio/mp3" => "mp3",
    "audio/mp4" => "m4a",
    "audio/x-m4a" => "m4a",
    "audio/wav" => "wav",
    "audio/x-wav" => "wav",
    "audio/ogg" => "ogg",
    "application/ogg" => "ogg",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $error = true;
    $file = $_FILES["audio"] ?? null;
    $title = trim($_POST["title"] ?? "");
    $yearRaw = trim($_POST["recorded_year"] ?? "");
    $year = ($yearRaw !== "" && ctype_digit($yearRaw)) ? (int) $yearRaw : null;
    $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;
    $transcript = trim($_POST["transcript"] ?? "") ?: null;
    $translation = trim($_POST["translation"] ?? "") ?: null;

    if (
        hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")
        && $title !== ""
        && $file
        && $file["error"] === UPLOAD_ERR_OK
        && $file["size"] <= 25 * 1024 * 1024
    ) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file["tmp_name"]) ?: "";

        if (isset($allowedMimes[$mime])) {
            $folder = __DIR__ . "/uploads/voices";
            if (!is_dir($folder)) {
                mkdir($folder, 0755, true);
            }
            $htaccess = $folder . "/.htaccess";
            if (!is_file($htaccess)) {
                file_put_contents($htaccess, "Require all denied\n");
            }

            $fileName = bin2hex(random_bytes(16)) . "." . $allowedMimes[$mime];
            if (move_uploaded_file($file["tmp_name"], $folder . "/" . $fileName)) {
                $stmt = $db->prepare("
                    INSERT INTO voices (member_id, title, file_name, mime_type, recorded_year, created_by, transcript, translation)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $memberId,
                    $title,
                    $fileName,
                    $mime,
                    $year,
                    $_SESSION["user_id"] ?? null,
                    $transcript,
                    $translation,
                ]);
                header("Location: voices.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["add_voice"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["add_voice"]; ?></h1>
    </header>

    <main>
        <?php if ($error): ?><p><?php echo $t["voice_error"]; ?></p><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <p><label><?php echo $t["voice_title"]; ?><br><input name="title" maxlength="180" required></label></p>
            <p>
                <label><?php echo $t["voice_member"]; ?><br>
                    <select name="member_id">
                        <option value="">—</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo (int) $m["id"]; ?>"><?php echo htmlspecialchars($m["name"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <p><label><?php echo $t["voice_year"]; ?><br><input type="number" name="recorded_year" min="1900" max="<?php echo date("Y"); ?>"></label></p>
            <p><label><?php echo $t["voice_file"]; ?><br><input type="file" name="audio" accept="audio/mpeg,audio/mp4,audio/wav,audio/ogg,.mp3,.m4a,.wav,.ogg" required></label></p>
            <p><label><?php echo $t["transcript"]; ?><br><textarea name="transcript" rows="4"></textarea></label></p>
            <p><label><?php echo $t["translation"]; ?><br><textarea name="translation" rows="4"></textarea></label></p>
            <button><?php echo $t["save"]; ?></button>
            <a href="voices.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>