<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/paginate.php';
require_once __DIR__ . '/../backend/email_helper.php';
require_once __DIR__ . '/../backend/student_academic_helper.php';
require_once __DIR__ . '/../backend/avatar_helper.php';
organizer_only();
if (!org_db_ready($pdo)) org_migration_error();

$organizer = current_user();
$org_id    = $organizer['id'];
$msg = ''; $msg_type = '';

/* ── POST: update registration status ───────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $rid    = (int)($_POST['reg_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['confirmed','pending','cancelled'])
                  ? $_POST['status'] : 'pending';
        try {
            $chk = $pdo->prepare(
                "SELECT r.registration_id, u.email, u.full_name,
                        e.title, e.date_time, e.venue
                 FROM registrations r
                 JOIN events e ON e.event_id = r.event_id
                 JOIN users  u ON u.user_id  = r.user_id
                 WHERE r.registration_id = ? AND e.created_by = ?"
            );
            $chk->execute([$rid, $org_id]);
            $reg_row = $chk->fetch(PDO::FETCH_ASSOC);
            if ($reg_row) {
                $pdo->prepare("UPDATE registrations SET status=? WHERE registration_id=?")
                    ->execute([$status, $rid]);

                $status_label = ucfirst($status);
                $status_msg = match ($status) {
                    'confirmed' => 'Registration confirmed.',
                    'pending'   => 'Registration moved back to pending.',
                    'cancelled' => 'Registration cancelled.',
                    default     => 'Status updated.',
                };

                // Send confirmation email when status is set to confirmed
                if ($status === 'confirmed') {
                    try {
                        _erms_send_registration_confirmed_email(
                            $reg_row['email'],
                            $reg_row['full_name'],
                            $reg_row['title'],
                            $reg_row['date_time'],
                            $reg_row['venue']
                        );
                    } catch (Exception $e) {
                        error_log('Organizer confirmation email failed: ' . $e->getMessage());
                    }
                }

                // AJAX response
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'ok'      => true,
                        'status'  => $status,
                        'label'   => $status_label,
                        'message' => $status_msg,
                        'csrf'    => csrf_get(),
                    ]);
                    exit;
                }
                $msg = $status_msg; $msg_type = 'success';
            } else {
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => false, 'error' => 'Access denied', 'csrf' => csrf_get()]);
                    exit;
                }
                $msg = 'Registration not found or access denied.'; $msg_type = 'error';
            }
        } catch (PDOException $e) {
            error_log('Organizer update_status: '.$e->getMessage());
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => 'DB error', 'csrf' => csrf_get()]);
                exit;
            }
            $msg = 'Database error. Please try again.'; $msg_type = 'error';
        }
    }
}

/* ── Filters ─────────────────────────────────────────────── */
$search   = trim($_GET['q'] ?? '');
$status_f = $_GET['status'] ?? 'all';
$event_f  = (int)($_GET['event_id'] ?? 0);
$page     = max(1, (int)($_GET['page'] ?? 1));
$search_like   = $search !== '' ? '%' . $search . '%' : '';
$search_prefix = $search !== '' ? $search . '%' : '';
$dept_matches  = [];
$prog_matches   = [];

if ($search !== '') {
    foreach (student_department_options() as $dept_code => $dept_label) {
        if (stripos($dept_code, $search) !== false || stripos($dept_label, $search) !== false) {
            $dept_matches[] = $dept_code;
        }

        foreach (student_program_options($dept_code) as $prog_code => $prog_label) {
            if (stripos($prog_code, $search) !== false || stripos($prog_label, $search) !== false) {
                $prog_matches[] = $prog_code;
            }
        }
    }

    $dept_matches = array_values(array_unique($dept_matches));
    $prog_matches  = array_values(array_unique($prog_matches));
}

$regs = $my_events = [];
$total = 0;
$pg = paginate(0, 20, 1);
$stat_total = $stat_confirmed = $stat_pending = $stat_cancelled = 0;

