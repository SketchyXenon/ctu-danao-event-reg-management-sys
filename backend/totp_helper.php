<?php
// ============================================================
//  totp_helper.php
//  Two-Factor Authentication (TOTP / RFC 6238)
//  ERMS — Event Registration & Management System
//
//  Self-contained — zero Composer dependencies.
//  Compatible with Google Authenticator, Authy, Microsoft
//  Authenticator, and any RFC 6238 TOTP app.
//
//  HOW IT WORKS:
//    1. On enrollment: generate a random secret, show it as a
//       QR code URL + manual entry code.
//    2. User scans or types it into their authenticator app.
//    3. User submits the 6-digit code → totp_verify() checks it.
//    4. On success: save the secret to the DB, mark 2FA enabled.
//    5. On every login: after password OK → check totp_verify().
//
//  BACKUP CODES:
//    8 single-use codes are generated at enrollment.
//    Stored as bcrypt hashes in user_backup_codes table.
//    If a user loses their phone they can use one to log in.
//
//  DB COLUMNS NEEDED (run db/007_2fa.sql first):
//    users.totp_secret     VARCHAR(32)  NULL  — base32 secret
//    users.totp_enabled    TINYINT(1)   NOT NULL DEFAULT 0
//    users.totp_required   TINYINT(1)   NOT NULL DEFAULT 0
//    + table: user_backup_codes (see db/007_2fa.sql)
// ============================================================

if (!defined('TOTP_ISSUER'))      define('TOTP_ISSUER',      defined('APP_NAME') ? APP_NAME : 'ERMS CTU Danao');
if (!defined('TOTP_DIGITS'))      define('TOTP_DIGITS',      6);
if (!defined('TOTP_PERIOD'))      define('TOTP_PERIOD',      30);   // seconds per code window
if (!defined('TOTP_ALGO'))        define('TOTP_ALGO',        'sha1');
if (!defined('TOTP_DRIFT'))       define('TOTP_DRIFT',       1);    // ±1 window (~30 s) clock drift tolerance
if (!defined('TOTP_SECRET_BITS')) define('TOTP_SECRET_BITS', 160);  // 20 bytes → 32-char base32 string
if (!defined('BACKUP_CODE_COUNT'))define('BACKUP_CODE_COUNT', 8);


