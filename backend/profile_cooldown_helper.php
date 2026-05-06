<?php
// ============================================================
//  profile_cooldown_helper.php
//  Shared 7-day cooldown helper for profile actions
// ============================================================

if (!function_exists('profile_action_cooldown_seconds')) {
    function profile_action_cooldown_seconds(): int
    {
        return 7 * 24 * 60 * 60;
    }
}

if (!function_exists('profile_action_cooldown_state')) {
    function profile_action_cooldown_state(?string $lastChangedAt, string $action): array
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

        $nextAllowedAt = $lastTs + profile_action_cooldown_seconds();
        $remaining = $nextAllowedAt - time();
        if ($remaining <= 0) {
            return $default;
        }

        if ($action === 'profile_info') {
            $message = 'Profile information can only be updated once every 7 days. You can try again on ' . date('F j, Y g:i A', $nextAllowedAt) . '.';
        } elseif ($action === 'password') {
            $message = 'Password changes can only be made once every 7 days. You can try again on ' . date('F j, Y g:i A', $nextAllowedAt) . '.';
        } else {
            $message = 'This action can only be completed once every 7 days. You can try again on ' . date('F j, Y g:i A', $nextAllowedAt) . '.';
        }

        return [
            'allowed' => false,
            'remaining_seconds' => $remaining,
            'next_allowed_at' => $nextAllowedAt,
            'message' => $message,
        ];
    }
}

if (!function_exists('profile_action_cooldown_display_message')) {
    function profile_action_cooldown_display_message(array $state): string
    {
        return (string) ($state['message'] ?? '');
    }
}