try {
    $where  = ['e.created_by = ?'];
    $params = [$org_id];
    $search_order_sql = 'r.registered_at DESC';

    if ($search !== '') {
        $search_clauses = [
            'u.full_name LIKE ?',
            'u.email LIKE ?',
            'u.student_id LIKE ?',
            'e.title LIKE ?',
            'u.department LIKE ?',
            'u.program LIKE ?',
        ];
        $params = array_merge($params, [
            $search_like,
            $search_like,
            $search_like,
            $search_like,
            $search_like,
            $search_like,
        ]);

        if ($dept_matches) {
            $search_clauses[] = 'u.department IN (' . implode(',', array_fill(0, count($dept_matches), '?')) . ')';
            $params = array_merge($params, $dept_matches);
        }

        if ($prog_matches) {
            $search_clauses[] = 'u.program IN (' . implode(',', array_fill(0, count($prog_matches), '?')) . ')';
            $params = array_merge($params, $prog_matches);
        }

        $where[] = '(' . implode(' OR ', $search_clauses) . ')';

        $rank_parts = [
            'CASE WHEN u.full_name = ? THEN 1000 ELSE 0 END',
            'CASE WHEN u.email = ? THEN 900 ELSE 0 END',
            'CASE WHEN u.student_id = ? THEN 850 ELSE 0 END',
            'CASE WHEN e.title = ? THEN 700 ELSE 0 END',
            'CASE WHEN u.full_name LIKE ? THEN 450 ELSE 0 END',
            'CASE WHEN u.email LIKE ? THEN 350 ELSE 0 END',
            'CASE WHEN u.student_id LIKE ? THEN 300 ELSE 0 END',
            'CASE WHEN e.title LIKE ? THEN 250 ELSE 0 END',
            'CASE WHEN u.department LIKE ? THEN 180 ELSE 0 END',
            'CASE WHEN u.program LIKE ? THEN 170 ELSE 0 END',
        ];
        $order_params = [
            $search,
            $search,
            $search,
            $search,
            $search_prefix,
            $search_prefix,
            $search_prefix,
            $search_prefix,
            $search_like,
            $search_like,
        ];

        if ($dept_matches) {
            $rank_parts[] = 'CASE WHEN u.department IN (' . implode(',', array_fill(0, count($dept_matches), '?')) . ') THEN 140 ELSE 0 END';
            $order_params = array_merge($order_params, $dept_matches);
        }

        if ($prog_matches) {
            $rank_parts[] = 'CASE WHEN u.program IN (' . implode(',', array_fill(0, count($prog_matches), '?')) . ') THEN 130 ELSE 0 END';
            $order_params = array_merge($order_params, $prog_matches);
        }

        $search_order_sql = '(' . implode(' + ', $rank_parts) . ') DESC, r.registered_at DESC';
    }
    if ($status_f !== 'all') { $where[] = 'r.status=?';   $params[] = $status_f; }
    if ($event_f > 0)        { $where[] = 'r.event_id=?'; $params[] = $event_f; }
    $ws = 'WHERE '.implode(' AND ', $where);
    $count_params = $params;
    $query_params = $params;
    if ($search !== '') {
        $query_params = array_merge($query_params, $order_params ?? []);
    }

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM registrations r JOIN users u ON u.user_id=r.user_id JOIN events e ON e.event_id=r.event_id $ws");
    $cnt->execute($count_params);
    $total = (int)$cnt->fetchColumn();
    $pg    = paginate($total, 20, $page);

    $q = $pdo->prepare(
        "SELECT r.registration_id, r.status, r.registered_at,
                u.full_name, u.student_id, u.email, u.department, u.program,
                e.title AS event_title, e.date_time AS event_date, e.event_id
         FROM registrations r
         JOIN users  u ON u.user_id  = r.user_id
         JOIN events e ON e.event_id = r.event_id
         $ws ORDER BY $search_order_sql
         LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
    );
    $q->execute($query_params);
    $regs = $q->fetchAll(PDO::FETCH_ASSOC);

    $me = $pdo->prepare("SELECT event_id, title FROM events WHERE created_by=? ORDER BY date_time DESC");
    $me->execute([$org_id]);
    $my_events = $me->fetchAll(PDO::FETCH_ASSOC);

    $st = $pdo->prepare(
        "SELECT COUNT(*) AS total, SUM(r.status='confirmed') AS confirmed,
                SUM(r.status='pending') AS pending, SUM(r.status='cancelled') AS cancelled
         FROM registrations r JOIN events e ON e.event_id=r.event_id WHERE e.created_by=?"
    );
    $st->execute([$org_id]);
    $sr = $st->fetch();
    $stat_total     = (int)($sr['total']     ?? 0);
    $stat_confirmed = (int)($sr['confirmed'] ?? 0);
    $stat_pending   = (int)($sr['pending']   ?? 0);
    $stat_cancelled = (int)($sr['cancelled'] ?? 0);

} catch (PDOException $e) {
    error_log('Organizer registrations: '.$e->getMessage());
    if (!$msg) { $msg = 'A database error occurred. Please try again.'; $msg_type = 'error'; }
}

