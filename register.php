<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require "lang.php";
require "theme.php";
require "db.php";

if (!empty($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}
if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

$tr = fn(string $ar, string $en) => $lang === "ar" ? $ar : $en;
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    // حماية من تخمين الرموز: 5 محاولات غلط ثم قفل 10 دقايق
    if (($_SESSION["reg_lock"] ?? 0) > time()) {
        $error = $tr("محاولات كثيرة. جرّب بعد شوي.", "Too many attempts. Try again later.");
    } else {
        $code     = strtoupper(preg_replace("/[^A-Za-z0-9]/", "", $_POST["code"] ?? ""));
        $username = trim($_POST["username"] ?? "");
        $email    = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";
        $confirm  = $_POST["confirm"] ?? "";

        if ($username === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = $tr("اكتب اسم مستخدم وبريد صحيح.", "Enter a username and a valid email.");
        } elseif (strlen($password) < 8) {
            $error = $tr("كلمة المرور 8 خانات على الأقل.", "Password must be at least 8 characters.");
        } elseif ($password !== $confirm) {
            $error = $tr("كلمتا المرور غير متطابقتين.", "Passwords do not match.");
        } else {
            $db->beginTransaction();
            $stmt = $db->prepare("
                SELECT * FROM invites
                WHERE code_hash = ? AND used_at IS NULL AND expires_at > NOW()
                FOR UPDATE
            ");
            $stmt->execute([hash("sha256", $code)]);
            $invite = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$invite) {
                $db->rollBack();
                $_SESSION["reg_fail"] = ($_SESSION["reg_fail"] ?? 0) + 1;
                if ($_SESSION["reg_fail"] >= 5) {
                    $_SESSION["reg_lock"] = time() + 600;
                    $_SESSION["reg_fail"] = 0;
                }
                sleep(1);
                $error = $tr("الرمز غير صحيح أو منتهي.", "Invalid or expired code.");
            } else {
                $dup = $db->prepare("SELECT 1 FROM users WHERE username = ? OR email = ? OR member_id = ? LIMIT 1");
                $dup->execute([$username, $email, $invite["member_id"]]);
                if ($dup->fetchColumn()) {
                    $db->rollBack();
                    $error = $tr("اسم المستخدم أو البريد مستخدم.", "Username or email already in use.");
                } else {
                    $db->prepare("
                        INSERT INTO users (username, email, password_hash, role, family_id, member_id)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ")->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $invite["role"], $invite["family_id"], $invite["member_id"]]);
                    $userId = (int) $db->lastInsertId();

                    $db->prepare("UPDATE invites SET used_at = NOW(), used_by = ? WHERE id = ?")->execute([$userId, $invite["id"]]);
                    $db->commit();

                    // ندخله مباشرة
                    session_regenerate_id(true);
                    $_SESSION["user_id"]   = $userId;
                    $_SESSION["username"]  = $username;
                    $_SESSION["role"]      = $invite["role"];
                    $_SESSION["family_id"] = (int) $invite["family_id"];
                    $_SESSION["member_id"] = $invite["member_id"] !== null ? (int) $invite["member_id"] : null;
                    $_SESSION["csrf"]      = bin2hex(random_bytes(32));
                    header("Location: index.php");
                    exit;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $tr("إنشاء حساب", "Create account"); ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main>
        <h1><?php echo $tr("إنشاء حساب", "Create account"); ?></h1>
        <p><?php echo $tr("تحتاج رمز دعوة من ولي أمرك.", "You need an invitation code from your parent."); ?></p>
        <?php if ($error !== ""): ?><p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <p><label><?php echo $tr("رمز الدعوة", "Invitation code"); ?><br>
                <input name="code" required maxlength="12" autocomplete="off" style="direction:ltr; text-transform:uppercase;" placeholder="XXXX-XXXX"></label></p>
            <p><label><?php echo $tr("اسم المستخدم", "Username"); ?><br>
                <input name="username" required maxlength="50" autocomplete="username"></label></p>
            <p><label><?php echo $tr("البريد الإلكتروني", "Email"); ?><br>
                <input type="email" name="email" required maxlength="150" autocomplete="email"></label></p>
            <p><label><?php echo $tr("كلمة المرور", "Password"); ?><br>
                <input type="password" name="password" required minlength="8" autocomplete="new-password"></label></p>
            <p><label><?php echo $tr("تأكيد كلمة المرور", "Confirm password"); ?><br>
                <input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label></p>
            <button><?php echo $tr("إنشاء الحساب", "Create account"); ?></button>
            <a href="login.php"><?php echo $tr("عندي حساب", "I have an account"); ?></a>
        </form>
    </main>
</body>
</html>