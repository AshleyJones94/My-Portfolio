<?php
// unsubscribe.php — the link you put in every newsletter:
//   https://YOUR-SITE/unsubscribe.php?token=THEIR_UNSUBSCRIBE_TOKEN

declare(strict_types=1);

const DB_CONFIG = __DIR__ . '/../db-config.php';

$token = (string)($_GET['token'] ?? '');
$done  = false;

if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    try {
        $db  = require DB_CONFIG;
        $pdo = new PDO(
            "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
            $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $stmt = $pdo->prepare(
            'UPDATE newsletter_subscribers
             SET unsubscribed_at = COALESCE(unsubscribed_at, NOW())
             WHERE unsubscribe_token = ?'
        );
        $stmt->execute([$token]);
        // Done if the token belongs to a subscriber (already unsubscribed counts too)
        $check = $pdo->prepare('SELECT 1 FROM newsletter_subscribers WHERE unsubscribe_token = ?');
        $check->execute([$token]);
        $done = (bool)$check->fetchColumn();
    } catch (Throwable $e) {
        error_log('Unsubscribe error: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/stylesheet.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700&display=swap" rel="stylesheet">
    <title>Unsubscribe</title>
</head>
<body>
    <section style="padding:8rem 2rem;text-align:center;">
        <?php if ($done): ?>
            <h2 class="color-1">You’ve been unsubscribed</h2>
            <p class="color-1" style="display:block;">You won’t receive any more newsletters from me.</p>
        <?php else: ?>
            <h2 class="color-1">Something went wrong</h2>
            <p class="color-1" style="display:block;">This unsubscribe link didn’t work. Please reply to any newsletter and I’ll remove you myself.</p>
        <?php endif; ?>
        <p style="display:block;margin-top:2rem;"><a class="btn btn-1" href="/index.html">Back to the website</a></p>
    </section>
</body>
</html>
