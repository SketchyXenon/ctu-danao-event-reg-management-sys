<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/session_manager.php';
organizer_only();
if (!org_db_ready($pdo)) org_migration_error();

$organizer   = current_user();
$org_id      = $organizer['id'];
$my_events   = [];
$stat_regs   = 0;
$stat_events = 0;

try {
    $me = $pdo->prepare(
        "SELECT event_id, title, date_time, status
         FROM events WHERE created_by = ?
         ORDER BY date_time DESC"
    );
    $me->execute([$org_id]);
    $my_events   = $me->fetchAll(PDO::FETCH_ASSOC);
    $stat_events = count($my_events);

    $sr = $pdo->prepare(
        "SELECT COUNT(*) FROM registrations r
         JOIN events e ON e.event_id = r.event_id WHERE e.created_by = ?"
    );
    $sr->execute([$org_id]);
    $stat_regs = (int)$sr->fetchColumn();
} catch (PDOException $e) {
    error_log('Organizer export: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Export Data | ERMS Organizer</title>
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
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
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
  </button>
  <div>
    <div class="topbar-title">Export Data</div>
    <div class="topbar-subtitle">Download your events and registrations as CSV or Excel</div>
  </div>
  <div class="topbar-spacer"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<main class="main">
  <div class="org-page">

    <!-- Summary stats -->
    <div class="org-stats org-stats--2 org-stats--mb">
      <div class="org-stat blue">
        <div class="org-stat-label">Total Registrations</div>
        <div class="org-stat-value"><?= number_format($stat_regs) ?></div>
        <div class="org-stat-sub">Exportable rows</div>
      </div>
      <div class="org-stat gold">
        <div class="org-stat-label">My Events</div>
        <div class="org-stat-value"><?= number_format($stat_events) ?></div>
        <div class="org-stat-sub">Exportable rows</div>
      </div>
    </div>

    <!-- Two download cards side by side -->
    <div class="org-export-grid">

      <!-- Registrations -->
      <div class="org-card">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Export Registrations</div>
            <div class="org-card-sub">Student sign-ups for your events</div>
          </div>
          <svg class="org-card-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
              d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
          </svg>
        </div>
        <div class="org-card-body">
          <form action="export_download" method="GET" target="_blank">
            <input type="hidden" name="type" value="registrations">

            <div class="org-field">
              <label class="org-label">Filter by Event</label>
              <select name="event_id" class="org-input">
                <option value="0">All my events</option>
                <?php foreach ($my_events as $ev): ?>
                  <option value="<?= (int)$ev['event_id'] ?>">
                    <?= htmlspecialchars($ev['title']) ?>
                    (<?= date('M j, Y', strtotime($ev['date_time'])) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="org-field">
              <label class="org-label">Filter by Status</label>
              <select name="status" class="org-input">
                <option value="all">All statuses</option>
                <option value="confirmed">Confirmed only</option>
                <option value="pending">Pending only</option>
                <option value="cancelled">Cancelled only</option>
              </select>
            </div>

            <div class="org-field">
              <label class="org-label">File Format</label>
              <div class="org-format-grid">
                <label class="org-format-option">
                  <input type="radio" name="format" value="csv" checked>
                  <span class="org-format-card">
                    <span class="org-format-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 2h7l5 5v15H7a2 2 0 01-2-2V4a2 2 0 012-2z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2v5h5"/>
                      </svg>
                    </span>
                    <span class="org-format-name">CSV</span>
                    <span class="org-format-desc">Universal</span>
                  </span>
                </label>
                <label class="org-format-option">
                  <input type="radio" name="format" value="excel">
                  <span class="org-format-card">
                    <span class="org-format-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19h16"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 16v-5"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V8"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16v-3"/>
                      </svg>
                    </span>
                    <span class="org-format-name">Excel</span>
                    <span class="org-format-desc">For MS Excel</span>
                  </span>
                </label>
              </div>
            </div>

            <button type="submit" class="org-btn org-btn--primary org-btn--full">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
              </svg>
              Download Registrations
            </button>
          </form>
        </div>
      </div>

      <!-- Events -->
      <div class="org-card">
        <div class="org-card-header">
          <div>
            <div class="org-card-title">Export Events</div>
            <div class="org-card-sub">Summary of your events with enrollment</div>
          </div>
          <svg class="org-card-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
          </svg>
        </div>
        <div class="org-card-body">
          <form action="export_download" method="GET" target="_blank">
            <input type="hidden" name="type" value="events">

            <div class="org-field">
              <label class="org-label">Filter by Status</label>
              <select name="status" class="org-input">
                <option value="all">All statuses</option>
                <option value="active">Active only</option>
                <option value="inactive">Inactive only</option>
                <option value="cancelled">Cancelled only</option>
              </select>
            </div>

            <div class="org-field">
              <label class="org-label">File Format</label>
              <div class="org-format-grid">
                <label class="org-format-option">
                  <input type="radio" name="format" value="csv" checked>
                  <span class="org-format-card">
                    <span class="org-format-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 2h7l5 5v15H7a2 2 0 01-2-2V4a2 2 0 012-2z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2v5h5"/>
                      </svg>
                    </span>
                    <span class="org-format-name">CSV</span>
                    <span class="org-format-desc">Universal</span>
                  </span>
                </label>
                <label class="org-format-option">
                  <input type="radio" name="format" value="excel">
                  <span class="org-format-card">
                    <span class="org-format-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19h16"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 16v-5"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V8"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16v-3"/>
                      </svg>
                    </span>
                    <span class="org-format-name">Excel</span>
                    <span class="org-format-desc">For MS Excel</span>
                  </span>
                </label>
              </div>
            </div>

            <!-- Align button to bottom of card matching left card -->
            <div class="org-export-spacer"></div>

            <button type="submit" class="org-btn org-btn--primary org-btn--full">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
              </svg>
              Download Events
            </button>
          </form>
        </div>
      </div>

    </div><!-- /org-export-grid -->

    <!-- Column reference -->
    <div class="org-export-guide">
      <div class="org-export-guide-col">
        <div class="org-export-guide-head">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
          </svg>
          Registrations columns
        </div>
        <p class="org-export-guide-list">
          Student Name · Student ID · Email · Event · Category · Event Date · Venue · Status · Registered At
        </p>
      </div>
      <div class="org-export-guide-divider"></div>
      <div class="org-export-guide-col">
        <div class="org-export-guide-head">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
          </svg>
          Events columns
        </div>
        <p class="org-export-guide-list">
          Title · Category · Date &amp; Time · Venue · Max Slots · Enrolled · Confirmed · Pending · Cancelled · Available · Status · Description · Created At
        </p>
      </div>
    </div>

  </div>
</main>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
