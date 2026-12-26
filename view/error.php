<?php
/** @var int $code */
/** @var string $title */
/** @var string $message */
include BASE_PATH . '/template/header.php';
?>
<main class="container page">
    <section class="card error-card">
        <p class="eyebrow">Error <?= e($code) ?></p>
        <h1><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <p><a class="btn btn-primary" href="<?= e(url('/')) ?>">Back to home</a></p>
    </section>
</main>
<?php include BASE_PATH . '/template/footer.php'; ?>
