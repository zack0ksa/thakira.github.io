<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$canAddMember = ($isAdmin || $isParent);
$error = "";
$message = "";

function detectAssetsColumn(PDO $db): ?string
{
    $stmt = $db->query("SHOW TABLES LIKE 'assets'");
    if (!$stmt->fetchColumn()) {
        return null;
    }

    $colStmt = $db->query("SHOW COLUMNS FROM `assets`");
    $existing = array_column($colStmt->fetchAll(PDO::FETCH_ASSOC), "Field");
    foreach (["file_path", "path", "url", "filename", "image", "src"] as $col) {
        if (in_array($col, $existing, true)) {
            return $col;
        }
    }
    return null;
}

function normalizePhotoUrl(?string $raw): string
{
    if (!$raw) {
        return "";
    }
    $val = trim($raw);
    if ($val === "") {
        return "";
    }
    if (str_starts_with($val, "http://") || str_starts_with($val, "https://") || str_starts_with($val, "/")) {
        return $val;
    }
    if (str_contains($val, "/")) {
        return $val;
    }
    foreach (["assets/", "uploads/", "images/", "photos/", "media/"] as $dir) {
        if (is_file(__DIR__ . "/" . $dir . $val)) {
            return $dir . $val;
        }
    }
    return "assets/" . $val;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"] ?? "", $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "add") {
        if (!$canAddMember) {
            http_response_code(403);
            exit("Forbidden");
        }
        $name      = trim($_POST["name"] ?? "");
        $roleLabel = trim($_POST["role_label"] ?? "son");
        $birthDate = trim($_POST["birth_date"] ?? "");
        $parentId  = !empty($_POST["parent_id"]) ? (int) $_POST["parent_id"] : null;
        $bio       = trim($_POST["bio"] ?? "");
        $likes     = trim($_POST["likes"] ?? "");
        $dislikes  = trim($_POST["dislikes"] ?? "");
        $familyId  = (int) ($_SESSION["family_id"] ?? 1);

        if ($name !== "") {
            $stmt = $db->prepare("
                INSERT INTO members (family_id, name, role_label, birth_date, parent_id, bio, likes, dislikes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $familyId,
                $name,
                $roleLabel !== "" ? $roleLabel : null,
                $birthDate !== "" ? $birthDate : null,
                $parentId,
                $bio !== "" ? $bio : null,
                $likes !== "" ? $likes : null,
                $dislikes !== "" ? $dislikes : null,
            ]);
            $message = ($lang === "ar") ? "تمت إضافة الفرد." : "Member added.";
        }
    } elseif ($action === "delete") {
        if (!$isAdmin) {
            http_response_code(403);
            exit("Forbidden");
        }
        $id = (int) ($_POST["id"] ?? 0);
        if ($id > 0) {
            $stmt = $db->prepare("DELETE FROM members WHERE id = ?");
            $stmt->execute([$id]);
            $message = ($lang === "ar") ? "تم حذف الفرد." : "Member deleted.";
        }
    }
}

// المدير وولي الأمر يقدرون يشوفون الكل بـ ?all=1
$showAll = $canAddMember && isset($_GET["all"]);
$whereVisible = $showAll ? "" : "WHERE m.show_in_members = 1";

