<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if (!$isAdmin) {
    header("Location: voices.php");
    exit;
}

$id = (int) ($_GET["id"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    if (isset($_POST["delete"])) {
        $stmt = $db->prepare("SELECT file_name FROM voices WHERE id = ?");
        $stmt->execute([$id]);
        $voice = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($voice) {
            $base = basename($voice["file_name"]);
            $path = __DIR__ . "/uploads/voices/" . $base;
            if (is_file($path)) {
                unlink($path);
            }
            $db->prepare("DELETE FROM voices WHERE id = ?")->execute([$id]);
        }
    } else {
        $title = trim($_POST["title"] ?? "");
        $yearRaw = trim($_POST["recorded_year"] ?? "");
        $year = ($yearRaw !== "" && ctype_digit($yearRaw)) ? (int) $yearRaw : null;
        $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;
        $transcript = trim($_POST["transcript"] ?? "") ?: null;
        $translation = trim($_POST["translation"] ?? "") ?: null;

        if ($title !== "") {
            $stmt = $db->prepare("
                UPDATE voices
                SET member_id = ?, title = ?, recorded_year = ?, transcript = ?, translation = ?
                WHERE id = ?
            ");
            $stmt->execute([$memberId, $title, $year, $transcript, $translation, $id]);
        }
    }

    header("Location: voices.php");
    exit;
}

$stmt = $db->prepare("SELECT * FROM voices WHERE id = ?");
$stmt->execute([$id]);
$voice = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$voice) {
    header("Location: voices.php");
    exit;
}

$members = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["edit_voice"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["edit_voice"]; ?></h1>
    </header>

    <main>
        <p>
            <audio controls preload="none" src="voice.php?id=<?php echo (int) $voice["id"]; ?>"></audio>
        </p>

        <form method="post" action="edit_voice.php?id=<?php echo $id; ?>">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">

            <p>
                <label><?php echo $t["voice_title"]; ?><br>
                    <input name="title" maxlength="180" required value="<?php echo htmlspecialchars($voice["title"]); ?>">
                </label>
            </p>

            <p>
                <label><?php echo $t["voice_member"]; ?><br>
                    <select name="member_id">
                        <option value="">—</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo (int) $m["id"]; ?>" <?php echo ((int) ($voice["member_id"] ?? 0) === (int) $m["id"]) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($m["name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>

            <p>
                <label><?php echo $t["voice_year"]; ?><br>
                    <input type="number" name="recorded_year" min="1900" max="<?php echo date("Y"); ?>" value="<?php echo htmlspecialchars((string) ($voice["recorded_year"] ?? "")); ?>">
                </label>
            </p>

            <p><label><?php echo $t["transcript"]; ?><br><textarea name="transcript" rows="4"><?php echo htmlspecialchars($voice["transcript"] ?? ""); ?></textarea></label></p>
            <p><label><?php echo $t["translation"]; ?><br><textarea name="translation" rows="4"><?php echo htmlspecialchars($voice["translation"] ?? ""); ?></textarea></label></p>
            <button><?php echo $t["save"]; ?></button>
            <button name="delete" value="1" formnovalidate data-confirm="<?php echo htmlspecialchars($t["confirm_delete_voice"]); ?>"><?php echo $t["delete_voice"]; ?></button>
            <a href="voices.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>