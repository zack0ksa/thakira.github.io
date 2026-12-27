<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$familyId = (int) ($_SESSION["family_id"] ?? 1);

$fetchSafe = function (string $sql, array $params = []) use ($db): array {
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
};

$membersPreview = $fetchSafe(
    "SELECT id, name, role_label, bio, avatar_photo_id FROM members ORDER BY id ASC LIMIT 4"
);

$storiesPreview = $fetchSafe(
    "SELECT s.id, s.title, s.body, s.story_year, m.name AS member_name
     FROM stories s
     LEFT JOIN members m ON m.id = s.member_id
     ORDER BY s.story_year DESC, s.created_at DESC
     LIMIT 3"
);

$voicesPreview = $fetchSafe(
    "SELECT v.id, v.title, v.recorded_year, m.name AS member_name
     FROM voices v
     LEFT JOIN members m ON m.id = v.member_id
     ORDER BY v.recorded_year DESC, v.created_at DESC
     LIMIT 3"
);

$treeStatsRow = $fetchSafe("
    SELECT
        COUNT(*) AS total_members,
        SUM(CASE WHEN parent_id IS NOT NULL OR spouse_id IS NOT NULL THEN 1 ELSE 0 END) AS linked_members
    FROM members
");
$totalMembers  = (int) ($treeStatsRow[0]["total_members"] ?? 0);
$linkedMembers = (int) ($treeStatsRow[0]["linked_members"] ?? 0);

$excerpt = function (?string $text, int $limit = 110): string {
    $clean = trim(preg_replace('/\s+/u', ' ', (string) $text));
    if ($clean === "") {
        return "";
    }
    return mb_strlen($clean) > $limit ? mb_substr($clean, 0, $limit) . "…" : $clean;
};
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($t["site"]); ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header class="hero">
        <h1><?php echo htmlspecialchars($t["site"]); ?></h1>
        <p><?php echo htmlspecialchars($t["tagline"]); ?></p>
        <p>
            <?php echo $lang === "ar"
                ? "مساحة عائلية خاصة لحفظ الأسماء والصور والقصص والتسجيلات الصوتية وشجرة العائلة في مكان واحد."
                : "A private family space to keep profiles, photos, stories, voice notes, and the family tree in one place."; ?>
        </p>
        <nav class="hero-actions">
            <a href="members.php"><?php echo htmlspecialchars($t["members"]); ?></a>
            <a href="stories.php"><?php echo htmlspecialchars($t["stories"]); ?></a>
            <a href="voices.php"><?php echo htmlspecialchars($t["voices"]); ?></a>
            <a href="tree.php"><?php echo htmlspecialchars($t["tree"]); ?></a>
        </nav>
    </header>

    <main>
        <section>
            <h2><a href="members.php"><?php echo htmlspecialchars($t["members"]); ?></a></h2>
            <p><?php echo htmlspecialchars($t["members_text"]); ?></p>
            <?php if ($membersPreview): ?>
                <div class="preview-grid">
                    <?php foreach ($membersPreview as $m): ?>
                        <article class="preview-card">
                            <?php if (!empty($m["avatar_photo_id"])): ?>
                                <img
                                    src="avatar.php?id=<?php echo (int) $m["avatar_photo_id"]; ?>"
                                    alt="<?php echo htmlspecialchars($m["name"]); ?>"
                                    loading="lazy"
                                >
                            <?php endif; ?>
                            <h3><?php echo htmlspecialchars($m["name"]); ?></h3>
                            <?php if (!empty($m["role_label"])): ?>
                                <small><?php echo htmlspecialchars($m["role_label"]); ?></small>
                            <?php endif; ?>
                            <?php if ($bio = $excerpt($m["bio"] ?? "", 90)): ?>
                                <p><?php echo htmlspecialchars($bio); ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p><small><?php echo $lang === "ar" ? "لا توجد ملفات أفراد بعد." : "No members yet."; ?></small></p>
            <?php endif; ?>
            <p><a href="members.php"><?php echo $lang === "ar" ? "عرض كل الأفراد" : "View all members"; ?></a></p>
        </section>

        <section>
            <h2><a href="stories.php"><?php echo htmlspecialchars($t["stories"]); ?></a></h2>
            <p><?php echo htmlspecialchars($t["stories_text"]); ?></p>
            <?php if ($storiesPreview): ?>
                <ul class="preview-list">
                    <?php foreach ($storiesPreview as $s): ?>
                        <li>
                            <strong><?php echo htmlspecialchars($s["title"]); ?></strong>
                            <?php if (!empty($s["member_name"]) || !empty($s["story_year"])): ?>
                                <small>
                                    — <?php echo htmlspecialchars($s["member_name"] ?? ""); ?>
                                    <?php if (!empty($s["story_year"])): ?> (<?php echo (int) $s["story_year"]; ?>)<?php endif; ?>
                                </small>
                            <?php endif; ?>
                            <?php if ($body = $excerpt($s["body"] ?? "", 130)): ?>
                                <p><?php echo htmlspecialchars($body); ?></p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p><small><?php echo htmlspecialchars($t["no_stories"] ?? ($lang === "ar" ? "لا توجد قصص بعد." : "No stories yet.")); ?></small></p>
            <?php endif; ?>
            <p><a href="stories.php"><?php echo $lang === "ar" ? "فتح القصص" : "Open stories"; ?></a></p>
        </section>

        <section>
            <h2><a href="voices.php"><?php echo htmlspecialchars($t["voices"]); ?></a></h2>
            <p><?php echo htmlspecialchars($t["voices_text"]); ?></p>
            <?php if ($voicesPreview): ?>
                <ul class="preview-list">
                    <?php foreach ($voicesPreview as $v): ?>
                        <li>
                            <strong><?php echo htmlspecialchars($v["title"]); ?></strong>
                            <?php if (!empty($v["member_name"]) || !empty($v["recorded_year"])): ?>
                                <small>
                                    — <?php echo htmlspecialchars($v["member_name"] ?? ""); ?>
                                    <?php if (!empty($v["recorded_year"])): ?> (<?php echo (int) $v["recorded_year"]; ?>)<?php endif; ?>
                                </small>
                            <?php endif; ?>
                            <p><audio controls preload="none" src="voice.php?id=<?php echo (int) $v["id"]; ?>"></audio></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p><small><?php echo htmlspecialchars($t["no_voices"] ?? ($lang === "ar" ? "لا توجد تسجيلات صوتية بعد." : "No voices yet.")); ?></small></p>
            <?php endif; ?>
            <p><a href="voices.php"><?php echo $lang === "ar" ? "فتح الصوتيات" : "Open voices"; ?></a></p>
        </section>

        <section>
            <h2><a href="tree.php"><?php echo htmlspecialchars($t["tree"]); ?></a></h2>
            <p><?php echo htmlspecialchars($t["tree_text"]); ?></p>
            <p>
                <?php echo $lang === "ar"
                    ? "الأفراد المسجلون: <strong>{$totalMembers}</strong> • المرتبطون في الشجرة: <strong>{$linkedMembers}</strong>"
                    : "Total members: <strong>{$totalMembers}</strong> • Linked in tree: <strong>{$linkedMembers}</strong>"; ?>
            </p>
            <p><a href="tree.php"><?php echo $lang === "ar" ? "استعراض الشجرة" : "Explore tree"; ?></a></p>
        </section>
    </main>
</body>
</html>