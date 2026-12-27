<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$memberId = (int) ($_GET["id"] ?? $_POST["id"] ?? 0);
if ($memberId <= 0) {
    header("Location: members.php");
    exit;
}

if (!canEditMember($memberId, $isAdmin, $isParent, $currentMemberId)) {
    http_response_code(403);
    exit($lang === "ar" ? "غير مصرح لك بتعديل هذا الملف." : "Forbidden.");
}

$stmt = $db->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
$stmt->execute([$memberId]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$member) {
    header("Location: members.php");
    exit;
}

$error = "";
$message = "";

// المدير وولي الأمر يعدلون كل شي. الفرد العادي يعدّل بياناته الشخصية بس
$canManage = $isAdmin || $isParent;

$allMembersStmt = $db->prepare("SELECT id, name, role_label FROM members WHERE id != ? ORDER BY name ASC");
$allMembersStmt->execute([$memberId]);
$otherMembers = $allMembersStmt->fetchAll(PDO::FETCH_ASSOC);

function fetchAssetsList(PDO $db): array
{
    try {
        return $db->query("
            SELECT id, file_path, type, created_at
            FROM assets
            WHERE type = 'image' OR type IS NULL OR type = ''
            ORDER BY id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function uploadMemberAvatar(PDO $db, array $file, int $familyId, int $userId): ?int
{
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException("فشل رفع الملف (رمز الخطأ: " . (int) $file["error"] . ").");
    }

    $tmp = $file["tmp_name"] ?? "";
    if (!is_uploaded_file($tmp)) {
        throw new RuntimeException("ملف الرفع غير صالح.");
    }

    $info = @getimagesize($tmp);
    if ($info === false) {
        throw new RuntimeException("الملف المرفوع ليس صورة صالحة.");
    }

    $extMap = [
        IMAGETYPE_JPEG => "jpg",
        IMAGETYPE_PNG  => "png",
        IMAGETYPE_WEBP => "webp",
        IMAGETYPE_GIF  => "gif",
    ];
    $ext = $extMap[$info[2]] ?? null;
    if (!$ext) {
        throw new RuntimeException("الصيغ المسموحة: JPG, PNG, WEBP, GIF.");
    }

    $uploadDir = __DIR__ . "/uploads/avatars";
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException("تعذر إنشاء مجلد uploads/avatars.");
    }

    $fileName = "member_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
    $relPath  = "uploads/avatars/" . $fileName;

    if (!move_uploaded_file($tmp, $uploadDir . "/" . $fileName)) {
        throw new RuntimeException("تعذر حفظ الصورة داخل uploads/avatars.");
    }

    $ins = $db->prepare("
        INSERT INTO assets (family_id, file_path, type, uploaded_by)
        VALUES (?, ?, 'image', ?)
    ");
    $ins->execute([$familyId, $relPath, $userId > 0 ? $userId : null]);

    return (int) $db->lastInsertId();
}

$photos = fetchAssetsList($db);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"] ?? "", $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $action = $_POST["action"] ?? "save";

    if ($action === "delete") {
        if (!$isAdmin) {
            http_response_code(403);
            exit("Forbidden");
        }
        $del = $db->prepare("DELETE FROM members WHERE id = ?");
        $del->execute([$memberId]);
        header("Location: members.php");
        exit;
    }

    $name        = trim($_POST["name"] ?? "");
    $roleLabel   = trim($_POST["role_label"] ?? "");
    $birthDate   = trim($_POST["birth_date"] ?? "");
    $parentId    = !empty($_POST["parent_id"]) ? (int) $_POST["parent_id"] : null;
    $avatarPhoto = !empty($_POST["avatar_photo_id"]) ? (int) $_POST["avatar_photo_id"] : null;
    $bio         = trim($_POST["bio"] ?? "");
    $likes       = trim($_POST["likes"] ?? "");
    $dislikes    = trim($_POST["dislikes"] ?? "");

    if ($parentId === $memberId) {
        $parentId = null;
    }

    $spouseId = !empty($_POST["spouse_id"]) ? (int) $_POST["spouse_id"] : null;
    if ($spouseId === $memberId) {
        $spouseId = null;
    }

    $showInMembers = $canManage ? (isset($_POST["show_in_members"]) ? 1 : 0) : (int) ($member["show_in_members"] ?? 1);

    if (!$canManage) {
        // نتجاهل أي قيمة مرسلة لهذي الخانات ونبقي القديم
        $roleLabel   = (string) ($member["role_label"] ?? "");
        $parentId    = $member["parent_id"] ? (int) $member["parent_id"] : null;
        $spouseId    = $member["spouse_id"] ? (int) $member["spouse_id"] : null;
        $avatarPhoto = $member["avatar_photo_id"] ? (int) $member["avatar_photo_id"] : null;
    }

    if ($name === "") {
        $error = ($lang === "ar") ? "الاسم مطلوب." : "Name is required.";
    } else {
        try {
            if (!empty($_FILES["avatar_file"]["name"])) {
                $familyId = (int) ($_SESSION["family_id"] ?? $member["family_id"] ?? 1);
                $uploadedId = uploadMemberAvatar($db, $_FILES["avatar_file"], $familyId, $currentUserId);
                if ($uploadedId !== null) {
                    $avatarPhoto = $uploadedId;
                }
            }

            $upd = $db->prepare("
                UPDATE members
                SET name = ?,
                    role_label = ?,
                    birth_date = ?,
                    parent_id = ?,
                    avatar_photo_id = ?,
                    bio = ?,
                    likes = ?,
                    dislikes = ?,
                    spouse_id = ?,
                    show_in_members = ?
                WHERE id = ?
            ");
            $upd->execute([
                $name,
                $roleLabel !== "" ? $roleLabel : null,
                $birthDate !== "" ? $birthDate : null,
                $parentId,
                $avatarPhoto,
                $bio !== "" ? $bio : null,
                $likes !== "" ? $likes : null,
                $dislikes !== "" ? $dislikes : null,
                $spouseId,
                $showInMembers,
                $memberId,
            ]);

            // نخلي الزواج من الطرفين: نشيل أي ارتباط قديم ونربط الزوج الجديد
            if ($canManage) {
                $db->prepare("UPDATE members SET spouse_id = NULL WHERE spouse_id = ? AND id != ?")
                   ->execute([$memberId, $spouseId ?? 0]);
                if ($spouseId) {
                    $db->prepare("UPDATE members SET spouse_id = ? WHERE id = ?")->execute([$memberId, $spouseId]);
                }
            }

            $stmt->execute([$memberId]);
            $member = $stmt->fetch(PDO::FETCH_ASSOC);
            $photos = fetchAssetsList($db);
            $message = ($lang === "ar") ? "تم حفظ التعديلات." : "Saved.";
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$roleOptions = [
    "father"   => "أب (father)",
    "mother"   => "أم (mother)",
    "son"      => "ابن (son)",
    "daughter" => "بنت (daughter)",
    "other"    => "أخرى (other)",
];
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($member["name"]); ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>
    <main>
        <h1><?php echo $lang === "ar" ? "تعديل ملف الفرد" : "Edit Member"; ?></h1>

        <?php if ($message !== ""): ?><p><?php echo htmlspecialchars($message); ?></p><?php endif; ?>
        <?php if ($error !== ""): ?><p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <input type="hidden" name="id" value="<?php echo $memberId; ?>">
            <input type="hidden" name="action" value="save">

            <p>
                <label><?php echo $lang === "ar" ? "الاسم" : "Name"; ?><br>
                    <input name="name" required value="<?php echo htmlspecialchars($member["name"] ?? ""); ?>">
                </label>
            </p>

            <?php if ($canManage): ?>
            <p>
                <label><?php echo $lang === "ar" ? "المكانة / الصفة" : "Role Label"; ?><br>
                    <select name="role_label">
                        <option value="">—</option>
                        <?php foreach ($roleOptions as $val => $label): ?>
                            <option value="<?php echo $val; ?>" <?php echo (($member["role_label"] ?? "") === $val) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <?php endif; ?>

            <p>
                <label><?php echo $lang === "ar" ? "تاريخ الميلاد" : "Birth Date"; ?><br>
                    <input type="date" name="birth_date" value="<?php echo htmlspecialchars($member["birth_date"] ?? ""); ?>">
                </label>
            </p>

            <?php if ($canManage): ?>
            <p>
                <label><?php echo $lang === "ar" ? "يتبع لمن (parent_id)" : "Parent / Reference"; ?><br>
                    <select name="parent_id">
                        <option value="">—</option>
                        <?php foreach ($otherMembers as $om): ?>
                            <?php $oid = (int) $om["id"]; ?>
                            <option value="<?php echo $oid; ?>" <?php echo ((int) ($member["parent_id"] ?? 0) === $oid) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($om["name"]); ?>
                                <?php if (!empty($om["role_label"])): ?>(<?php echo htmlspecialchars($om["role_label"]); ?>)<?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <?php endif; ?>

            <?php if ($canManage): ?>
            <p>
                <label><?php echo $lang === "ar" ? "الزوج / الزوجة" : "Spouse"; ?><br>
                    <select name="spouse_id">
                        <option value="">—</option>
                        <?php foreach ($otherMembers as $om): ?>
                            <?php $oid = (int) $om["id"]; ?>
                            <option value="<?php echo $oid; ?>" <?php echo ((int) ($member["spouse_id"] ?? 0) === $oid) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($om["name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <?php endif; ?>

            <p>
                <label><?php echo $lang === "ar" ? "رفع صورة جديدة" : "Upload Photo"; ?><br>
                    <input type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp,image/gif">
                </label>
            </p>

            <?php if ($canManage): ?>
            <p>
                <label><?php echo $lang === "ar" ? "أو اختر من الصور الموجودة" : "Or Pick Existing Asset"; ?><br>
                    <select name="avatar_photo_id">
                        <option value="">—</option>
                        <?php foreach ($photos as $p): ?>
                            <?php $pid = (int) $p["id"]; ?>
                            <option value="<?php echo $pid; ?>" <?php echo ((int) ($member["avatar_photo_id"] ?? 0) === $pid) ? "selected" : ""; ?>>
                                #<?php echo $pid; ?> — <?php echo htmlspecialchars((string) $p["file_path"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </p>
            <?php endif; ?>

            <p>
                <label><?php echo $lang === "ar" ? "نبذة (Bio)" : "Bio"; ?><br>
                    <textarea name="bio" rows="4"><?php echo htmlspecialchars($member["bio"] ?? ""); ?></textarea>
                </label>
            </p>

            <p>
                <label><?php echo $lang === "ar" ? "يحب (Likes)" : "Likes"; ?><br>
                    <textarea name="likes" rows="2"><?php echo htmlspecialchars($member["likes"] ?? ""); ?></textarea>
                </label>
            </p>

            <p>
                <label><?php echo $lang === "ar" ? "يكره (Dislikes)" : "Dislikes"; ?><br>
                    <textarea name="dislikes" rows="2"><?php echo htmlspecialchars($member["dislikes"] ?? ""); ?></textarea>
                </label>
            </p>

            <?php if ($canManage): ?>
            <p>
                <label>
                    <input type="checkbox" name="show_in_members" value="1" <?php echo !empty($member["show_in_members"]) ? "checked" : ""; ?>>
                    <?php echo $lang === "ar" ? "يظهر في صفحة أفراد العائلة" : "Show on the Members page"; ?>
                </label>
            </p>
            <?php endif; ?>

            <button type="submit"><?php echo $t["save"] ?? "حفظ"; ?></button>
            <a href="members.php"><?php echo $lang === "ar" ? "رجوع" : "Back"; ?></a>
        </form>

        <?php if ($isAdmin): ?>
            <form method="post" style="margin-top:20px;">
                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                <input type="hidden" name="id" value="<?php echo $memberId; ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" style="background:#a33;color:#fff;" data-confirm="<?php echo htmlspecialchars($lang === "ar" ? "حذف هذا الفرد نهائيًا؟" : "Delete this member permanently?"); ?>">
                    <?php echo $lang === "ar" ? "حذف الفرد" : "Delete Member"; ?>
                </button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>