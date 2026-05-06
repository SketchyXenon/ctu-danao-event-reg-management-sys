<?php
// ============================================================
//  email_helper.php
//  ERMS email delivery helper
//
//  Supported MAIL_METHOD values:
//    - smtp
//    - php_mail
//    - resend
//    - none
//
//  Public entry point:
//    erms_send_email($to, $subject, $html, $text = null)
// ============================================================

if (!defined('MAIL_METHOD')) {
    define('MAIL_METHOD', 'none');
}
if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', defined('APP_NAME') ? APP_NAME : 'ERMS');
}
if (!defined('MAIL_FROM_ADDRESS')) {
    define('MAIL_FROM_ADDRESS', '');
}
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', '');
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', 587);
}
if (!defined('SMTP_ENCRYPTION')) {
    define('SMTP_ENCRYPTION', 'tls');
}
if (!defined('SMTP_USER')) {
    define('SMTP_USER', '');
}
if (!defined('SMTP_PASS')) {
    define('SMTP_PASS', '');
}
if (!defined('SMTP_FROM_NAME')) {
    define('SMTP_FROM_NAME', MAIL_FROM_NAME);
}
if (!defined('SMTP_FROM_EMAIL')) {
    define('SMTP_FROM_EMAIL', MAIL_FROM_ADDRESS);
}
if (!defined('RESEND_API_KEY')) {
    define('RESEND_API_KEY', '');
}
if (!defined('RESEND_FROM')) {
    define('RESEND_FROM', MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . '>');
}

