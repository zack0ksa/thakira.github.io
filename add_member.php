<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

if (!$isAdmin && !$isParent) {
    http_response_code(403);
    exit($lang === "ar" ? "غير مصرح لك." : "Forbidden.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }
    $allowedRoles = ["father", "mother", "son", "daughter"];
    $roleLabel = in_array($_POST["role_label"] ?? "", $allowedRoles, true) ? $_POST["role_label"] : null;

    $stmt = $db->prepare("INSERT INTO members (name, birth_date, role_label, likes, dislikes) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        trim($_POST["name"]),
        $_POST["birth_date"] ?: null,
        $roleLabel,
        trim($_POST["likes"]) ?: null,
        trim($_POST["dislikes"]) ?: null,
    ]);
    header("Location: members.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head <?php include "pwa_head.php"; ?> >
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["add_member"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["add_member"]; ?></h1>
    </header>

    <main>
        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <p><label><?php echo $t["name"]; ?><br><input name="name" maxlength="100" required></label></p>
            <p><label><?php echo $t["birth_date"]; ?><br><input type="date" name="birth_date"></label></p>
            <p>
                <label><?php echo $t["member_role"]; ?><br>
                    <select name="role_label">
                        <option value="">—</option>
                        <option value="father"><?php echo $t["role_father"]; ?></option>
                        <option value="mother"><?php echo $t["role_mother"]; ?></option>
                        <option value="son"><?php echo $t["role_son"]; ?></option>
                        <option value="daughter"><?php echo $t["role_daughter"]; ?></option>
                    </select>
                </label>
            </p>
            <p><label><?php echo $t["likes"]; ?><br><textarea name="likes"></textarea></label></p>
            <p><label><?php echo $t["dislikes"]; ?><br><textarea name="dislikes"></textarea></label></p>
            <button><?php echo $t["save"]; ?></button>
            <a href="members.php"><?php echo $t["back"]; ?></a>
        </form>
    </main>
</body>
</html>