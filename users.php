<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if (!$isAdmin) {
    header("Location: index.php");
    exit;
}

$allowedRoles = ["admin", "parent", "member"];
$defaultFamilyId = (int) ($_SESSION["family_id"] ?? 1);
$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "create") {
        $username = trim($_POST["username"] ?? "");
        $email    = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";
        $role     = in_array($_POST["role"] ?? "", $allowedRoles, true) ? $_POST["role"] : "member";
        $familyId = max(1, (int) ($_POST["family_id"] ?? $defaultFamilyId));
        $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;

        if ($username === "" || $email === "" || strlen($password) < 6) {
            $error = ($lang === "ar")
                ? "أدخل اسم المستخدم والبريد وكلمة مرور لا تقل عن 6 أحرف."
                : "Enter username, email, and a password of at least 6 characters.";
        } else {
            $check = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
            $check->execute([$username, $email]);
            if ($check->fetchColumn()) {
                $error = ($lang === "ar") ? "اسم المستخدم أو البريد مستخدم مسبقًا." : "Username or email already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("
                    INSERT INTO users (username, email, password_hash, role, family_id, member_id)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$username, $email, $hash, $role, $familyId, $memberId]);
                $message = ($lang === "ar") ? "تم إنشاء الحساب بنجاح." : "Account created successfully.";
            }
        }
    } elseif ($action === "update") {
        $userId   = (int) ($_POST["user_id"] ?? 0);
        $role     = in_array($_POST["role"] ?? "", $allowedRoles, true) ? $_POST["role"] : "member";
        $memberId = !empty($_POST["member_id"]) ? (int) $_POST["member_id"] : null;

        if ($userId > 0) {
            $stmt = $db->prepare("UPDATE users SET role = ?, member_id = ? WHERE id = ?");
            $stmt->execute([$role, $memberId, $userId]);
            $message = ($lang === "ar") ? "تم تحديث الحساب." : "Account updated.";
        }
    } elseif ($action === "delete") {
        $userId = (int) ($_POST["user_id"] ?? 0);
        if ($userId === $currentUserId) {
            $error = ($lang === "ar") ? "لا يمكنك حذف حسابك الحالي." : "You cannot delete your own account.";
        } elseif ($userId > 0) {
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $message = ($lang === "ar") ? "تم حذف الحساب." : "Account deleted.";
        }
    }
}

$members = $db->query("SELECT id, name FROM members ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$users = $db->query("
    SELECT u.id, u.username, u.email, u.role, u.family_id, u.member_id, m.name AS member_name
    FROM users u
    LEFT JOIN members m ON m.id = u.member_id
    ORDER BY u.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$roleLabels = [
    "admin"  => $lang === "ar" ? "أدمن" : "Admin",
    "parent" => $lang === "ar" ? "ولي أمر" : "Parent",
    "member" => $lang === "ar" ? "فرد" : "Member",
];
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $lang === "ar" ? "إدارة المستخدمين" : "Users"; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>
    <header>
        <h1><?php echo $lang === "ar" ? "إدارة المستخدمين والصلاحيات" : "Users & Roles"; ?></h1>
    </header>
    <main>
        <?php if ($message !== ""): ?><section><p><?php echo htmlspecialchars($message); ?></p></section><?php endif; ?>
        <?php if ($error !== ""): ?><section><p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p></section><?php endif; ?>

        <section>
            <h2><?php echo $lang === "ar" ? "إضافة حساب جديد" : "Add Account"; ?></h2>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="family_id" value="<?php echo $defaultFamilyId; ?>">

                <p>
                    <label><?php echo $lang === "ar" ? "اسم المستخدم" : "Username"; ?><br>
                        <input name="username" required maxlength="50">
                    </label>
                </p>
                <p>
                    <label><?php echo $lang === "ar" ? "البريد الإلكتروني" : "Email"; ?><br>
                        <input type="email" name="email" required maxlength="150">
                    </label>
                </p>
                <p>
                    <label><?php echo $lang === "ar" ? "كلمة المرور" : "Password"; ?><br>
                        <input type="password" name="password" required minlength="6">
                    </label>
                </p>
                <p>
                    <label><?php echo $lang === "ar" ? "الدور" : "Role"; ?><br>
                        <select name="role">
                            <option value="member"><?php echo $roleLabels["member"]; ?></option>
                            <option value="parent"><?php echo $roleLabels["parent"]; ?></option>
                            <option value="admin"><?php echo $roleLabels["admin"]; ?></option>
                        </select>
                    </label>
                </p>
                <p>
                    <label><?php echo $lang === "ar" ? "ربط بفرد من العائلة" : "Link to Family Member"; ?><br>
                        <select name="member_id">
                            <option value="">—</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?php echo (int) $m["id"]; ?>"><?php echo htmlspecialchars($m["name"]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </p>
                <button type="submit"><?php echo $lang === "ar" ? "إنشاء الحساب" : "Create Account"; ?></button>
            </form>
        </section>

        <section>
            <h2><?php echo $lang === "ar" ? "الحسابات الحالية" : "Existing Accounts"; ?></h2>
            <?php foreach ($users as $u): ?>
                <?php $uid = (int) $u["id"]; ?>
                <section class="member-card">
                    <p>
                        <strong><?php echo htmlspecialchars($u["username"] ?: $u["email"]); ?></strong>
                        — <small><?php echo htmlspecialchars($u["email"]); ?></small>
                        — <small><?php echo htmlspecialchars($roleLabels[$u["role"]] ?? $u["role"]); ?></small>
                        <?php if (!empty($u["member_name"])): ?>
                            — <small><?php echo htmlspecialchars($u["member_name"]); ?></small>
                        <?php endif; ?>
                    </p>

                    <form method="post" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="user_id" value="<?php echo $uid; ?>">

                        <select name="role" style="width:auto;">
                            <?php foreach ($allowedRoles as $r): ?>
                                <option value="<?php echo $r; ?>" <?php echo $u["role"] === $r ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($roleLabels[$r]); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <select name="member_id" style="width:auto;">
                            <option value="">—</option>
                            <?php foreach ($members as $m): ?>
                                <?php $mid = (int) $m["id"]; ?>
                                <option value="<?php echo $mid; ?>" <?php echo ((int) $u["member_id"]) === $mid ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($m["name"]); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit"><?php echo $t["save"]; ?></button>
                    </form>

                    <?php if ($uid !== $currentUserId): ?>
                        <form method="post" style="margin-top:8px;">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                            <button type="submit" data-confirm="<?php echo htmlspecialchars($t["confirm_delete"] ?? "Delete?"); ?>">
                                <?php echo $t["delete"] ?? "Delete"; ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </section>
    </main>
</body>
</html>