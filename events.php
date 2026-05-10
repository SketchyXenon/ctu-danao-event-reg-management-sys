<?php
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/session_manager.php';
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/waitlist_helper.php';
require_once __DIR__ . '/backend/avatar_helper.php';
require_once __DIR__ . '/backend/email_helper.php';
require_once __DIR__ . '/backend/event_audience_helper.php';

require_login('login');
if (in_array($_SESSION['role'], ['admin','organizer'])) {
    $role = $_SESSION['role'];
    header('Location: ' . ($role==='admin' ? 'admin/dashboard' : 'organizer/dashboard'));
    exit;
}

$user_id   = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$events_has_created_by = schema_column_exists($pdo, 'events', 'created_by');
$waitlists_enabled     = schema_table_exists($pdo, 'waitlists');

$student_q = $pdo->prepare("SELECT department, program FROM users WHERE user_id = ? LIMIT 1");
$student_q->execute([$user_id]);
$student_profile = $student_q->fetch(PDO::FETCH_ASSOC) ?: ['department' => '', 'program' => ''];
$student_department = strtoupper(trim((string)($student_profile['department'] ?? '')));
$student_program    = strtoupper(trim((string)($student_profile['program'] ?? '')));

// ── Handle Registration POST ───────────────────────────────
$msg      = '';
$msg_type = '';

// Waitlist join
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'waitlist_join') {
    csrf_verify();
    $event_id = (int)($_POST['event_id'] ?? 0);
    if ($event_id) {
        $ev = $pdo->prepare("SELECT event_id, title, status, date_time, venue, max_slots, audience_scope, audience_department, audience_program FROM events WHERE event_id = ? AND status = 'active'");
        $ev->execute([$event_id]);
        $ev = $ev->fetch(PDO::FETCH_ASSOC);
        if (!$ev) {
            $msg = 'Event not found or no longer available.';
            $msg_type = 'error';
        } elseif (!event_audience_matches_student($ev, $student_profile)) {
            $msg = event_audience_reason($ev, $student_profile);
            $msg_type = 'error';
        } else {
            $result   = waitlist_join($pdo, $user_id, $event_id);
            $msg      = $result['msg'];
            $msg_type = $result['ok'] ? 'success' : 'error';
        }
    }
}

