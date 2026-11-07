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

    // Ticked "Yes" to marketing? Add them to the newsletter list too.
    if ($marketing) {
        $pdo->prepare(
            'INSERT INTO newsletter_subscribers (email, name, source, unsubscribe_token)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE unsubscribed_at = NULL, name = COALESCE(name, VALUES(name))'
        )->execute([mb_strtolower($email), $name, 'Contact form', bin2hex(random_bytes(16))]);
    }
} catch (Throwable $e) {
    // Don't stop here: the email can still go out even if saving failed
    error_log('Contact form database error: ' . $e->getMessage());
}

// ---- 2. Email it to you ---------------------------------------------------
$e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');   // makes visitor input safe to show in HTML

$received   = (new DateTime('now', new DateTimeZone('Europe/London')))->format('l j F Y, H:i');
$phoneText  = $phone !== '' ? $phone : 'Not given';
$heardText  = $heard !== '' ? $heard : 'Not given';
$pageName   = $page === '/contact-me.html' ? 'Contact Me page' : 'Home page';
$savedText  = $submissionId ? "Saved to database (ID $submissionId)" : 'Not saved to database, check Plesk Logs';

// Rows for the details table: label => value (already made safe)
$rows = [
    'Name'               => $e($name),
    'Email'              => '<a href="mailto:' . $e($email) . '" style="color:#2679ff;">' . $e($email) . '</a>',
    'Phone'              => $phone !== ''
                              ? '<a href="tel:' . $e(preg_replace('/[^0-9+]/', '', $phone)) . '" style="color:#2679ff;">' . $e($phone) . '</a>'
                              : 'Not given',
    'Heard about me via' => $e($heardText),
    'Marketing emails'   => $marketing
                              ? '<span style="color:#1a7f37;font-weight:600;">Yes, opted in</span>'
                              : 'No',
    'Sent from'          => $e($pageName),
];

$rowsHtml = '';
foreach ($rows as $label => $value) {
    $rowsHtml .= '<tr>'
        . '<td style="padding:10px 0;border-bottom:1px solid #e6e8ee;color:#6b7280;font-size:14px;width:160px;vertical-align:top;">' . $label . '</td>'
        . '<td style="padding:10px 0;border-bottom:1px solid #e6e8ee;color:#111827;font-size:15px;">' . $value . '</td>'
        . '</tr>';
}

$replyLink = 'mailto:' . rawurlencode($email) . '?subject=' . rawurlencode('Re: your enquiry');

$html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f3f4f6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;font-family:Montserrat,Arial,Helvetica,sans-serif;">

  <tr><td style="background:#040812;padding:24px 28px;border-bottom:4px solid #2679ff;">
    <p style="margin:0;color:#2679ff;font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase;">Website contact form</p>
    <h1 style="margin:6px 0 0;color:#ffffff;font-size:22px;font-weight:700;">New enquiry from ' . $e($name) . '</h1>
    <p style="margin:6px 0 0;color:#9ca3af;font-size:13px;">' . $received . '</p>
  </td></tr>

  <tr><td style="padding:24px 28px 8px;">
    <p style="margin:0 0 8px;color:#111827;font-size:16px;font-weight:700;">Message</p>
    <div style="background:#f5f8ff;border-left:4px solid #2679ff;border-radius:4px;padding:16px;color:#111827;font-size:15px;line-height:1.5;">'
      . nl2br($e($message)) .
    '</div>
  </td></tr>

  <tr><td style="padding:16px 28px 8px;">
    <p style="margin:0 0 4px;color:#111827;font-size:16px;font-weight:700;">Details</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rowsHtml . '</table>
  </td></tr>

  <tr><td style="padding:20px 28px 28px;">
    <a href="' . $e($replyLink) . '" style="display:inline-block;background:#2679ff;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:12px 22px;border-radius:8px;">Reply to ' . $e($name) . '</a>
  </td></tr>

  <tr><td style="padding:14px 28px;background:#f9fafb;color:#9ca3af;font-size:12px;">' . $e($savedText) . '</td></tr>

</table>
</td></tr>
</table>
</body></html>';

// Plain-text version for email apps that don't show HTML
$text = "New enquiry from $name\n"
      . "Received: $received\n\n"
      . "MESSAGE\n$message\n\n"
      . "DETAILS\n"
      . "Name: $name\n"
      . "Email: $email\n"
      . "Phone: $phoneText\n"
      . "Heard about me via: $heardText\n"
      . "Marketing emails: " . ($marketing ? 'Yes, opted in' : 'No') . "\n"
      . "Sent from: $pageName\n\n"
      . "$savedText\n";

$mail = new PHPMailer(true);
$emailSent = false;
try {
    $mail->isMail();
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(FROM_ADDRESS, 'Website contact form');
    $mail->addAddress(SEND_TO);
    $mail->addReplyTo($email, $name);
    $mail->Subject = 'New enquiry from ' . $name . ($heard !== '' ? " (via $heard)" : '');
    $mail->isHTML(true);
    $mail->Body    = $html;
    $mail->AltBody = $text;
    $mail->send();
    $emailSent = true;
} catch (Exception $ex) {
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
