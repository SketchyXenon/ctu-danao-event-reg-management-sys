<?php
// ============================================================
//  passkey_helper.php
//  WebAuthn / Passkey server helpers for ERMS
// ============================================================

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/passkey_compat.php';
require_once __DIR__ . '/schema_compat.php';

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;

if (!defined('PASSKEYS_REGISTRATION_TIMEOUT')) {
    define('PASSKEYS_REGISTRATION_TIMEOUT', 300);
}
if (!defined('PASSKEYS_LOGIN_TIMEOUT')) {
    define('PASSKEYS_LOGIN_TIMEOUT', 300);
}

function passkey_rp_id(): string
{
    if (defined('PASSKEYS_RP_ID') && PASSKEYS_RP_ID && PASSKEYS_RP_ID !== 'localhost') {
        return (string) PASSKEYS_RP_ID;
    }

    if (defined('APP_BASE_URL') && APP_BASE_URL) {
        $host = parse_url(APP_BASE_URL, PHP_URL_HOST);
        if ($host) {
            return (string) $host;
        }
    }

    return 'localhost';
}

function passkey_rp_name(): string
{
    return defined('PASSKEYS_RP_NAME') && PASSKEYS_RP_NAME
        ? (string) PASSKEYS_RP_NAME
        : 'ERMS | CTU Danao';
}

function passkey_available(?PDO $pdo = null): bool
{
    if (!class_exists(WebAuthn::class) || !passkey_requirements_met()) {
        return false;
    }

    if ($pdo instanceof PDO && !schema_table_exists($pdo, 'passkey_credentials')) {
        return false;
    }

    return true;
}

function passkey_is_base64url(string $value): bool
{
    return (bool) preg_match('/^[A-Za-z0-9_-]+$/', $value);
}

function passkey_binary_to_base64url(string $binary): string
{
    return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
}

function passkey_base64url_to_binary(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (!passkey_is_base64url($value)) {
        return $value;
    }

    $pad = strlen($value) % 4;
    if ($pad > 0) {
        $value .= str_repeat('=', 4 - $pad);
    }

    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    return $decoded === false ? '' : $decoded;
}

function passkey_user_handle(int $user_id): string
{
    return hash('sha256', 'erms-user:' . $user_id, true);
}

function passkey_user_handle_b64(int $user_id): string
{
    return passkey_binary_to_base64url(passkey_user_handle($user_id));
}

function passkey_webauthn(): WebAuthn
{
    if (!passkey_available()) {
        throw new RuntimeException('Passkeys are not available in this environment.');
    }

    return new WebAuthn(passkey_rp_name(), passkey_rp_id(), null, true);
}

function passkey_scope_key(string $scope): string
{
    return 'passkey_challenges';
}

function passkey_store_challenge(string $scope, string $challenge, array $meta = []): void
{
    if (!isset($_SESSION[passkey_scope_key($scope)]) || !is_array($_SESSION[passkey_scope_key($scope)])) {
        $_SESSION[passkey_scope_key($scope)] = [];
    }

    $_SESSION[passkey_scope_key($scope)][$scope] = [
        'challenge'   => $challenge,
        'created_at'  => time(),
        'meta'        => $meta,
    ];
}

function passkey_get_challenge(string $scope): string
{
    $row = $_SESSION[passkey_scope_key($scope)][$scope] ?? null;
    if (!is_array($row) || empty($row['challenge'])) {
        return '';
    }

    $age = time() - (int) ($row['created_at'] ?? 0);
    if ($age > max(PASSKEYS_REGISTRATION_TIMEOUT, PASSKEYS_LOGIN_TIMEOUT) + 60) {
        unset($_SESSION[passkey_scope_key($scope)][$scope]);
        return '';
    }

    return (string) $row['challenge'];
}

function passkey_clear_challenge(string $scope): void
{
    unset($_SESSION[passkey_scope_key($scope)][$scope]);
}

function passkey_allowed_roles_for_context(string $context): array
{
    $context = strtolower(trim($context));
    if ($context === 'admin') {
        return ['admin'];
    }
    if ($context === 'organizer') {
        return ['organizer'];
    }
    return ['student'];
}

function passkey_role_label(string $role): string
{
    return ucfirst(strtolower($role));
}

function passkey_list_credentials(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare(
        "SELECT credential_id, label, sign_count, last_used_at, created_at, is_active
         FROM passkey_credentials
         WHERE user_id = ? AND is_active = 1
         ORDER BY created_at DESC, credential_id DESC"
    );
    $stmt->execute([$user_id]);

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'credential_id' => passkey_binary_to_base64url((string) $row['credential_id']),
            'label'         => (string) ($row['label'] ?? ''),
            'sign_count'    => (int) ($row['sign_count'] ?? 0),
            'last_used_at'  => $row['last_used_at'],
            'created_at'    => $row['created_at'],
            'is_active'     => (bool) ($row['is_active'] ?? 0),
        ];
    }

    return $rows;
}

