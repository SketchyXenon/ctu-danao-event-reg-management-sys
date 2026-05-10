<?php
require_once __DIR__ . '/../backend/security_headers.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/paginate.php';
require_once __DIR__ . '/../backend/audit_log.php';
require_once __DIR__ . '/../backend/email_helper.php';
require_once __DIR__ . '/../backend/avatar_helper.php';
require_once __DIR__ . '/../backend/student_academic_helper.php';
admin_only();

$admin = current_user();
$msg = '';
$msg_type = '';

/* ── POST ─────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 csrf_verify();
 $action = $_POST['action'] ?? '';

 if ($action === 'update_status') {
 $rid = (int)($_POST['reg_id'] ?? 0);
 $status = in_array($_POST['status'] ?? '', ['confirmed', 'pending', 'cancelled'])
 ? $_POST['status'] : 'pending';

 // Fetch user + event details before updating (needed for email)
 $reg_row = null;
 if ($status === 'confirmed') {
     $re = $pdo->prepare(
         "SELECT u.email, u.full_name, e.title, e.date_time, e.venue
          FROM registrations r
          JOIN users  u ON u.user_id  = r.user_id
          JOIN events e ON e.event_id = r.event_id
          WHERE r.registration_id = ? LIMIT 1"
     );
     $re->execute([$rid]);
     $reg_row = $re->fetch(PDO::FETCH_ASSOC);
 }

 $pdo->prepare("UPDATE registrations SET status=? WHERE registration_id=?")
 ->execute([$status, $rid]);
 audit_log($pdo, $admin['id'] ?? null, 'STATUS_CHANGE', 'registrations', $rid, 'Changed registration #' . $rid . ' status to ' . $status);

 // Send confirmation email when status is set to confirmed
 if ($status === 'confirmed' && $reg_row) {
     try {
         _erms_send_registration_confirmed_email(
             $reg_row['email'],
             $reg_row['full_name'],
             $reg_row['title'],
             $reg_row['date_time'],
             $reg_row['venue']
         );
     } catch (Exception $e) {
         error_log('Admin confirmation email failed: ' . $e->getMessage());
     }
 }

 $msg = 'Status updated successfully.';
 $msg_type = 'success';
 } elseif ($action === 'delete') {
 $del_rid = (int)($_POST['reg_id'] ?? 0);
 $pdo->prepare("DELETE FROM registrations WHERE registration_id=?")
 ->execute([$del_rid]);
 audit_log($pdo, $admin['id'] ?? null, 'DELETE', 'registrations', $del_rid, 'Deleted registration #' . $del_rid);
 $msg = 'Registration removed.';
 $msg_type = 'success';
 }
}

/* ── Filters ──────────────────────────────────────────────── */
$search       = trim($_GET['q'] ?? '');
$status_f     = $_GET['status'] ?? 'all';
$event_f      = (int)($_GET['event_id']     ?? 0);
$organizer_f  = (int)($_GET['organizer_id'] ?? 0);
$dept_f       = student_department_code((string)($_GET['department'] ?? ''));
$prog_f       = strtoupper(trim($_GET['program'] ?? ''));
$page         = max(1, (int)($_GET['page']  ?? 1));

// Resolve organizer name when filtering by organizer
$organizer_name = '';
if ($organizer_f > 0) {
    $or = $pdo->prepare("SELECT full_name FROM users WHERE user_id=? AND role='organizer' LIMIT 1");
    $or->execute([$organizer_f]);
    $or_row = $or->fetch();
    $organizer_name = $or_row ? $or_row['full_name'] : '';
}

