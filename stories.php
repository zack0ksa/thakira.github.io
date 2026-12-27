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
    $stmt = $db->prepare("DELETE FROM stories WHERE id = ?");
    $stmt->execute([$deleteId]);
    header("Location: stories.php");
    exit;
}

$sql = "
    SELECT s.id, s.title, s.body, s.story_year, s.created_at, m.name AS member_name
    FROM stories s
    LEFT JOIN members m ON m.id = s.member_id
    ORDER BY s.story_year DESC, s.created_at DESC
";
$stories = $db->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["stories"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["stories"]; ?></h1>
        <p><?php echo $t["stories_text"]; ?></p>
    </header>

    <main>
        <p><a href="add_story.php">+ <?php echo $t["add_story"]; ?></a></p>

        <?php if (!$stories): ?>
            <p><?php echo $t["no_stories"]; ?></p>
        <?php endif; ?>

        <?php foreach ($stories as $story): ?>
            <?php if ($isAdmin): ?>
    <p><a href="edit_story.php?id=<?php echo (int) $story["id"]; ?>"><?php echo $t["edit"]; ?></a></p>
<?php endif; ?>
            <section>
                <h2><?php echo htmlspecialchars($story["title"]); ?></h2>
                <?php if ($story["member_name"] || $story["story_year"]): ?>
                    <small>
                        <?php echo htmlspecialchars($story["member_name"] ?? ""); ?>
                        <?php if ($story["member_name"] && $story["story_year"]): ?> • <?php endif; ?>
                        <?php echo $story["story_year"] ? (int) $story["story_year"] : ""; ?>
                    </small>
                <?php endif; ?>
                <p><?php echo nl2br(htmlspecialchars($story["body"])); ?></p>

                <?php if ($isAdmin): ?>
                    <form method="post" onsubmit="return confirm(<?php echo htmlspecialchars(json_encode($t["confirm_delete_story"])); ?>);">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                        <input type="hidden" name="delete_id" value="<?php echo (int) $story["id"]; ?>">
                        <button><?php echo $t["delete_story"]; ?></button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </main>
</body>
</html>