function passkey_get_credential_by_id(PDO $pdo, string $credential_id_binary): ?array
{
    $stmt = $pdo->prepare(
        "SELECT pc.*, u.full_name, u.email, u.role, u.is_active
         FROM passkey_credentials pc
         INNER JOIN users u ON u.user_id = pc.user_id
         WHERE pc.credential_id = ? AND pc.is_active = 1
         LIMIT 1"
    );
    $stmt->execute([$credential_id_binary]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function passkey_get_credential_by_user_handle(PDO $pdo, string $user_handle_binary): ?array
{
    $stmt = $pdo->prepare(
        "SELECT pc.*, u.full_name, u.email, u.role, u.is_active
         FROM passkey_credentials pc
         INNER JOIN users u ON u.user_id = pc.user_id
         WHERE pc.user_handle = ? AND pc.is_active = 1
         ORDER BY pc.created_at DESC
         LIMIT 1"
    );
    $stmt->execute([$user_handle_binary]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function passkey_existing_credential_ids(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare(
        "SELECT credential_id
         FROM passkey_credentials
         WHERE user_id = ? AND is_active = 1"
    );
    $stmt->execute([$user_id]);

    $ids = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $ids[] = (string) $id;
    }

    return $ids;
}

function passkey_store_credential(PDO $pdo, int $user_id, object $data, ?string $label = null): array
{
    $credential_id = $data->credentialId instanceof ByteBuffer
        ? $data->credentialId->getBinaryString()
        : passkey_base64url_to_binary((string) $data->credentialId);

    $user_handle = passkey_user_handle($user_id);
    $public_key = (string) ($data->credentialPublicKey ?? '');
    $aaguid = '';
    if (isset($data->AAGUID)) {
        $aaguid = $data->AAGUID instanceof ByteBuffer
            ? $data->AAGUID->getHex()
            : (string) $data->AAGUID;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO passkey_credentials
            (user_id, user_handle, credential_id, label, credential_public_key, attestation_format, aaguid, sign_count, is_discoverable, is_active, created_at, updated_at)
         VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, NOW(), NOW())"
    );
    $stmt->execute([
        $user_id,
        $user_handle,
        $credential_id,
        $label ?: ('Passkey ' . date('Y-m-d H:i')),
        $public_key,
        (string) ($data->attestationFormat ?? ''),
        $aaguid,
        (int) ($data->signatureCounter ?? 0),
    ]);

    return [
        'credential_id' => $credential_id,
        'credential_id_b64' => passkey_binary_to_base64url($credential_id),
    ];
}

function passkey_update_sign_count(PDO $pdo, string $credential_id_binary, int $sign_count): void
{
    $stmt = $pdo->prepare(
        "UPDATE passkey_credentials
         SET sign_count = ?, last_used_at = NOW(), updated_at = NOW()
         WHERE credential_id = ?"
    );
    $stmt->execute([$sign_count, $credential_id_binary]);
}

function passkey_delete_credential(PDO $pdo, int $user_id, string $credential_id_binary): bool
{
    $stmt = $pdo->prepare(
        "UPDATE passkey_credentials
         SET is_active = 0, updated_at = NOW()
         WHERE user_id = ? AND credential_id = ?"
    );
    $stmt->execute([$user_id, $credential_id_binary]);
    return $stmt->rowCount() > 0;
}

function passkey_credential_count(PDO $pdo, int $user_id): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM passkey_credentials WHERE user_id = ? AND is_active = 1"
    );
    $stmt->execute([$user_id]);
    return (int) $stmt->fetchColumn();
}

function passkey_build_session_payload(array $user, string $method = 'passkey'): array
{
    $role = (string) ($user['role'] ?? 'student');

    return [
        'user_id'       => (int) $user['user_id'],
        'full_name'     => (string) $user['full_name'],
        'email'         => (string) $user['email'],
        'role'          => $role,
        'last_activity' => time(),
        'created_at'    => time(),
        'terms_version' => $user['terms_version'] ?? null,
        'auth_method'   => $method,
        'totp_verified' => true,
    ];
}

function passkey_apply_session(array $user, string $method = 'passkey'): void
{
    foreach (passkey_build_session_payload($user, $method) as $key => $value) {
        $_SESSION[$key] = $value;
    }

    session_regenerate_id(false);
    session_write_close();
}

function passkey_json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function passkey_json_error(string $message, int $status = 400, array $extra = []): void
{
    passkey_json_response(array_merge([
        'success' => false,
        'message' => $message,
    ], $extra), $status);
}

function passkey_json_decode_body(): array
{
    $raw = trim((string) file_get_contents('php://input'));
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        passkey_json_error('Invalid request body.', 400);
    }

    return $decoded;
}

function passkey_require_feature(?PDO $pdo = null): void
{
    if (!passkey_available($pdo)) {
        passkey_json_error('Passkeys are not available in this environment yet.', 503);
    }
}

function passkey_credentials_for_context(PDO $pdo, string $context): array
{
    $roles = passkey_allowed_roles_for_context($context);

    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $pdo->prepare(
        "SELECT pc.credential_id
         FROM passkey_credentials pc
         INNER JOIN users u ON u.user_id = pc.user_id
         WHERE pc.is_active = 1 AND u.is_active = 1 AND u.role IN ({$placeholders})
         ORDER BY pc.created_at DESC"
    );
    $stmt->execute($roles);

    return array_map(static function ($row) {
        return (string) $row['credential_id'];
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
}
