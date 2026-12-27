<?php
require "auth.php";
require "lang.php";
require "db.php";

$members = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll();
$error = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $title = trim($_POST["title"] ?? "");
    $body = trim($_POST["body"] ?? "");
    $yearRaw = trim($_POST["story_year"] ?? "");
    $year = ($yearRaw !== "" && ctype_digit($yearRaw)) ? (int) $yearRaw : null;
    $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;

    if ($title === "" || $body === "") {
        $error = true;
    } else {
        $stmt = $db->prepare("
            INSERT INTO stories (member_id, title, body, story_year, created_by)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $memberId,
            $title,
            $body,
            $year,
            $_SESSION["user_id"] ?? null,
        ]);
        header("Location: stories.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["add_story"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["add_story"]; ?></h1>
    </header>

    <main>
        <?php if ($error): ?><p><?php echo $t["empty"]; ?></p><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <p><label><?php echo $t["story_title"]; ?><br><input name="title" maxlength="180" required></label></p>
            <p>
                <label><?php echo $t["story_member"]; ?><br>
                    <select name="member_id">
                        <option value="">—</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo (int) $m["id"]; ?>"><?php echo htmlspecialchars($m["name"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <p><label><?php echo $t["story_year"]; ?><br><input type="number" name="story_year" min="1900" max="2026"></label></p>
            <p><label><?php echo $t["story_body"]; ?><br><textarea name="body" rows="6" required></textarea></label></p>
            <button><?php echo $t["save"]; ?></button>
            <a href="stories.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>