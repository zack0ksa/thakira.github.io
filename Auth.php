<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role            =$_SESSION["role"] ?? "member";
$isAdmin         = ($role === "admin");
$isParent        = ($role === "parent");
$currentUserId   = (int)$_SESSION["user_id"];
$currentMemberId = isset($_SESSION["member_id"]) && $_SESSION["member_id"] !== null
    ? (int) $_SESSION["member_id"]
    : 0;

function canEditMember(int $memberId, bool$isAdmin, bool $isParent, int$currentMemberId): bool
{
    if ($isAdmin || $isParent) {
        return true;
    }
    return $currentMemberId > 0 && $currentMemberId ===$memberId;
}