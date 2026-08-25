<?php
require_once __DIR__ . '/backend/auth_guard.php';
require_once __DIR__ . '/backend/session_manager.php';
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/avatar_helper.php';

require_login('login');

if ($_SESSION['role'] === 'admin') {
    header('Location: admin/dashboard');
    exit;
}
if ($_SESSION['role'] === 'organizer') {
    header('Location: organizer/dashboard');
    exit;
}

$user_id   = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

// ── Stats ──────────────────────────────────────────────────
$stats_q = $pdo->prepare(
    "SELECT
       COUNT(*)                                                         AS total_regs,
       SUM(r.status = 'confirmed')                                      AS confirmed,
       SUM(r.status = 'pending')                                        AS pending,
       SUM(r.status != 'cancelled' AND e.date_time >= NOW())            AS upcoming
     FROM registrations r
     JOIN events e ON e.event_id = r.event_id
     WHERE r.user_id = ?"
);
$stats_q->execute([$user_id]);
$stats = $stats_q->fetch(PDO::FETCH_ASSOC);

$total_regs    = (int)$stats['total_regs'];
$confirmed     = (int)$stats['confirmed'];
$pending       = (int)$stats['pending'];
$upcoming_count= (int)$stats['upcoming'];

// ── My Registered Events (latest 6) ───────────────────────
$my_events = $pdo->prepare(
    "SELECT r.registration_id AS reg_id, r.status, r.registered_at,
            e.event_id, e.title, e.date_time, e.venue, e.max_slots,
            COUNT(r2.registration_id) AS enrolled
     FROM registrations r
     JOIN events e ON e.event_id = r.event_id
     LEFT JOIN registrations r2 ON r2.event_id = e.event_id AND r2.status != 'cancelled'
     WHERE r.user_id = ?
     GROUP BY r.registration_id
        ORDER BY e.date_time ASC
     LIMIT 6"
);
$my_events->execute([$user_id]);
$my_events = $my_events->fetchAll(PDO::FETCH_ASSOC);

// ── Upcoming Events to Discover (not yet registered) ──────
$browse = [];
try {
    $browse_q = $pdo->prepare(
        "SELECT e.event_id, e.title, e.date_time, e.venue, e.max_slots,
                ec.category_name,
                COUNT(r.registration_id) AS enrolled
         FROM events e
         LEFT JOIN event_categories ec ON ec.category_id = e.category_id
         LEFT JOIN registrations r ON r.event_id = e.event_id AND r.status != 'cancelled'
         WHERE e.status = 'active' AND e.date_time >= NOW()
           AND e.event_id NOT IN (
               SELECT event_id FROM registrations
               WHERE user_id = ? AND status != 'cancelled'
           )
         GROUP BY e.event_id
        ORDER BY e.date_time ASC
         LIMIT 6"
    );
    $browse_q->execute([$user_id]);
    $browse = $browse_q->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $browse = []; }

// ── Recent Activity ────────────────────────────────────────
$activity = $pdo->prepare(
    "SELECT r.status, r.registered_at, e.title, e.date_time
     FROM registrations r
     JOIN events e ON e.event_id = r.event_id
     WHERE r.user_id = ?
     ORDER BY r.registered_at DESC
     LIMIT 8"
);
$activity->execute([$user_id]);
$activity = $activity->fetchAll(PDO::FETCH_ASSOC);

// ── Greeting ───────────────────────────────────────────────
$registered = isset($_GET['registered']);
$hour       = (int)date('H');
$greeting   = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$first_name = explode(' ', trim($full_name))[0];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Dashboard — ERMS</title>
  <meta name="description" content="View your registered events, upcoming activities, and manage your CTU campus schedule.">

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
    <a href="dashboard" class="nav-item active">
      <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </a>
    <a href="events" class="nav-item">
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
    <div class="topbar-title">My Dashboard</div>
    <div class="topbar-sub"><?= date('l, F j, Y') ?></div>
  </div>
  <div class="topbar-space"></div>
  <a href="events" class="btn btn-primary btn-sm">
    <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
    Browse Events
  </a>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme">
    
  </button>
</header>

