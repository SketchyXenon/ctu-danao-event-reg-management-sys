<?php
// ============================================================
//  event_reminder_helper.php
//  Daily reminder dispatcher for upcoming events.
//
//  Responsibilities:
//    - Detect events happening tomorrow
//    - Insert/update reminder log rows
//    - Send reminder emails to event creators
//    - Provide a shared email template for the cron job
// ============================================================

require_once __DIR__ . '/email_helper.php';

if (!function_exists('_erms_event_reminders_ready')) {
    function _erms_event_reminders_ready(PDO $pdo): bool
    {
        try {
            $pdo->query("SELECT reminder_id FROM event_reminders LIMIT 0");
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
}

if (!function_exists('_erms_event_reminder_date')) {
    function _erms_event_reminder_date(?DateTimeInterface $now = null): string
    {
        $base = $now ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable('now');
        return $base->modify('+1 day')->format('Y-m-d');
    }
}

if (!function_exists('_erms_event_reminder_manage_url')) {
    function _erms_event_reminder_manage_url(string $role): string
    {
        $base_url = defined('APP_BASE_URL') ? rtrim((string) APP_BASE_URL, '/') : '';
        $path = strtolower($role) === 'admin' ? '/admin/events' : '/organizer/events';
        return $base_url !== '' ? $base_url . $path : ltrim($path, '/');
    }
}

if (!function_exists('_erms_send_event_reminder_email')) {
    function _erms_send_event_reminder_email(
        string $to,
        string $full_name,
        string $event_title,
        string $event_date_time,
        string $venue,
        string $manage_url
    ): bool {
        $name = trim($full_name) !== '' ? trim($full_name) : 'there';
        $subject = 'Reminder: ' . $event_title . ' is tomorrow';

        $display_date = date('D, M j, Y g:i A', strtotime($event_date_time));
        $esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        $html = '
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background:#071a07;font-family:Arial,sans-serif;color:#e8f5e9;">
  <div style="max-width:640px;margin:0 auto;padding:24px;">
    <div style="background:#0f220f;border:1px solid rgba(249,168,37,.18);border-radius:14px;overflow:hidden;">
      <div style="padding:24px 24px 16px;border-bottom:1px solid rgba(249,168,37,.12);background:linear-gradient(180deg,rgba(249,168,37,.06),transparent);">
        <div style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#f9a825;font-weight:700;margin-bottom:8px;">Event Reminder</div>
        <h1 style="margin:0;font-size:24px;line-height:1.25;color:#ffffff;">' . $esc($name) . ', your event is tomorrow</h1>
        <p style="margin:12px 0 0;font-size:14px;line-height:1.7;color:#c7dec7;">This is a friendly reminder that one of your events is coming up soon.</p>
      </div>
      <div style="padding:24px;">
        <div style="background:#132813;border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:18px 20px;margin-bottom:18px;">
          <div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#f9a825;font-weight:700;margin-bottom:6px;">Event</div>
          <div style="font-size:18px;line-height:1.35;font-weight:700;color:#ffffff;margin-bottom:10px;">' . $esc($event_title) . '</div>
          <div style="font-size:14px;line-height:1.7;color:#dfe9df;">' . $esc($display_date) . '<br>' . $esc($venue) . '</div>
        </div>
        <p style="margin:0 0 18px;font-size:14px;line-height:1.7;color:#c7dec7;">Please review the event details and make any final preparations before it starts.</p>
        <div style="text-align:center;">
          <a href="' . $esc($manage_url) . '" style="display:inline-block;padding:12px 22px;background:#f9a825;color:#0d1117;text-decoration:none;border-radius:10px;font-weight:700;">Open Event Manager</a>
        </div>
      </div>
    </div>
    <p style="margin:14px 4px 0;font-size:12px;line-height:1.6;color:#94a994;text-align:center;">This reminder was sent automatically by ERMS one day before the event starts.</p>
  </div>
</body>
</html>';

        $text = "Hi {$name},\n\n"
              . "Reminder: '{$event_title}' starts tomorrow.\n"
              . "When: {$display_date}\n"
              . "Where: {$venue}\n\n"
              . "Open your event manager: {$manage_url}\n\n"
              . "This reminder was sent automatically by ERMS.";

        return erms_send_email($to, $subject, $html, $text);
    }
}

if (!function_exists('_erms_dispatch_event_reminders')) {
    function _erms_dispatch_event_reminders(PDO $pdo, ?DateTimeInterface $now = null): array
    {
        $stats = [
            'target_date' => _erms_event_reminder_date($now),
            'events_found' => 0,
            'rows_inserted' => 0,
            'emails_sent' => 0,
            'emails_failed' => 0,
            'skipped' => 0,
        ];

        if (!_erms_event_reminders_ready($pdo)) {
            $stats['skipped'] = 1;
            $stats['reason'] = 'event_reminders table missing';
            return $stats;
        }

        $targetDate = $stats['target_date'];

        $events = $pdo->prepare(
            "SELECT e.event_id, e.title, e.date_time, e.venue,
                    u.user_id AS recipient_user_id, u.full_name, u.email, u.role
             FROM events e
             JOIN users u ON u.user_id = e.created_by
             WHERE e.created_by IS NOT NULL
               AND e.status = 'active'
               AND DATE(e.date_time) = ?
             ORDER BY e.date_time ASC"
        );
        $events->execute([$targetDate]);
        $rows = $events->fetchAll(PDO::FETCH_ASSOC);
        $stats['events_found'] = count($rows);

        if (!$rows) {
            return $stats;
        }

        $ensureRow = $pdo->prepare(
            "INSERT IGNORE INTO event_reminders
                (event_id, recipient_user_id, recipient_kind, reminder_date, email_status)
             VALUES
                (?, ?, 'creator', ?, 'pending')"
        );
        $fetchRow = $pdo->prepare(
            "SELECT reminder_id, email_status, email_sent_at, email_error
             FROM event_reminders
             WHERE event_id = ? AND recipient_user_id = ? AND recipient_kind = 'creator' AND reminder_date = ?
             LIMIT 1"
        );
        $markSent = $pdo->prepare(
            "UPDATE event_reminders
             SET email_status = 'sent',
                 email_sent_at = NOW(),
                 email_error = NULL
             WHERE reminder_id = ?"
        );
        $markFailed = $pdo->prepare(
            "UPDATE event_reminders
             SET email_status = 'failed',
                 email_error = ?
             WHERE reminder_id = ?"
        );

        foreach ($rows as $row) {
            $email = trim((string) ($row['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $stats['emails_failed']++;
                continue;
            }

            $ensureRow->execute([
                (int) $row['event_id'],
                (int) $row['recipient_user_id'],
                $targetDate,
            ]);
            $stats['rows_inserted']++;

            $fetchRow->execute([
                (int) $row['event_id'],
                (int) $row['recipient_user_id'],
                $targetDate,
            ]);
            $reminder = $fetchRow->fetch(PDO::FETCH_ASSOC);

            if (!$reminder) {
                $stats['emails_failed']++;
                continue;
            }

            if (($reminder['email_status'] ?? '') === 'sent' && !empty($reminder['email_sent_at'])) {
                $stats['skipped']++;
                continue;
            }

            $manageUrl = _erms_event_reminder_manage_url((string) ($row['role'] ?? 'organizer'));

            try {
                $sent = _erms_send_event_reminder_email(
                    $email,
                    (string) ($row['full_name'] ?? ''),
                    (string) ($row['title'] ?? ''),
                    (string) ($row['date_time'] ?? ''),
                    (string) ($row['venue'] ?? ''),
                    $manageUrl
                );

                if ($sent) {
                    $markSent->execute([(int) $reminder['reminder_id']]);
                    $stats['emails_sent']++;
                } else {
                    $markFailed->execute([
                        'Email helper returned false',
                        (int) $reminder['reminder_id'],
                    ]);
                    $stats['emails_failed']++;
                }
            } catch (Throwable $e) {
                $markFailed->execute([
                    substr($e->getMessage(), 0, 1000),
                    (int) $reminder['reminder_id'],
                ]);
                error_log('Event reminder email failed: ' . $e->getMessage());
                $stats['emails_failed']++;
            }
        }

        return $stats;
    }
}
