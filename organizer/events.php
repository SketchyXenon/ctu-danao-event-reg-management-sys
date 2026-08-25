<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/event_audience_helper.php';
require_once __DIR__ . '/../backend/paginate.php';
organizer_only();
if (!org_db_ready($pdo)) org_migration_error();

$organizer = current_user();
$org_id    = $organizer['id'];
$msg = ''; $msg_type = '';

/* ── POST ────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['create', 'update'])) {
        $title       = trim($_POST['title']       ?? '');
        $description = trim($_POST['description'] ?? '');
        $date_time   = $_POST['date_time']         ?? '';
        // Normalize datetime-local format (2026-03-21T10:00) to MySQL format (2026-03-21 10:00:00)
        if ($date_time) $date_time = date('Y-m-d H:i:s', strtotime($date_time));
        $venue       = trim($_POST['venue']        ?? '');
        $max_slots   = max(1, (int)($_POST['max_slots'] ?? 50));
        $status      = in_array($_POST['status'] ?? '', ['active','inactive','cancelled'])
                       ? $_POST['status'] : 'active';
        $category_id = ($_POST['category_id'] ?? '') ?: null;
        $audience    = event_audience_normalize(
            trim((string)($_POST['audience_scope'] ?? 'all')),
            $_POST['audience_department'] ?? null,
            $_POST['audience_program'] ?? null
        );

        if (!$title || !$date_time || !$venue) {
            $msg = 'Please fill in all required fields (title, date/time, venue).';
            $msg_type = 'error';
        } elseif (!$audience['ok']) {
            $msg = $audience['error'];
            $msg_type = 'error';
        } elseif ($action === 'create' && strtotime($date_time) < (time() - 300)) {
            $msg = 'Event date must be in the future.';
            $msg_type = 'error';
        } else {
            try {
                if ($action === 'create') {
                    $pdo->prepare(
                        "INSERT INTO events (title,description,date_time,venue,max_slots,status,category_id,audience_scope,audience_department,audience_program,created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                    )->execute([
                        $title,
                        $description,
                        $date_time,
                        $venue,
                        $max_slots,
                        $status,
                        $category_id,
                        $audience['scope'],
                        $audience['department'],
                        $audience['program'],
                        $org_id
                    ]);
                    $msg = 'Event created successfully.';
                } else {
                    $eid = (int)($_POST['event_id'] ?? 0);
                    $own = $pdo->prepare("SELECT 1 FROM events WHERE event_id=? AND created_by=?");
                    $own->execute([$eid, $org_id]);
                    if ($own->fetch()) {
                        $pdo->prepare(
                            "UPDATE events SET title=?,description=?,date_time=?,venue=?,max_slots=?,status=?,category_id=?,audience_scope=?,audience_department=?,audience_program=?
                             WHERE event_id=? AND created_by=?"
                        )->execute([
                            $title,
                            $description,
                            $date_time,
                            $venue,
                            $max_slots,
                            $status,
                            $category_id,
                            $audience['scope'],
                            $audience['department'],
                            $audience['program'],
                            $eid,
                            $org_id
                        ]);
                        $msg = 'Event updated successfully.';
                    } else {
                        $msg = 'Event not found or access denied.'; $msg_type = 'error';
                    }
                }
                if ($msg_type !== 'error') $msg_type = 'success';
            } catch (PDOException $e) {
                error_log('Organizer create/update event: '.$e->getMessage());
                $msg = 'Database error. Please try again.'; $msg_type = 'error';
            }
        }
    }

    if ($action === 'delete') {
        $eid = (int)($_POST['event_id'] ?? 0);
        try {
            $own = $pdo->prepare("SELECT 1 FROM events WHERE event_id=? AND created_by=?");
            $own->execute([$eid, $org_id]);
            if ($own->fetch()) {
                $pdo->prepare("DELETE FROM registrations WHERE event_id=?")->execute([$eid]);
                // Also clean up waitlist rows (FK cascade should handle this, but be explicit)
                try { $pdo->prepare("DELETE FROM waitlists WHERE event_id=?")->execute([$eid]); } catch (PDOException $ignored) {}
                $pdo->prepare("DELETE FROM events WHERE event_id=? AND created_by=?")->execute([$eid,$org_id]);
                $msg = 'Event deleted.'; $msg_type = 'success';
            } else {
                $msg = 'Event not found or access denied.'; $msg_type = 'error';
            }
        } catch (PDOException $e) {
            error_log('Organizer delete event: '.$e->getMessage());
            $msg = 'Database error. Please try again.'; $msg_type = 'error';
        }
    }
}

/* ── Filters ─────────────────────────────────────────────── */
$search   = trim($_GET['q'] ?? '');
$status_f = $_GET['status'] ?? 'all';
$cat_f    = (int)($_GET['category_id'] ?? 0);
$page     = max(1, (int)($_GET['page'] ?? 1));