<!-- ── Main ───────────────────────────────────────────────── -->
<main class="main">
  <div class="page">

    <?php if ($registered): ?>
      <div class="alert alert-success" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="Registration Successful" data-erms-notice-message="Welcome to ERMS, <?= htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8') ?>! Your account is ready." data-erms-notice-subtext="Start browsing events below." data-erms-notice-tone="primary">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        Welcome to ERMS, <?= htmlspecialchars($first_name) ?>! Your account is ready — start browsing events below.
      </div>
    <?php endif; ?>

    <!-- Welcome banner -->
    <div class="welcome-banner">
      <div class="welcome-greeting"><?= $greeting ?>,</div>
      <div class="welcome-name"><?= htmlspecialchars($full_name) ?></div>
      <div class="welcome-sub">
        You have <strong class="accent-blue"><?= $upcoming_count ?></strong>
        upcoming <?= $upcoming_count === 1 ? 'event' : 'events' ?> registered.
        <?php if (!empty($browse)): ?>
          <strong class="accent-gold"><?= count($browse) ?></strong> new <?= count($browse) === 1 ? 'event is' : 'events are' ?> waiting for you.
        <?php else: ?>
          You're all caught up!
        <?php endif; ?>
      </div>
      <div class="welcome-actions">
        <a href="events" class="btn btn-primary">
          <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
          Browse All Events
        </a>
        <a href="my-registrations" class="btn btn-ghost">My Registrations →</a>
      </div>
    </div>

    <!-- Stat cards -->
    <div class="stats-row stats-row--4">
      <div class="stat-card blue">
        <div class="stat-label">Total Registered</div>
        <div class="stat-val"><?= $total_regs ?></div>
        <div class="stat-desc">All time sign-ups</div>
      </div>
      <div class="stat-card green">
        <div class="stat-label">Confirmed</div>
        <div class="stat-val"><?= $confirmed ?></div>
        <div class="stat-desc">Secured spots</div>
      </div>
      <div class="stat-card gold">
        <div class="stat-label">Pending</div>
        <div class="stat-val"><?= $pending ?></div>
        <div class="stat-desc">Awaiting confirmation</div>
      </div>
      <div class="stat-card red">
        <div class="stat-label">Upcoming</div>
        <div class="stat-val"><?= $upcoming_count ?></div>
        <div class="stat-desc">Events ahead</div>
      </div>
    </div>

    <!-- My Events + Activity -->
    <div class="grid-2 grid-2--mb">

      <!-- My Registered Events -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">My Registered Events</div>
            <div class="card-sub">Your upcoming &amp; past sign-ups</div>
          </div>
          <a href="my-registrations" class="btn btn-ghost btn-sm">View All →</a>
        </div>
        <div class="card-body">
          <?php if (!empty($my_events)): ?>
            <?php foreach ($my_events as $ev):
              $pct       = $ev['max_slots'] > 0 ? min(100, round(($ev['enrolled'] / $ev['max_slots']) * 100)) : 0;
              $bar_class = $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : 'ok');
            ?>
              <div class="event-row">
                <div class="event-dot <?= $ev['status'] ?>"></div>
                <div class="event-info">
                  <div class="event-title-row"><?= htmlspecialchars($ev['title']) ?></div>
                  <div class="event-meta-row">
                    <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <?= date('M d, Y · g:i A', strtotime($ev['date_time'])) ?>
                    &nbsp;·&nbsp;
                    <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <?= htmlspecialchars($ev['venue']) ?>
                  </div>
                  <div class="prog prog--mt">
                    <div class="prog-bar <?= $bar_class ?>" style="width:<?= $pct ?>%"></div>
                  </div>
                </div>
                <span class="badge badge-<?= $ev['status'] ?>"><?= ucfirst($ev['status']) ?></span>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty">
              <p>No registrations yet</p>
              <span>Browse events and register for your first one!</span>
              <div class="empty-actions"><a href="events" class="btn btn-primary btn-sm">Browse Events</a></div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Recent Activity -->
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Recent Activity</div>
            <div class="card-sub">Your latest actions</div>
          </div>
        </div>
        <div class="card-body">
          <?php if (!empty($activity)): ?>
            <?php foreach ($activity as $act): ?>
              <div class="activity-item">
                <div class="act-dot <?= $act['status'] ?>"></div>
                <div>
                  <div class="act-text">
                    <?php if ($act['status'] === 'confirmed'): ?>
                      Registered for <strong><?= htmlspecialchars($act['title']) ?></strong>
                    <?php elseif ($act['status'] === 'cancelled'): ?>
                      Cancelled registration for <strong><?= htmlspecialchars($act['title']) ?></strong>
                    <?php else: ?>
                      Pending — <strong><?= htmlspecialchars($act['title']) ?></strong>
                    <?php endif; ?>
                  </div>
                  <div class="act-time"><?= date('M d, Y · g:i A', strtotime($act['registered_at'])) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty">
              <p>No activity yet</p>
              <span>Actions will appear here once you register for an event.</span>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- Discover Events -->
    <div class="card">
      <div class="card-header">
        <div>
          <div class="card-title">Discover Events</div>
          <div class="card-sub">Upcoming events you haven't registered for yet</div>
        </div>
        <a href="events" class="btn btn-gold btn-sm">View All →</a>
      </div>
      <div class="card-body">
        <?php if (!empty($browse)): ?>
          <div class="browse-grid">
            <?php foreach ($browse as $ev):
              $slots_left = max(0, $ev['max_slots'] - $ev['enrolled']);
              $is_full    = $slots_left <= 0;
              $slot_class = $is_full ? 'low' : ($slots_left <= 5 ? 'low' : 'good');
            ?>
              <div class="browse-card">
                <?php if ($ev['category_name']): ?>
                  <div class="browse-cat"><?= htmlspecialchars($ev['category_name']) ?></div>
                <?php endif; ?>
                <div class="browse-title"><?= htmlspecialchars($ev['title']) ?></div>
                <div class="browse-date">
                  <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  <?= date('M d, Y · g:i A', strtotime($ev['date_time'])) ?>
                </div>
                <div class="browse-loc">
                  <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                  <?= htmlspecialchars($ev['venue']) ?>
                </div>
                <div class="browse-footer">
                  <span class="slots-pill <?= $slot_class ?>">
                    <?= $is_full ? 'Full' : $slots_left . ' slots left' ?>
                  </span>
                  <?php if (!$is_full): ?>
                    <a href="events?highlight=<?= $ev['event_id'] ?>" class="btn btn-primary btn-sm">Register →</a>
                  <?php else: ?>
                    <span class="badge badge-cancelled">Full</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty">
            <p>You're all caught up!</p>
            <span>No new events available right now. Check back soon.</span>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>
</main>


<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html('.'); ?>
</body>
</html>
