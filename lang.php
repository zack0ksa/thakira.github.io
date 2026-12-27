<?php
// اللغات المدعومة. لغة جديدة = ملف جديد + إضافتها هنا
$languages = ["ar", "en"];

$lang = $_GET["lang"] ?? $_COOKIE["lang"] ?? "ar";
if (!in_array($lang, $languages, true)) {
    $lang = "ar";
}
setcookie("lang", $lang, time() + 60 * 60 * 24 * 365, "/"); // يتذكر اختيارك سنة

$t = require __DIR__ . "/$lang.php";
$dir = $lang === "ar" ? "rtl" : "ltr";