$events = $categories = [];
$total  = 0;
$stat_total = $stat_active = $stat_upcoming = 0;
$pg = paginate(0, 15, 1);

try {
    $where  = ['e.created_by = ?'];
    $params = [$org_id];
    if ($search)             { $where[] = '(e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
    if ($status_f !== 'all') { $where[] = 'e.status=?';      $params[] = $status_f; }
    if ($cat_f > 0)          { $where[] = 'e.category_id=?'; $params[] = $cat_f; }
    $ws = 'WHERE '.implode(' AND ', $where);

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM events e $ws");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();
    $pg    = paginate($total, 15, $page);

    $q = $pdo->prepare(
        "SELECT e.*, ec.category_name, COUNT(r.registration_id) AS enrolled
         FROM events e
         LEFT JOIN event_categories ec ON ec.category_id = e.category_id
         LEFT JOIN registrations    r  ON r.event_id = e.event_id AND r.status != 'cancelled'
         $ws
         GROUP BY e.event_id
         ORDER BY e.date_time DESC
         LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
    );
    $q->execute($params);
    $events = $q->fetchAll(PDO::FETCH_ASSOC);

    $categories = $pdo->query(
        "SELECT category_id, category_name FROM event_categories ORDER BY category_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $st = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status='active' AND date_time >= NOW() THEN 1 ELSE 0 END) AS upcoming
         FROM events WHERE created_by=?"
    );
    $st->execute([$org_id]);
    $sr = $st->fetch();
    $stat_total    = (int)($sr['total']    ?? 0);
    $stat_active   = (int)($sr['active']   ?? 0);
    $stat_upcoming = (int)($sr['upcoming'] ?? 0);

} catch (PDOException $e) {
    error_log('Organizer events: '.$e->getMessage());
    if (!$msg) { $msg = 'A database error occurred. Please try again.'; $msg_type = 'error'; }
}

$is_filtered = $search || $status_f !== 'all' || $cat_f;
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Events | ERMS Organizer</title>
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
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
    <div class="topbar-title">My Events</div>
    <div class="topbar-subtitle">Create and manage your campus events</div>
  </div>
  <div class="topbar-spacer"></div>
  <button type="button" data-org-open-modal="createModal" class="org-btn org-btn--primary">
    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
    <span>New Event</span>
  </button>
  <div class="org-export-wrap" id="orgExportWrap">
    <button type="button" class="org-btn org-btn--outline org-btn--sm org-export-btn" data-org-export-toggle aria-expanded="false">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Export</span>
      <svg class="org-export-caret" width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
      </svg>
    </button>
    <div class="org-export-drop" id="orgExportDrop" hidden>
      <div class="org-export-drop__head">Download as</div>
      <button type="button" class="org-export-item" data-org-export-type="events" data-org-export-format="csv">
        <span>CSV</span>
        <small>(.csv)</small>
      </button>
      <button type="button" class="org-export-item" data-org-export-type="events" data-org-export-format="excel">
        <span>Excel</span>
        <small>(.xls)</small>
      </button>
      <button type="button" class="org-export-item" data-org-export-type="events" data-org-export-format="pdf">
        <span>PDF</span>
        <small>(print / save)</small>
      </button>
    </div>
  </div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<main class="main">
  <div class="org-page">

    <?php if ($msg): ?>
      <div class="org-alert org-alert--<?= $msg_type ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Stat cards -->
    <div class="org-stats cols-3 org-stats--mb">
      <a href="events" class="org-stat gold">
        <div class="org-stat-label">Total Events</div>
        <div class="org-stat-value"><?= number_format($stat_total) ?></div>
        <div class="org-stat-sub">All time</div>
      </a>
      <a href="events?status=active" class="org-stat green">
        <div class="org-stat-label">Active</div>
        <div class="org-stat-value"><?= number_format($stat_active) ?></div>
        <div class="org-stat-sub">Published</div>
      </a>
      <a href="events?status=active" class="org-stat blue">
        <div class="org-stat-label">Upcoming</div>
        <div class="org-stat-value"><?= number_format($stat_upcoming) ?></div>
        <div class="org-stat-sub">Scheduled ahead</div>
      </a>
    </div>

    <!-- Table card — filter lives in the card header (right side) -->
    <div class="org-card">
      <div class="org-card-header">
        <div>
          <div class="org-card-title">All My Events</div>
          <div class="org-card-sub">
            <?= number_format($total) ?> event<?= $total !== 1 ? 's' : '' ?>
            <?= $is_filtered ? ' — filtered' : '' ?>
          </div>
        </div>

        <!-- Search + filters — right side of header -->
        <form method="GET" class="org-header-filter">
          <div class="org-search">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search events…">
          </div>
          <?php if (!empty($categories)): ?>
          <select name="category_id" class="org-select" data-org-auto-submit>
            <option value="0" <?= $cat_f === 0 ? 'selected' : '' ?>>All Categories</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= $c['category_id'] ?>" <?= $cat_f === (int)$c['category_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['category_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
          <select name="status" class="org-select" data-org-auto-submit>
            <option value="all"       <?= $status_f === 'all'       ? 'selected' : '' ?>>All Status</option>
            <option value="active"    <?= $status_f === 'active'    ? 'selected' : '' ?>>Active</option>
            <option value="inactive"  <?= $status_f === 'inactive'  ? 'selected' : '' ?>>Inactive</option>
            <option value="cancelled" <?= $status_f === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
          </select>
          <?php if ($is_filtered): ?>
            <a href="events" class="org-btn org-btn--ghost org-btn--sm">Clear</a>
          <?php else: ?>
            <button type="submit" class="org-btn org-btn--ghost org-btn--sm">Search</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="org-table-wrap">
        <table class="org-table">
          <thead>
            <tr>
              <th>Event</th>
              <th>Date &amp; Time</th>
              <th>Venue</th>
              <th>Enrollment</th>
              <th>Status</th>
              <th class="th-actions-sm">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($events)): ?>
              <tr><td colspan="6">
                <div class="org-empty">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                  <div class="org-empty-title"><?= $is_filtered ? 'No events match your filters' : 'No events yet' ?></div>
                  <div class="org-empty-desc"><?= $is_filtered ? 'Try adjusting your search or filters.' : 'Click "New Event" above to create your first event.' ?></div>
                  <?php if (!$is_filtered): ?>
                    <button type="button" data-org-open-modal="createModal" class="org-btn org-btn--primary">+ Create Event</button>
                  <?php endif; ?>
                </div>
              </td></tr>
            <?php else:
              foreach ($events as $ev):
                $pct  = $ev['max_slots'] > 0 ? round($ev['enrolled'] / $ev['max_slots'] * 100) : 0;
                $full = $pct >= 100;
                $fill = $pct >= 100 ? 'org-cap-fill--full' : ($pct >= 75 ? 'org-cap-fill--warn' : 'org-cap-fill--ok');
                $audience_label = event_audience_label(
                  (string)($ev['audience_scope'] ?? 'all'),
                  $ev['audience_department'] ?? null,
                  $ev['audience_program'] ?? null
                );
            ?>
              <tr>
                <td>
                  <div class="org-event-title"><?= htmlspecialchars($ev['title']) ?></div>
                  <?php if ($ev['category_name']): ?>
                    <div class="org-event-meta"><?= htmlspecialchars($ev['category_name']) ?></div>
                  <?php endif; ?>
                  <div class="org-event-meta">
                    <span class="ev-audience-pill ev-cat-pill" title="<?= htmlspecialchars($audience_label, ENT_QUOTES, 'UTF-8') ?>">
                      <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                      <span class="ev-audience-text"><?= htmlspecialchars($audience_label) ?></span>
                    </span>
                  </div>
                  <?php if ($ev['description']): ?>
                    <div class="org-event-desc"><?= htmlspecialchars($ev['description']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="org-date-main"><?= date('M j, Y', strtotime($ev['date_time'])) ?></div>
                  <div class="org-date-sub"><?= date('g:i A', strtotime($ev['date_time'])) ?></div>
                  <?php if (strtotime($ev['date_time']) < time() && $ev['status'] === 'active'): ?>
                    <div class="org-date-past">Past</div>
                  <?php endif; ?>
                </td>
                <td class="org-cell-sm"><?= htmlspecialchars($ev['venue']) ?></td>
                <td>
                  <div class="org-enrollment">
                    <div class="org-enrollment-nums">
                      <span class="org-enrollment-cur <?= $full ? 'full' : ($pct >= 75 ? 'warn' : '') ?>"><?= (int)$ev['enrolled'] ?></span>
                      <span class="org-enrollment-sep">/</span>
                      <span class="org-enrollment-max"><?= (int)$ev['max_slots'] ?></span>
                      <?php if ($full): ?><span class="org-badge org-badge--cancelled org-badge--ml">Full</span><?php endif; ?>
                    </div>
                    <div class="org-cap-track org-cap-track--sm">
                      <div class="org-cap-fill <?= $fill ?>" style="width:<?= min($pct,100) ?>%"></div>
                    </div>
                  </div>
                </td>
                <td><span class="org-badge org-badge--<?= htmlspecialchars($ev['status']) ?>"><?= ucfirst($ev['status']) ?></span></td>
                <td class="org-actions-cell">
                  <a href="registrations?event_id=<?= $ev['event_id'] ?>"
                     class="org-btn org-btn--ghost org-btn--sm" title="View registrations">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                  </a>
                  <button type="button" data-org-edit-event="<?= htmlspecialchars(json_encode($ev), ENT_QUOTES) ?>"
                          class="org-btn org-btn--ghost org-btn--sm" title="Edit event">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                  </button>
                  <?php $ev_del_msg = "Delete '{$ev['title']}'?\nAll registrations attached to it will also be removed."; ?>
                  <form method="POST" class="d-inline"
                        data-org-confirm="<?= htmlspecialchars($ev_del_msg, ENT_QUOTES) ?>"
                        data-org-confirm-title="Delete event"
                        data-org-confirm-subtext="This will remove the event and every registration attached to it.">
                    <?= csrf_token_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="event_id" value="<?= (int)$ev['event_id'] ?>">
                    <button type="submit" class="org-btn org-btn--ghost org-btn--sm org-btn--del" title="Delete event">
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pg['total_pages'] > 1): ?>
        <div class="org-pagination">
          <span>Showing <?= $pg['from'] ?>–<?= $pg['to'] ?> of <?= number_format($pg['total']) ?></span>
          <div class="org-pg-controls">
            <?php
            $base = array_filter(['q' => $search, 'status' => $status_f !== 'all' ? $status_f : null, 'category_id' => $cat_f ?: null]);
            for ($p = 1; $p <= $pg['total_pages']; $p++): ?>
              <a href="?<?= http_build_query(array_merge($base, ['page' => $p])) ?>"
                 class="org-pg-btn <?= $p === $pg['current'] ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

  </div>
