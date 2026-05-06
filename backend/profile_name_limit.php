<?php
// ============================================================
//  profile_name_limit.php
//  Full-name change cooldown helper
// ============================================================

if (!function_exists('profile_name_change_cooldown_seconds')) {
    function profile_name_change_cooldown_seconds(): int
    {
        return 7 * 24 * 60 * 60;
    }
}

if (!function_exists('profile_normalize_name')) {
    function profile_normalize_name(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        $normalized = preg_replace('/\s+/u', ' ', $name);
        return is_string($normalized) ? trim($normalized) : $name;
    }
}

if (!function_exists('profile_name_change_state')) {
    function profile_name_change_state(?string $lastChangedAt): array
    {
        $default = [
            'allowed' => true,
            'remaining_seconds' => 0,
            'next_allowed_at' => null,
            'message' => '',
        ];

        if (empty($lastChangedAt)) {
            return $default;
        }

        $lastTs = strtotime((string) $lastChangedAt);
        if ($lastTs === false) {
            return $default;
        }

        $nextAllowedAt = $lastTs + profile_name_change_cooldown_seconds();
        $remaining = $nextAllowedAt - time();

        if ($remaining <= 0) {
            return $default;
        }

        return [
            'allowed' => false,
            'remaining_seconds' => $remaining,
            'next_allowed_at' => $nextAllowedAt,
            'message' => 'Name changes are limited to once every 7 days. You can change your name again on ' . date('F j, Y g:i A', $nextAllowedAt) . '.',
        ];
    }
}

if (!function_exists('profile_name_change_display_message')) {
    function profile_name_change_display_message(array $state): string
    {
        return (string) ($state['message'] ?? '');
    }
}
