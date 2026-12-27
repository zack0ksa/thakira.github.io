<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$id = (int) ($_GET["id"] ?? 0);
$stmt = $db->prepare("SELECT name FROM members WHERE id = ?");
$stmt->execute([$id]);
$name = $stmt->fetchColumn();
if ($name === false) {
    header("Location: members.php");
    exit;
}

$error = false;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $error = true;
    $file = $_FILES["photo"] ?? null;
    $types = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];

    if (hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "") && $file && $file["error"] === UPLOAD_ERR_OK && $file["size"] <= 5 * 1024 * 1024) {
        // نفحص محتوى الملف نفسه، مو اسمه
        $type = mime_content_type($file["tmp_name"]);
        if (isset($types[$type])) {
            $folder = __DIR__ . "/uploads";
            if (!is_dir($folder)) {
                mkdir($folder, 0755);
            }
            // يمنع فتح الصور مباشرة من المتصفح
            file_put_contents("$folder/.htaccess", "Require all denied\n");

            $fileName = bin2hex(random_bytes(16)) . "." . $types[$type];
            if (move_uploaded_file($file["tmp_name"], "$folder/$fileName")) {
                $db->prepare("INSERT INTO photos (member_id, file_name, age) VALUES (?, ?, ?)")
                   ->execute([$id, $fileName, (int) $_POST["age"]]);
                header("Location: members.php");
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
    <title><?php echo $t["add_photo"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["add_photo"]; ?></h1>
        <p><?php echo htmlspecialchars($name); ?></p>
    </header>

    <main>
        <?php if ($error): ?><p><?php echo $t["photo_error"]; ?></p><?php endif; ?>
        <form method="post" action="add_photo.php?id=<?php echo $id; ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?php echo $_SESSION["csrf"]; ?>">
            <p><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required></p>
            <p><label><?php echo $t["photo_age"]; ?><br><input type="number" name="age" min="0" max="120" required></label></p>
            <button><?php echo $t["save"]; ?></button>
            <a href="members.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>