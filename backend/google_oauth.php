<?php
// ============================================================
//  google_oauth.php
//  Google Sign-In / Sign-Up helpers
// ============================================================

require_once __DIR__ . '/login_limiter.php';
require_once __DIR__ . '/device_history_helper.php';
require_once __DIR__ . '/password_helper.php';
require_once __DIR__ . '/consent_helper.php';
require_once __DIR__ . '/totp_helper.php';

if (!function_exists('google_oauth_is_enabled')) {
    function google_oauth_is_enabled(): bool
    {
        return defined('GOOGLE_OAUTH_ENABLED') ? (bool) GOOGLE_OAUTH_ENABLED : false;
    }
}

if (!function_exists('google_oauth_redirect_target')) {
    function google_oauth_redirect_target(string $flow = 'login'): string
    {
        return $flow === 'register' ? 'register' : 'login';
    }
}

if (!function_exists('google_oauth_base64url_decode')) {
    function google_oauth_base64url_decode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $padding = strlen($value) % 4;
        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }
        $decoded = base64_decode($value, true);
        return $decoded === false ? '' : $decoded;
    }
}

if (!function_exists('google_oauth_asn1_length')) {
    function google_oauth_asn1_length(int $length): string
    {
        if ($length <= 0x7F) {
            return chr($length);
        }

        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF) . $bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}

if (!function_exists('google_oauth_asn1_integer')) {
    function google_oauth_asn1_integer(string $value): string
    {
        if ($value === '') {
            $value = "\x00";
        }

        if (ord($value[0]) > 0x7F) {
            $value = "\x00" . $value;
        }

        return "\x02" . google_oauth_asn1_length(strlen($value)) . $value;
    }
}

if (!function_exists('google_oauth_asn1_sequence')) {
    function google_oauth_asn1_sequence(string $value): string
    {
        return "\x30" . google_oauth_asn1_length(strlen($value)) . $value;
    }
}

if (!function_exists('google_oauth_asn1_bit_string')) {
    function google_oauth_asn1_bit_string(string $value): string
    {
        return "\x03" . google_oauth_asn1_length(strlen($value) + 1) . "\x00" . $value;
    }
}

if (!function_exists('google_oauth_jwk_to_pem')) {
    function google_oauth_jwk_to_pem(array $jwk): string
    {
        if (($jwk['kty'] ?? '') !== 'RSA') {
            throw new RuntimeException('Unsupported Google JWK type');
        }

        $modulus  = google_oauth_base64url_decode((string) ($jwk['n'] ?? ''));
        $exponent = google_oauth_base64url_decode((string) ($jwk['e'] ?? ''));

        if ($modulus === '' || $exponent === '') {
            throw new RuntimeException('Invalid Google JWK key data');
        }

        $rsaPublicKey = google_oauth_asn1_sequence(
            google_oauth_asn1_integer($modulus) .
            google_oauth_asn1_integer($exponent)
        );

        $algorithmIdentifier = hex2bin('300d06092a864886f70d0101010500');
        if ($algorithmIdentifier === false) {
            throw new RuntimeException('Unable to build RSA algorithm identifier');
        }

        $subjectPublicKeyInfo = google_oauth_asn1_sequence(
            $algorithmIdentifier .
            google_oauth_asn1_bit_string($rsaPublicKey)
        );

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }
}

