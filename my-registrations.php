<?php
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/session_manager.php';
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/csrf_helper.php';
require_once __DIR__ . '/backend/waitlist_helper.php';
require_once __DIR__ . '/backend/avatar_helper.php';

require_login('login');
if (in_array($_SESSION['role'], ['admin','organizer'])) {
    $role = $_SESSION['role'];
    header('Location: ' . ($role==='admin' ? 'admin/dashboard' : 'organizer/dashboard'));
    exit;
}

$user_id   = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$msg       = '';
$msg_type  = '';

// ── Handle POST ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $reg_id = (int)($_POST['reg_id'] ?? 0);

    try {
        if ($action === 'cancel' && $reg_id) {
            $check = $pdo->prepare(
                "SELECT r.registration_id, r.event_id, e.date_time
                 FROM registrations r
                 JOIN events e ON e.event_id = r.event_id
                 WHERE r.registration_id = ? AND r.user_id = ? AND r.status != 'cancelled'"
            );
            $check->execute([$reg_id, $user_id]);
            $row = $check->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $msg = 'Registration not found or already cancelled.';
                $msg_type = 'error';
            } elseif (strtotime($row['date_time']) < time()) {
                $msg = 'You cannot cancel a registration for a past event.';
                $msg_type = 'error';
            } else {
                $cancelled_event_id = (int)$row['event_id'];
                $pdo->prepare("UPDATE registrations SET status = 'cancelled' WHERE registration_id = ? AND user_id = ?")
                    ->execute([$reg_id, $user_id]);
                $promoted = waitlist_promote($pdo, $cancelled_event_id);
                if ($promoted) {
                    $msg = 'Registration cancelled. A slot was automatically given to the next student on the waitlist.';
                } else {
                    $msg = 'Registration cancelled successfully.';
                }
                $msg_type = 'success';
            }
        }

        if ($action === 'waitlist_leave') {
            $event_id = (int)($_POST['event_id'] ?? 0);
            if ($event_id) {
                $result   = waitlist_leave($pdo, $user_id, $event_id);
                $msg      = $result['msg'];
                $msg_type = $result['ok'] ? 'success' : 'error';
            }
        }
    } catch (PDOException $e) {
        error_log('my-registrations POST: ' . $e->getMessage());
        $msg = 'A database error occurred. Please try again.';
        $msg_type = 'error';
    }
}

// ── Filters ────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'all';
$valid_filters = ['all', 'confirmed', 'pending', 'cancelled', 'waitlist'];
if (!in_array($filter, $valid_filters)) $filter = 'all';
$filter_labels = [
    'all' => 'all registrations',
    'confirmed' => 'confirmed registrations',
    'pending' => 'pending registrations',
    'cancelled' => 'cancelled registrations',
    'waitlist' => 'waitlist entries',
];
$archive_cutoff_sql = 'DATE_SUB(NOW(), INTERVAL 7 DAY)';

// ── Stats + queries ────────────────────────────────────────
$stats          = ['total'=>0,'confirmed'=>0,'pending'=>0,'cancelled'=>0,'upcoming'=>0];
$waitlist_count = 0;
$regs           = [];
$waitlist_items = [];

