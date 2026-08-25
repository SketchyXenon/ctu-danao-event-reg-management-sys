<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/organizer_helpers.php';
organizer_only();
if (!org_db_ready($pdo)) org_migration_error();

$organizer = current_user();
$org_id    = $organizer['id'];

// ── Stats (own events only) ────────────────────────────────
$total_events = $total_registrations = $total_upcoming = $total_confirmed = 0;
$reg_chart = []; $recent = []; $events_cap = []; $tomorrow_reminders = [];
try {
    $_s = $pdo->prepare(
        "SELECT
          COUNT(DISTINCT e.event_id)                                        AS total_events,
          COUNT(r.registration_id)                                          AS total_registrations,
          SUM(CASE WHEN e.status='active' AND e.date_time >= NOW() THEN 1 ELSE 0 END) AS total_upcoming,
          SUM(r.status='confirmed')                                         AS total_confirmed
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.event_id
         WHERE e.created_by = ?"
    );
    $_s->execute([$org_id]);
    $_row = $_s->fetch();
    $total_events        = (int)$_row['total_events'];
    $total_registrations = (int)$_row['total_registrations'];
    $total_upcoming      = (int)$_row['total_upcoming'];
    $total_confirmed     = (int)$_row['total_confirmed'];

    $reg_chart = $pdo->prepare(
        "SELECT DATE_FORMAT(r.registered_at,'%b') AS label, MONTH(r.registered_at) AS mo,
                YEAR(r.registered_at) AS yr, COUNT(*) AS cnt
         FROM registrations r
         JOIN events e ON e.event_id = r.event_id
         WHERE e.created_by = ? AND r.registered_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
         GROUP BY yr, mo, label ORDER BY yr, mo"
    );
    $reg_chart->execute([$org_id]);
    $reg_chart = $reg_chart->fetchAll(PDO::FETCH_ASSOC);

    $recent = $pdo->prepare(
        "SELECT r.registration_id, r.status, r.registered_at, u.full_name, u.student_id, e.title AS event_title
         FROM registrations r
         JOIN users u  ON u.user_id  = r.user_id
         JOIN events e ON e.event_id = r.event_id
         WHERE e.created_by = ?
         ORDER BY r.registered_at DESC LIMIT 8"
    );
    $recent->execute([$org_id]);
    $recent = $recent->fetchAll(PDO::FETCH_ASSOC);

    $events_cap = $pdo->prepare(
        "SELECT e.title, e.max_slots, e.status, ec.category_name,
                COUNT(r.registration_id) AS enrolled
         FROM events e
         LEFT JOIN event_categories ec ON ec.category_id = e.category_id
         LEFT JOIN registrations r ON r.event_id = e.event_id AND r.status != 'cancelled'
         WHERE e.created_by = ? AND e.date_time >= NOW()
         GROUP BY e.event_id ORDER BY e.date_time ASC LIMIT 5"
    );
    $events_cap->execute([$org_id]);
    $events_cap = $events_cap->fetchAll(PDO::FETCH_ASSOC);

    $reminders = $pdo->prepare(
        "SELECT e.event_id, e.title, e.date_time, e.venue
         FROM events e
         WHERE e.created_by = ?
           AND e.status = 'active'
           AND DATE(e.date_time) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
         ORDER BY e.date_time ASC
         LIMIT 5"
    );
    $reminders->execute([$org_id]);
    $tomorrow_reminders = $reminders->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { error_log('Organizer dashboard: ' . $e->getMessage()); }

$hour      = (int)date('H');
$greeting  = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$first     = explode(' ', trim($organizer['full_name']))[0];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard | ERMS Organizer</title>
  <meta name="description" content="Organizer dashboard — manage your campus events.">
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;600;700&family=Nunito:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/global.css">
  <link rel="stylesheet" href="../assets/css/organizer.css">
</head>
<body class="has-org-sidebar">

<?php include 'partials/sidebar.php'; ?>


<header class="topbar">
  <button id="orgMenuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Dashboard</div>
    <div class="topbar-subtitle"><?= date('l, F j, Y') ?></div>
  </div>
  <div class="topbar-spacer"></div>
  <a href="events" class="org-btn org-btn--primary org-btn--sm">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
    <span>New Event</span>
  </a>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<main class="main">
  <div class="org-page">

    <!-- Greeting -->
    <div class="org-greeting">
      <h2 class="org-greeting__title">
        <?= htmlspecialchars($greeting) ?>, <?= htmlspecialchars($first) ?>
      </h2>
      <p class="org-greeting__sub">
        You have <strong class="org-greeting__accent"><?= $total_upcoming ?></strong> upcoming event<?= $total_upcoming!==1?'s':'' ?> and <strong class="org-greeting__accent"><?= $total_confirmed ?></strong> confirmed registration<?= $total_confirmed!==1?'s':'' ?>.
      </p>
    </div>

    <div class="org-card">
      <div class="org-card-header">
        <div>
          <div class="org-card-title">Tomorrow's Reminders</div>
          <div class="org-card-sub">Email reminders are sent automatically one day before each active event.</div>
        </div>
      </div>
      <div class="org-card-body--flush">
        <?php if (!empty($tomorrow_reminders)): ?>
          <ul class="org-activity">
            <?php foreach ($tomorrow_reminders as $ev): ?>
              <li>
                <div class="org-dot org-dot--gold"></div>
                <div>
                  <div class="org-act-text"><strong><?= htmlspecialchars($ev['title']) ?></strong> starts tomorrow</div>
                  <div class="org-act-time"><?= date('M d, Y g:i A', strtotime($ev['date_time'])) ?> · <?= htmlspecialchars($ev['venue']) ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <div class="org-empty">
            <div class="org-empty-title">No reminders for tomorrow</div>
            <div class="org-empty-desc">When one of your events is within 24 hours, it will appear here and trigger an email reminder automatically.</div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Stat cards -->
    <div class="org-stats">
      <a href="events" class="org-stat gold">
        <div class="org-stat-label">My Events</div>
        <div class="org-stat-value"><?= number_format($total_events) ?></div>
        <div class="org-stat-sub"><?= $total_upcoming ?> upcoming</div>
      </a>
      <a href="registrations" class="org-stat green">
        <div class="org-stat-label">Total Registrations</div>
        <div class="org-stat-value"><?= number_format($total_registrations) ?></div>
        <div class="org-stat-sub">Across all events</div>
      </a>
      <a href="registrations?status=confirmed" class="org-stat blue">
        <div class="org-stat-label">Confirmed</div>
        <div class="org-stat-value"><?= number_format($total_confirmed) ?></div>
        <div class="org-stat-sub">Active spots filled</div>
      </a>
      <a href="events?status=active" class="org-stat red">
        <div class="org-stat-label">Upcoming Events</div>
        <div class="org-stat-value"><?= number_format($total_upcoming) ?></div>
        <div class="org-stat-sub">Scheduled ahead</div>
      </a>
    </div>

    <!-- Chart + Activity -->
    <div class="org-dash-grid">
      <!-- Registration chart -->
      <div class="org-card">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Registrations Overview</div>
            <div class="org-card-sub">Last 6 months — your events only</div>
          </div>
          <a href="registrations" class="org-btn org-btn--ghost org-btn--sm">View All →</a>
        </div>
        <div class="org-card-body">
          <?php if (!empty($reg_chart)): $maxC = max(array_column($reg_chart, 'cnt')) ?: 1; ?>
            <div class="org-chart">
              <?php foreach ($reg_chart as $bar): ?>
                <div class="org-bar-col">
                  <div class="org-bar-val"><?= $bar['cnt'] ?></div>
                  <div class="org-bar-wrap">
                    <div class="org-bar" style="height:<?= round(($bar['cnt']/$maxC)*100) ?>%"></div>
                  </div>
                  <div class="org-bar-lbl"><?= substr($bar['label'],0,3) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="org-empty">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
              <div class="org-empty-title">No registration data yet</div>
              <div class="org-empty-desc">Create an event to start tracking registrations.</div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Recent activity -->
      <div class="org-card">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Recent Registrations</div>
            <div class="org-card-sub">Latest sign-ups</div>
          </div>
        </div>
        <div class="org-card-body--flush">
          <?php if (!empty($recent)): ?>
            <ul class="org-activity">
              <?php foreach (array_slice($recent,0,6) as $r):
                $dot = $r['status']==='confirmed' ? 'org-dot--green' : ($r['status']==='pending' ? 'org-dot--gold' : 'org-dot--red'); ?>
                <li>
                  <div class="org-dot <?= $dot ?>"></div>
                  <div>
                    <div class="org-act-text"><strong><?= htmlspecialchars($r['full_name']) ?></strong> registered for <strong><?= htmlspecialchars($r['event_title']) ?></strong></div>
                    <div class="org-act-time"><?= date('M d, Y · g:i A', strtotime($r['registered_at'])) ?></div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <div class="org-empty"><div class="org-empty-desc">No recent activity.</div></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Event capacity -->
    <?php if (!empty($events_cap)): ?>
    <div class="org-card">
      <div class="org-card-header">
        <div>
          <div class="org-card-title">Upcoming Event Capacity</div>
          <div class="org-card-sub">Enrollment progress for your next events</div>
        </div>
        <a href="events" class="org-btn org-btn--ghost org-btn--sm">View All →</a>
      </div>
      <div class="org-card-body">
        <?php foreach ($events_cap as $ev):
          $pct = $ev['max_slots'] > 0 ? round(($ev['enrolled'] / $ev['max_slots']) * 100) : 0;
          $fill = $pct >= 100 ? 'org-cap-fill--full' : ($pct >= 75 ? 'org-cap-fill--warn' : 'org-cap-fill--ok'); ?>
          <div class="org-cap-item">
            <div class="org-cap-row">
              <div>
                <div class="org-cap-title"><?= htmlspecialchars($ev['title']) ?></div>
                <?php if ($ev['category_name']): ?><div class="org-cap-cat"><?= htmlspecialchars($ev['category_name']) ?></div><?php endif; ?>
              </div>
              <div class="org-cap-count"><?= $ev['enrolled'] ?>/<?= $ev['max_slots'] ?></div>
            </div>
            <div class="org-cap-track">
              <div class="org-cap-fill <?= $fill ?>" style="width:<?= min($pct,100) ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>
</main>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
