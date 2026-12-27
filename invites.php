<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if (!$isAdmin && !$isParent) {
    header("Location: index.php");
    exit;
}

$tr = fn(string $ar, string $en) => $lang === "ar" ? $ar : $en;
$familyId = (int) ($_SESSION["family_id"] ?? 1);
$newCode = null;
$newFor = "";
$error = "";

// رمز من 8 خانات بدون الحروف المتشابهة (0/O و 1/I)
function makeCode(): string
{
    $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    $code = "";
    for ($i = 0; $i < 8; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }
    $action = $_POST["action"] ?? "";

    if ($action === "create") {
        $memberId = (int) ($_POST["member_id"] ?? 0);
        // ولي الأمر ينشئ دعوات أفراد فقط. المدير يقدر ينشئ ولي أمر
        $role = ($isAdmin && ($_POST["role"] ?? "") === "parent") ? "parent" : "member";

        $m = $db->prepare("SELECT name FROM members WHERE id = ?");
        $m->execute([$memberId]);
        $memberName = $m->fetchColumn();

        $taken = $db->prepare("SELECT 1 FROM users WHERE member_id = ?");
        $taken->execute([$memberId]);

        if ($memberName === false) {
            $error = $tr("اختر فردًا من القائمة.", "Pick a member from the list.");
        } elseif ($taken->fetchColumn()) {
            $error = $tr("هذا الفرد عنده حساب.", "This member already has an account.");
        } else {
            $code = makeCode();
            // نخزن بصمة الرمز (hash) مو الرمز نفسه
            $db->prepare("
                INSERT INTO invites (family_id, code_hash, role, member_id, created_by, expires_at)
                VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))
            ")->execute([$familyId, hash("sha256", $code), $role, $memberId, $currentUserId]);
            $newCode = substr($code, 0, 4) . "-" . substr($code, 4);
            $newFor = $memberName;
        }
    } elseif ($action === "revoke") {
        $stmt = $db->prepare("DELETE FROM invites WHERE id = ? AND used_at IS NULL AND (? = 1 OR created_by = ?)");
        $stmt->execute([(int) ($_POST["invite_id"] ?? 0), $isAdmin ? 1 : 0, $currentUserId]);
    }
}

// الأفراد اللي ما عندهم حساب ولا دعوة فعالة
$available = $db->query("
    SELECT id, name FROM members
    WHERE id NOT IN (SELECT member_id FROM users WHERE member_id IS NOT NULL)
      AND id NOT IN (SELECT member_id FROM invites WHERE used_at IS NULL AND expires_at > NOW() AND member_id IS NOT NULL)
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$list = $db->prepare("
    SELECT i.id, i.role, i.created_at, i.expires_at, i.used_at, i.created_by, m.name AS member_name,
           (i.used_at IS NULL AND i.expires_at <= NOW()) AS expired
    FROM invites i
    LEFT JOIN members m ON m.id = i.member_id
    WHERE i.family_id = ? AND (? = 1 OR i.created_by = ?)
    ORDER BY i.id DESC LIMIT 50
");
$list->execute([$familyId, $isAdmin ? 1 : 0, $currentUserId]);
$invites = $list->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $tr("دعوات الأفراد", "Invitations"); ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>
    <header>
        <h1><?php echo $tr("دعوات الأفراد", "Invitations"); ?></h1>
        <p><?php echo $tr("أعطِ الفرد رمزًا، وهو ينشئ حسابه بنفسه.", "Give a member a code and they create their own account."); ?></p>
    </header>

    <main>
        <?php if ($newCode): ?>
            <section>
                <h2><?php echo $tr("رمز الدعوة لـ", "Invitation code for"); ?> <?php echo htmlspecialchars($newFor); ?></h2>
                <p style="font-size:2em; letter-spacing:.15em; direction:ltr; text-align:center;"><strong><?php echo $newCode; ?></strong></p>
                <p><?php echo $tr(
                    "انسخه وأرسله له الحين. ما يظهر مرة ثانية، وصلاحيته 7 أيام ويستخدم مرة وحدة.",
                    "Copy and send it now. It will not be shown again. Valid for 7 days, single use."
                ); ?></p>
                <p><?php echo $tr("يسجّل من:", "They sign up at:"); ?> <code>register.php</code></p>
            </section>
        <?php endif; ?>
        <?php if ($error !== ""): ?><p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <section>
            <h2><?php echo $tr("دعوة جديدة", "New invitation"); ?></h2>
            <?php if (!$available): ?>
                <p><?php echo $tr("كل الأفراد عندهم حسابات أو دعوات. أضف فردًا جديدًا من صفحة الأفراد.", "Every member has an account or a pending invite. Add a new member first."); ?></p>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                    <input type="hidden" name="action" value="create">
                    <p>
                        <label><?php echo $tr("الفرد", "Member"); ?><br>
                            <select name="member_id" required>
                                <option value="">—</option>
                                <?php foreach ($available as $a): ?>
                                    <option value="<?php echo (int) $a["id"]; ?>"><?php echo htmlspecialchars($a["name"]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </p>
                    <?php if ($isAdmin): ?>
                        <p>
                            <label><?php echo $tr("نوع الحساب", "Account type"); ?><br>
                                <select name="role">
                                    <option value="member"><?php echo $tr("فرد", "Member"); ?></option>
                                    <option value="parent"><?php echo $tr("ولي أمر", "Parent"); ?></option>
                                </select>
                            </label>
                        </p>
                    <?php endif; ?>
                    <button><?php echo $tr("إنشاء رمز", "Create code"); ?></button>
                </form>
            <?php endif; ?>
        </section>

        <section>
            <h2><?php echo $tr("الدعوات", "Invitations"); ?></h2>
            <?php if (!$invites): ?><p><?php echo $tr("ما فيه دعوات للحين.", "No invitations yet."); ?></p><?php endif; ?>
            <?php foreach ($invites as $i): ?>
                <p>
                    <strong><?php echo htmlspecialchars($i["member_name"] ?? "—"); ?></strong>
                    — <small><?php echo $i["role"] === "parent" ? $tr("ولي أمر", "Parent") : $tr("فرد", "Member"); ?></small>
                    —
                    <?php if ($i["used_at"]): ?>
                        <small><?php echo $tr("استُخدم", "Used"); ?></small>
                    <?php elseif ($i["expired"]): ?>
                        <small><?php echo $tr("منتهي", "Expired"); ?></small>
                    <?php else: ?>
                        <small><?php echo $tr("ينتهي", "Expires"); ?> <?php echo htmlspecialchars(substr($i["expires_at"], 0, 10)); ?></small>
                    <?php endif; ?>
                    <?php if (!$i["used_at"]): ?>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                            <input type="hidden" name="action" value="revoke">
                            <input type="hidden" name="invite_id" value="<?php echo (int) $i["id"]; ?>">
                            <button><?php echo $tr("إلغاء", "Revoke"); ?></button>
                        </form>
                    <?php endif; ?>
                </p>
            <?php endforeach; ?>
        </section>
    </main>
</body>
</html>