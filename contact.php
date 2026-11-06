<?php
// contact.php — receives the contact form and emails it to you via SMTP.
// Requires PHPMailer: run `composer require phpmailer/phpmailer` (Plesk > PHP Composer).

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/autoload.php';

// ---- Settings: fill these in ---------------------------------------------
const SMTP_HOST     = 'localhost';               // Plesk's own mail server; or the host shown in Mail > Mail settings
const SMTP_PORT     = 587;
const SMTP_USER     = 'ashley.jones@boring-robinson.217-194-210-16.plesk.page';  // a mailbox you create in Plesk > Mail
const SMTP_PASS     = 'MAILBOX_PASSWORD';        // better: load from a file outside httpdocs
const SEND_TO       = 'ashley.rj@icloud.com';      // where enquiries should arrive
const THANKS_PAGE   = '/thank-you.html';
const ERROR_PAGE    = '/contact.html?error=1';
// --------------------------------------------------------------------------

function go(string $url): never {
    header('Location: ' . $url, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Honeypot filled in = bot. Pretend success so it doesn't retry.
if (!empty($_POST['website'])) {
    go(THANKS_PAGE);
}

$name    = trim((string)($_POST['name'] ?? ''));
$email   = trim((string)($_POST['email'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

// Validate (never trust the browser's "required")
if ($name === '' || mb_strlen($name) > 100
    || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150
    || $message === '' || mb_strlen($message) > 5000
    || preg_match('/[\r\n]/', $name . $email)) {   // blocks header injection
    go(ERROR_PAGE);
}

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Timeout     = 15;          // give up after 15 seconds
    $mail->SMTPDebug   = 2;           // record the conversation with the mail server
    $mail->Debugoutput = 'error_log'; // ...in Plesk's Logs
    $mail->Host       = SMTP_HOST;
    $mail->Port       = SMTP_PORT;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet    = 'UTF-8';

    // Send FROM your own mailbox (so SPF/DKIM pass); visitor goes in Reply-To
    $mail->setFrom(SMTP_USER, 'Website contact form');
    $mail->addAddress(SEND_TO);
    $mail->addReplyTo($email, $name);

    $mail->Subject = 'New enquiry from ' . $name;
    $mail->Body    = "Name: $name\nEmail: $email\n\n$message";

    $mail->send();
    go(THANKS_PAGE);
} catch (Exception $e) {
    error_log('Contact form error: ' . $mail->ErrorInfo);  // shows in Plesk > Logs
    go(ERROR_PAGE);
}
