<?php

require_once __DIR__ . '/email_helper.php';

if (!function_exists('_erms_email_verification_token_hash')) {
    function _erms_email_verification_token_hash(string $token): string
    {
        return hash('sha256', $token);
    }
}

if (!function_exists('_erms_email_verification_is_supported')) {
    function _erms_email_verification_is_supported(PDO $pdo): bool
    {
        static $supported = null;
        if ($supported !== null) {
            return $supported;
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'users'
                    AND COLUMN_NAME IN (
                        'email_verified_at',
                        'email_verification_token_hash',
                        'email_verification_expires_at'
                    )"
            );
            $stmt->execute();
            $supported = ((int) $stmt->fetchColumn() === 3);
        } catch (Throwable $e) {
            $supported = false;
        }

        return $supported;
    }
}

if (!function_exists('_erms_generate_email_verification_token')) {
    function _erms_generate_email_verification_token(): string
    {
        return bin2hex(random_bytes(32));
    }
}

if (!function_exists('_erms_store_email_verification_token')) {
    function _erms_store_email_verification_token(PDO $pdo, int $user_id, string $token, int $expires_in_hours = 24): void
    {
        $expires_at = date('Y-m-d H:i:s', time() + max(1, $expires_in_hours) * 3600);

        $stmt = $pdo->prepare(
            "UPDATE users
                SET email_verification_token_hash = ?,
                    email_verification_expires_at = ?
              WHERE user_id = ?"
        );
        $stmt->execute([_erms_email_verification_token_hash($token), $expires_at, $user_id]);
    }
}

if (!function_exists('_erms_find_email_verification_user')) {
    function _erms_find_email_verification_user(PDO $pdo, string $token): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT user_id, full_name, email, email_verified_at, email_verification_expires_at
               FROM users
              WHERE email_verification_token_hash = ?
                AND email_verified_at IS NULL
                AND email_verification_expires_at IS NOT NULL
                AND email_verification_expires_at > NOW()
              LIMIT 1"
        );
        $stmt->execute([_erms_email_verification_token_hash($token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}

if (!function_exists('_erms_mark_email_verified')) {
    function _erms_mark_email_verified(PDO $pdo, int $user_id): void
    {
        $stmt = $pdo->prepare(
            "UPDATE users
                SET email_verified_at = NOW(),
                    email_verification_token_hash = NULL,
                    email_verification_expires_at = NULL
              WHERE user_id = ?"
        );
        $stmt->execute([$user_id]);
    }
}

if (!function_exists('_erms_send_email_verification_email')) {
    function _erms_send_email_verification_email(string $to, string $name, string $token): void
    {
        $app_name = defined('APP_NAME') ? (string) APP_NAME : 'ERMS';
        $base_url = defined('APP_BASE_URL') ? rtrim((string) APP_BASE_URL, '/') : '';
        $verify_url = $base_url ? $base_url . '/verify-email?token=' . urlencode($token) : 'verify-email?token=' . urlencode($token);
        $login_url = $base_url ? $base_url . '/login' : 'login';
        $expires_hours = 24;
        $subject = 'Verify your email for ' . $app_name;
        $first_name = trim(explode(' ', trim($name))[0] ?? $name);
        if ($first_name === '') {
            $first_name = $name;
        }
        $esc = fn(string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $esc($subject) . '</title></head>'
              . '<body style="margin:0;padding:0;background:#0d1f0d;font-family:Segoe UI,Arial,sans-serif;">'
              . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#0d1f0d;padding:32px 16px;">'
              . '<tr><td align="center">'
              . '<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#111f11;border:1px solid rgba(249,168,37,0.18);border-radius:16px;overflow:hidden;">'
              . '<tr><td style="background:linear-gradient(135deg,#1b5e20,#2e7d32);padding:28px 32px;text-align:center;">'
              . '<div style="display:inline-block;background:rgba(0,0,0,0.25);border:2px solid rgba(249,168,37,0.5);border-radius:50%;width:56px;height:56px;line-height:56px;font-size:1.4rem;font-weight:800;color:#f9a825;text-align:center;">CTU</div>'
              . '<div style="margin-top:10px;font-size:0.7rem;font-weight:600;letter-spacing:0.14em;text-transform:uppercase;color:rgba(165,214,167,0.7);">' . $esc($app_name) . '</div>'
              . '</td></tr>'
              . '<tr><td style="padding:32px 32px 24px;">'
              . '<h1 style="margin:0 0 6px;font-size:1.4rem;font-weight:700;color:#e8f5e9;line-height:1.2;">Verify your email, ' . $esc($first_name) . '</h1>'
              . '<p style="margin:0 0 24px;font-size:0.9rem;color:rgba(165,214,167,0.75);line-height:1.6;">'
              . 'Your account is almost ready. Click the button below to confirm your email address and activate your sign in.'
              . '</p>'
              . '<table cellpadding="0" cellspacing="0" style="margin-bottom:24px;"><tr><td style="background:linear-gradient(135deg,#f9a825,#f57f17);border-radius:999px;">'
              . '<a href="' . $esc($verify_url) . '" style="display:inline-block;padding:13px 32px;font-size:0.88rem;font-weight:700;color:#071a07;text-decoration:none;letter-spacing:0.04em;border-radius:999px;">Verify Email</a>'
              . '</td></tr></table>'
              . '<table width="100%" cellpadding="0" cellspacing="0" style="background:rgba(255,255,255,0.04);border:1px solid rgba(249,168,37,0.12);border-radius:10px;margin-bottom:24px;">'
              . '<tr><td style="padding:16px 20px;color:#e8f5e9;font-size:0.84rem;line-height:1.6;">'
              . 'If the button does not work, open this link in your browser:<br>'
              . '<a href="' . $esc($verify_url) . '" style="color:#f9a825;word-break:break-all;">' . $esc($verify_url) . '</a>'
              . '</td></tr></table>'
              . '<p style="margin:0;font-size:0.78rem;color:rgba(165,214,167,0.4);line-height:1.6;">'
              . 'This link expires in ' . (int) $expires_hours . ' hours. After verification, you can sign in at '
              . '<a href="' . $esc($login_url) . '" style="color:#f9a825;">' . $esc($login_url) . '</a>.'
              . '</p>'
              . '</td></tr>'
              . '<tr><td style="padding:14px 32px 18px;border-top:1px solid rgba(255,255,255,0.06);text-align:center;">'
              . '<p style="margin:0;font-size:0.68rem;color:rgba(165,214,167,0.28);line-height:1.5;">Cebu Technological University &mdash; Danao Campus<br>This is an automated message from ' . $esc($app_name) . '. Please do not reply.</p>'
              . '</td></tr>'
              . '</table>'
              . '</td></tr></table>'
              . '</body></html>';

        $text = "Hi {$first_name},\n\n"
              . "Verify your CTU ERMS email address by opening this link:\n{$verify_url}\n\n"
              . "This link expires in {$expires_hours} hours.\n"
              . "After verification, sign in here: {$login_url}\n";

        erms_send_email($to, $subject, $html, $text);
    }
}