$where = [];
$params = [];
if ($search) {
 $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR e.title LIKE ?)";
 $params = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
}
if ($status_f !== 'all') {
 $where[] = "r.status=?";
 $params[] = $status_f;
}
if ($event_f > 0) {
 $where[] = "r.event_id=?";
 $params[] = $event_f;
}
if ($organizer_f > 0) {
 $where[] = "e.created_by=?";
 $params[] = $organizer_f;
}
if ($dept_f !== '') {
 $where[] = "u.department=?";
 $params[] = $dept_f;
}
if ($prog_f !== '') {
 $where[] = "u.program=?";
 $params[] = $dept_f !== '' ? student_program_code($dept_f, $prog_f) : $prog_f;
}
$ws = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$base = "FROM registrations r
 JOIN users u ON u.user_id = r.user_id
 JOIN events e ON e.event_id = r.event_id
 LEFT JOIN event_categories ec ON ec.category_id = e.category_id";

$cnt = $pdo->prepare("SELECT COUNT(*) $base $ws");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pg = paginate($total, 20, $page);

$rows = $pdo->prepare(
 "SELECT r.registration_id, r.status, r.registered_at,
 r.user_id,
 u.full_name, u.student_id, u.department, u.program, u.email,
 e.title AS event_title, e.date_time, e.venue,
 ec.category_name
 $base $ws
 ORDER BY r.registered_at DESC
 LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$rows->execute($params);
$regs = $rows->fetchAll(PDO::FETCH_ASSOC);

$events_list = $pdo->query("SELECT event_id,title FROM events ORDER BY date_time DESC")
 ->fetchAll(PDO::FETCH_ASSOC);

$stats = $pdo->query("SELECT status, COUNT(*) AS cnt FROM registrations GROUP BY status")
 ->fetchAll(PDO::FETCH_KEY_PAIR);

$total_all = array_sum($stats);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
 <meta charset="UTF-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <title>Registrations — ERMS Admin</title>
 <meta name="description" content="View and manage all event registrations in the ERMS admin panel.">

 <!-- Favicons -->
 <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
 <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32x32.png">
 <link rel="icon" type="image/png" sizes="16x16" href="../assets/img/favicon-16x16.png">
 <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
 <link rel="manifest" href="../assets/img/site.webmanifest">

 <!-- Font preconnect (reduces render-blocking DNS lookup) -->
 <link rel="stylesheet" href="../assets/css/global.css">
 <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="has-sidebar registrations-page mode-admin">

 <?php include 'partials/sidebar.php'; ?>

 <!-- ══ TOPBAR ════════════════════════════════════════════════ -->
 <div class="topbar">
 <button id="menuToggle" class="topbar-btn" >
 <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
 </svg>
 </button>
 <div>
 <div class="topbar-title">Registrations</div>
 <div class="topbar-subtitle">
      <?php if ($organizer_name): ?>
        Registrations on events by <strong><?= htmlspecialchars($organizer_name) ?></strong>
        &mdash; <a href="registrations" class="link-accent">View all</a>
      <?php else: ?>
        Manage &amp; monitor all event sign-ups
      <?php endif; ?>
    </div>
  </div>
  <div class="topbar-spacer"></div>
  <div class="topbar-actions">
  <div class="export-drop-wrap" id="exportDropWrap">
  <button id="exportDropBtn" type="button" class="export-drop-btn" data-export-toggle>
  <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
  </svg>
  Export
  <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
  </svg>
  </button>
  <div id="exportDrop" class="export-drop">
  <div class="export-drop-header">
  <div class="export-drop-scope-label">Scope</div>
  <div class="export-drop-scope-row">
  <label class="export-drop-scope-opt"><input type="radio" name="exportScope" value="filtered" checked> Current filters</label>
  <label class="export-drop-scope-opt"><input type="radio" name="exportScope" value="all"> All records</label>
  </div>
  </div>
  <div class="export-drop-body">
  <div class="export-drop-format-label">Format</div>
  <button type="button" class="exp-item" data-export-format="csv"><span>&#128196;</span> CSV <span class="exp-item-suffix">(.csv)</span></button>
  <button type="button" class="exp-item" data-export-format="excel"><span>&#128202;</span> Excel <span class="exp-item-suffix">(.xls)</span></button>
  <button type="button" class="exp-item" data-export-format="pdf"><span>&#128424;</span> PDF <span class="exp-item-suffix">(print / save)</span></button>
  </div>
  </div>
  </div>
  <button id="themeToggle" class="theme-toggle" type="button" aria-label="Toggle theme"></button>
 </div>
</div>

 <!-- ══ MAIN ══════════════════════════════════════════════════ -->
 <main class="main">
 <div class="page-content">

 <?php if ($msg): ?>
 <div class="c-alert c-alert--<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-title="<?= $msg_type === 'success' ? 'Registrations updated' : 'Registration notice' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($msg), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
 <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <?php if ($msg_type === 'success'): ?>
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
 <?php else: ?>
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
 <?php endif; ?>
 </svg>
 <?= htmlspecialchars($msg) ?>
 </div>
 <?php endif; ?>

 <!-- ── Stat cards ── -->
 <div class="c-stats">
 <div class="c-stat c-stat--green">
 <div class="c-stat__label">Confirmed</div>
 <div class="c-stat__value"><?= number_format($stats['confirmed'] ?? 0) ?></div>
 <div class="c-stat__sub">Approved registrations</div>
 <div class="c-stat__icon">
 <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
 </svg>
 </div>
 </div>
 <div class="c-stat c-stat--gold">
 <div class="c-stat__label">Pending</div>
 <div class="c-stat__value"><?= number_format($stats['pending'] ?? 0) ?></div>
 <div class="c-stat__sub">Awaiting confirmation</div>
 <div class="c-stat__icon">
 <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
 </svg>
 </div>
 </div>
 <div class="c-stat c-stat--red">
 <div class="c-stat__label">Cancelled</div>
 <div class="c-stat__value"><?= number_format($stats['cancelled'] ?? 0) ?></div>
 <div class="c-stat__sub">Withdrawn sign-ups</div>
 <div class="c-stat__icon">
 <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
 </svg>
 </div>
 </div>
 </div>

 <!-- ── Table card ── -->
 <div class="c-card">
 <!-- Card header: title left, filters right -->
 <div class="c-card__head">
 <div>
 <div class="c-card__title">All Registrations</div>
 <div class="c-card__sub">
 <?= number_format($total) ?> record<?= $total !== 1 ? 's' : '' ?>
 <?php if ($search || $status_f !== 'all' || $event_f || $organizer_f): ?>&mdash; filtered<?php endif; ?>
 </div>
 </div>
 <form method="GET" class="c-filter">
 <div class="c-search">
 <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
 </svg>
 <input type="text" name="q"
 value="<?= htmlspecialchars($search) ?>"
 placeholder="Search student, event…">
 </div>
 <div class="c-search">
 <select name="department" class="form-control js-academic-department"
         data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES, 'UTF-8') ?>">
 <option value="">All departments</option>
 <?php foreach (student_department_options() as $deptCode => $deptLabel): ?>
 <option value="<?= htmlspecialchars($deptCode) ?>" <?= $dept_f === $deptCode ? 'selected' : '' ?>>
 <?= htmlspecialchars($deptLabel) ?>
 </option>
 <?php endforeach; ?>
 </select>
 </div>
 <div class="c-search">
 <select name="program" class="form-control js-academic-program"
         data-placeholder="All courses"
         data-selected="<?= htmlspecialchars($prog_f) ?>"
         <?= $dept_f === '' ? 'disabled' : '' ?>>
 <option value="">All courses</option>
 <?php foreach (student_program_options($dept_f) as $progCode => $progLabel): ?>
 <option value="<?= htmlspecialchars($progCode) ?>" <?= $prog_f === $progCode ? 'selected' : '' ?>>
 <?= htmlspecialchars($progLabel) ?>
 </option>
 <?php endforeach; ?>
 </select>
 </div>
 <!-- Status dropdown -->
 <div class="rdd" id="rdd-status">
 <input type="hidden" name="status" id="rdd-status-val" value="<?= htmlspecialchars($status_f) ?>">
 <button type="button" class="rdd__btn" data-rdd-toggle="rdd-status">
 <span id="rdd-status-lbl"><?= $status_f === 'all' ? 'All Status' : ucfirst($status_f) ?></span>
 <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
 </svg>
 </button>
 <div class="rdd__menu">
 <div class="rdd__item <?= $status_f === 'all' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="all" data-label="All Status" data-submit-form="true">All Status</div>
 <div class="rdd__item <?= $status_f === 'confirmed' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="confirmed" data-label="Confirmed" data-submit-form="true">
 <span class="rdd__dot rdd__dot--green"></span>Confirmed
 </div>
 <div class="rdd__item <?= $status_f === 'pending' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="pending" data-label="Pending" data-submit-form="true">
 <span class="rdd__dot rdd__dot--gold"></span>Pending
 </div>
 <div class="rdd__item <?= $status_f === 'cancelled' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="cancelled" data-label="Cancelled" data-submit-form="true">
 <span class="rdd__dot rdd__dot--red"></span>Cancelled
 </div>
 </div>
 </div>
 <!-- Event dropdown -->
 <div class="rdd rdd--wide" id="rdd-event">
 <input type="hidden" name="event_id" id="rdd-event-val" value="<?= $event_f ?>">
 <button type="button" class="rdd__btn" data-rdd-toggle="rdd-event">
 <span id="rdd-event-lbl"><?php
 if ($event_f === 0) echo 'All Events';
 else foreach ($events_list as $ev) if ($ev['event_id'] === $event_f) {
 echo htmlspecialchars(mb_strimwidth($ev['title'], 0, 28, '…'));
 break;
 }
 ?></span>
 <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
 </svg>
 </button>
 <div class="rdd__menu">
 <div class="rdd__item <?= $event_f === 0 ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-event" data-value="0" data-label="All Events" data-submit-form="true">All Events</div>
 <?php foreach ($events_list as $ev): ?>
 <div class="rdd__item <?= $event_f === $ev['event_id'] ? 'rdd__item--active' : '' ?>"
 data-rdd-pick="rdd-event"
 data-value="<?= (int)$ev['event_id'] ?>"
 data-label="<?= htmlspecialchars(mb_strimwidth($ev['title'], 0, 28, '…'), ENT_QUOTES) ?>"
 data-submit-form="true">
 <?= htmlspecialchars(mb_strimwidth($ev['title'], 0, 32, '…')) ?>
 </div>
 <?php endforeach; ?>
 </div>
 </div>
 <?php if ($search || $status_f !== 'all' || $event_f || $dept_f !== '' || $prog_f !== ''): ?>
 <a href="registrations<?= $organizer_f ? '?organizer_id='.$organizer_f : '' ?>" class="c-btn c-btn--ghost">Clear</a>
 <?php else: ?>
 <button type="submit" class="c-btn c-btn--ghost">Search</button>
 <?php endif; ?>
 </form>
 </div>
 <!-- Table -->
 <div class="table-overflow">
 <table class="c-table">
 <thead>
 <tr>
 <th class="th-reg-num">#</th>
          <th class="th-name">Name</th>
          <th class="th-id">ID</th>
          <th class="th-dept">Department</th>
          <th class="th-program">Program</th>
          <th>Event</th>
          <th class="th-reg-cat">Category</th>
          <th class="th-reg-date">Event Date</th>
          <th class="th-reg-stat">Status</th>
          <th class="th-reg-reg">Registered</th>
          <th class="th-reg-act">Actions</th>
 </tr>
 </thead>
 <tbody>
 <?php if (empty($regs)): ?>
 <tr>
 <td colspan="11">
 <div class="c-empty">
 <svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
 </svg>
 <h3><?= ($search || $status_f !== 'all' || $event_f) ? 'No results found' : 'No registrations yet' ?></h3>
 <p><?= ($search || $status_f !== 'all' || $event_f) ? 'Try adjusting your filters' : 'Registrations will appear here once students sign up for events' ?></p>
 </div>
 </td>
 </tr>
 <?php else: foreach ($regs as $i => $r): ?>
 <tr>
 <!-- # -->
 <td class="c-td-seq"><?= $pg['from'] + $i ?></td>

 <!-- Student -->
            <td>
 <div class="r-student">
 <div class="av-circle"><?= avatar_img((int)$r['user_id'], 36, $r['full_name']) ?></div>
 <div class="r-student__name"><?= htmlspecialchars($r['full_name']) ?></div>
 </div>
 </td>

            <td>
              <span class="r-student__id">
                <?= $r['student_id'] ? htmlspecialchars($r['student_id']) : '—' ?>
              </span>
            </td>

            <td>
              <span class="r-student__id">
                <?= !empty($r['department'])
                  ? htmlspecialchars(student_department_label((string)$r['department']))
                  : '—' ?>
              </span>
            </td>

            <td>
              <span class="r-student__id">
                <?= !empty($r['program'])
                  ? htmlspecialchars(student_program_label((string)$r['department'], (string)$r['program']))
                  : '—' ?>
              </span>
            </td>

 <!-- Event -->
 <td>
 <div class="r-event__title"><?= htmlspecialchars($r['event_title']) ?></div>
 <div class="r-event__venue">
 <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
 </svg>
 <?= htmlspecialchars($r['venue']) ?>
 </div>
 </td>

 <!-- Category -->
 <td>
 <?php if ($r['category_name']): ?>
 <span class="badge badge-blue"><?= htmlspecialchars($r['category_name']) ?></span>
 <?php else: ?>
 <span class="td-muted">—</span>
 <?php endif; ?>
 </td>

 <!-- Event date -->
 <td class="r-date"><?= date('M j, Y', strtotime($r['date_time'])) ?></td>

 <!-- Status badge -->
 <td>
 <?php
 $badge_map = [
 'confirmed' => ['class' => 'r-status r-status--confirmed', 'icon' => 'M9 12l2 2 4-4'],
 'pending' => ['class' => 'r-status r-status--pending', 'icon' => 'M12 8v4l3 3'],
 'cancelled' => ['class' => 'r-status r-status--cancelled', 'icon' => 'M6 18L18 6M6 6l12 12'],
 ];
 $bm = $badge_map[$r['status']] ?? $badge_map['pending'];
 ?>
 <span class="<?= $bm['class'] ?>">
 <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="<?= $bm['icon'] ?>" />
 </svg>
 <?= ucfirst($r['status']) ?>
 </span>
 </td>

 <!-- Registered date -->
 <td class="r-date"><?= date('M j, Y', strtotime($r['registered_at'])) ?></td>

 <!-- Actions -->
 <td>
 <div class="c-actions">
 <button type="button" class="c-btn c-btn--edit js-reg-status-open"
 data-reg-id="<?= (int)$r['registration_id'] ?>"
 data-reg-name="<?= htmlspecialchars($r['full_name'], ENT_QUOTES) ?>"
 data-reg-status="<?= htmlspecialchars($r['status'], ENT_QUOTES) ?>">
 <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
 </svg>
 Status
 </button>
 <form method="POST" class="form-inline" data-confirm-form="Remove this registration? This cannot be undone.">
 <?= csrf_token_field() ?>
 <input type="hidden" name="action" value="delete">
 <input type="hidden" name="reg_id" value="<?= $r['registration_id'] ?>">
 <button type="submit" class="c-btn c-btn--del">
 <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
 </svg>
 Delete
 </button>
 </form>
 </div>
 </td>
 </tr>
 <?php endforeach;
 endif; ?>
 </tbody>
 </table>
 </div>

 <?php if ($pg['total_pages'] > 1): ?>
 <div class="c-pager">
 <span>Showing <?= $pg['from'] ?>–<?= $pg['to'] ?> of <?= number_format($pg['total']) ?></span>
 <div class="c-pager__btns">
 <?php for ($p = 1; $p <= $pg['total_pages']; $p++):
 $active = $p === $pg['current'];
