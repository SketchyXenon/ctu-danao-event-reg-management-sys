<?php
// ============================================================
//  waitlist_helper.php
//  Waitlist Logic — Event Registration Management System
//
//  FUNCTIONS
//  ─────────
//  waitlist_join($pdo, $user_id, $event_id)  → ['ok'=>bool, 'msg'=>string]
//  waitlist_leave($pdo, $user_id, $event_id) → ['ok'=>bool, 'msg'=>string]
//  waitlist_position($pdo, $user_id, $event_id) → int|null
//  waitlist_count($pdo, $event_id)           → int
//  waitlist_promote($pdo, $event_id)         → array|null  promoted user row
//
//  PROMOTION FLOW (called from my-registrations.php on cancel)
//  ────────────────────────────────────────────────────────────
//  1. Student cancels their confirmed registration.
//  2. my-registrations.php calls waitlist_promote($pdo, $event_id).
//  3. If someone is waiting, they are:
//       a. Removed from waitlists table
//       b. Their registration row updated to 'confirmed'
//          (or inserted if they never had one)
//       c. A promotion email is sent to them
//  4. Returns the promoted user's row so the caller can
//     display a confirmation message to the admin/organizer.
// ============================================================

require_once __DIR__ . '/email_helper.php';
require_once __DIR__ . '/schema_compat.php';


// ══════════════════════════════════════════════════════════════
//  waitlist_join()
//  Add a student to the waitlist for a full event.
//  Guards:
//   – event must be active
//   – event must actually be full (or student may just register)
//   – student must not already be confirmed/pending
//   – student must not already be on the waitlist
// ══════════════════════════════════════════════════════════════
function waitlist_join(PDO $pdo, int $user_id, int $event_id): array
{
    if (!schema_table_exists($pdo, 'waitlists')) {
        return ['ok' => false, 'msg' => 'The waitlist feature is not available until the database is upgraded.'];
    }

    // 1. Fetch event
    $ev = $pdo->prepare(
        "SELECT event_id, title, max_slots, status FROM events
          WHERE event_id = ? AND status = 'active'"
    );
    $ev->execute([$event_id]);
    $ev = $ev->fetch(PDO::FETCH_ASSOC);

    if (!$ev) {
        return ['ok' => false, 'msg' => 'Event not found or no longer available.'];
    }

    // 2. Already actively registered?
    $reg = $pdo->prepare(
        "SELECT status FROM registrations
          WHERE user_id = ? AND event_id = ? LIMIT 1"
    );
    $reg->execute([$user_id, $event_id]);
    $reg = $reg->fetch(PDO::FETCH_ASSOC);

    if ($reg && $reg['status'] !== 'cancelled') {
        return ['ok' => false, 'msg' => 'You are already registered for this event.'];
    }

    // 3. Already on the waitlist?
    $wl = $pdo->prepare(
        "SELECT waitlist_id FROM waitlists
          WHERE user_id = ? AND event_id = ? LIMIT 1"
    );
    $wl->execute([$user_id, $event_id]);
    if ($wl->fetch()) {
        return ['ok' => false, 'msg' => 'You are already on the waitlist for this event.'];
    }

    // 4. Is the event actually full?
    $cnt = $pdo->prepare(
        "SELECT COUNT(*) FROM registrations
          WHERE event_id = ? AND status != 'cancelled'"
    );
    $cnt->execute([$event_id]);
    $enrolled = (int)$cnt->fetchColumn();

    if ($enrolled < $ev['max_slots']) {
        // Slot opened up — tell them to register normally
        return ['ok' => false, 'msg' => 'A slot just opened up! Please register directly instead.'];
    }

    // 5. Insert into waitlist
    try {
        $pdo->prepare(
            "INSERT INTO waitlists (user_id, event_id) VALUES (?, ?)"
        )->execute([$user_id, $event_id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return ['ok' => false, 'msg' => 'You are already on the waitlist for this event.'];
        }
        error_log('waitlist_join error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Something went wrong. Please try again.'];
    }

    // 6. Get their position
    $pos = waitlist_position($pdo, $user_id, $event_id);

    return [
        'ok'  => true,
        'msg' => 'You\'ve been added to the waitlist for <strong>'
                 . htmlspecialchars($ev['title'])
                 . '</strong>! You are #' . $pos . ' in the queue. '
                 . 'We\'ll notify you if a slot opens up.',
    ];
}


// ══════════════════════════════════════════════════════════════
//  waitlist_leave()
//  Remove a student from the waitlist (they changed their mind).
// ══════════════════════════════════════════════════════════════
function waitlist_leave(PDO $pdo, int $user_id, int $event_id): array
{
    if (!schema_table_exists($pdo, 'waitlists')) {
        return ['ok' => false, 'msg' => 'The waitlist feature is not available until the database is upgraded.'];
    }

    $del = $pdo->prepare(
        "DELETE FROM waitlists WHERE user_id = ? AND event_id = ?"
    );
    $del->execute([$user_id, $event_id]);

    if ($del->rowCount() === 0) {
        return ['ok' => false, 'msg' => 'You were not on the waitlist for this event.'];
    }

    return ['ok' => true, 'msg' => 'You have been removed from the waitlist.'];
}


// ══════════════════════════════════════════════════════════════
//  waitlist_position()
//  Returns 1-based queue position for this student, or null
//  if they are not on the waitlist.
// ══════════════════════════════════════════════════════════════
function waitlist_position(PDO $pdo, int $user_id, int $event_id): ?int
{
    if (!schema_table_exists($pdo, 'waitlists')) {
        return null;
    }

    // Count how many people joined before this user
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) + 1 AS pos
           FROM waitlists
          WHERE event_id  = ?
            AND joined_at < (
                SELECT joined_at FROM waitlists
                 WHERE user_id = ? AND event_id = ?
                 LIMIT 1
            )"
    );
    $stmt->execute([$event_id, $user_id, $event_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) return null;

    // If the subquery found no row (user not on waitlist), returns null
    $joined = $pdo->prepare(
        "SELECT joined_at FROM waitlists WHERE user_id = ? AND event_id = ? LIMIT 1"
    );
    $joined->execute([$user_id, $event_id]);
    if (!$joined->fetch()) return null;

    return (int)$row['pos'];
}