$assetCol = detectAssetsColumn($db);
if ($assetCol) {
    $sql = "
        SELECT m.*, a.`{$assetCol}` AS avatar_path, par.name AS parent_name
        FROM members m
        LEFT JOIN `assets` a ON a.id = m.avatar_photo_id
        LEFT JOIN members par ON par.id = m.parent_id
        {$whereVisible}
        ORDER BY m.id ASC
    ";
    $members = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sql = "
        SELECT m.*, par.name AS parent_name
        FROM members m
        LEFT JOIN members par ON par.id = m.parent_id
        {$whereVisible}
        ORDER BY m.id ASC
    ";
    $members = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
// قوائم الاختيار (يتبع لمن) تعرض كل الأفراد حتى المخفيين
$allMembers = $db->query("SELECT id, name FROM members ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $lang === "ar" ? "أفراد العائلة" : "Members"; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>
    <main>
        <h1><?php echo $lang === "ar" ? "أفراد العائلة" : "Members"; ?></h1>

        <?php if ($canAddMember): ?>
            <p><a href="members.php<?php echo $showAll ? "" : "?all=1"; ?>">
                <?php echo $showAll
                    ? ($lang === "ar" ? "عرض أفراد العائلة القريبة فقط" : "Show close family only")
                    : ($lang === "ar" ? "عرض كل الأفراد (حتى الأقارب البعيدين)" : "Show everyone (including extended family)"); ?>
            </a></p>
        <?php endif; ?>
        <?php if ($message !== ""): ?><p><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ""): ?><p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <?php if ($canAddMember): ?>
            <section>
                <h2><?php echo $lang === "ar" ? "إضافة فرد" : "Add Member"; ?></h2>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                    <input type="hidden" name="action" value="add">
                    <p><input name="name" required placeholder="<?php echo $lang === "ar" ? "الاسم" : "Name"; ?>"></p>
                    <p>
                        <select name="role_label">
                            <option value="father">أب (father)</option>
                            <option value="mother">أم (mother)</option>
                            <option value="son" selected>ابن (son)</option>
                            <option value="daughter">بنت (daughter)</option>
                            <option value="other">أخرى (other)</option>
                        </select>
                    </p>
                    <p><input type="date" name="birth_date"></p>
                    <p>
                        <select name="parent_id">
                            <option value="">يتبع لمن (اختياري)</option>
                            <?php foreach ($allMembers as $pm): ?>
                                <option value="<?php echo (int) $pm["id"]; ?>"><?php echo htmlspecialchars($pm["name"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                    <p><textarea name="bio" rows="2" placeholder="<?php echo $lang === "ar" ? "نبذة" : "Bio"; ?>"></textarea></p>
                    <p><input name="likes" placeholder="<?php echo $lang === "ar" ? "يحب (Likes)" : "Likes"; ?>"></p>
                    <p><input name="dislikes" placeholder="<?php echo $lang === "ar" ? "يكره (Dislikes)" : "Dislikes"; ?>"></p>
                    <button type="submit"><?php echo $lang === "ar" ? "إضافة" : "Add"; ?></button>
                </form>
            </section>
        <?php endif; ?>

        <section class="members-grid">
            <?php foreach ($members as $m): ?>
                <?php
                    $mid = (int) $m["id"];
                    $photoSrc = !empty($m["avatar_photo_id"]) ? "avatar.php?id=" . (int) $m["avatar_photo_id"] : "";
                ?>
                <article class="member-card">
                    <?php if ($photoSrc !== ""): ?>
                        <img
                            src="<?php echo htmlspecialchars($photoSrc); ?>"
                            alt="<?php echo htmlspecialchars($m["name"]); ?>"
                            class="member-photo"
                            loading="lazy"
                        >
                    <?php endif; ?>

                    <h3><?php echo htmlspecialchars($m["name"]); ?></h3>

                    <?php if (!empty($m["role_label"])): ?>
                        <small><?php echo htmlspecialchars($m["role_label"]); ?></small>
                    <?php endif; ?>

                    <?php if (!empty($m["parent_name"])): ?>
                        <small> — يتبع: <?php echo htmlspecialchars($m["parent_name"]); ?></small>
                    <?php endif; ?>

                    <?php if (!empty($m["bio"])): ?>
                        <p><?php echo nl2br(htmlspecialchars($m["bio"])); ?></p>
                    <?php endif; ?>

                    <?php if (canEditMember($mid, $isAdmin, $isParent, $currentMemberId)): ?>
                        <a href="edit_member.php?id=<?php echo $mid; ?>"><?php echo $lang === "ar" ? "تعديل" : "Edit"; ?></a>
                    <?php endif; ?>

                    <?php if ($isAdmin): ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo $mid; ?>">
                            <button type="submit" data-confirm="<?php echo htmlspecialchars($t["confirm_delete"] ?? "Delete?"); ?>">
                                <?php echo $t["delete"] ?? "حذف"; ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </main>
</body>
</html>