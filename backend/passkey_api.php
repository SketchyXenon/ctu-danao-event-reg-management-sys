<?php
// ============================================================
//  passkey_api.php
//  AJAX endpoint for passkey registration and login
// ============================================================

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/csrf_helper.php';
require_once __DIR__ . '/login_limiter.php';
require_once __DIR__ . '/password_helper.php';
require_once __DIR__ . '/device_history_helper.php';
require_once __DIR__ . '/passkey_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function passkey_current_user_row(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT user_id, full_name, email, role, is_active, terms_version
         FROM users
         WHERE user_id = ? LIMIT 1"
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

try {
    $body = passkey_json_decode_body();
    $action = strtolower(trim((string) ($body['action'] ?? $_GET['action'] ?? '')));
    if ($action === '') {
        passkey_json_error('Missing action.', 400);
    }

    if (isset($body['csrf_token'])) {
        csrf_verify_token((string) $body['csrf_token'], false);
    }

    $feature_ready = passkey_available($pdo);
    if (!$feature_ready) {
        passkey_json_error('Passkeys are not enabled or the server is not ready for them yet.', 503);
    }

    switch ($action) {
        case 'begin_register': {
            $user = passkey_current_user_row($pdo);
            if (!$user) {
                passkey_json_error('You must be signed in to add a passkey.', 401);
            }

            $webauthn = passkey_webauthn();
            $existing = passkey_existing_credential_ids($pdo, (int) $user['user_id']);
            $createArgs = $webauthn->getCreateArgs(
                passkey_user_handle((int) $user['user_id']),
                (string) $user['email'],
                (string) $user['full_name'],
                PASSKEYS_REGISTRATION_TIMEOUT,
                true,
                true,
                null,
                $existing
            );

            $scope = 'register_' . (int) $user['user_id'];
            passkey_store_challenge($scope, $webauthn->getChallenge()->getBinaryString(), [
                'user_id' => (int) $user['user_id'],
            ]);

            passkey_json_response([
                'success' => true,
                'options' => $createArgs,
            ]);
        }

        case 'finish_register': {
            $user = passkey_current_user_row($pdo);
            if (!$user) {
                passkey_json_error('You must be signed in to add a passkey.', 401);
            }

            $scope = 'register_' . (int) $user['user_id'];
            $challenge = passkey_get_challenge($scope);
            if ($challenge === '') {
                passkey_json_error('Passkey registration expired. Please start again.', 400);
            }

            $clientDataJSON = passkey_base64url_to_binary((string) ($body['clientDataJSON'] ?? ''));
            $attestationObject = passkey_base64url_to_binary((string) ($body['attestationObject'] ?? ''));
            if ($clientDataJSON === '' || $attestationObject === '') {
                passkey_json_error('Incomplete passkey registration response.', 400);
            }

            $webauthn = passkey_webauthn();
            $data = $webauthn->processCreate($clientDataJSON, $attestationObject, $challenge, true, true, false);
            $stored = passkey_store_credential($pdo, (int) $user['user_id'], $data, trim((string) ($body['label'] ?? '')));
            passkey_clear_challenge($scope);

            passkey_json_response([
                'success' => true,
                'message' => 'Passkey added successfully.',
                'credential_id' => $stored['credential_id_b64'],
                'credentials' => passkey_list_credentials($pdo, (int) $user['user_id']),
            ]);
        }

        case 'list_credentials': {
            $user = passkey_current_user_row($pdo);
            if (!$user) {
                passkey_json_error('You must be signed in to view passkeys.', 401);
            }

            passkey_json_response([
                'success' => true,
                'credentials' => passkey_list_credentials($pdo, (int) $user['user_id']),
            ]);
        }

        case 'delete_credential': {
            $user = passkey_current_user_row($pdo);
            if (!$user) {
                passkey_json_error('You must be signed in to manage passkeys.', 401);
            }

            $credentialId = passkey_base64url_to_binary((string) ($body['credential_id'] ?? ''));
            if ($credentialId === '') {
                passkey_json_error('Missing credential ID.', 400);
            }

            $deleted = passkey_delete_credential($pdo, (int) $user['user_id'], $credentialId);
            if (!$deleted) {
                passkey_json_error('That passkey could not be removed.', 404);
            }

            passkey_json_response([
                'success' => true,
                'message' => 'Passkey removed.',
                'credentials' => passkey_list_credentials($pdo, (int) $user['user_id']),
            ]);
        }

        case 'begin_login': {
            $context = strtolower(trim((string) ($body['context'] ?? 'student')));
            $credentialIds = passkey_credentials_for_context($pdo, $context);

            $webauthn = passkey_webauthn();
            $getArgs = $webauthn->getGetArgs(
                $credentialIds,
                PASSKEYS_LOGIN_TIMEOUT,
                true,
                true,
                true,
                true,
                true,
                true
            );

            $scope = 'login_' . $context;
            passkey_store_challenge($scope, $webauthn->getChallenge()->getBinaryString(), [
                'context' => $context,
            ]);

            passkey_json_response([
                'success' => true,
                'options' => $getArgs,
                'context' => $context,
            ]);
        }

        case 'finish_login': {
            $context = strtolower(trim((string) ($body['context'] ?? 'student')));
            $roles = passkey_allowed_roles_for_context($context);
            $scope = 'login_' . $context;
            $challenge = passkey_get_challenge($scope);
            if ($challenge === '') {
                passkey_json_error('Passkey sign-in expired. Please try again.', 400);
            }

            $credentialId = passkey_base64url_to_binary((string) ($body['credentialId'] ?? $body['rawId'] ?? ''));
            $clientDataJSON = passkey_base64url_to_binary((string) ($body['clientDataJSON'] ?? ''));
            $authenticatorData = passkey_base64url_to_binary((string) ($body['authenticatorData'] ?? ''));
            $signature = passkey_base64url_to_binary((string) ($body['signature'] ?? ''));
            $userHandle = passkey_base64url_to_binary((string) ($body['userHandle'] ?? ''));

            if ($credentialId === '' || $clientDataJSON === '' || $authenticatorData === '' || $signature === '') {
                passkey_json_error('Incomplete passkey sign-in response.', 400);
            }

            $credential = passkey_get_credential_by_id($pdo, $credentialId);
            if (!$credential) {
                passkey_json_error('Passkey not recognized.', 404);
            }

            if (!in_array((string) $credential['role'], $roles, true)) {
                $desired = passkey_role_label($roles[0] ?? 'student');
                passkey_json_error('Please use the ' . $desired . ' tab to sign in with this passkey.', 403);
            }

            $expectedUserHandle = (string) $credential['user_handle'];
            if ($userHandle !== '' && !hash_equals($expectedUserHandle, $userHandle)) {
                passkey_json_error('Passkey user mismatch.', 403);
            }

            $webauthn = passkey_webauthn();
            $prevCount = isset($credential['sign_count']) ? (int) $credential['sign_count'] : null;
            $webauthn->processGet(
                $clientDataJSON,
                $authenticatorData,
                $signature,
                (string) $credential['credential_public_key'],
                $challenge,
                $prevCount,
                true,
                true
            );

            $nextCount = $webauthn->getSignatureCounter();
            if ($nextCount !== null) {
                passkey_update_sign_count($pdo, $credentialId, $nextCount);
            }
            passkey_clear_challenge($scope);

            $ip = get_client_ip();
            try {
                record_successful_login((string) $credential['email'], $ip);
            } catch (Throwable $e) {
                error_log('passkey successful login log failed: ' . $e->getMessage());
            }

            try {
                $is_new_ip = device_history_record($pdo, (int) $credential['user_id'], (string) $credential['email']);
                if ($is_new_ip && defined('MAIL_METHOD') && MAIL_METHOD !== 'none') {
                    send_new_ip_alert($pdo, (int) $credential['user_id'], (string) $credential['email'], (string) $credential['full_name']);
                }
            } catch (Throwable $e) {
                error_log('passkey device history skipped: ' . $e->getMessage());
            }

            $redirect = ((string) $credential['role'] === 'admin')
                ? 'admin/dashboard'
                : (((string) $credential['role'] === 'organizer') ? 'organizer/dashboard' : 'dashboard');

            passkey_apply_session($credential, 'passkey');

            passkey_json_response([
                'success' => true,
                'message' => 'Passkey sign-in successful.',
                'redirect' => $redirect,
            ]);
        }

        default:
            passkey_json_error('Unsupported action.', 400);
    }
} catch (WebAuthnException $e) {
    passkey_json_error('Passkey verification failed: ' . $e->getMessage(), 400);
} catch (PDOException $e) {
    error_log('passkey_api PDO error: ' . $e->getMessage());
    passkey_json_error('A database error occurred.', 500);
} catch (Throwable $e) {
    error_log('passkey_api error: ' . $e->getMessage());
    passkey_json_error('Passkey request failed.', 500);
}