$link = '?' . http_build_query(array_filter([
 'q' => $search,
 'status' => $status_f !== 'all' ? $status_f : null,
 'event_id' => $event_f ?: null,
 'organizer_id' => $organizer_f ?: null,
 'department' => $dept_f !== '' ? $dept_f : null,
 'program' => $prog_f !== '' ? $prog_f : null,
 'page' => $p,
]));
 ?>
 <a href="<?= $link ?>" class="c-pager__btn <?= $active ? 'c-pager__btn--active' : '' ?>"><?= $p ?></a>
 <?php endfor; ?>
 </div>
 </div>
 <?php endif; ?>
 </div>

 </div>
 </main>

 <!-- ══ STATUS MODAL ══════════════════════════════════════════ -->
 <div class="c-overlay" id="statusModal">
 <div class="c-modal c-modal--sm">
 <div class="c-modal__bar"></div>
 <div class="c-modal__head">
 <div>
 <div class="c-modal__title">Update Status</div>
 <div class="c-modal__sub">Change the registration status for <strong id="s_name" class="c-modal__name-hl"></strong></div>
 </div>
 <button class="c-modal__close" type="button" data-modal-close="statusModal" aria-label="Close modal">
 <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M6 6l12 12M18 6L6 18"/>
 </svg>
 </button>
 </div>
 <form method="POST">
 <?= csrf_token_field() ?>
 <input type="hidden" name="action" value="update_status">
 <input type="hidden" name="reg_id" id="s_rid">
 <div class="c-modal__body">
 <div class="c-field">
 <label class="c-label">New Status</label>
 <div class="rdd rdd--full" id="rdd-modal-status">
 <input type="hidden" name="status" id="s_status" value="pending">
 <button type="button" class="rdd__btn" data-rdd-toggle="rdd-modal-status">
 <span id="rdd-modal-lbl">Pending</span>
 <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
 </svg>
 </button>
 <div class="rdd__menu">
 <div class="rdd__item" data-rdd-pick="rdd-modal-status" data-value="confirmed" data-label="Confirmed" data-preview-status="confirmed">
 <span class="rdd__dot rdd__dot--green"></span>Confirmed
 </div>
 <div class="rdd__item" data-rdd-pick="rdd-modal-status" data-value="pending" data-label="Pending" data-preview-status="pending">
 <span class="rdd__dot rdd__dot--gold"></span>Pending
 </div>
 <div class="rdd__item" data-rdd-pick="rdd-modal-status" data-value="cancelled" data-label="Cancelled" data-preview-status="cancelled">
 <span class="rdd__dot rdd__dot--red"></span>Cancelled
 </div>
 </div>
 </div>
 </div>
 <!-- Visual status preview -->
 <div class="r-status-preview">
 <div class="r-sp__label">Preview</div>
 <div id="s_preview" class="r-status r-status--pending">Pending</div>
 </div>
 </div>
 <div class="c-modal__foot">
 <button type="button" class="c-btn c-btn--ghost" data-modal-close="statusModal">Cancel</button>
 <button type="submit" class="c-btn c-btn--primary">
 <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
 </svg>
 Save Status
 </button>
 </div>
 </form>
 </div>
 </div>

 <input type="hidden" id="adminRegistrationsOrganizerId" value="<?= (int)$organizer_f ?>">

 <script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
 <script src="../assets/js/admin.js" <?= csp_nonce_attr() ?>></script>


<?php echo session_timeout_warning_html(); ?>
</body>

</html>
