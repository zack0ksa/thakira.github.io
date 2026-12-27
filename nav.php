<?php
$logoSrc = ($activeTheme === "dark") ? "assets/logo-dark.png" : "assets/logo-light.png";
$queryBase = $_GET;
unset($queryBase["theme"]);

$buildThemeUrl = function (string $mode) use ($queryBase): string {
    $params = array_merge($queryBase, ["theme" => $mode]);
    return "?" . http_build_query($params);
};
?>

<nav class="site-nav" aria-label="Primary navigation">
    <div class="nav-top">
        <a class="brand" href="index.php">
            <img src="<?php echo htmlspecialchars($logoSrc); ?>" alt="<?php echo htmlspecialchars($t["logo_alt"]); ?>" width="36" height="36">
            <span><?php echo htmlspecialchars($t["site"]); ?></span>
        </a>

        <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="navDrawer" aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>

    <div class="nav-drawer" id="navDrawer">
        <div class="nav-links">
            <a href="index.php"><?php echo $t["home"]; ?></a>
            <a href="members.php"><?php echo $t["members"]; ?></a>
            <a href="stories.php"><?php echo $t["stories"]; ?></a>
            <a href="voices.php"><?php echo $t["voices"]; ?></a>
            <a href="tree.php"><?php echo $t["tree"]; ?></a>
            <?php if (!empty($isAdmin) || !empty($isParent)): ?>
                <a href="invites.php"><?php echo $lang === "ar" ? "الدعوات" : "Invitations"; ?></a>
            <?php endif; ?>
        </div>

        <div class="nav-controls">
            <span class="theme-switch" role="group" aria-label="Theme">
                <a href="<?php echo htmlspecialchars($buildThemeUrl("auto")); ?>" class="<?php echo $themeMode === "auto" ? "active" : ""; ?>"><?php echo $t["theme_auto"]; ?></a>
                <a href="<?php echo htmlspecialchars($buildThemeUrl("light")); ?>" class="<?php echo $themeMode === "light" ? "active" : ""; ?>"><?php echo $t["theme_light"]; ?></a>
                <a href="<?php echo htmlspecialchars($buildThemeUrl("dark")); ?>" class="<?php echo $themeMode === "dark" ? "active" : ""; ?>"><?php echo $t["theme_dark"]; ?></a>
            </span>
            <a href="?lang=<?php echo $lang === "ar" ? "en" : "ar"; ?>"><?php echo $t["switch"]; ?></a>
            <a href="logout.php"><?php echo $t["logout"]; ?></a>
        </div>
    </div>
</nav>

<script>
(() => {
    const nav = document.currentScript.previousElementSibling;
    const toggle = nav?.querySelector(".nav-toggle");
    const drawer = nav?.querySelector(".nav-drawer");
    if (!toggle || !drawer) return;

    toggle.addEventListener("click", () => {
        const isOpen = drawer.classList.toggle("is-open");
        toggle.setAttribute("aria-expanded", String(isOpen));
    });
})();


</script>

<script src="js/app.js" defer></script>