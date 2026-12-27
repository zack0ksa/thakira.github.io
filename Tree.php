<?php
require "auth.php";
require "lang.php";
require "theme.php";
require "db.php";

$canAdd = !empty($isAdmin) || !empty($isParent);

// نصوص الصفحة هنا عشان ما نلمس ar.php و en.php
$L = $lang === "ar" ? [
    "add" => "إضافة شخص للشجرة", "name" => "الاسم", "birth" => "تاريخ الميلاد",
    "parent" => "ابن/بنت لـ", "spouse" => "زوج/زوجة لـ", "parent_of" => "أب/أم لـ",
    "none" => "—", "save" => "إضافة", "hint" => "اسحب لتحريك الخريطة. بزر + و − أو بالقرص (أو Ctrl مع العجلة) للتكبير.",
    "fit" => "ملاءمة", "empty" => "ما فيه أفراد للحين", "details" => "التفاصيل", "age" => "العمر", "likes" => "يحب",
] : [
    "add" => "Add a person", "name" => "Name", "birth" => "Date of birth",
    "parent" => "Child of", "spouse" => "Spouse of", "parent_of" => "Parent of",
    "none" => "—", "save" => "Add", "hint" => "Drag to move. Use + / − or pinch (or Ctrl + wheel) to zoom.",
    "fit" => "Fit", "empty" => "No members yet", "details" => "Details", "age" => "Age", "likes" => "Likes",
];

$exists = function (?int $id) use ($db): ?int {
    if (!$id) {
        return null;
    }
    $s = $db->prepare("SELECT id FROM members WHERE id = ?");
    $s->execute([$id]);
    return $s->fetchColumn() ? $id : null;
};

if ($_SERVER["REQUEST_METHOD"] === "POST" && $canAdd) {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        exit("Invalid request");
    }
    $name = trim($_POST["name"] ?? "");
    if ($name !== "") {
        $parentId = $exists((int) ($_POST["parent_id"] ?? 0));
        $spouseId = $exists((int) ($_POST["spouse_id"] ?? 0));
        $parentOf = $exists((int) ($_POST["parent_of"] ?? 0));

        $db->prepare("INSERT INTO members (family_id, name, birth_date, parent_id, spouse_id, show_in_members) VALUES (?, ?, ?, ?, ?, 0)")
           ->execute([(int) ($_SESSION["family_id"] ?? 1), $name, $_POST["birth_date"] ?: null, $parentId, $spouseId]);
        $newId = (int) $db->lastInsertId();

        // لو هو أب/أم لشخص موجود: نربطه بدون ما نغير أب سابق
        if ($parentOf) {
            $db->prepare("UPDATE members SET parent_id = ? WHERE id = ? AND parent_id IS NULL")->execute([$newId, $parentOf]);
        }
    }
    header("Location: tree.php");
    exit;
}