// Waitlist leave
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'waitlist_leave') {
    csrf_verify();
    $event_id = (int)($_POST['event_id'] ?? 0);
    if ($event_id) {
        $result   = waitlist_leave($pdo, $user_id, $event_id);
        $msg      = $result['msg'];
        $msg_type = $result['ok'] ? 'success' : 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    csrf_verify();
    $event_id = (int)($_POST['event_id'] ?? 0);

    if (!$event_id) {
        $msg = 'Invalid event.'; $msg_type = 'error';
    } else {
        $ev = $pdo->prepare("SELECT event_id, title, max_slots, status, date_time, venue, audience_scope, audience_department, audience_program FROM events WHERE event_id = ? AND status = 'active'");
        $ev->execute([$event_id]);
        $ev = $ev->fetch(PDO::FETCH_ASSOC);

        if (!$ev) {
            $msg = 'Event not found or no longer available.'; $msg_type = 'error';
        } elseif (!event_audience_matches_student($ev, $student_profile)) {
            $msg = event_audience_reason($ev, $student_profile); $msg_type = 'error';
        } else {
            // ── Transaction + SELECT FOR UPDATE prevents race condition ──
            // Without this, two concurrent requests could both read "49/50 slots"
            // and both insert, overbooking the event.
            try {
                $pdo->beginTransaction();

                // Lock the event row for the duration of this transaction
                $exists = $pdo->prepare(
                    "SELECT registration_id, status FROM registrations
                      WHERE user_id = ? AND event_id = ? FOR UPDATE"
                );
                $exists->execute([$user_id, $event_id]);
                $existing = $exists->fetch(PDO::FETCH_ASSOC);

                if ($existing && $existing['status'] !== 'cancelled') {
                    // Already actively registered
                    $pdo->rollBack();
                    $msg = 'You are already registered for this event.'; $msg_type = 'error';
                } else {
                    // Lock + count slots atomically — no other transaction can insert between here and the write
                    $enrolled = $pdo->prepare(
                        "SELECT COUNT(*) FROM registrations
                          WHERE event_id = ? AND status != 'cancelled' FOR UPDATE"
                    );
                    $enrolled->execute([$event_id]);

                    if ((int)$enrolled->fetchColumn() >= $ev['max_slots']) {
                        $pdo->rollBack();
                        $msg = 'Sorry, this event is already full.'; $msg_type = 'error';
                    } else {
                        if ($existing && $existing['status'] === 'cancelled') {
                            // Previously cancelled — UPDATE to avoid uq_user_event violation
                            $pdo->prepare(
                                "UPDATE registrations SET status = 'confirmed', registered_at = NOW()
                                  WHERE registration_id = ?"
                            )->execute([$existing['registration_id']]);
                        } else {
                            // Brand new registration
                            $pdo->prepare(
                                "INSERT INTO registrations (user_id, event_id, status, registered_at)
                                 VALUES (?, ?, 'confirmed', NOW())"
                            )->execute([$user_id, $event_id]);
                        }
                        $pdo->commit();

                        // Send confirmation email — outside the transaction so a
                        // mail failure never rolls back an otherwise good registration.
                        // Fetch the user's email fresh from DB (not all sessions store it).
                        try {
                            $ue = $pdo->prepare("SELECT email, full_name FROM users WHERE user_id = ? LIMIT 1");
                            $ue->execute([$user_id]);
                            $ue = $ue->fetch(PDO::FETCH_ASSOC);
                            if ($ue) {
                                _erms_send_registration_confirmed_email(
                                    $ue['email'],
                                    $ue['full_name'],
                                    $ev['title'],
                                    $ev['date_time'],
                                    $ev['venue']
                                );
                            }
                        } catch (Exception $e) {
                            error_log('Registration confirmation email failed: ' . $e->getMessage());
                        }

                        $msg = 'Successfully registered for <strong>' . htmlspecialchars($ev['title']) . '</strong>! A confirmation email has been sent.';
                        $msg_type = 'success';
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($e->getCode() === '23000') {
                    $msg = 'You are already registered for this event.'; $msg_type = 'error';
                } else {
                    error_log('Registration error: ' . $e->getMessage());
                    $msg = 'Something went wrong. Please try again.'; $msg_type = 'error';
                }
            }
        }
    }
}

// ── Filters & pagination ───────────────────────────────────
require_once __DIR__ . '/backend/paginate.php';

$search     = trim($_GET['q']            ?? '');
$filter     = $_GET['filter']            ?? 'all';
$sort       = in_array($_GET['sort'] ?? '', ['date','date_desc','slots','slots_asc']) ? ($_GET['sort'] ?? 'date') : 'date';
$category_f = (int)($_GET['category_id'] ?? 0);
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = 9;

$all_categories = $pdo->query("SELECT category_id, category_name FROM event_categories ORDER BY category_name")->fetchAll(PDO::FETCH_ASSOC);

// ── Build WHERE ────────────────────────────────────────────
$base_where  = "e.status = 'active' AND e.date_time >= NOW()";
$search_params = [];
if ($search) {
    $base_where   .= " AND (e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ?)";
    $search_params = array_merge($search_params, ["%$search%", "%$search%", "%$search%"]);
}
if ($category_f > 0) {
    $base_where   .= " AND e.category_id = ?";
    $search_params[] = $category_f;
}

$order_map = [
    'date'       => 'e.date_time ASC',        // Earliest first (default)
    'date_desc'  => 'e.date_time DESC',        // Latest first
    'slots'      => 'slots_left DESC',         // Most available slots first
    'slots_asc'  => 'slots_left ASC',          // Fewest slots first (almost full)
];
$order = $order_map[$sort] ?? 'e.date_time ASC';
$audience_scope_sql = "LOWER(TRIM(COALESCE(e.audience_scope, '')))";
$audience_match_sql = "(
    $audience_scope_sql IN ('', 'all', 'all students', 'open to all students', 'public', 'everyone')
    OR ($audience_scope_sql = 'department' AND UPPER(TRIM(COALESCE(e.audience_department, ''))) = ?)
    OR ($audience_scope_sql = 'program' AND UPPER(TRIM(COALESCE(e.audience_department, ''))) = ? AND UPPER(TRIM(COALESCE(e.audience_program, ''))) = ?)
)";

// ── Tab counts ─────────────────────────────────────────────
$creator_join_sql = $events_has_created_by ? "LEFT JOIN users            u  ON u.user_id      = e.created_by" : "";
$creator_select_sql = $events_has_created_by ? "u.full_name AS creator_name, u.role AS creator_role," : "NULL AS creator_name, NULL AS creator_role,";
$waitlist_select_sql = $waitlists_enabled
    ? "MAX(CASE WHEN wl.user_id = ? THEN 1 ELSE 0 END) AS on_waitlist,
            COUNT(DISTINCT wl2.waitlist_id) AS waitlist_count"
    : "0 AS on_waitlist,
            0 AS waitlist_count";
$waitlist_join_sql = $waitlists_enabled
    ? "LEFT JOIN waitlists wl  ON wl.event_id = e.event_id AND wl.user_id = ?
     LEFT JOIN waitlists wl2 ON wl2.event_id = e.event_id"
    : "";

$tab_q = $pdo->prepare(
    "SELECT
        COUNT(DISTINCT e.event_id) AS total,
        COUNT(DISTINCT CASE WHEN ur.user_id IS NOT NULL THEN e.event_id END) AS registered,
        COUNT(DISTINCT CASE WHEN ur.user_id IS NULL AND (e.max_slots - COALESCE(ec.enrolled,0)) > 0 AND $audience_match_sql THEN e.event_id END) AS available
     FROM events e
     LEFT JOIN (SELECT event_id, COUNT(*) AS enrolled FROM registrations WHERE status != 'cancelled' GROUP BY event_id) ec ON ec.event_id = e.event_id
     LEFT JOIN registrations ur ON ur.event_id = e.event_id AND ur.user_id = ? AND ur.status != 'cancelled'
     WHERE $base_where"
);
$tab_q->execute(array_merge([$student_department, $student_department, $student_program, $user_id], $search_params));
$counts = $tab_q->fetch(PDO::FETCH_ASSOC) ?: ['total'=>0,'registered'=>0,'available'=>0];

// ── Filter HAVING ──────────────────────────────────────────
$filter_having = '';
if ($filter === 'available')  $filter_having = 'HAVING is_registered = 0 AND slots_left > 0 AND is_eligible = 1';
if ($filter === 'registered') $filter_having = 'HAVING is_registered = 1';

// ── Count for pagination ───────────────────────────────────
$cnt_q = $pdo->prepare(
    "SELECT COUNT(*) FROM (
        SELECT e.event_id,
               (e.max_slots - COUNT(DISTINCT r.registration_id)) AS slots_left,
               MAX(CASE WHEN ur.user_id = ? THEN 1 ELSE 0 END) AS is_registered,
               MAX(CASE WHEN $audience_match_sql THEN 1 ELSE 0 END) AS is_eligible
        FROM events e
        LEFT JOIN registrations r  ON r.event_id = e.event_id AND r.status != 'cancelled'
        LEFT JOIN registrations ur ON ur.event_id = e.event_id AND ur.user_id = ? AND ur.status != 'cancelled'
        WHERE $base_where
        GROUP BY e.event_id
        $filter_having
    ) AS sub"
);
$cnt_q->execute(array_merge([$user_id, $student_department, $student_department, $student_program, $user_id], $search_params));
$total = (int)$cnt_q->fetchColumn();

$pg = paginate($total, $per_page, $page);

// ── Paginated events ───────────────────────────────────────
$ev_q = $pdo->prepare(
    "SELECT e.event_id, e.title, e.description, e.date_time, e.venue, e.max_slots,
            e.audience_scope, e.audience_department, e.audience_program,
            ec.category_name,
            $creator_select_sql
            COUNT(DISTINCT r.registration_id) AS enrolled,
            (e.max_slots - COUNT(DISTINCT r.registration_id)) AS slots_left,
            MAX(CASE WHEN $audience_match_sql THEN 1 ELSE 0 END) AS is_eligible,
            MAX(CASE WHEN ur.user_id = ? THEN 1 ELSE 0 END) AS is_registered,
            MAX(CASE WHEN ur.user_id = ? THEN ur.status ELSE NULL END) AS my_status,
            $waitlist_select_sql
     FROM events e
     LEFT JOIN event_categories ec ON ec.category_id = e.category_id
     LEFT JOIN registrations r  ON r.event_id = e.event_id AND r.status != 'cancelled'
     LEFT JOIN registrations ur ON ur.event_id = e.event_id AND ur.user_id = ? AND ur.status != 'cancelled'
     $creator_join_sql
     $waitlist_join_sql
     WHERE $base_where
     GROUP BY e.event_id
     $filter_having
     ORDER BY $order
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$ev_params = [$student_department, $student_department, $student_program, $user_id, $user_id];
if ($waitlists_enabled) {
    $ev_params[] = $user_id;
}
$ev_params[] = $user_id;
if ($waitlists_enabled) {
    $ev_params[] = $user_id;
}
$ev_q->execute(array_merge($ev_params, $search_params));
$all_events = $ev_q->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Browse Events | CTU ERMS</title>
  <meta name="description" content="Browse and register for upcoming academic events, seminars, and campus activities at CTU Danao.">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <!-- Font preconnect (reduces render-blocking DNS lookup) -->
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="has-sidebar">

<!-- ── Sidebar ────────────────────────────────────────────── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-row">
      <div class="brand-crest">CTU</div>
      <div class="brand-text">
        <h1>ERMS</h1>
        <p>Student Portal</p>
      </div>
    </div>
  </div>
  <div class="sb-clock">
    <div class="sb-clock__time" id="sbTime">--:--:--</div>
    <div class="sb-clock__date" id="sbDate">--- --, ----</div>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Menu</div>
    <a href="dashboard" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </a>
    <a href="events" class="nav-item active">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
      Browse Events
    </a>
    <a href="my-registrations" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
      My Registrations
    </a>
    <div class="nav-label nav-label--section">Account</div>
    <a href="profile" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
      My Profile
    </a>
    <a href="faq" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9a4 4 0 118 0c0 2.5-3 3.5-3 5m0 4h.01"/></svg>
      FAQ
    </a>
    <a href="index" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3"/></svg>
      Homepage
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="user-card">
      <div class="av-circle"><?= avatar_img($user_id, 36, $full_name) ?></div>
      <div class="user-info">
        <div class="name"><?= htmlspecialchars($full_name) ?></div>
        <div class="role">Student</div>
      </div>
    </div>
    <a href="backend/logout" class="logout-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
      Sign Out
    </a>
  </div>
</aside>

<!-- Sidebar backdrop (mobile) -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ── Topbar ──────────────────────────────────────────────── -->
<header class="topbar">
  <button id="menuBtn" class="topbar-btn" aria-label="Toggle menu">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Browse Events</div>
    <div class="topbar-sub"><?= $total ?> event<?= $total !== 1 ? 's' : '' ?> found</div>
  </div>
  <div class="topbar-space"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<!-- ── Main ───────────────────────────────────────────────── -->
<main class="main">
  <div class="page">

    <?php if ($msg): ?>
      <div class="alert alert-<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-title="<?= $msg_type === 'success' ? 'Success' : 'Notice' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($msg), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <?= $msg_type === 'success'
          ? '<svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>'
          : '<svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>'
        ?>
        <div><?= $msg ?></div>
      </div>
    <?php endif; ?>

    <div class="page-header">
      <h2>Browse Events</h2>
      <p>Discover and register for upcoming events on campus.</p>
    </div>

    <!-- Toolbar -->
    <form method="GET" id="filterForm">
      <div class="toolbar">
        <div class="search-box">
          <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search events, venues…" id="searchInput">
        </div>
        <div class="filter-tabs">
          <?php foreach (['all'=>'All','available'=>'Available','registered'=>'Registered'] as $val=>$lbl): ?>
            <button type="button"
                    class="filter-tab <?= $filter===$val?'active':'' ?>"
                    data-filter-value="<?= $val ?>"><?= $lbl ?></button>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($all_categories)): ?>
          <select name="category_id" class="sort-select" id="categorySelect">
            <option value="0">All Categories</option>
            <?php foreach ($all_categories as $cat): ?>
              <option value="<?= $cat['category_id'] ?>" <?= $category_f===$cat['category_id']?'selected':'' ?>>
                <?= htmlspecialchars($cat['category_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <select name="sort" class="sort-select" id="sortSelect">
          <option value="date"      <?= $sort==='date'      ?'selected':'' ?>>Earliest First</option>
          <option value="date_desc" <?= $sort==='date_desc' ?'selected':'' ?>>Latest First</option>
          <option value="slots"     <?= $sort==='slots'     ?'selected':'' ?>>Most Available</option>
          <option value="slots_asc" <?= $sort==='slots_asc' ?'selected':'' ?>>Almost Full</option>
        </select>
        <input type="hidden" name="filter" id="filterInput" value="<?= htmlspecialchars($filter) ?>">
      </div>
    </form>

    <!-- Counts row -->
    <div class="counts-row">
      <div class="count-chip blue"><div class="dot"></div><?= (int)$counts['total'] ?> Total</div>
      <div class="count-chip green"><div class="dot"></div><?= (int)$counts['registered'] ?> Registered</div>
      <div class="count-chip gold"><div class="dot"></div><?= (int)$counts['available'] ?> Available</div>
    </div>

    <!-- Events grid -->
    <div class="events-grid">
      <?php if (!empty($all_events)): ?>
        <?php foreach ($all_events as $ev):
          $slots_left = max(0, (int)$ev['slots_left']);
          $enrolled   = (int)$ev['enrolled'];
          $max        = (int)$ev['max_slots'];
          $pct        = $max > 0 ? min(100, round(($enrolled / $max) * 100)) : 0;
          $is_full    = $slots_left <= 0;
          $is_reg     = (bool)$ev['is_registered'];
          $is_eligible = event_audience_matches_student($ev, $student_profile);
          $audience_label = event_audience_label(
            (string)($ev['audience_scope'] ?? 'all'),
            $ev['audience_department'] ?? null,
            $ev['audience_program'] ?? null
          );
          $eligibility_reason = event_audience_reason($ev, $student_profile);
          $bar_class  = $pct >= 100 ? 'full' : ($pct >= 75 ? 'warn' : 'ok');
          $card_class = $is_reg ? 'registered' : (!$is_eligible ? 'restricted' : ($is_full ? 'full' : 'available'));
          $event_date_time = (string)($ev['date_time'] ?? '');
          $event_date_label = $event_date_time !== '' && strtotime($event_date_time) !== false
            ? date('D, F d, Y · g:i A', strtotime($event_date_time))
            : 'Date not set';
          $event_venue = trim((string)($ev['venue'] ?? ''));
          if ($event_venue === '') {
            $event_venue = 'Location not set';
          }
          // Build data for JS modals (use event_id — not id)
          $modal_data = [
            'event_id'       => (int)$ev['event_id'],
            'title'          => $ev['title'],
            'description'    => $ev['description'] ?? '',
            'date'           => $event_date_label,
            'date_time'      => $event_date_time,
            'venue'          => $event_venue,
            'location'       => $event_venue,
            'enrolled'       => $enrolled,
            'registered'     => $enrolled,
            'max_slots'      => $max,
            'capacity'       => $max,
            'slots_left'     => $slots_left,
            'is_reg'         => $is_reg,
            'my_status'      => $ev['my_status'] ?? '',
            'is_full'        => $is_full,
            'on_waitlist'    => (bool)$ev['on_waitlist'],
            'waitlist_count' => (int)$ev['waitlist_count'],
            'waitlists_enabled' => $waitlists_enabled,
            'audience_label' => $audience_label,
            'is_eligible'    => $is_eligible,
            'eligibility_reason' => $eligibility_reason,
          ];
        ?>
          <div class="event-card <?= $card_class ?>">
            <div class="event-card-body">
              <div class="event-card-top">
                <div class="event-title"><?= htmlspecialchars($ev['title']) ?></div>
                <?php if ($is_reg): ?>
                  <span class="event-status-badge badge-<?= htmlspecialchars($ev['my_status'] ?? 'confirmed') ?>">
                    <?= ucfirst($ev['my_status'] ?? 'Registered') ?>
                  </span>
                <?php elseif (!$is_eligible): ?>
                  <span class="event-status-badge badge-restricted">Restricted</span>
                <?php elseif ($is_full): ?>
                  <span class="event-status-badge badge-full">Full</span>
                <?php else: ?>
                  <span class="event-status-badge badge-available">Open</span>
                <?php endif; ?>
              </div>

              <?php if ($ev['description']): ?>
                <div class="event-desc"><?= htmlspecialchars($ev['description']) ?></div>
              <?php endif; ?>

              <?php if ($ev['category_name']): ?>
                <div class="ev-cat-wrap">
                  <span class="ev-cat-pill">
                    <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
                    <?= htmlspecialchars($ev['category_name']) ?>
                  </span>
                  <span class="ev-cat-pill ev-audience-pill">
                    <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <?= htmlspecialchars($audience_label) ?>
                  </span>
                </div>
              <?php else: ?>
                <div class="ev-cat-wrap">
                  <span class="ev-cat-pill ev-audience-pill">
                    <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <?= htmlspecialchars($audience_label) ?>
                  </span>
                </div>
              <?php endif; ?>

              <?php if (!empty($ev['creator_name'])): ?>
                <div class="ev-organiser">
                  <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                  Organised by <?= htmlspecialchars($ev['creator_name']) ?>
                </div>
              <?php endif; ?>

              <div class="event-meta">
                <div class="meta-item date">
                  <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  <?= date('D, M d, Y · g:i A', strtotime($ev['date_time'])) ?>
                </div>
                <div class="meta-item">
                  <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                  <?= htmlspecialchars($ev['venue']) ?>
                </div>
              </div>

              <div class="slots-info">
                <div class="slots-row">
                  <span><?= $enrolled ?>/<?= $max ?> registered</span>
                  <span><?= $is_full ? 'Full' : $slots_left . ' left' ?></span>
                </div>
                <div class="prog"><div class="prog-bar <?= $bar_class ?>" style="width:<?= $pct ?>%"></div></div>
              </div>
            </div>

            <div class="event-card-footer">
              <div class="event-date-short"><?= date('M d', strtotime($ev['date_time'])) ?></div>
              <div class="ev-card-btns">
                <button class="btn btn-ghost btn-sm js-event-action"
                  data-action="detail"
                  data-event='<?= htmlspecialchars(json_encode($modal_data), ENT_QUOTES) ?>'>
                  Details
                </button>
                <?php if ($is_reg): ?>
                  <button class="btn btn-success btn-sm" disabled>Registered</button>
                <?php elseif (!$is_eligible): ?>
                  <button class="btn btn-outline-waitlist btn-sm" disabled title="<?= htmlspecialchars($eligibility_reason, ENT_QUOTES) ?>">Restricted</button>
                <?php elseif ((bool)$ev['on_waitlist']): ?>
                  <button class="btn btn-waitlist btn-sm js-event-action"
                    data-action="waitlist-leave"
                    data-event='<?= htmlspecialchars(json_encode(array_merge($modal_data, [
                      "pos" => waitlist_position($pdo, $user_id, (int)$ev["event_id"]),
                    ])), ENT_QUOTES) ?>'>
                    On Waitlist
                  </button>
                <?php elseif ($is_full): ?>
                  <?php if ($waitlists_enabled): ?>
                    <button class="btn btn-outline-waitlist btn-sm js-event-action"
                      data-action="waitlist-join"
                      data-event='<?= htmlspecialchars(json_encode(array_merge($modal_data, [
                        "waitlist_count" => (int)$ev["waitlist_count"],
                      ])), ENT_QUOTES) ?>'>
                      Join Waitlist
                    </button>
                  <?php else: ?>
                    <button class="btn btn-outline-waitlist btn-sm" disabled title="Waitlist is unavailable until the database is upgraded.">
                      Full
                    </button>
                  <?php endif; ?>
                <?php else: ?>
                  <button class="btn btn-primary btn-sm js-event-action"
                    data-action="register"
                    data-event='<?= htmlspecialchars(json_encode($modal_data), ENT_QUOTES) ?>'>
                    Register →
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state">
          <div class="empty-icon">Empty</div>
          <h3><?= $search ? 'No events found' : 'No events available' ?></h3>
          <p><?= $search ? 'Try a different search or clear your filters.' : 'Check back soon for upcoming events.' ?></p>
          <?php if ($search || $filter !== 'all' || $category_f): ?>
            <a href="events" class="btn btn-ghost btn-clear-filters">Clear Filters</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php render_pagination($pg, ['q'=>$search, 'filter'=>$filter, 'sort'=>$sort, 'category_id'=>$category_f?:null]); ?>

  </div>