if (!function_exists('google_oauth_http_request')) {
    function google_oauth_http_request(string $url, string $method = 'GET', array $headers = [], ?string $body = null, int $timeout = 8): array
    {
        $method = strtoupper($method);
        $response = [
            'ok' => false,
            'status' => 0,
            'body' => '',
            'error' => '',
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $curlHeaders = $headers;
            if ($body !== null && !in_array('Content-Type: application/x-www-form-urlencoded', $curlHeaders, true)) {
                $curlHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $curlHeaders,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $result = curl_exec($ch);
            $response['status'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $response['error']  = curl_error($ch);
            curl_close($ch);
            if ($result !== false) {
                $response['ok'] = $response['status'] >= 200 && $response['status'] < 300;
                $response['body'] = (string) $result;
            }
            return $response;
        }

        $contextOptions = [
            'http' => [
                'method'  => $method,
                'timeout' => $timeout,
                'header'  => implode("\r\n", $headers),
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ];
        if ($body !== null) {
            $contextOptions['http']['content'] = $body;
        }

        $context = stream_context_create($contextOptions);
        $result = @file_get_contents($url, false, $context);
        if ($result === false) {
            $response['error'] = 'HTTP request failed';
            return $response;
        }

        $response['ok'] = true;
        $response['status'] = 200;
        $response['body'] = (string) $result;
        return $response;
    }
}

if (!function_exists('google_oauth_discovery_document')) {
    function google_oauth_discovery_document(): array
    {
        static $cached = null;
        if (is_array($cached)) {
            return $cached;
        }

        $defaults = [
            'issuer' => 'https://accounts.google.com',
            'authorization_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_endpoint' => 'https://oauth2.googleapis.com/token',
            'userinfo_endpoint' => 'https://openidconnect.googleapis.com/v1/userinfo',
            'jwks_uri' => 'https://www.googleapis.com/oauth2/v3/certs',
        ];

        $discovery = google_oauth_http_request('https://accounts.google.com/.well-known/openid-configuration');
        if (!$discovery['ok']) {
            return $cached = $defaults;
        }

        $data = json_decode($discovery['body'], true);
        if (!is_array($data)) {
            return $cached = $defaults;
        }

        return $cached = array_merge($defaults, $data);
    }
}

if (!function_exists('google_oauth_build_authorization_url')) {
    function google_oauth_build_authorization_url(string $flow, string $state, string $nonce): string
    {
        $doc = google_oauth_discovery_document();
        $params = [
            'client_id' => defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '',
            'redirect_uri' => defined('GOOGLE_REDIRECT_URI') ? GOOGLE_REDIRECT_URI : (defined('APP_BASE_URL') ? APP_BASE_URL . '/google-auth' : '/google-auth'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'prompt' => 'select_account',
        ];

        return $doc['authorization_endpoint'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('google_oauth_exchange_code')) {
    function google_oauth_exchange_code(string $code): array
    {
        $doc = google_oauth_discovery_document();
        $payload = http_build_query([
            'code' => $code,
            'client_id' => defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '',
            'client_secret' => defined('GOOGLE_CLIENT_SECRET') ? GOOGLE_CLIENT_SECRET : '',
            'redirect_uri' => defined('GOOGLE_REDIRECT_URI') ? GOOGLE_REDIRECT_URI : (defined('APP_BASE_URL') ? APP_BASE_URL . '/google-auth' : '/google-auth'),
            'grant_type' => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = google_oauth_http_request(
            $doc['token_endpoint'],
            'POST',
            ['Content-Type: application/x-www-form-urlencoded'],
            $payload
        );

        if (!$response['ok']) {
            throw new RuntimeException('Google token exchange failed');
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('Google token endpoint returned invalid JSON');
        }

        if (!empty($data['error'])) {
            throw new RuntimeException('Google token endpoint error: ' . $data['error']);
        }

        return $data;
    }
}

if (!function_exists('google_oauth_verify_id_token')) {
    function google_oauth_verify_id_token(string $idToken, string $expectedNonce = ''): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Invalid Google ID token');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = json_decode(google_oauth_base64url_decode($encodedHeader), true);
        $payload = json_decode(google_oauth_base64url_decode($encodedPayload), true);
        $signature = google_oauth_base64url_decode($encodedSignature);

        if (!is_array($header) || !is_array($payload) || $signature === '') {
            throw new RuntimeException('Unable to decode Google ID token');
        }

        if (($header['alg'] ?? '') !== 'RS256') {
            throw new RuntimeException('Unexpected Google ID token algorithm');
        }

        $doc = google_oauth_discovery_document();
        $jwksResponse = google_oauth_http_request($doc['jwks_uri']);
        if (!$jwksResponse['ok']) {
            throw new RuntimeException('Unable to fetch Google signing keys');
        }

        $jwks = json_decode($jwksResponse['body'], true);
        if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
            throw new RuntimeException('Invalid Google signing key set');
        }

        $kid = (string) ($header['kid'] ?? '');
        $selectedKey = null;
        foreach ($jwks['keys'] as $key) {
            if (is_array($key) && ($key['kid'] ?? '') === $kid) {
                $selectedKey = $key;
                break;
            }
        }

        if (!$selectedKey) {
            throw new RuntimeException('Google signing key not found');
        }

        $publicKey = openssl_pkey_get_public(google_oauth_jwk_to_pem($selectedKey));
        if (!$publicKey) {
            throw new RuntimeException('Unable to load Google public key');
        }

        $verified = openssl_verify($encodedHeader . '.' . $encodedPayload, $signature, $publicKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new RuntimeException('Google ID token signature verification failed');
        }

        $issuer = (string) ($payload['iss'] ?? '');
        if (!in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new RuntimeException('Google ID token issuer mismatch');
        }

        $clientId = defined('GOOGLE_CLIENT_ID') ? trim((string) GOOGLE_CLIENT_ID) : '';
        if ($clientId === '' || (string) ($payload['aud'] ?? '') !== $clientId) {
            throw new RuntimeException('Google ID token audience mismatch');
        }

        if ((int) ($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('Google ID token has expired');
        }

        if ($expectedNonce !== '' && (string) ($payload['nonce'] ?? '') !== $expectedNonce) {
            throw new RuntimeException('Google ID token nonce mismatch');
        }

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Google account email is invalid');
        }

        if (!filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Google account email is not verified');
        }

        if (empty($payload['sub'])) {
            throw new RuntimeException('Google account subject is missing');
        }

        return $payload;
    }
}

if (!function_exists('google_oauth_log_user_in')) {
    function google_oauth_log_user_in(PDO $pdo, array $user, string $redirect): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $role = (string) ($user['role'] ?? 'student');

        record_successful_login((string) $user['email'], $ip);

        try {
            $is_new_ip = device_history_record($pdo, (int) $user['user_id'], (string) $user['email']);
            if ($is_new_ip && defined('MAIL_METHOD') && MAIL_METHOD !== 'none') {
                send_new_ip_alert($pdo, (int) $user['user_id'], (string) $user['email'], (string) $user['full_name']);
            }
        } catch (PDOException $histErr) {
            error_log('google_oauth_log_user_in: ' . $histErr->getMessage());
        }

        if (totp_is_active($user)) {
            $_SESSION['2fa_pending_user_id']   = (int) $user['user_id'];
            $_SESSION['2fa_pending_email']     = (string) $user['email'];
            $_SESSION['2fa_pending_full_name'] = (string) $user['full_name'];
            $_SESSION['2fa_pending_role']      = $role;
            $_SESSION['2fa_pending_redirect']  = $redirect;
            unset($_SESSION['google_oauth_flow'], $_SESSION['google_oauth_state'], $_SESSION['google_oauth_nonce'], $_SESSION['google_oauth_pending']);
            session_write_close();
            header('Location: verify-2fa');
            exit;
        }

        $_SESSION['user_id']       = (int) $user['user_id'];
        $_SESSION['full_name']     = (string) $user['full_name'];
        $_SESSION['email']         = (string) $user['email'];
        $_SESSION['role']          = $role;
        $_SESSION['last_activity'] = time();
        $_SESSION['created_at']    = time();
        $_SESSION['terms_version'] = $user['terms_version'] ?? null;

        unset($_SESSION['google_oauth_flow'], $_SESSION['google_oauth_state'], $_SESSION['google_oauth_nonce'], $_SESSION['google_oauth_pending']);
        session_regenerate_id(false);
        session_write_close();

        header('Location: ' . $redirect);
        exit;
    }
}

if (!function_exists('google_oauth_pending_profile')) {
    function google_oauth_pending_profile(): array
    {
        $pending = $_SESSION['google_oauth_pending'] ?? [];
        return is_array($pending) ? $pending : [];
    }
}
