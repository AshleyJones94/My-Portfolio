<?php
// contact.php — handles the contact form on the home page and the Contact Me page.
// Saves each submission to the database, then emails it to you.
// PHPMailer is installed through Plesk's PHP Composer.

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/autoload.php';

// ---- Settings ------------------------------------------------------------
const FROM_ADDRESS = 'ashley.jones@boring-robinson.217-194-210-16.plesk.page';   // the mailbox you created in Plesk > Mail
const SEND_TO      = 'ashley.rj@icloud.com';       // where enquiries should arrive

// Database login details live outside the website folder (see db-config.php)
const DB_CONFIG = __DIR__ . '/../db-config.php';

// Pages allowed to send the form, and where visitors return to afterwards.
const ALLOWED_PAGES = ['/', '/index.html', '/contact-me.html'];

// Choices allowed in "How did you hear about me?" (must match the form's option values)
const HEARD_OPTIONS = ['Social media', 'Referral', 'Returning customer', 'Met in person'];
// --------------------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Send the visitor back to the page they came from, at the form
$page = (string)($_POST['return_to'] ?? '/');
if (!in_array($page, ALLOWED_PAGES, true)) {
    $page = '/';
}

function finish(string $page, string $status): never {
    header('Location: ' . $page . '?' . $status . '=1#contact', true, 303);
    exit;
}

// Honeypot filled in = bot. Pretend success so it doesn't retry.
if (!empty($_POST['website'])) {
    finish($page, 'sent');
}

$name      = trim((string)($_POST['name'] ?? ''));
$email     = trim((string)($_POST['email'] ?? ''));
$phone     = trim((string)($_POST['phone'] ?? ''));
$message   = trim((string)($_POST['message'] ?? ''));
$heard     = trim((string)($_POST['heard_about'] ?? ''));
$marketing = ($_POST['marketing'] ?? 'no') === 'yes';

$valid =
    $name !== '' && mb_strlen($name) <= 100
    && filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 150
    && ($phone === '' || preg_match('/^[0-9 +()\-]{7,20}$/', $phone))
    && $message !== '' && mb_strlen($message) <= 5000
    && ($heard === '' || in_array($heard, HEARD_OPTIONS, true))
    && !preg_match('/[\r\n]/', $name . $email . $phone);   // blocks header injection

if (!$valid) {
    finish($page, 'error');
}

// ---- 1. Save to the database ----------------------------------------------
$pdo = null;
$submissionId = null;
try {
    $db  = require DB_CONFIG;
    $pdo = new PDO(
        "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    // Prepared statement: the visitor's input is never mixed into the SQL itself
    $stmt = $pdo->prepare(
        'INSERT INTO contact_submissions
            (name, email, phone, message, heard_about, marketing_opt_in, source_page)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $name,
        $email,
        $phone !== '' ? $phone : null,
        $message,
        $heard !== '' ? $heard : null,
        $marketing ? 1 : 0,
        $page,
    ]);
    $submissionId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    // Don't stop here: the email can still go out even if saving failed
    error_log('Contact form database error: ' . $e->getMessage());
}

// ---- 2. Email it to you ---------------------------------------------------
$body = "Name: $name\n"
      . "Email: $email\n"
      . "Phone: " . ($phone !== '' ? $phone : 'not given') . "\n"
      . "Heard about me via: " . ($heard !== '' ? $heard : 'not given') . "\n"
      . "Marketing emails: " . ($marketing ? 'Yes' : 'No') . "\n"
      . "Sent from page: $page\n"
      . ($submissionId ? "Database ID: $submissionId\n" : "Not saved to database (see Logs)\n")
      . "\nMessage:\n$message\n";

$mail = new PHPMailer(true);
$emailSent = false;
try {
    $mail->isMail();
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(FROM_ADDRESS, 'Website contact form');
    $mail->addAddress(SEND_TO);
    $mail->addReplyTo($email, $name);
    $mail->Subject = 'New enquiry from ' . $name;
    $mail->Body    = $body;
    $mail->send();
    $emailSent = true;
} catch (Exception $e) {
    error_log('Contact form error: ' . $mail->ErrorInfo);  // shows in Plesk > Logs
}

// Record whether the email went out
if ($pdo && $submissionId && $emailSent) {
    try {
        $pdo->prepare('UPDATE contact_submissions SET email_sent = 1 WHERE id = ?')
            ->execute([$submissionId]);
    } catch (Throwable $e) {
        error_log('Contact form database error: ' . $e->getMessage());
    }
}

// Success if the message was kept somewhere: saved, emailed, or both
finish($page, ($submissionId || $emailSent) ? 'sent' : 'error');
