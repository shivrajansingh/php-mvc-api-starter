<?php
/** @var string|null $title */
/** @var array|null $user */
/** @var bool|null $authenticated */
$appName = (string) config('app.name', 'PHP MVC API Starter');
$pageTitle = isset($title) && $title !== '' ? $title . ' · ' . $appName : $appName;
$isAuthenticated = !empty($authenticated) && !empty($user);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
    <script src="<?= e(url('/assets/app.js')) ?>" defer></script>
</head>
<body data-authenticated="<?= $isAuthenticated ? '1' : '0' ?>" data-api-base="<?= e(url('/api')) ?>">
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>"><span class="brand-mark" aria-hidden="true">M</span><?= e($appName) ?></a>
        <nav class="site-nav" aria-label="Primary">
        <?php if ($isAuthenticated): ?>
            <span class="user-chip"><?= e($user['name']) ?> <span class="muted">&lt;<?= e($user['email']) ?>&gt;</span></span>
            <form method="post" action="<?= e(url('/auth/logout')) ?>" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="btn btn-ghost">Sign out</button>
            </form>
        <?php else: ?>
            <a class="nav-link" href="#api">API</a>
            <a class="nav-link" href="#sign-in">Sign in</a>
        <?php endif; ?>
        </nav>
    </div>
</header>
