<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if (!$isAdmin) {
    header("Location: stories.php");
    exit;
}

$id = (int) ($_GET["id"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    if (isset($_POST["delete"])) {
        $stmt = $db->prepare("DELETE FROM stories WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $title = trim($_POST["title"] ?? "");
        $body = trim($_POST["body"] ?? "");
        $yearRaw = trim($_POST["story_year"] ?? "");
        $year = ($yearRaw !== "" && ctype_digit($yearRaw)) ? (int) $yearRaw : null;
        $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;

        if ($title !== "" && $body !== "") {
            $stmt = $db->prepare("
                UPDATE stories
                SET member_id = ?, title = ?, body = ?, story_year = ?
                WHERE id = ?
            ");
            $stmt->execute([$memberId, $title, $body, $year, $id]);
        }
    }

    header("Location: stories.php");
    exit;
}

$stmt = $db->prepare("SELECT * FROM stories WHERE id = ?");
$stmt->execute([$id]);
$story = $stmt->fetch();
if (!$story) {
    header("Location: stories.php");
    exit;
}

$members = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["edit"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["edit"]; ?></h1>
    </header>

    <main>
        <form method="post" action="edit_story.php?id=<?php echo $id; ?>">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">

            <p>
                <label><?php echo $t["story_title"]; ?><br>
                    <input name="title" maxlength="180" required value="<?php echo htmlspecialchars($story["title"]); ?>">
                </label>
            </p>

            <p>
                <label><?php echo $t["story_member"]; ?><br>
                    <select name="member_id">
                        <option value="">—</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo (int) $m["id"]; ?>" <?php echo ((int) $story["member_id"] === (int) $m["id"]) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($m["name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>

            <p>
                <label><?php echo $t["story_year"]; ?><br>
                    <input type="number" name="story_year" min="1900" max="2026" value="<?php echo htmlspecialchars((string) ($story["story_year"] ?? "")); ?>">
                </label>
            </p>

            <p>
                <label><?php echo $t["story_body"]; ?><br>
                    <textarea name="body" rows="6" required><?php echo htmlspecialchars($story["body"]); ?></textarea>
                </label>
            </p>

            <button><?php echo $t["save"]; ?></button>
            <button name="delete" value="1" formnovalidate onclick="return confirm(<?php echo htmlspecialchars(json_encode($t["confirm_delete_story"])); ?>)"><?php echo $t["delete"]; ?></button>
            <a href="stories.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>