// ══════════════════════════════════════════════════════════════
//  waitlist_count()
//  How many students are waiting for this event.
// ══════════════════════════════════════════════════════════════
function waitlist_count(PDO $pdo, int $event_id): int
{
    if (!schema_table_exists($pdo, 'waitlists')) {
        return 0;
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM waitlists WHERE event_id = ?"
    );
    $stmt->execute([$event_id]);
    return (int)$stmt->fetchColumn();
}


// ══════════════════════════════════════════════════════════════
//  waitlist_promote()
//  Called after a confirmed registration is cancelled.
//  Promotes the first person in the queue to 'confirmed'.
//
//  Returns the promoted user's full row array on success,
//  or null if nobody was waiting.
// ══════════════════════════════════════════════════════════════
function waitlist_promote(PDO $pdo, int $event_id): ?array
{
    if (!schema_table_exists($pdo, 'waitlists')) {
        return null;
    }

    // Find the first waiter (oldest joined_at)
    $next = $pdo->prepare(
        "SELECT w.waitlist_id, w.user_id, w.event_id,
                u.full_name, u.email,
                e.title, e.date_time, e.venue
           FROM waitlists w
           JOIN users  u ON u.user_id  = w.user_id
           JOIN events e ON e.event_id = w.event_id
          WHERE w.event_id = ?
          ORDER BY w.joined_at ASC
          LIMIT 1
          FOR UPDATE"
    );

    try {
        $pdo->beginTransaction();
        $next->execute([$event_id]);
        $waiter = $next->fetch(PDO::FETCH_ASSOC);

        if (!$waiter) {
            $pdo->rollBack();
            return null;
        }

        // Remove from waitlist
        $pdo->prepare(
            "DELETE FROM waitlists WHERE waitlist_id = ?"
        )->execute([$waiter['waitlist_id']]);

        // Upsert registration to 'confirmed'
        $existing = $pdo->prepare(
            "SELECT registration_id, status FROM registrations
              WHERE user_id = ? AND event_id = ? LIMIT 1"
        );
        $existing->execute([$waiter['user_id'], $event_id]);
        $reg = $existing->fetch(PDO::FETCH_ASSOC);

        if ($reg) {
            // Update existing (likely 'cancelled') row
            $pdo->prepare(
                "UPDATE registrations
                    SET status = 'confirmed', registered_at = NOW()
                  WHERE registration_id = ?"
            )->execute([$reg['registration_id']]);
        } else {
            $pdo->prepare(
                "INSERT INTO registrations (user_id, event_id, status, registered_at)
                 VALUES (?, ?, 'confirmed', NOW())"
            )->execute([$waiter['user_id'], $event_id]);
        }

        $pdo->commit();

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('waitlist_promote error: ' . $e->getMessage());
        return null;
    }

    // Send promotion email (outside transaction — non-fatal if it fails)
    try {
        _erms_send_waitlist_promoted_email(
            $waiter['email'],
            $waiter['full_name'],
            $waiter['title'],
            $waiter['date_time'],
            $waiter['venue']
        );
    } catch (Exception $e) {
        error_log('waitlist_promote email error: ' . $e->getMessage());
    }

    return $waiter;
}