</main>

<!-- ── Detail Modal ───────────────────────────────────────── -->
<div class="modal-overlay" id="detailModal">
  <div class="modal">
    <div class="modal-header">
      <div>
        <div class="modal-title" id="detail-title"></div>
        <div class="modal-sub" id="detail-sub"></div>
      </div>
      <button class="modal-close" type="button" data-close-modal="detailModal">✕</button>
    </div>
    <div class="modal-body">
      <div class="modal-detail-row"><span class="label">Date</span><span class="val" id="detail-date"></span></div>
      <div class="modal-detail-row"><span class="label">Location</span><span class="val" id="detail-venue"></span></div>
      <div class="modal-detail-row"><span class="label">Capacity</span><span class="val" id="detail-capacity"></span></div>
      <div class="modal-detail-row"><span class="label">Audience</span><span class="val" id="detail-audience"></span></div>
      <div class="modal-detail-row" id="detail-desc-row"><span class="label">About</span><span class="val" id="detail-desc"></span></div>
      <div id="detail-warning"></div>
    </div>
    <div class="modal-footer" id="detail-footer"></div>
  </div>
</div>

<!-- ── Register Confirm Modal ─────────────────────────────── -->
<div class="modal-overlay" id="registerModal">
  <div class="modal modal--sm">
    <div class="modal-header">
      <div>
        <div class="modal-title">Confirm Registration</div>
        <div class="modal-sub" id="reg-event-name"></div>
      </div>
      <button class="modal-close" type="button" data-close-modal="registerModal">✕</button>
    </div>
    <div class="modal-body">
      <p class="modal-body-text">
        You are about to register for this event. Your spot will be confirmed immediately.
      </p>
      <div class="modal-detail-row"><span class="label">Date</span><span class="val" id="reg-event-date"></span></div>
      <div class="modal-detail-row"><span class="label">Location</span><span class="val" id="reg-event-venue"></span></div>
      <div class="modal-detail-row"><span class="label">Capacity</span><span class="val" id="reg-event-capacity"></span></div>
      <div id="reg-slots-warning" class="modal-slots-warning"></div>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="register">
      <input type="hidden" name="event_id" id="reg-event-id">
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-modal="registerModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Confirm Registration</button>
      </div>
    </form>
  </div>
