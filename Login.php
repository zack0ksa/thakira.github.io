<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require "lang.php";
require "theme.php";
require "db.php";

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }

    $login    = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $db->prepare("
        SELECT id, username, email, password_hash, role, family_id, member_id
        FROM users
        WHERE username = :login OR email = :login
        LIMIT 1
    ");
    $stmt->execute([":login" => $login]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user["password_hash"])) {
        session_regenerate_id(true);
        $_SESSION["user_id"]   = (int) $user["id"];
        $_SESSION["username"]  = $user["username"] ?: $user["email"];
        $_SESSION["role"]      = $user["role"] ?: "member";
        $_SESSION["family_id"] = isset($user["family_id"]) ? (int) $user["family_id"] : 1;
        $_SESSION["member_id"] = isset($user["member_id"]) && $user["member_id"] !== null
            ? (int) $user["member_id"]
            : null;

        header("Location: index.php");
        exit;
    }

    $error = ($lang === "ar")
        ? "بيانات الدخول غير صحيحة."
        : "Invalid username or password.";
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $lang === "ar" ? "تسجيل الدخول" : "Login"; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main>
        <h1><?php echo $lang === "ar" ? "تسجيل الدخول" : "Login"; ?></h1>
        <?php if ($error !== ""): ?>
            <p style="color:#d9534f;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <p>
                <label><?php echo $lang === "ar" ? "اسم المستخدم أو البريد" : "Username or Email"; ?><br>
                    <input name="username" required autocomplete="username">
                </label>
            </p>
            <p>
                <label><?php echo $lang === "ar" ? "كلمة المرور" : "Password"; ?><br>
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
            </p>
            <button type="submit"><?php echo $lang === "ar" ? "دخول" : "Sign In"; ?></button>
            <p><a href="register.php"><?php echo $lang === "ar" ? "عندي رمز دعوة" : "I have an invitation code"; ?></a></p>
        </form>
    </main>
</body>
</html>