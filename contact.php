<?php
// contact.php — handles the contact form on the home page and the Contact Me page.
// PHPMailer is installed through Plesk's PHP Composer.

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/autoload.php';

// ---- Settings: fill these in ---------------------------------------------
const FROM_ADDRESS = 'ashley.jones@boring-robinson.217-194-210-16.plesk.page';   // the mailbox you created in Plesk > Mail
const SEND_TO      = 'ashley.rj@icloud.com';       // where enquiries should arrive

// Pages allowed to send the form, and where visitors return to afterwards.
// Use the exact paths of your pages.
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
$marketing = ($_POST['marketing'] ?? 'no') === 'yes' ? 'Yes' : 'No';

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

$body = "Name: $name\n"
      . "Email: $email\n"
      . "Phone: " . ($phone !== '' ? $phone : 'not given') . "\n"
      . "Heard about me via: " . ($heard !== '' ? $heard : 'not given') . "\n"
      . "Marketing emails: $marketing\n"
      . "Sent from page: $page\n\n"
      . "Message:\n$message\n";

$mail = new PHPMailer(true);
try {
    $mail->isMail();
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(FROM_ADDRESS, 'Website contact form');
    $mail->addAddress(SEND_TO);
    $mail->addReplyTo($email, $name);
    $mail->Subject = 'New enquiry from ' . $name;
    $mail->Body    = $body;
    $mail->send();
    finish($page, 'sent');
} catch (Exception $e) {
    error_log('Contact form error: ' . $mail->ErrorInfo);  // shows in Plesk > Logs
    finish($page, 'error');
}
