<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/db_connect.php';
admin_only();

$admin = current_user();
$admin_id = (int) $admin['id'];

/* ── Stats — 1 query replaces 5 round trips ── */
// Initialise with safe defaults so the page never crashes on a DB hiccup
$total_students = $total_events = $total_registrations = $total_upcoming = $total_categories = 0;
$reg_by_status = []; $chart = []; $recent = []; $events_cap = []; $top_cats = []; $tomorrow_reminders = [];
try {
$_s = $pdo->query(
 "SELECT
  (SELECT COUNT(*) FROM users WHERE role='student')                          AS total_students,
  (SELECT COUNT(*) FROM users WHERE role='organizer')                        AS total_organizers,
  (SELECT COUNT(*) FROM events)                                              AS total_events,
  (SELECT COUNT(*) FROM registrations)                                       AS total_registrations,
  (SELECT COUNT(*) FROM events WHERE status='active' AND date_time>=NOW())   AS total_upcoming,
  (SELECT COUNT(*) FROM event_categories)                                    AS total_categories"
)->fetch();
$total_students      = (int)$_s['total_students'];
$total_organizers    = (int)$_s['total_organizers'];
$total_events        = (int)$_s['total_events'];
$total_registrations = (int)$_s['total_registrations'];
$total_upcoming      = (int)$_s['total_upcoming'];
$total_categories    = (int)$_s['total_categories'];
unset($_s);
$reg_by_status = $pdo->query("SELECT status, COUNT(*) AS cnt FROM registrations GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$chart = $pdo->query("SELECT DATE_FORMAT(registered_at,'%b') AS label, MONTH(registered_at) AS mo, YEAR(registered_at) AS yr, COUNT(*) AS cnt FROM registrations WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY yr, mo, label ORDER BY yr ASC, mo ASC")->fetchAll(PDO::FETCH_ASSOC);
$recent = $pdo->query("SELECT r.registration_id, r.status, r.registered_at, u.full_name, u.student_id, e.title AS event_title, ec.category_name FROM registrations r JOIN users u ON u.user_id=r.user_id JOIN events e ON e.event_id=r.event_id LEFT JOIN event_categories ec ON ec.category_id=e.category_id ORDER BY r.registered_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$events_cap = $pdo->query("SELECT e.title, e.max_slots, e.status, ec.category_name, COUNT(r.registration_id) AS enrolled FROM events e LEFT JOIN event_categories ec ON ec.category_id=e.category_id LEFT JOIN registrations r ON r.event_id=e.event_id AND r.status != 'cancelled' WHERE e.date_time >= NOW() GROUP BY e.event_id ORDER BY e.date_time ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$top_cats = $pdo->query("SELECT ec.category_name, COUNT(r.registration_id) AS total FROM event_categories ec LEFT JOIN events ev ON ev.category_id=ec.category_id LEFT JOIN registrations r ON r.event_id=ev.event_id AND r.status != 'cancelled' GROUP BY ec.category_id ORDER BY total DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

$reminders = $pdo->prepare(
 "SELECT e.event_id, e.title, e.date_time, e.venue
  FROM events e
  WHERE e.created_by = ?
    AND e.status = 'active'
    AND DATE(e.date_time) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
  ORDER BY e.date_time ASC
  LIMIT 5"
);
$reminders->execute([$admin_id]);
$tomorrow_reminders = $reminders->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { error_log('Admin dashboard query error: ' . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width,initial-scale=1">
 <title>Dashboard | ERMS Admin</title>
 <meta name="description" content="ERMS Admin Panel — event and registration management for CTU Danao.">

 <!-- Favicons -->
 <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
 <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32x32.png">
 <link rel="icon" type="image/png" sizes="16x16" href="../assets/img/favicon-16x16.png">
 <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
 <link rel="manifest" href="../assets/img/site.webmanifest">

 <!-- Font preconnect (reduces render-blocking DNS lookup) -->
 <link rel="preconnect" href="https://fonts.googleapis.com">
 <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
 <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700&family=Nunito:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
 <link rel="stylesheet" href="../assets/css/global.css">
 <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="has-sidebar mode-admin">
 <?php include 'partials/sidebar.php'; ?>

 <div class="topbar">
 <button id="menuToggle" class="topbar-btn" >
 <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
 </svg>
 </button>
 <div>
 <div class="topbar-title">Dashboard</div>
 <div class="topbar-subtitle"><?= date('l, F j, Y') ?></div>
 </div>
 <div class="topbar-spacer"></div>
 <div class="topbar-actions">
 <button id="themeToggle" class="theme-toggle" type="button" aria-label="Toggle theme"></button>
 </div>
</div>

 <main class="main">
 <div class="page-content">

 <!-- ── Stat Cards ── -->
 <div class="db-stats db-stats--5">
 <a href="users?role=student" class="db-stat db-stat--blue">
 <div class="db-stat__icon"><svg width="60" height="60" fill="currentColor" viewBox="0 0 24 24">
 <path d="M5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82zM12 3L1 9l11 6 9-4.91V17h2V9L12 3z"/>
 </svg></div>
 <div class="db-stat__label">Students</div>
 <div class="db-stat__value"><?= number_format($total_students) ?></div>
 <div class="db-stat__sub">Registered accounts</div>
 </a>
 <a href="users?role=organizer" class="db-stat db-stat--gold">
 <div class="db-stat__icon"><svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
 </svg></div>
 <div class="db-stat__label">Organizers</div>
 <div class="db-stat__value"><?= number_format($total_organizers) ?></div>
 <div class="db-stat__sub">Active organizers</div>
 </a>
 <a href="events" class="db-stat db-stat--green">
 <div class="db-stat__icon"><svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
 </svg></div>
 <div class="db-stat__label">Events</div>
 <div class="db-stat__value"><?= number_format($total_events) ?></div>
 <div class="db-stat__sub"><?= $total_upcoming ?> upcoming</div>
 </a>
 <a href="registrations" class="db-stat db-stat--red">
 <div class="db-stat__icon"><svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
 </svg></div>
 <div class="db-stat__label">Registrations</div>
 <div class="db-stat__value"><?= number_format($total_registrations) ?></div>
 <div class="db-stat__sub"><?= number_format($reg_by_status['confirmed'] ?? 0) ?> confirmed</div>
 </a>
 <a href="categories" class="db-stat db-stat--blue">
 <div class="db-stat__icon"><svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/>
 </svg></div>
 <div class="db-stat__label">Categories</div>
 <div class="db-stat__value"><?= number_format($total_categories) ?></div>
 <div class="db-stat__sub">Event types</div>
 </a>
 </div>

 <!-- ── Chart + Activity ── -->
 <?php if (!empty($tomorrow_reminders)): ?>
 <div class="db-card" style="margin-top:18px;">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Tomorrow's Reminders</div>
 <div class="db-card__sub">Email reminders are sent automatically one day before each active event you created.</div>
 </div>
 </div>
 <div class="db-card__body db-card__body--flush">
 <ul class="db-activity">
 <?php foreach ($tomorrow_reminders as $ev): ?>
 <li>
 <div class="db-dot db-dot--gold"></div>
 <div>
 <div class="db-act-text"><strong><?= htmlspecialchars($ev['title']) ?></strong> starts tomorrow</div>
 <div class="db-act-time"><?= date('M d, Y g:i A', strtotime($ev['date_time'])) ?> · <?= htmlspecialchars($ev['venue']) ?></div>
 </div>
 </li>
 <?php endforeach; ?>
 </ul>
 </div>
 </div>
 <?php else: ?>
 <div class="db-card" style="margin-top:18px;">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Tomorrow's Reminders</div>
 <div class="db-card__sub">Email reminders are sent automatically one day before each active event you created.</div>
 </div>
 </div>
 <div class="db-card__body">
 <div class="db-empty">No reminders for tomorrow.</div>
 </div>
 </div>
 <?php endif; ?>

 <div class="db-grid">
 <div class="db-card">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Registrations Overview</div>
 <div class="db-card__sub">Last 6 months</div>
 </div>
 <a href="registrations" class="db-card__link">View All <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
 </svg></a>
 </div>
 <div class="db-card__body">
 <?php if (!empty($chart)): $maxC = max(array_column($chart, 'cnt')) ?: 1; ?>
 <div class="db-chart">
 <?php foreach ($chart as $bar): ?>
 <div class="db-bar-col">
 <div class="db-bar-val"><?= $bar['cnt'] ?></div>
 <div class="db-bar-wrap">
 <div class="db-bar" data-bar-pct="<?= round(($bar['cnt'] / $maxC) * 100) ?>"></div>
 </div>
 <div class="db-bar-lbl"><?= substr($bar['label'], 0, 3) ?></div>
 </div>
 <?php endforeach; ?>
 </div>
 <?php else: ?>
 <div class="db-empty">
 <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
 </svg>
 No registration data yet
 </div>
 <?php endif; ?>
 </div>
 </div>

 <div class="db-card">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Recent Activity</div>
 <div class="db-card__sub">Latest sign-ups</div>
 </div>
 <a href="registrations" class="db-card__link">View All <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
 </svg></a>
 </div>
 <div class="db-card__body db-card__body--flush">
 <?php if (!empty($recent)): ?>
 <ul class="db-activity">
 <?php foreach (array_slice($recent, 0, 6) as $r):
 $dot = $r['status'] === 'confirmed' ? 'db-dot--green' : ($r['status'] === 'pending' ? 'db-dot--gold' : 'db-dot--red'); ?>
 <li>
 <div class="db-dot <?= $dot ?>"></div>
 <div>
 <div class="db-act-text"><strong><?= htmlspecialchars($r['full_name']) ?></strong> registered for <strong><?= htmlspecialchars($r['event_title']) ?></strong></div>
 <div class="db-act-time"><?= date('M d, Y · g:i A', strtotime($r['registered_at'])) ?></div>
 </div>
 </li>
 <?php endforeach; ?>
 </ul>
 <?php else: ?>
 <div class="db-empty">No recent activity.</div>
 <?php endif; ?>
 </div>
 </div>
 </div>

 <!-- ── Capacity + Latest Registrations ── -->
 <div class="db-grid">
 <div class="db-card">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Upcoming Event Capacity</div>
 <div class="db-card__sub">Enrollment progress</div>
 </div>
 <a href="events" class="db-card__link">View All <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
 </svg></a>
 </div>
 <div class="db-card__body">
 <?php if (!empty($events_cap)):
 foreach ($events_cap as $ev):
 $pct = $ev['max_slots'] > 0 ? round(($ev['enrolled'] / $ev['max_slots']) * 100) : 0;
 $fillClass = $pct >= 100 ? 'db-cap-fill--full' : ($pct >= 75 ? 'db-cap-fill--warn' : 'db-cap-fill--ok'); ?>
 <div class="db-cap-item">
 <div class="db-cap-row">
 <div>
 <div class="db-cap-title"><?= htmlspecialchars($ev['title']) ?></div>
 <?php if ($ev['category_name']): ?><div class="db-cap-cat"><?= htmlspecialchars($ev['category_name']) ?></div><?php endif; ?>
 </div>
 <div class="db-cap-count"><?= $ev['enrolled'] ?>/<?= $ev['max_slots'] ?></div>
 </div>
 <div class="db-cap-track">
 <div class="db-cap-fill <?= $fillClass ?>" data-fill-pct="<?= min($pct, 100) ?>" data-fill-min="<?= $ev['enrolled'] > 0 ? 1 : 0 ?>"></div>
 </div>
 </div>
 <?php endforeach;
 else: ?>
 <div class="db-empty">No upcoming events.</div>
 <?php endif; ?>
 </div>
 </div>

 <div class="db-card">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Latest Registrations</div>
 <div class="db-card__sub">Most recent sign-ups</div>
 </div>
 <a href="registrations" class="db-card__link">View All <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
 </svg></a>
 </div>
 <div class="db-card__overflow">
 <table class="db-reg-table">
 <thead>
 <tr>
 <th>Student</th>
 <th>Event</th>
 <th>Status</th>
 </tr>
 </thead>
 <tbody>
 <?php if (!empty($recent)):
 foreach ($recent as $r):
 $sc = ['confirmed' => 'db-status--confirmed', 'pending' => 'db-status--pending', 'cancelled' => 'db-status--cancelled']; ?>
 <tr>
 <td>
 <div class="db-reg-name"><?= htmlspecialchars($r['full_name']) ?></div>
 <?php if ($r['student_id']): ?><div class="db-reg-id"><?= htmlspecialchars($r['student_id']) ?></div><?php endif; ?>
 </td>
 <td>
 <div class="db-reg-event"><?= htmlspecialchars($r['event_title']) ?></div>
 <?php if ($r['category_name']): ?><div class="db-reg-cat"><?= htmlspecialchars($r['category_name']) ?></div><?php endif; ?>
 </td>
 <td><span class="db-status <?= $sc[$r['status']] ?? 'db-status--pending' ?>"><?= ucfirst($r['status']) ?></span></td>
 </tr>
 <?php endforeach;
 else: ?>
 <tr>
 <td colspan="3" class="db-empty">No registrations yet.</td>
 </tr>
 <?php endif; ?>
 </tbody>
 </table>
 </div>
 </div>
 </div>

 <!-- ── Category Performance ── -->
 <?php if (!empty($top_cats)):
 $maxReg = max(array_column($top_cats, 'total')) ?: 1; ?>
 <div class="db-card db-card--mb">
 <div class="db-card__head">
 <div>
 <div class="db-card__title">Category Performance</div>
 <div class="db-card__sub">Registrations per category</div>
 </div>
 <a href="categories" class="db-card__link">Manage <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
 </svg></a>
 </div>
 <div class="db-card__body">
 <?php foreach ($top_cats as $ci => $cat): ?>
 <div class="db-cat-row">
 <div class="db-cat-name"><?= htmlspecialchars($cat['category_name']) ?></div>
 <div class="db-cat-track">
 <div class="db-cat-fill db-cat-fill--<?= $ci % 5 ?>"
 data-fill-pct="<?= round(($cat['total'] / $maxReg) * 100) ?>"
 data-fill-min="<?= $cat['total'] > 0 ? 1 : 0 ?>"></div>
 </div>
 <div class="db-cat-count"><?= $cat['total'] ?></div>
 </div>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endif; ?>

 </div>
 </main>
 <script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
 <script src="../assets/js/admin.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html(); ?>
</body>

</html>