$rows = $db->query("
    SELECT id, name, birth_date, parent_id, spouse_id, bio, likes, avatar_photo_id
    FROM members ORDER BY birth_date IS NULL, birth_date, id
")->fetchAll(PDO::FETCH_ASSOC);

$byId = [];
foreach ($rows as $r) {
    $byId[(int) $r["id"]] = $r;
}
$hasParent = fn(array $r) => $r["parent_id"] && isset($byId[(int) $r["parent_id"]]) && (int) $r["parent_id"] !== (int) $r["id"];

// الزواج يتخزن عند طرف واحد، ونقرأه من الاتجاهين
$spouseOf = [];
foreach ($rows as $r) {
    $a = (int) $r["id"];
    $b = (int) $r["spouse_id"];
    if ($b && $b !== $a && isset($byId[$b])) {
        $spouseOf[$a] ??= $b;
        $spouseOf[$b] ??= $a;
    }
}

$children = [];
foreach ($rows as $r) {
    if ($hasParent($r)) {
        $children[(int) $r["parent_id"]][] = $r;
    }
}

// الجذور: اللي ما له أب، وما يكون طرف ثاني في زوجين (الأساسي هو اللي له أب أو الأصغر رقمًا)
$roots = [];
foreach ($rows as $r) {
    $id = (int) $r["id"];
    if ($hasParent($r)) {
        continue;
    }
    $s = $spouseOf[$id] ?? null;
    if ($s && ($hasParent($byId[$s]) || $s < $id)) {
        continue;
    }
    $roots[] = $r;
}

$ctx = ["byId" => $byId, "children" => $children, "spouseOf" => $spouseOf, "shown" => [], "dir" => $dir, "L" => $L];

function card(array $m, array $L): void
{
    $age = $m["birth_date"] ? date_diff(date_create($m["birth_date"]), date_create())->y : null; ?>
    <div class="node" tabindex="0">
        <div class="node-head">
            <?php if ($m["avatar_photo_id"]): ?>
                <img src="avatar.php?id=<?php echo (int) $m["avatar_photo_id"]; ?>" alt="" loading="lazy" draggable="false">
            <?php endif; ?>
            <strong><?php echo htmlspecialchars($m["name"]); ?></strong>
        </div>
        <div class="node-info">
            <?php if ($age !== null): ?><p><?php echo $L["age"]; ?>: <?php echo $age; ?></p><?php endif; ?>
            <?php if ($m["likes"]): ?><p><?php echo $L["likes"]; ?>: <?php echo htmlspecialchars($m["likes"]); ?></p><?php endif; ?>
            <?php if ($m["bio"]): ?><p><?php echo htmlspecialchars(mb_strimwidth($m["bio"], 0, 90, "…")); ?></p><?php endif; ?>
            <a href="members.php"><?php echo $L["details"]; ?></a>
        </div>
    </div>
    <?php
}

function renderNode(array $m, array &$ctx): void
{
    $id = (int) $m["id"];
    if (isset($ctx["shown"][$id])) { // حماية من الدوران
        return;
    }
    $ctx["shown"][$id] = true;

    $partner = null;
    $sid = $ctx["spouseOf"][$id] ?? null;
    if ($sid && !isset($ctx["shown"][$sid])) {
        $partner = $ctx["byId"][$sid];
        $ctx["shown"][$sid] = true;
    }

    // أولاد الزوجين مع بعض، من الأكبر
    $kids = array_merge($ctx["children"][$id] ?? [], $sid ? ($ctx["children"][$sid] ?? []) : []);
    usort($kids, fn($a, $b) => [$a["birth_date"] === null, $a["birth_date"], $a["id"]] <=> [$b["birth_date"] === null, $b["birth_date"], $b["id"]]);
    if ($ctx["dir"] === "rtl") {
        $kids = array_reverse($kids);
    }
    ?>
    <li>
        <div class="couple">
            <?php if ($partner && $ctx["dir"] === "rtl"): card($partner, $ctx["L"]); ?><span class="knot">♥</span><?php endif; ?>
            <?php card($m, $ctx["L"]); ?>
            <?php if ($partner && $ctx["dir"] !== "rtl"): ?><span class="knot">♥</span><?php card($partner, $ctx["L"]); endif; ?>
        </div>
        <?php if ($kids): ?>
            <ul><?php foreach ($kids as $c) { renderNode($c, $ctx); } ?></ul>
        <?php endif; ?>
    </li>
    <?php
}

if ($dir === "rtl") {
    $roots = array_reverse($roots);
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $dir; ?>" data-theme="<?php echo $activeTheme; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $t["tree"]; ?> | <?php echo $t["site"]; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="tree.css">
</head>
<body>
    <?php include "nav.php"; ?>

    <header>
        <h1><?php echo $t["tree"]; ?></h1>
        <p><?php echo $t["tree_text"]; ?></p>
    </header>

    <main>
        <?php if ($canAdd): ?>
            <details class="add-panel">
                <summary>+ <?php echo $L["add"]; ?></summary>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
                    <p><label><?php echo $L["name"]; ?><br><input name="name" maxlength="100" required></label></p>
                    <p><label><?php echo $L["birth"]; ?><br><input type="date" name="birth_date"></label></p>
                    <?php foreach (["parent_id" => "parent", "spouse_id" => "spouse", "parent_of" => "parent_of"] as $field => $label): ?>
                        <p><label><?php echo $L[$label]; ?><br>
                            <select name="<?php echo $field; ?>">
                                <option value=""><?php echo $L["none"]; ?></option>
                                <?php foreach ($rows as $r): ?>
                                    <option value="<?php echo (int) $r["id"]; ?>"><?php echo htmlspecialchars($r["name"]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label></p>
                    <?php endforeach; ?>
                    <button><?php echo $L["save"]; ?></button>
                </form>
            </details>
        <?php endif; ?>
        <p><small><?php echo $L["hint"]; ?></small></p>
    </main>

    <?php if (!$rows): ?>
        <p style="text-align:center"><?php echo $L["empty"]; ?></p>
    <?php else: ?>
        <div class="viewport" id="vp">
            <div class="controls">
                <button type="button" id="zin">+</button>
                <button type="button" id="zout">−</button>
                <button type="button" id="zfit"><?php echo $L["fit"]; ?></button>
            </div>
            <div class="canvas" id="canvas">
                <ul class="tree"><?php foreach ($roots as $root) { renderNode($root, $ctx); } ?></ul>
            </div>
        </div>
    <?php endif; ?>

    <script src="js/tree.js" defer></script>
</body>
</html>