</main>

<!-- ── Create Modal ──────────────────────────────────────── -->
<div class="org-overlay" id="createModal">
  <div class="org-modal">
    <div class="org-modal-header">
      <div>
        <div class="org-modal-title">Create New Event</div>
        <div class="org-modal-sub">Fill in the details to publish a new event</div>
      </div>
      <button class="org-modal-close" type="button" data-org-close-modal="createModal">&times;</button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="org-modal-body">
        <div class="org-field">
          <label class="org-label">Title <span class="org-req">*</span></label>
          <input type="text" name="title" class="org-input" required placeholder="e.g. Annual Science Fair">
        </div>
        <div class="org-modal-2col">
          <div class="org-field">
            <label class="org-label">Date &amp; Time <span class="org-req">*</span></label>
            <input type="datetime-local" name="date_time" id="create_dt" class="org-input" required>
          </div>
          <div class="org-field">
            <label class="org-label">Max Slots</label>
            <input type="number" name="max_slots" class="org-input" value="50" min="1" placeholder="50">
          </div>
        </div>
        <div class="org-field">
          <label class="org-label">Venue <span class="org-req">*</span></label>
          <input type="text" name="venue" class="org-input" required placeholder="Building, room, or location">
        </div>
        <div class="org-modal-2col">
          <div class="org-field">
            <label class="org-label">Category</label>
            <select name="category_id" class="org-input">
              <option value="">— No category —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= $c['category_id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="org-field">
            <label class="org-label">Status</label>
            <select name="status" class="org-input">
              <option value="active">Active (visible)</option>
              <option value="inactive">Inactive (draft)</option>
            </select>
          </div>
        </div>
        <div class="org-field">
          <label class="org-label">Audience</label>
          <select name="audience_scope" class="org-input js-event-audience-scope">
            <?php foreach (event_audience_scope_options() as $scope_value => $scope_label): ?>
              <option value="<?= htmlspecialchars($scope_value) ?>" <?= $scope_value === 'all' ? 'selected' : '' ?>>
                <?= htmlspecialchars($scope_label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="department" hidden>
          <div class="org-field">
            <label class="org-label">Department</label>
            <select name="audience_department" class="org-input js-academic-department" data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES) ?>" data-selected="">
              <option value="">Select department</option>
              <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                <option value="<?= htmlspecialchars($dept_code) ?>"><?= htmlspecialchars($dept_label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="program" hidden>
          <div class="org-field">
            <label class="org-label">Program</label>
            <select name="audience_program" class="org-input js-academic-program" data-placeholder="Select department first" data-selected="">
              <option value="">Select department first</option>
            </select>
          </div>
        </div>
        <!-- duplicate edit audience block removed
          <select name="audience_scope" id="edit_audience_scope" class="org-input js-event-audience-scope">
            <?php foreach (event_audience_scope_options() as $scope_value => $scope_label): ?>
              <option value="<?= htmlspecialchars($scope_value) ?>">
                <?= htmlspecialchars($scope_label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="department" hidden>
          <div class="org-field">
            <label class="org-label">Department</label>
            <select name="audience_department" id="edit_audience_department" class="org-input js-academic-department" data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES) ?>" data-selected="">
              <option value="">Select department</option>
              <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                <option value="<?= htmlspecialchars($dept_code) ?>"><?= htmlspecialchars($dept_label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="program" hidden>
          <div class="org-field">
            <label class="org-label">Program</label>
            <select name="audience_program" id="edit_audience_program" class="org-input js-academic-program" data-placeholder="Select department first" data-selected="">
              <option value="">Select department first</option>
            </select>
          </div>
        </div>
        -->
        <div class="org-field">
          <label class="org-label">Description</label>
          <textarea name="description" class="org-input" rows="3" placeholder="Details, agenda, requirements…"></textarea>
        </div>
      </div>
      <div class="org-modal-footer">
        <button type="button" data-org-close-modal="createModal" class="org-btn org-btn--ghost">Cancel</button>
        <button type="submit" class="org-btn org-btn--primary">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
          Create Event
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ── Edit Modal ────────────────────────────────────────── -->
<div class="org-overlay" id="editModal">
  <div class="org-modal">
    <div class="org-modal-header">
      <div>
        <div class="org-modal-title">Edit Event</div>
        <div class="org-modal-sub">Update the event details below</div>
      </div>
      <button class="org-modal-close" type="button" data-org-close-modal="editModal">&times;</button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action"   value="update">
      <input type="hidden" name="event_id" id="edit_event_id">
      <div class="org-modal-body">
        <div class="org-field">
          <label class="org-label">Title <span class="org-req">*</span></label>
          <input type="text" name="title" id="edit_title" class="org-input" required>
        </div>
        <div class="org-modal-2col">
          <div class="org-field">
            <label class="org-label">Date &amp; Time <span class="org-req">*</span></label>
            <input type="datetime-local" name="date_time" id="edit_dt" class="org-input" required>
          </div>
          <div class="org-field">
            <label class="org-label">Max Slots</label>
            <input type="number" name="max_slots" id="edit_max_slots" class="org-input" min="1">
          </div>
        </div>
        <div class="org-field">
          <label class="org-label">Venue <span class="org-req">*</span></label>
          <input type="text" name="venue" id="edit_venue" class="org-input" required>
        </div>
        <div class="org-modal-2col">
          <div class="org-field">
            <label class="org-label">Category</label>
            <select name="category_id" id="edit_category_id" class="org-input">
              <option value="">— No category —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= $c['category_id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="org-field">
            <label class="org-label">Status</label>
            <select name="status" id="edit_status" class="org-input">
              <option value="active">Active (visible)</option>
              <option value="inactive">Inactive (draft)</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>
        <div class="org-field">
          <label class="org-label">Audience</label>
          <select name="audience_scope" id="edit_audience_scope" class="org-input js-event-audience-scope">
            <?php foreach (event_audience_scope_options() as $scope_value => $scope_label): ?>
              <option value="<?= htmlspecialchars($scope_value) ?>">
                <?= htmlspecialchars($scope_label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="department" hidden>
          <div class="org-field">
            <label class="org-label">Department</label>
            <select name="audience_department" id="edit_audience_department" class="org-input js-academic-department" data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES) ?>" data-selected="">
              <option value="">Select department</option>
              <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                <option value="<?= htmlspecialchars($dept_code) ?>"><?= htmlspecialchars($dept_label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="org-modal-2col" data-audience-scope-group="program" hidden>
          <div class="org-field">
            <label class="org-label">Program</label>
            <select name="audience_program" id="edit_audience_program" class="org-input js-academic-program" data-placeholder="Select department first" data-selected="">
              <option value="">Select department first</option>
            </select>
          </div>
        </div>
        <div class="org-field">
          <label class="org-label">Description</label>
          <textarea name="description" id="edit_description" class="org-input" rows="3"></textarea>
        </div>
      </div>
      <div class="org-modal-footer">
        <button type="button" data-org-close-modal="editModal" class="org-btn org-btn--ghost">Cancel</button>
        <button type="submit" class="org-btn org-btn--primary">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