</div>


<!-- ── Waitlist Join Modal ─────────────────────────────────── -->
<div class="modal-overlay" id="waitlistJoinModal">
  <div class="modal modal--sm">
    <div class="modal-header">
      <div>
        <div class="modal-title">Join the Waitlist</div>
        <div class="modal-sub" id="wj-event-name"></div>
      </div>
      <button class="modal-close" type="button" data-close-modal="waitlistJoinModal">✕</button>
    </div>
    <div class="modal-body">
      <p class="modal-body-text">
        This event is currently full. Join the waitlist and you'll be automatically
        confirmed if a slot opens up — we'll email you right away.
      </p>
      <div id="wj-queue-info" class="modal-slots-warning"></div>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="waitlist_join">
      <input type="hidden" name="event_id" id="wj-event-id">
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-modal="waitlistJoinModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Join Waitlist</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Waitlist Leave Modal ────────────────────────────────── -->
<div class="modal-overlay" id="waitlistLeaveModal">
  <div class="modal modal--sm">
    <div class="modal-header">
      <div>
        <div class="modal-title">Leave the Waitlist?</div>
        <div class="modal-sub" id="wl-event-name"></div>
      </div>
      <button class="modal-close" type="button" data-close-modal="waitlistLeaveModal">✕</button>
    </div>
    <div class="modal-body">
      <p class="modal-body-text">
        You are currently <strong id="wl-position"></strong> in the queue.
        If you leave, you'll lose your position and won't be notified when a slot opens.
      </p>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="waitlist_leave">
      <input type="hidden" name="event_id" id="wl-event-id">
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" data-close-modal="waitlistLeaveModal">Keep My Spot</button>
        <button type="submit" class="btn btn-danger">Leave Waitlist</button>
      </div>
    </form>
  </div>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/events.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html('.'); ?>
</body>
</html>