try {
    $stats_q = $pdo->prepare(
        "SELECT
           COUNT(*) AS total,
           SUM(r.status = 'confirmed') AS confirmed,
           SUM(r.status = 'pending')   AS pending,
           SUM(r.status = 'cancelled') AS cancelled,
           SUM(r.status != 'cancelled' AND e.date_time >= NOW()) AS upcoming
         FROM registrations r
         JOIN events e ON e.event_id = r.event_id
         WHERE r.user_id = ?
           AND e.date_time >= $archive_cutoff_sql"
    );
    $stats_q->execute([$user_id]);
    $stats = $stats_q->fetch(PDO::FETCH_ASSOC);

    $wl_count_q = $pdo->prepare(
        "SELECT COUNT(*)
         FROM waitlists w
         JOIN events e ON e.event_id = w.event_id
         WHERE w.user_id = ?
           AND e.date_time >= $archive_cutoff_sql"
    );
    $wl_count_q->execute([$user_id]);
    $waitlist_count = (int)$wl_count_q->fetchColumn();

    if ($filter !== 'waitlist') {
        $where  = "WHERE r.user_id = ?";
        $params = [$user_id];
        if ($filter !== 'all') {
            $where  .= " AND r.status = ?";
            $params[] = $filter;
        }
        $regs_q = $pdo->prepare(
            "SELECT r.registration_id, r.status, r.registered_at,
                    e.event_id, e.title, e.date_time, e.venue, e.max_slots, e.description,
                    COUNT(r2.registration_id) AS enrolled
             FROM registrations r
             JOIN events e ON e.event_id = r.event_id
             LEFT JOIN registrations r2 ON r2.event_id = e.event_id AND r2.status != 'cancelled'
             $where
               AND e.date_time >= $archive_cutoff_sql
             GROUP BY r.registration_id
             ORDER BY e.date_time ASC"
        );
        $regs_q->execute($params);
        $regs = $regs_q->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($filter === 'waitlist' || $filter === 'all') {
        $wl_q = $pdo->prepare(
            "SELECT w.waitlist_id, w.event_id, w.joined_at,
                    e.title, e.date_time, e.venue, e.max_slots,
                    COUNT(r.registration_id) AS enrolled,
                    (SELECT COUNT(*) + 1 FROM waitlists w2
                      WHERE w2.event_id = w.event_id AND w2.joined_at < w.joined_at) AS queue_pos
             FROM waitlists w
             JOIN events e ON e.event_id = w.event_id
             LEFT JOIN registrations r ON r.event_id = e.event_id AND r.status != 'cancelled'
             WHERE w.user_id = ?
               AND e.date_time >= $archive_cutoff_sql
             GROUP BY w.waitlist_id
             ORDER BY e.date_time ASC"
        );
        $wl_q->execute([$user_id]);
        $waitlist_items = $wl_q->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log('my-registrations GET: ' . $e->getMessage());
    if (!$msg) {
        $msg = 'A database error occurred. Please try again.';
        $msg_type = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Registrations | CTU ERMS</title>
  <meta name="description" content="View and manage all your event registrations at CTU Danao.">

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
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
      </svg>
      Dashboard
    </a>

    <a href="events" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
      </svg>
      Browse Events
    </a>

    <a href="my-registrations" class="nav-item active">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
      </svg>
      My Registrations
    </a>

    <div class="nav-label nav-label--section">Account</div>

    <a href="profile" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
      </svg>
      My Profile
    </a>

    <a href="faq" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9a4 4 0 118 0c0 2.5-3 3.5-3 5m0 4h.01"/>
      </svg>
      FAQ
    </a>

    <a href="index" class="nav-item">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3"/>
      </svg>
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
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
      </svg>
      Sign Out
    </a>
  </div>
</aside>

<!-- Sidebar backdrop (mobile) -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ── Main ────────────────────────────────────────────────── -->
<main class="main">

  <!-- Topbar -->
  <header class="topbar">
    <button id="menuBtn" class="topbar-btn" aria-label="Toggle menu">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
      </svg>
    </button>
    <div>
      <div class="topbar-title">My Registrations</div>
      <div class="topbar-sub">Track and manage your event sign-ups</div>
    </div>
    <div class="topbar-space"></div>
    <a href="events" class="btn btn-primary btn-sm">
      <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
      </svg>
      Browse Events
    </a>
    <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme">
      
    </button>
  </header>

  <div class="page">

    <!-- Alert -->
    <?php if ($msg): ?>
      <div class="alert alert-<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="<?= $msg_type === 'success' ? 'Registrations updated' : 'Registration notice' ?>" data-erms-notice-message="<?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <?php if ($msg_type === 'success'): ?>
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <?php else: ?>
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <?php endif; ?>
        <div><?= htmlspecialchars($msg) ?></div>
      </div>
    <?php endif; ?>

    <!-- Stat cards — 4 col -->
    <div class="stats-row stats-row--4">
      <div class="stat-card blue">
        <div class="stat-label">Total Registered</div>
        <div class="stat-val"><?= (int)$stats['total'] ?></div>
        <div class="stat-desc">All time</div>
      </div>
      <div class="stat-card green">
        <div class="stat-label">Confirmed</div>
        <div class="stat-val"><?= (int)$stats['confirmed'] ?></div>
        <div class="stat-desc">Active spots</div>
      </div>
      <div class="stat-card gold">
        <div class="stat-label">Upcoming</div>
        <div class="stat-val"><?= (int)$stats['upcoming'] ?></div>
        <div class="stat-desc">Events ahead</div>
      </div>
      <div class="stat-card red">
        <div class="stat-label">Pending</div>
        <div class="stat-val"><?= (int)$stats['pending'] ?></div>
        <div class="stat-desc">Awaiting confirm</div>
      </div>
    </div>

    <!-- Registrations card -->
    <div class="card">
      <!-- Header: title left, filter tabs right -->
      <div class="card-header">
        <div>
          <div class="card-title">My Registrations</div>
          <?php
            $display_count = $filter === 'waitlist' ? count($waitlist_items) : count($regs);
            $total_display = $filter === 'all' ? count($regs) + count($waitlist_items) : $display_count;
          ?>
          <div class="card-sub"><?= $total_display ?> record<?= $total_display !== 1 ? 's' : '' ?><?= ($filter !== 'all') ? ' &mdash; filtered' : '' ?></div>
        </div>
        <!-- Filter tabs -->
        <div class="mr-tabs">
          <?php foreach (['all'=>'All','confirmed'=>'Confirmed','pending'=>'Pending','cancelled'=>'Cancelled','waitlist'=>'Waitlist'] as $val => $label): ?>
            <a href="?status=<?= $val ?>" class="mr-tab <?= $filter === $val ? 'mr-tab--active' : '' ?>">
              <?= $label ?>
              <?php if ($val === 'all'): ?>
                <span class="mr-tab-count"><?= (int)$stats['total'] ?></span>
              <?php elseif ($val === 'confirmed'): ?>
                <span class="mr-tab-count"><?= (int)$stats['confirmed'] ?></span>
              <?php elseif ($val === 'pending'): ?>
                <span class="mr-tab-count"><?= (int)$stats['pending'] ?></span>
              <?php elseif ($val === 'cancelled'): ?>
                <span class="mr-tab-count"><?= (int)$stats['cancelled'] ?></span>
              <?php elseif ($val === 'waitlist'): ?>
                <span class="mr-tab-count"><?= $waitlist_count ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Empty state -->
      <?php
        $show_regs = $filter !== 'waitlist' && !empty($regs);
        $show_wl   = ($filter === 'waitlist' || $filter === 'all') && !empty($waitlist_items);
        $is_empty  = !$show_regs && !$show_wl;
      ?>
      <?php if ($is_empty): ?>
        <?php
          $empty_label = $filter_labels[$filter] ?? 'registrations';
          $has_other_activity = ((int)($stats['total'] ?? 0) > 0) || $waitlist_count > 0;
          if ($filter === 'all') {
              $empty_title = "No registrations yet";
              $empty_desc  = "You haven't signed up for any events.";
          } elseif ($filter === 'waitlist') {
              $empty_title = "No waitlist entries yet";
              $empty_desc  = $has_other_activity
                  ? 'You have registrations, but none are on the waitlist. Try another tab above.'
                  : 'Try a different filter above.';
          } else {
              $empty_title = 'No ' . $empty_label . ' yet';
              $empty_desc  = $has_other_activity
                  ? 'You have other registrations, but none match this status yet. Try the All tab or another filter above.'
                  : 'Try a different filter above.';
          }
        ?>
        <div class="empty-state">
          <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24"
               class="empty-state__icon">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"
              d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
          </svg>
          <div class="empty-state__title"><?= htmlspecialchars($empty_title) ?></div>
          <div class="empty-state__desc"><?= htmlspecialchars($empty_desc) ?></div>
          <a href="events" class="btn btn-primary">Browse Available Events →</a>
        </div>

      <?php else: ?>
        <div class="mr-list">

          <?php if ($show_regs): ?>
            <?php foreach ($regs as $r):
              $is_past    = strtotime($r['date_time']) < time();
              $can_cancel = !$is_past && $r['status'] !== 'cancelled';
              $pct        = $r['max_slots'] > 0 ? min(100, round(($r['enrolled'] / $r['max_slots']) * 100)) : 0;
              $bar_mod    = $pct >= 90 ? 'full' : ($pct >= 60 ? 'warn' : 'ok');
            ?>
            <div class="mr-row <?= $is_past ? 'mr-row--past' : '' ?>">
              <div class="mr-stripe mr-stripe--<?= $r['status'] ?>"></div>
              <div class="mr-info">
                <div class="mr-title"><?= htmlspecialchars($r['title']) ?></div>
                <div class="mr-meta">
                  <span>
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <?= date('D, M j, Y', strtotime($r['date_time'])) ?>
                  </span>
                  <span>
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <?= date('g:i A', strtotime($r['date_time'])) ?>
                  </span>
                  <span>
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <?= htmlspecialchars($r['venue']) ?>
                  </span>
                  <span class="mr-meta-reg">
                    Registered <?= date('M j, Y', strtotime($r['registered_at'])) ?>
                  </span>
                </div>
                <div class="mr-slots">
                  <span class="mr-slots-lbl"><?= $r['enrolled'] ?>/<?= $r['max_slots'] ?> slots</span>
                  <div class="prog mr-prog">
                    <div class="prog-bar <?= $bar_mod ?>" style="width:<?= $pct ?>%"></div>
                  </div>
                  <span class="mr-slots-pct"><?= $pct ?>%</span>
                </div>
              </div>
              <div class="mr-actions">
                <span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span>
                <?php if ($is_past): ?>
                  <span class="badge badge-past">Past</span>
                <?php endif; ?>
                <?php if ($can_cancel): ?>
                  <button class="btn btn-ghost btn-sm mr-cancel-btn"
                          data-reg-id="<?= $r['registration_id'] ?>"
                          data-event="<?= htmlspecialchars($r['title'], ENT_QUOTES) ?>">
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    Cancel
                  </button>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>

          <?php if ($show_wl): ?>
            <?php if ($show_regs): ?>
              <div class="mr-section-divider">Waitlist</div>
            <?php endif; ?>
            <?php foreach ($waitlist_items as $wl):
              $pct_wl   = $wl['max_slots'] > 0 ? min(100, round(($wl['enrolled'] / $wl['max_slots']) * 100)) : 100;
            ?>
            <div class="mr-row mr-row--waitlist">
              <div class="mr-stripe mr-stripe--waitlist"></div>
              <div class="mr-info">
                <div class="mr-title"><?= htmlspecialchars($wl['title']) ?></div>
                <div class="mr-meta">
                  <span>
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <?= date('D, M j, Y · g:i A', strtotime($wl['date_time'])) ?>
                  </span>
                  <span>
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <?= htmlspecialchars($wl['venue']) ?>
                  </span>
                  <span class="mr-meta-reg">
                    Joined waitlist <?= date('M j, Y', strtotime($wl['joined_at'])) ?>
                  </span>
                </div>
                <div class="mr-slots">
                  <span class="mr-slots-lbl"><?= $wl['enrolled'] ?>/<?= $wl['max_slots'] ?> slots (full)</span>
                  <div class="prog mr-prog">
                    <div class="prog-bar full"></div>
                  </div>
                  <span class="mr-slots-pct">Queue #<?= (int)$wl['queue_pos'] ?></span>
                </div>
              </div>
              <div class="mr-actions">
                <span class="badge badge-waitlist">#<?= (int)$wl['queue_pos'] ?></span>
                <form method="POST" class="form-inline">
                  <?= csrf_token_field() ?>
                  <input type="hidden" name="action" value="waitlist_leave">
                  <input type="hidden" name="event_id" value="<?= $wl['event_id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm js-confirm-submit"
                          data-confirm="<?= htmlspecialchars('Leave the waitlist for \'' . $wl['title'] . '\'?', ENT_QUOTES) ?>"
                          data-confirm-title="Leave waitlist"
                          data-confirm-subtext="This will remove your spot in the queue for this event."
                          data-confirm-confirm-text="Leave">
                    <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    Leave
                  </button>
                </form>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>

        </div>
      <?php endif; ?>
    </div>

  </div><!-- /page -->
</main><!-- /main -->

<!-- ── Cancel Confirm Modal ─────────────────────────────────── -->
<div class="modal-overlay" id="cancelModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Cancel Registration?</span>
      <button class="modal-close" type="button" data-close-modal="cancelModal">✕</button>
    </div>
    <div class="modal-body">
      <p class="modal-body-text">
        Are you sure you want to cancel your registration for
        <strong id="cancelEventName" class="modal-event-name"></strong>?
        This will free up your slot for other students.
      </p>
      <div class="mr-warning">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        This action cannot be undone. You may re-register if slots are still available.
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost btn-sm" type="button" data-close-modal="cancelModal">Keep Registration</button>
      <form method="POST" id="cancelForm" class="form-inline">
        <?= csrf_token_field() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="reg_id" id="cancelRegId">
        <button type="submit" class="btn btn-danger btn-sm">Yes, Cancel It</button>
      </form>
    </div>
  </div>
</div>


<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/my-registrations.js" <?= csp_nonce_attr() ?>></script>
<?php echo session_timeout_warning_html('.'); ?>
</body>
</html>
