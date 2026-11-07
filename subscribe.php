<?php
// subscribe.php — handles the Subscribe box in the footer of every page.
// Saves the email address to the newsletter_subscribers table.

declare(strict_types=1);

const DB_CONFIG = __DIR__ . '/../db-config.php';   // same login details as contact.php

// Pages allowed to send the form, and where visitors return to afterwards.
const ALLOWED_PAGES = ['/', '/index.html', '/about.html', '/skills.html', '/projects.html',
                       '/contact-me.html', '/privacy-policy.html', '/cookie-policy.html',
                       '/terms-of-service.html', '/disclaimer.html', '/accessibility-statement.html'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$page = (string)($_POST['return_to'] ?? '/');
if (!in_array($page, ALLOWED_PAGES, true)) {
    $page = '/';
}

function finish(string $page, string $status): never {
    header('Location: ' . $page . '?' . $status . '=1#subscribe', true, 303);
    exit;
}

// Honeypot filled in = bot. Pretend success.
if (!empty($_POST['website'])) {
    finish($page, 'subscribed');
}

$email = trim((string)($_POST['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    finish($page, 'subscribe_error');
}

try {
    $db  = require DB_CONFIG;
    $pdo = new PDO(
        "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
        $db['user'], $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    // New address: add it. Existing address: re-subscribe it if they'd unsubscribed.
    $pdo->prepare(
        'INSERT INTO newsletter_subscribers (email, source, unsubscribe_token)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE unsubscribed_at = NULL'
    )->execute([mb_strtolower($email), 'Footer subscribe box', bin2hex(random_bytes(16))]);

    finish($page, 'subscribed');
} catch (Throwable $e) {
    error_log('Subscribe error: ' . $e->getMessage());   // shows in Plesk > Logs
    finish($page, 'subscribe_error');
}