// ── Internal: base32 alphabet ─────────────────────────────────
if (!defined('BASE32_CHARS')) define('BASE32_CHARS', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567');


// ══════════════════════════════════════════════════════════════
//  totp_generate_secret()
//  Returns a cryptographically random base32 secret string.
//  Store this in users.totp_secret (encrypted at rest ideally).
// ══════════════════════════════════════════════════════════════
function totp_generate_secret(): string
{
    $bytes  = random_bytes(TOTP_SECRET_BITS / 8); // 20 bytes
    $binary = '';
    foreach (str_split($bytes) as $byte) {
        $binary .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    }
    $secret = '';
    foreach (str_split($binary, 5) as $chunk) {
        $secret .= BASE32_CHARS[bindec(str_pad($chunk, 5, '0'))];
    }
    return $secret;
}


// ══════════════════════════════════════════════════════════════
//  _totp_base32_decode()
//  Internal: decodes a base32 string to raw binary bytes.
// ══════════════════════════════════════════════════════════════
function _totp_base32_decode(string $secret): string
{
    $secret  = strtoupper(trim($secret));
    $binary  = '';
    $charmap = array_flip(str_split(BASE32_CHARS));

    foreach (str_split($secret) as $ch) {
        if (!isset($charmap[$ch])) continue;
        $binary .= str_pad(decbin($charmap[$ch]), 5, '0', STR_PAD_LEFT);
    }

    $bytes = '';
    foreach (str_split($binary, 8) as $chunk) {
        if (strlen($chunk) < 8) break;
        $bytes .= chr(bindec($chunk));
    }
    return $bytes;
}


// ══════════════════════════════════════════════════════════════
//  _totp_code_at()
//  Internal: computes the TOTP code for a given time counter.
// ══════════════════════════════════════════════════════════════
function _totp_code_at(string $secret, int $counter): string
{
    $key  = _totp_base32_decode($secret);
    $msg  = pack('J', $counter);  // 8-byte big-endian unsigned int
    $hash = hash_hmac(TOTP_ALGO, $msg, $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
    $code = (
        ((ord($hash[$offset])     & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) <<  8) |
         (ord($hash[$offset + 3]) & 0xFF)
    ) % (10 ** TOTP_DIGITS);
    return str_pad((string)$code, TOTP_DIGITS, '0', STR_PAD_LEFT);
}


// ══════════════════════════════════════════════════════════════
//  totp_current_code()
//  Returns the current valid 6-digit code for a secret.
//  Useful for testing/debugging only.
// ══════════════════════════════════════════════════════════════
function totp_current_code(string $secret): string
{
    return _totp_code_at($secret, (int)floor(time() / TOTP_PERIOD));
}


// ══════════════════════════════════════════════════════════════
//  totp_verify()
//  Validates a user-submitted code against the stored secret.
//  Allows ±TOTP_DRIFT windows of clock drift.
//
//  @param  string $secret   The base32 TOTP secret from the DB
//  @param  string $code     The 6-digit code the user typed
//  @return bool
// ══════════════════════════════════════════════════════════════
function totp_is_active(array $row): bool
{
    return !empty($row['totp_enabled']) && !empty($row['totp_secret']);
}

function totp_verify(string $secret, string $code): bool
{
    $code       = preg_replace('/\s/', '', $code);
    $counter    = (int)floor(time() / TOTP_PERIOD);

    for ($drift = -TOTP_DRIFT; $drift <= TOTP_DRIFT; $drift++) {
        $valid = _totp_code_at($secret, $counter + $drift);
        if (hash_equals($valid, $code)) {
            return true;
        }
    }
    return false;
}


// ══════════════════════════════════════════════════════════════
//  totp_qr_url()
//  Returns a Google Charts / otpauth:// URL for QR code display.
//  Use the otpauth:// URI directly with a JS QR library, or
//  pass it to api.qrserver.com for a server-side QR image.
//
//  @param  string $email   The user's email (label in the app)
//  @param  string $secret  The base32 TOTP secret
//  @return array  ['otpauth' => ..., 'qr_img_url' => ...]
// ══════════════════════════════════════════════════════════════
function totp_qr_url(string $email, string $secret): array
{
    $issuer   = urlencode(TOTP_ISSUER);
    $label    = urlencode(TOTP_ISSUER . ':' . $email);
    $otpauth  = "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}&digits=" . TOTP_DIGITS . "&period=" . TOTP_PERIOD;

    // Free QR code API — no API key needed, no tracking
    $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($otpauth);

    return [
        'otpauth'    => $otpauth,
        'qr_img_url' => $qr_url,
        'secret'     => $secret,
    ];
}


// ══════════════════════════════════════════════════════════════
//  totp_generate_backup_codes()
//  Generates 8 human-readable backup codes like: ABCD-EFGH
//  Returns ['plain' => [...], 'hashed' => [...]]
//  Store the HASHED ones. Show the PLAIN ones once only.
// ══════════════════════════════════════════════════════════════
function totp_generate_backup_codes(): array
{
    $plain  = [];
    $hashed = [];

    for ($i = 0; $i < BACKUP_CODE_COUNT; $i++) {
        $raw   = strtoupper(bin2hex(random_bytes(4))); // 8 hex chars
        $code  = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        $plain[]  = $code;
        $hashed[] = password_hash($code, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    return ['plain' => $plain, 'hashed' => $hashed];
}


// ══════════════════════════════════════════════════════════════
//  totp_verify_backup_code()
//  Checks a submitted backup code against stored hashes.
//  On match: deletes that code from DB (single-use).
//
//  @param  PDO  $pdo      DB connection
//  @param  int  $user_id  User attempting login
//  @param  string $code   The code they typed (e.g. "ABCD-EFGH")
//  @return bool
// ══════════════════════════════════════════════════════════════
function totp_verify_backup_code(PDO $pdo, int $user_id, string $code): bool
{
    $code = strtoupper(trim($code));

    try {
        $stmt = $pdo->prepare(
            "SELECT backup_code_id, code_hash
               FROM user_backup_codes
              WHERE user_id = ? AND used = 0"
        );
        $stmt->execute([$user_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            if (password_verify($code, $row['code_hash'])) {
                // Mark as used — single use
                $pdo->prepare(
                    "UPDATE user_backup_codes
                        SET used = 1, used_at = NOW()
                      WHERE backup_code_id = ?"
                )->execute([$row['backup_code_id']]);
                return true;
            }
        }
    } catch (PDOException $e) {
        error_log('totp_verify_backup_code: ' . $e->getMessage());
    }
    return false;
}


// ══════════════════════════════════════════════════════════════
//  totp_save_backup_codes()
//  Saves a fresh set of hashed backup codes to the DB.
//  Call after generating codes during enrollment.
//  Deletes any old codes for the user first.
//
//  @param  PDO    $pdo      DB connection
//  @param  int    $user_id
//  @param  array  $hashed   The hashed[] array from totp_generate_backup_codes()
// ══════════════════════════════════════════════════════════════
function totp_save_backup_codes(PDO $pdo, int $user_id, array $hashed): void
{
    try {
        $pdo->prepare("DELETE FROM user_backup_codes WHERE user_id = ?")
            ->execute([$user_id]);

        $ins = $pdo->prepare(
            "INSERT INTO user_backup_codes (user_id, code_hash) VALUES (?, ?)"
        );
        foreach ($hashed as $hash) {
            $ins->execute([$user_id, $hash]);
        }
    } catch (PDOException $e) {
        error_log('totp_save_backup_codes: ' . $e->getMessage());
    }
}


// ══════════════════════════════════════════════════════════════
//  totp_get_status()
//  Returns 2FA status for a user.
//
//  @return array ['enabled'=>bool, 'required'=>bool, 'backup_remaining'=>int]
// ══════════════════════════════════════════════════════════════
function totp_get_status(PDO $pdo, int $user_id): array
{
    try {
        $stmt = $pdo->prepare(
            "SELECT totp_enabled, totp_required, totp_secret FROM users WHERE user_id = ? LIMIT 1"
        );
        $stmt->execute([$user_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $backup_remaining = 0;

        try {
            $backup = $pdo->prepare(
                "SELECT COUNT(*) FROM user_backup_codes WHERE user_id = ? AND used = 0"
            );
            $backup->execute([$user_id]);
            $backup_remaining = (int) $backup->fetchColumn();
        } catch (PDOException $backupErr) {
            // Older installs may not have the backup-code table yet.
            // Keep the main 2FA status usable and treat backup codes as unavailable.
            error_log('totp_get_status backup lookup skipped: ' . $backupErr->getMessage());
        }

        return [
            'enabled'          => $row ? totp_is_active($row) : false,
            'required'         => $row ? (bool)$row['totp_required']  : false,
            'secret_present'   => $row ? !empty($row['totp_secret']) : false,
            'backup_remaining' => $backup_remaining,
        ];
    } catch (PDOException $e) {
        error_log('totp_get_status: ' . $e->getMessage());
        return ['enabled' => false, 'required' => false, 'secret_present' => false, 'backup_remaining' => 0];
    }
}