$is_filtered = $search || $status_f !== 'all' || $event_f;
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Registrations | ERMS Organizer</title>
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="stylesheet" href="../assets/css/global.css?v=<?= filemtime(__DIR__ . '/../assets/css/global.css') ?>">
  <link rel="stylesheet" href="../assets/css/organizer.css?v=<?= filemtime(__DIR__ . '/../assets/css/organizer.css') ?>">
</head>
<body class="has-org-sidebar">
<?php include 'partials/sidebar.php'; ?>

<header class="topbar">
  <button id="orgMenuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Registrations</div>
    <div class="topbar-subtitle">View and manage sign-ups for your events</div>
  </div>
  <div class="topbar-spacer"></div>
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
      <button type="button" class="org-export-item" data-org-export-type="registrations" data-org-export-format="csv">
        <span>CSV</span>
        <small>(.csv)</small>
      </button>
      <button type="button" class="org-export-item" data-org-export-type="registrations" data-org-export-format="excel">
        <span>Excel</span>
        <small>(.xls)</small>
      </button>
      <button type="button" class="org-export-item" data-org-export-type="registrations" data-org-export-format="pdf">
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
      <div class="org-alert org-alert--<?= $msg_type ?>" id="pageAlert"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="org-stats org-stats--mb">
      <a href="registrations"                    class="org-stat blue">
        <div class="org-stat-label">Total</div>
        <div class="org-stat-value"><?= number_format($stat_total) ?></div>
        <div class="org-stat-sub">All registrations</div>
      </a>
      <a href="registrations?status=confirmed"   class="org-stat green">
        <div class="org-stat-label">Confirmed</div>
        <div class="org-stat-value"><?= number_format($stat_confirmed) ?></div>
        <div class="org-stat-sub">Approved</div>
      </a>
      <a href="registrations?status=pending"     class="org-stat gold">
        <div class="org-stat-label">Pending</div>
        <div class="org-stat-value"><?= number_format($stat_pending) ?></div>
        <div class="org-stat-sub">Awaiting action</div>
      </a>
      <a href="registrations?status=cancelled"   class="org-stat red">
        <div class="org-stat-label">Cancelled</div>
        <div class="org-stat-value"><?= number_format($stat_cancelled) ?></div>
        <div class="org-stat-sub">Withdrawn</div>
      </a>
    </div>

    <div class="org-card">
      <div class="org-card-header">
        <div>
          <div class="org-card-title">All Registrations</div>
          <div class="org-card-sub">
            <?= number_format($total) ?> record<?= $total !== 1 ? 's' : '' ?>
            <?= $is_filtered ? ' — filtered' : '' ?>
          </div>
        </div>

        <!-- Filter — right side of header -->
        <form method="GET" class="org-header-filter">
          <div class="org-search">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, email, event, department, program…">
          </div>
          <?php if (!empty($my_events)): ?>
          <select name="event_id" class="org-select" data-org-auto-submit>
            <option value="0" <?= $event_f === 0 ? 'selected' : '' ?>>All Events</option>
            <?php foreach ($my_events as $e): ?>
              <option value="<?= $e['event_id'] ?>" <?= $event_f === (int)$e['event_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($e['title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
          <select name="status" class="org-select" data-org-auto-submit>
            <option value="all"       <?= $status_f === 'all'       ? 'selected' : '' ?>>All Status</option>
            <option value="confirmed" <?= $status_f === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
            <option value="pending"   <?= $status_f === 'pending'   ? 'selected' : '' ?>>Pending</option>
            <option value="cancelled" <?= $status_f === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
          </select>
          <?php if ($is_filtered): ?>
            <a href="registrations" class="org-btn org-btn--ghost org-btn--sm">Clear</a>
          <?php else: ?>
            <button type="submit" class="org-btn org-btn--ghost org-btn--sm">Search</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="org-table-wrap">
        <table class="org-table">
          <colgroup>
            <col class="col-student">
            <col class="col-dept">
            <col class="col-program">
            <col class="col-event">
            <col class="col-registered">
            <col class="col-status">
            <col class="col-actions">
          </colgroup>
          <thead>
            <tr>
              <th class="th-student">Student Name</th>
              <th class="th-dept">Department</th>
              <th class="th-program">Program</th>
              <th>Event</th>
              <th class="th-registered">Registered</th>
              <th class="th-status">Status</th>
              <th class="th-actions-md">Quick Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($regs)): ?>
              <tr><td colspan="7">
                <div class="org-empty">
                  <div class="org-empty-title">No registrations found</div>
                  <div class="org-empty-desc"><?= $is_filtered ? 'Try adjusting your search or filters.' : 'Registrations for your events will appear here.' ?></div>
                </div>
              </td></tr>
            <?php else: foreach ($regs as $r): ?>
              <tr id="reg-row-<?= $r['registration_id'] ?>">
                <td>
                  <div class="r-student">
                    <div class="av-circle r-student__avatar"><?= avatar_img((int)$r['user_id'], 36, $r['full_name']) ?></div>
                    <div class="r-student__body">
                      <div class="org-student-name" title="<?= htmlspecialchars($r['full_name'], ENT_QUOTES, 'UTF-8') ?><?= !empty($r['email']) ? ' | ' . htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8') : '' ?><?= !empty($r['student_id']) ? ' | ID: ' . htmlspecialchars($r['student_id'], ENT_QUOTES, 'UTF-8') : '' ?>">
                        <?= htmlspecialchars($r['full_name']) ?>
                      </div>
                    </div>
                  </div>
                </td>
                <?php $dept_label = student_department_label((string) ($r['department'] ?? '')); ?>
                <?php $prog_label = student_program_label((string) ($r['department'] ?? ''), (string) ($r['program'] ?? '')); ?>
                <td>
                  <div class="org-academic-cell" title="<?= htmlspecialchars($dept_label ?: 'Not set', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dept_label ?: 'Not set') ?></div>
                </td>
                <td>
                  <div class="org-academic-cell" title="<?= htmlspecialchars($prog_label ?: 'Not set', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($prog_label ?: 'Not set') ?></div>
                </td>
                <td>
                  <div class="org-reg-event"><?= htmlspecialchars($r['event_title']) ?></div>
                  <div class="org-reg-date"><?= date('M j, Y g:i A', strtotime($r['event_date'])) ?></div>
                </td>
                <td class="org-cell-sm org-nowrap th-registered"><?= date('M j, Y', strtotime($r['registered_at'])) ?></td>
                <td class="th-status org-reg-status">
                  <span class="org-badge org-badge--<?= $r['status'] ?>" id="badge-<?= $r['registration_id'] ?>">
                    <?= ucfirst($r['status']) ?>
                  </span>
                </td>
                <td class="org-reg-actions" data-rid="<?= $r['registration_id'] ?>" data-status="<?= $r['status'] ?>">
                  <?php if ($r['status'] !== 'confirmed'): ?>
                    <button type="button"
                            class="org-btn org-btn--sm org-btn--confirm js-quick-status"
                            data-reg-id="<?= (int)$r['registration_id'] ?>"
                            data-status="confirmed"
                            title="Confirm this registration"
                            aria-label="Confirm this registration">
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                      <span>Confirm</span>
                    </button>
                  <?php endif; ?>
                  <?php if ($r['status'] !== 'cancelled'): ?>
                    <button type="button"
                            class="org-btn org-btn--sm org-btn--del js-quick-status"
                            data-reg-id="<?= (int)$r['registration_id'] ?>"
                            data-status="cancelled"
                            title="Cancel this registration"
                            aria-label="Cancel this registration">
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                      <span>Cancel</span>
                    </button>
                  <?php endif; ?>
                  <?php if ($r['status'] !== 'pending'): ?>
                    <button type="button"
                            class="org-btn org-btn--ghost org-btn--sm js-quick-status"
                            data-reg-id="<?= (int)$r['registration_id'] ?>"
                            data-status="pending"
                            title="Set back to pending"
                            aria-label="Set back to pending">
                      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                      <span>Pending</span>
                    </button>
                  <?php endif; ?>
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
            $base = array_filter(['q' => $search, 'status' => $status_f !== 'all' ? $status_f : null, 'event_id' => $event_f ?: null]);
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

<!-- Hidden CSRF form for AJAX quick-status updates -->
<input type="hidden" id="csrfToken" value="<?= htmlspecialchars(csrf_get()) ?>">

<!-- Toast notification for AJAX status updates -->
<div id="orgToast" class="org-toast"></div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
