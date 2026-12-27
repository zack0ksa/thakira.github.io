

<?php

date_default_timezone_set("Asia/Riyadh");

$allowedThemes = ["auto", "light", "dark"];

if (isset($_GET["theme"]) && in_array($_GET["theme"], $allowedThemes, true)) {
    $themeMode = $_GET["theme"];
    setcookie("thakira_theme", $themeMode, [
        "expires"  => time() + 60 * 60 * 24 * 365,
        "path"     => "/",
        "samesite" => "Lax",
    ]);
} else {
    $cookieTheme = $_COOKIE["thakira_theme"] ?? "auto";
    $themeMode = in_array($cookieTheme, $allowedThemes, true) ? $cookieTheme : "auto";
}

if ($themeMode === "auto") {
    $hour = (int) date("G"); // 0 - 23 حسب توقيت السيرفر
    $activeTheme = ($hour >= 6 && $hour < 18) ? "light" : "dark";
} else {
    $activeTheme = $themeMode;
}