if (!function_exists('erms_send_email')) {
    function erms_send_email(string $to, string $subject, string $html, ?string $text = null): bool
    {
        $to = trim($to);
        $subject = trim($subject);
        $html = trim($html);

        if ($text === null || $text === '') {
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('erms_send_email: invalid recipient address: ' . $to);
            return false;
        }

        $method = strtolower(trim((string) MAIL_METHOD));
        if ($method === 'none') {
            error_log('erms_send_email skipped: MAIL_METHOD=none');
            return false;
        }

        try {
            switch ($method) {
                case 'php_mail':
                    return erms_send_email_via_php_mail($to, $subject, $html, $text);
                case 'resend':
                    return erms_send_email_via_resend($to, $subject, $html, $text);
                case 'smtp':
                    return erms_send_email_via_smtp($to, $subject, $html, $text);
                default:
                    error_log('erms_send_email: unsupported MAIL_METHOD=' . $method);
                    return false;
            }
        } catch (Throwable $e) {
            error_log('erms_send_email failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('erms_mail_from_name')) {
    function erms_mail_from_name(): string
    {
        $name = trim((string) (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : ''));
        if ($name !== '') {
            return $name;
        }

        $smtpName = trim((string) (defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : ''));
        if ($smtpName !== '') {
            return $smtpName;
        }

        return defined('APP_NAME') ? (string) APP_NAME : 'ERMS';
    }
}

if (!function_exists('erms_mail_from_address')) {
    function erms_mail_from_address(): string
    {
        $address = trim((string) (defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : ''));
        if ($address !== '') {
            return $address;
        }

        $smtpAddress = trim((string) (defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : ''));
        if ($smtpAddress !== '') {
            return $smtpAddress;
        }

        return 'no-reply@localhost';
    }
}

if (!function_exists('erms_format_mailbox')) {
    function erms_format_mailbox(string $name, string $email): string
    {
        $name = trim(preg_replace('/[\r\n]+/', ' ', $name) ?? $name);
        $email = trim($email);

        if ($name === '') {
            return $email;
        }

        return $name . ' <' . $email . '>';
    }
}

if (!function_exists('erms_build_mime_message')) {
    function erms_build_mime_message(string $subject, string $html, string $text): array
    {
        $fromName = erms_mail_from_name();
        $fromEmail = erms_mail_from_address();
        $boundary = 'erms_' . bin2hex(random_bytes(12));
        $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject) ?? $subject);
        $text = trim($text);

        $headers = [
            'From: ' . erms_format_mailbox($fromName, $fromEmail),
            'Reply-To: ' . erms_format_mailbox($fromName, $fromEmail),
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'Date: ' . date(DATE_RFC2822),
        ];

        $body = '';
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $text . "\r\n\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $html . "\r\n\r\n";
        $body .= '--' . $boundary . "--\r\n";

        return [$subject, implode("\r\n", $headers), $body];
    }
}

if (!function_exists('erms_send_email_via_php_mail')) {
    function erms_send_email_via_php_mail(string $to, string $subject, string $html, string $text): bool
    {
        [$subject, $headers, $body] = erms_build_mime_message($subject, $html, $text);
        $ok = @mail($to, $subject, $body, $headers);
        if (!$ok) {
            error_log('erms_send_email_via_php_mail failed for ' . $to);
        }
        return (bool) $ok;
    }
}

if (!function_exists('erms_send_email_via_resend')) {
    function erms_send_email_via_resend(string $to, string $subject, string $html, string $text): bool
    {
        if (trim((string) RESEND_API_KEY) === '') {
            error_log('erms_send_email_via_resend failed: RESEND_API_KEY is empty');
            return false;
        }

        if (!function_exists('curl_init')) {
            error_log('erms_send_email_via_resend failed: cURL extension is unavailable');
            return false;
        }

        $from = trim((string) RESEND_FROM);
        if ($from === '') {
            $from = erms_format_mailbox(erms_mail_from_name(), erms_mail_from_address());
        }
        $payload = json_encode([
            'from' => $from,
            'to'   => [$to],
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            error_log('erms_send_email_via_resend failed: unable to encode payload');
            return false;
        }

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . RESEND_API_KEY,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $status < 200 || $status >= 300) {
            error_log('erms_send_email_via_resend failed: HTTP ' . $status . ' ' . $error);
            return false;
        }

        return true;
    }
}

if (!function_exists('erms_send_email_via_smtp')) {
    function erms_send_email_via_smtp(string $to, string $subject, string $html, string $text): bool
    {
        $host = trim((string) SMTP_HOST);
        if ($host === '') {
            error_log('erms_send_email_via_smtp failed: SMTP_HOST is empty');
            return false;
        }

        $port = (int) SMTP_PORT;
        $encryption = strtolower(trim((string) SMTP_ENCRYPTION));
        $remoteHost = (($encryption === 'ssl') ? 'ssl://' : '') . $host;
        $address = $remoteHost . ':' . $port;

        $stream = @stream_socket_client($address, $errno, $errstr, 30);
        if (!$stream) {
            error_log('erms_send_email_via_smtp connect failed: ' . $errstr . ' (' . $errno . ')');
            return false;
        }

        try {
            erms_smtp_expect($stream, [220], 'connect');
            erms_smtp_command($stream, 'EHLO localhost', [250], 'EHLO');

            if ($encryption === 'tls') {
                erms_smtp_command($stream, 'STARTTLS', [220], 'STARTTLS');
                if (!stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP TLS handshake failed');
                }
                erms_smtp_command($stream, 'EHLO localhost', [250], 'EHLO after STARTTLS');
            }

            $smtpUser = trim((string) SMTP_USER);
            $smtpPass = (string) SMTP_PASS;
            if ($smtpUser !== '' && $smtpPass !== '') {
                erms_smtp_command($stream, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                erms_smtp_command($stream, base64_encode($smtpUser), [334], 'SMTP username');
                erms_smtp_command($stream, base64_encode($smtpPass), [235], 'SMTP password');
            }

            $fromEmail = erms_mail_from_address();
            $fromName = erms_mail_from_name();
            [$subject, $headers, $body] = erms_build_mime_message($subject, $html, $text);

            erms_smtp_command($stream, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
            erms_smtp_command($stream, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
            erms_smtp_command($stream, 'DATA', [354], 'DATA');

            $message = $headers . "\r\n";
            $message .= 'To: ' . erms_format_mailbox('', $to) . "\r\n";
            $message .= 'Subject: ' . $subject . "\r\n";
            $message .= "\r\n";
            $message .= $body;

            $message = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $message));
            $message = str_replace("\n", "\r\n", $message);

            fwrite($stream, $message . ".\r\n");
            erms_smtp_expect($stream, [250], 'message body');
            erms_smtp_command($stream, 'QUIT', [221], 'QUIT', false);

            fclose($stream);
            return true;
        } catch (Throwable $e) {
            error_log('erms_send_email_via_smtp failed: ' . $e->getMessage());
            fclose($stream);
            return false;
        }
    }
}

if (!function_exists('erms_smtp_command')) {
    function erms_smtp_command($stream, string $command, array $expected, string $context, bool $readReply = true): void
    {
        fwrite($stream, $command . "\r\n");
        if ($readReply) {
            erms_smtp_expect($stream, $expected, $context);
        }
    }
}

if (!function_exists('erms_smtp_expect')) {
    function erms_smtp_expect($stream, array $expected, string $context): string
    {
        $response = '';
        while (($line = fgets($stream, 515)) !== false) {
            $response .= $line;
            if (preg_match('/^\d{3} /', $line)) {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException('SMTP ' . $context . ' produced no response');
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('SMTP ' . $context . ' failed with response: ' . trim($response));
        }

        return $response;
    }
}

// ============================================================
//  _erms_send_registration_confirmed_email()
//  Sends a registration confirmation email to a student after
//  they successfully register for an event on events.php.
//
//  @param string $to        Student email address
//  @param string $name      Student full name
//  @param string $title     Event title
//  @param string $date_time Event date/time (MySQL format Y-m-d H:i:s)
//  @param string $venue     Event venue
//  @return void  (failures are logged, not thrown)
// ============================================================
if (!function_exists('_erms_send_registration_confirmed_email')) {
    function _erms_send_registration_confirmed_email(
        string $to,
        string $name,
        string $title,
        string $date_time,
        string $venue
    ): void {
        $app_name  = defined('APP_NAME') ? APP_NAME : 'CTU ERMS';
        $formatted = date('l, F j, Y \a\t g:i A', strtotime($date_time));

        $subject = 'Registration Confirmed – ' . $title;

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,sans-serif;background:#f4f4f4;margin:0;padding:24px;">'
              . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:32px;">'
              . '<h2 style="color:#1b5e20;margin-top:0;">Registration Confirmed</h2>'
              . '<p>Hi <strong>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
              . '<p>You have successfully registered for the following event:</p>'
              . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">'
              . '<tr><td style="padding:8px 12px;font-weight:600;color:#555;width:110px;">Event</td>'
              .     '<td style="padding:8px 12px;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</td></tr>'
              . '<tr style="background:#f9f9f9;"><td style="padding:8px 12px;font-weight:600;color:#555;">Date &amp; Time</td>'
              .     '<td style="padding:8px 12px;">' . htmlspecialchars($formatted, ENT_QUOTES, 'UTF-8') . '</td></tr>'
              . '<tr><td style="padding:8px 12px;font-weight:600;color:#555;">Venue</td>'
              .     '<td style="padding:8px 12px;">' . htmlspecialchars($venue, ENT_QUOTES, 'UTF-8') . '</td></tr>'
              . '</table>'
              . '<p style="color:#555;">Please arrive on time. If you need to cancel your registration, visit the <em>My Registrations</em> page on the ERMS portal.</p>'
              . '<p style="color:#999;font-size:12px;margin-top:24px;">This is an automated message from ' . htmlspecialchars($app_name, ENT_QUOTES, 'UTF-8') . '. Please do not reply.</p>'
              . '</div></body></html>';

        erms_send_email($to, $subject, $html);
    }
}

// ============================================================
//  _erms_send_welcome_email()
//  Sends a welcome / account-confirmation email to a newly
//  registered student. Called immediately after INSERT in
//  register.php. Failures are logged and silently swallowed —
//  they must never prevent the registration from completing.
//
//  @param string $to          Student email address
//  @param string $name        Student full name
//  @param string $student_id  7-digit student ID
//  @param string $department  Department code (e.g. "CCIS")
//  @param string $program     Program code  (e.g. "BSCS")
//  @return void
// ============================================================
if (!function_exists('_erms_send_welcome_email')) {
    function _erms_send_welcome_email(
        string $to,
        string $name,
        string $student_id,
        string $department,
        string $program
    ): void {
        $app_name  = defined('APP_NAME')     ? APP_NAME     : 'CTU ERMS';
        $base_url  = defined('APP_BASE_URL') ? rtrim((string)APP_BASE_URL, '/') : '';
        $login_url = $base_url ? $base_url . '/login' : 'login';
        $first_name = explode(' ', trim($name))[0];
        $subject    = 'Welcome to ' . $app_name . ' \u2014 Account Created';

        $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>' . $esc($subject) . '</title>
</head>
<body style="margin:0;padding:0;background:#0d1f0d;font-family:\'Segoe UI\',Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#0d1f0d;padding:32px 16px;">
    <tr><td align="center">
      <table width="100%" cellpadding="0" cellspacing="0"
             style="max-width:560px;background:#111f11;border:1px solid rgba(249,168,37,0.18);border-radius:16px;overflow:hidden;">

        <!-- Header -->
        <tr>
          <td style="background:linear-gradient(135deg,#1b5e20,#2e7d32);padding:28px 32px;text-align:center;">
            <div style="display:inline-block;background:rgba(0,0,0,0.25);border:2px solid rgba(249,168,37,0.5);
                        border-radius:50%;width:56px;height:56px;line-height:56px;font-size:1.4rem;
                        font-weight:800;color:#f9a825;text-align:center;">CTU</div>
            <div style="margin-top:10px;font-size:0.7rem;font-weight:600;letter-spacing:0.14em;
                        text-transform:uppercase;color:rgba(165,214,167,0.7);">' . $esc($app_name) . '</div>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:32px 32px 24px;">
              <h1 style="margin:0 0 6px;font-size:1.4rem;font-weight:700;color:#e8f5e9;line-height:1.2;">
              Welcome, ' . $esc($first_name) . '!
            </h1>
            <p style="margin:0 0 24px;font-size:0.9rem;color:rgba(165,214,167,0.75);line-height:1.6;">
              Your CTU ERMS student account has been created. You can now browse and register
              for campus events, seminars, and workshops.
            </p>

            <!-- Account summary -->
            <table width="100%" cellpadding="0" cellspacing="0"
                   style="background:rgba(255,255,255,0.04);border:1px solid rgba(249,168,37,0.12);
                          border-radius:10px;margin-bottom:24px;">
              <tr><td style="padding:16px 20px;">
                <div style="font-size:0.66rem;font-weight:600;letter-spacing:0.12em;text-transform:uppercase;
                            color:rgba(165,214,167,0.45);margin-bottom:12px;">Account Details</div>
                <table width="100%" cellpadding="0" cellspacing="0">
                  <tr>
                    <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);width:36%;">Full Name</td>
                    <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;font-weight:500;">' . $esc($name) . '</td>
                  </tr>
                  <tr>
                    <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Student ID</td>
                    <td style="padding:5px 0;font-size:0.82rem;color:#f9a825;font-weight:600;letter-spacing:0.06em;">' . $esc($student_id) . '</td>
                  </tr>
                  <tr>
                    <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Email</td>
                    <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;">' . $esc($to) . '</td>
                  </tr>
                  <tr>
                    <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Department</td>
                    <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;">' . $esc($department) . '</td>
                  </tr>
                  <tr>
                    <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Program</td>
                    <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;">' . $esc($program) . '</td>
                  </tr>
                </table>
              </td></tr>
            </table>

            <!-- CTA -->
            <table cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
              <tr>
                <td style="background:linear-gradient(135deg,#f9a825,#f57f17);border-radius:999px;">
                  <a href="' . $esc($login_url) . '"
                     style="display:inline-block;padding:13px 32px;font-size:0.88rem;font-weight:700;
                            color:#071a07;text-decoration:none;letter-spacing:0.04em;border-radius:999px;">
                    Sign In to Your Account
                  </a>
                </td>
              </tr>
            </table>

            <p style="margin:0;font-size:0.78rem;color:rgba(165,214,167,0.4);line-height:1.6;">
              If you did not create this account, you can safely ignore this email.
            </p>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="padding:14px 32px 18px;border-top:1px solid rgba(255,255,255,0.06);text-align:center;">
            <p style="margin:0;font-size:0.68rem;color:rgba(165,214,167,0.28);line-height:1.5;">
              Cebu Technological University &mdash; Danao Campus<br>
              This is an automated message from ' . $esc($app_name) . '. Please do not reply.
            </p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>';

        erms_send_email($to, $subject, $html);
    }
}

// ============================================================
//  _erms_send_waitlist_promoted_email()
//  Notifies a student that they have been promoted off the
//  waitlist and now have a confirmed registration.
//  Called by waitlist_promote() in waitlist_helper.php.
// ============================================================
if (!function_exists('_erms_send_waitlist_promoted_email')) {
    function _erms_send_waitlist_promoted_email(
        string $to,
        string $name,
        string $title,
        string $date_time,
        string $venue
    ): void {
        $app_name  = defined('APP_NAME') ? APP_NAME : 'CTU ERMS';
        $base_url  = defined('APP_BASE_URL') ? rtrim((string)APP_BASE_URL, '/') : '';
        $events_url = $base_url ? $base_url . '/events' : 'events';
        $formatted  = date('l, F j, Y \a\t g:i A', strtotime($date_time));
        $subject    = 'You\'re In! Waitlist Spot Confirmed — ' . $title;
        $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . $esc($subject) . '</title></head>
<body style="margin:0;padding:0;background:#0d1f0d;font-family:\'Segoe UI\',Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#0d1f0d;padding:32px 16px;">
    <tr><td align="center">
      <table width="100%" cellpadding="0" cellspacing="0"
             style="max-width:560px;background:#111f11;border:1px solid rgba(249,168,37,0.18);border-radius:16px;overflow:hidden;">
        <tr>
          <td style="background:linear-gradient(135deg,#1b5e20,#2e7d32);padding:24px 32px;text-align:center;">
            <div style="font-size:2rem;line-height:1;margin-bottom:8px;">ERMS</div>
            <div style="font-size:0.7rem;font-weight:600;letter-spacing:0.14em;text-transform:uppercase;color:rgba(165,214,167,0.8);">' . $esc($app_name) . '</div>
          </td>
        </tr>
        <tr><td style="padding:28px 32px 24px;">
          <h1 style="margin:0 0 8px;font-size:1.35rem;font-weight:700;color:#e8f5e9;">You\'re off the waitlist!</h1>
          <p style="margin:0 0 20px;font-size:0.9rem;color:rgba(165,214,167,0.75);line-height:1.6;">
            Hi <strong style="color:#e8f5e9;">' . $esc($name) . '</strong>, a spot has opened up and your registration is now <strong style="color:#81c784;">confirmed</strong>.
          </p>
          <table width="100%" cellpadding="0" cellspacing="0"
                 style="background:rgba(255,255,255,0.04);border:1px solid rgba(249,168,37,0.12);border-radius:10px;margin-bottom:24px;">
            <tr><td style="padding:16px 20px;">
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);width:36%;">Event</td>
                  <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;font-weight:500;">' . $esc($title) . '</td>
                </tr>
                <tr>
                  <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Date &amp; Time</td>
                  <td style="padding:5px 0;font-size:0.82rem;color:#f9a825;font-weight:600;">' . $esc($formatted) . '</td>
                </tr>
                <tr>
                  <td style="padding:5px 0;font-size:0.82rem;color:rgba(165,214,167,0.5);">Venue</td>
                  <td style="padding:5px 0;font-size:0.82rem;color:#e8f5e9;">' . $esc($venue) . '</td>
                </tr>
              </table>
            </td></tr>
          </table>
          <table cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
            <tr>
              <td style="background:linear-gradient(135deg,#f9a825,#f57f17);border-radius:999px;">
                <a href="' . $esc($events_url) . '"
                   style="display:inline-block;padding:12px 28px;font-size:0.88rem;font-weight:700;
                          color:#071a07;text-decoration:none;border-radius:999px;">
                  View My Events &#8594;
                </a>
              </td>
            </tr>
          </table>
          <p style="margin:0;font-size:0.78rem;color:rgba(165,214,167,0.4);line-height:1.6;">
            Please arrive on time. To cancel, visit the My Registrations page before the event date.
          </p>
        </td></tr>
        <tr>
          <td style="padding:14px 32px 18px;border-top:1px solid rgba(255,255,255,0.06);text-align:center;">
            <p style="margin:0;font-size:0.68rem;color:rgba(165,214,167,0.28);line-height:1.5;">
              Cebu Technological University &mdash; Danao Campus<br>
              Automated message from ' . $esc($app_name) . '. Please do not reply.
            </p>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body></html>';

        erms_send_email($to, $subject, $html);
    }
}

// ============================================================
//  _erms_send_reset_email()
//  Sends a password reset link to a student who requested it
//  via forgot-password.php. The token expires in 1 hour.
// ============================================================
if (!function_exists('_erms_send_reset_email')) {
    function _erms_send_reset_email(string $to, string $reset_link): void
    {
        $app_name = defined('APP_NAME') ? APP_NAME : 'CTU ERMS';
        $subject  = 'Reset Your ' . $app_name . ' Password';
        $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . $esc($subject) . '</title></head>
<body style="margin:0;padding:0;background:#0d1f0d;font-family:\'Segoe UI\',Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#0d1f0d;padding:32px 16px;">
    <tr><td align="center">
      <table width="100%" cellpadding="0" cellspacing="0"
             style="max-width:560px;background:#111f11;border:1px solid rgba(249,168,37,0.18);border-radius:16px;overflow:hidden;">
        <tr>
          <td style="background:linear-gradient(135deg,#1b5e20,#2e7d32);padding:24px 32px;text-align:center;">
            <div style="font-size:2rem;line-height:1;margin-bottom:8px;">ERMS</div>
            <div style="font-size:0.7rem;font-weight:600;letter-spacing:0.14em;text-transform:uppercase;color:rgba(165,214,167,0.8);">' . $esc($app_name) . '</div>
          </td>
        </tr>
        <tr><td style="padding:28px 32px 24px;">
          <h1 style="margin:0 0 8px;font-size:1.35rem;font-weight:700;color:#e8f5e9;">Password Reset Request</h1>
          <p style="margin:0 0 20px;font-size:0.9rem;color:rgba(165,214,167,0.75);line-height:1.6;">
            We received a request to reset the password for your ' . $esc($app_name) . ' account.
            Click the button below to set a new password. This link expires in <strong style="color:#f9a825;">1 hour</strong>.
          </p>
          <table cellpadding="0" cellspacing="0" style="margin-bottom:20px;">
            <tr>
              <td style="background:linear-gradient(135deg,#f9a825,#f57f17);border-radius:999px;">
                <a href="' . $esc($reset_link) . '"
                   style="display:inline-block;padding:13px 32px;font-size:0.88rem;font-weight:700;
                          color:#071a07;text-decoration:none;border-radius:999px;">
                  Reset My Password &#8594;
                </a>
              </td>
            </tr>
          </table>
          <p style="margin:0 0 16px;font-size:0.8rem;color:rgba(165,214,167,0.45);line-height:1.6;">
            Or copy and paste this link into your browser:<br>
            <span style="color:rgba(165,214,167,0.6);word-break:break-all;">' . $esc($reset_link) . '</span>
          </p>
          <p style="margin:0;font-size:0.78rem;color:rgba(165,214,167,0.4);line-height:1.6;">
            If you did not request a password reset, you can safely ignore this email.
            Your password will not change.
          </p>
        </td></tr>
        <tr>
          <td style="padding:14px 32px 18px;border-top:1px solid rgba(255,255,255,0.06);text-align:center;">
            <p style="margin:0;font-size:0.68rem;color:rgba(165,214,167,0.28);line-height:1.5;">
              Cebu Technological University &mdash; Danao Campus<br>
              Automated message from ' . $esc($app_name) . '. Please do not reply.
            </p>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body></html>';

        erms_send_email($to, $subject, $html);
    }
}
