<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_id"])) {
    if (!$isAdmin || !hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $deleteId = (int) $_POST["delete_id"];
    $stmt = $db->prepare("SELECT file_name FROM voices WHERE id = ?");
    $stmt->execute([$deleteId]);
    $voice = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($voice) {
        $base = basename($voice["file_name"]);
        $path = __DIR__ . "/uploads/voices/" . $base;
        if (is_file($path)) {
            unlink($path);
        }
        $db->prepare("DELETE FROM voices WHERE id = ?")->execute([$deleteId]);
    }

    header("Location: voices.php");
    exit;
}

// الفلترة: كل شرط يتضاف فقط إذا المستخدم عبّأه
$q = trim($_GET["q"] ?? "");
$fMember = (int) ($_GET["member"] ?? 0);
$fYear = (int) ($_GET["year"] ?? 0);

$where = [];
$params = [];
if ($q !== "") {
    $where[] = "(v.title LIKE ? OR v.transcript LIKE ? OR v.translation LIKE ? OR m.name LIKE ?)";
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($fMember > 0) {
    $where[] = "v.member_id = ?";
    $params[] = $fMember;
}
if ($fYear > 0) {
    $where[] = "v.recorded_year = ?";
    $params[] = $fYear;
}

$sql = "
    SELECT v.id, v.title, v.recorded_year, v.created_at, v.transcript, v.translation, m.name AS member_name
    FROM voices v
    LEFT JOIN members m ON m.id = v.member_id
    " . ($where ? "WHERE " . implode(" AND ", $where) : "") . "
    ORDER BY v.recorded_year DESC, v.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$voices = $stmt->fetchAll(PDO::FETCH_ASSOC);

$allMembers = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$years = $db->query("SELECT DISTINCT recorded_year FROM voices WHERE recorded_year IS NOT NULL ORDER BY recorded_year DESC")->fetchAll(PDO::FETCH_COLUMN);
$isFiltered = ($q !== "" || $fMember > 0 || $fYear > 0);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["voices"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["voices"]; ?></h1>
        <p><?php echo $t["voices_text"]; ?></p>
    </header>

    <main>
        <p><a href="add_voice.php">+ <?php echo $t["add_voice"]; ?></a></p>

        <form method="get" class="filters">
            <input type="search" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="<?php echo $t["search"]; ?>">
            <select name="member">
                <option value="0"><?php echo $t["all_members"]; ?></option>
                <?php foreach ($allMembers as $m): ?>
                    <option value="<?php echo (int) $m["id"]; ?>" <?php echo $fMember === (int) $m["id"] ? "selected" : ""; ?>><?php echo htmlspecialchars($m["name"]); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="year">
                <option value="0"><?php echo $t["all_years"]; ?></option>
                <?php foreach ($years as $y): ?>
                    <option value="<?php echo (int) $y; ?>" <?php echo $fYear === (int) $y ? "selected" : ""; ?>><?php echo (int) $y; ?></option>
                <?php endforeach; ?>
            </select>
            <button><?php echo $t["search_btn"]; ?></button>
            <?php if ($isFiltered): ?><a href="voices.php"><?php echo $t["reset"]; ?></a><?php endif; ?>
        </form>

        <?php if (!$voices): ?>
            <p><?php echo $isFiltered ? $t["no_results"] : $t["no_voices"]; ?></p>
        <?php endif; ?>

        <?php foreach ($voices as $voice): ?>
            <section>
                <h2><?php echo htmlspecialchars($voice["title"]); ?></h2>
                <?php if ($voice["member_name"] || $voice["recorded_year"]): ?>
                    <small>
                        <?php echo htmlspecialchars($voice["member_name"] ?? ""); ?>
                        <?php if ($voice["member_name"] && $voice["recorded_year"]): ?> • <?php endif; ?>
                        <?php echo $voice["recorded_year"] ? (int) $voice["recorded_year"] : ""; ?>
                    </small>
                <?php endif; ?>

                <p>
                    <audio controls preload="none" src="voice.php?id=<?php echo (int) $voice["id"]; ?>"></audio>
                </p>

                <?php if ($voice["transcript"] || $voice["translation"]): ?>
                    <details>
                        <summary><?php echo $t["show_translation"]; ?></summary>
                        <?php if ($voice["transcript"]): ?>
                            <h3><?php echo $t["transcript"]; ?></h3>
                            <p><?php echo nl2br(htmlspecialchars($voice["transcript"])); ?></p>
                        <?php endif; ?>
                        <?php if ($voice["translation"]): ?>
                            <h3><?php echo $t["translation"]; ?></h3>
                            <p><?php echo nl2br(htmlspecialchars($voice["translation"])); ?></p>
                        <?php endif; ?>
                    </details>
                <?php endif; ?>

                <?php if ($isAdmin): ?>
    <p>
        <a href="edit_voice.php?id=<?php echo (int) $voice["id"]; ?>"><?php echo $t["edit"]; ?></a>
    </p>
    <form method="post" data-confirm="<?php echo htmlspecialchars($t["confirm_delete_voice"]); ?>">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
        <input type="hidden" name="delete_id" value="<?php echo (int) $voice["id"]; ?>">
        <button><?php echo $t["delete_voice"]; ?></button>
    </form>
<?php endif; ?>
            </section>
        <?php endforeach; ?>
    </main>
</body>
</html>