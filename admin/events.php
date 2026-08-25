<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/event_audience_helper.php';
require_once __DIR__ . '/../backend/paginate.php';
require_once __DIR__ . '/../backend/audit_log.php';
admin_only();

$admin    = current_user();
$msg      = '';
$msg_type = '';

/* ── POST ────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['create', 'update'])) {
        $title       = trim($_POST['title']       ?? '');
        $description = trim($_POST['description'] ?? '');
        $date_time   = $_POST['date_time']         ?? '';
       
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
            $msg = 'Please fill in all required fields (title, date, venue).';
            $msg_type = 'error';
        } elseif (!$audience['ok']) {
            $msg = $audience['error'];
            $msg_type = 'error';
        } elseif ($action === 'create' && strtotime($date_time) < time()) {
            $msg = 'Event date must be in the future.';
            $msg_type = 'error';
        } else {
            if ($action === 'create') {
                $pdo->prepare("INSERT INTO events (title,description,date_time,venue,max_slots,status,category_id,audience_scope,audience_department,audience_program,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([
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
                        $admin['id']
                    ]);
                $new_id = (int)$pdo->lastInsertId();
                audit_log($pdo, $admin['id'], 'CREATE', 'events', $new_id, 'Created event: '.$title);
                $msg = 'Event created successfully.';
            } else {
                $eid = (int)$_POST['event_id'];
                $pdo->prepare("UPDATE events SET title=?,description=?,date_time=?,venue=?,max_slots=?,status=?,category_id=?,audience_scope=?,audience_department=?,audience_program=? WHERE event_id=?")
                    ->execute([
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
                        $eid
                    ]);
                audit_log($pdo, $admin['id'], 'UPDATE', 'events', $eid, 'Updated event: '.$title);
                $msg = 'Event updated successfully.';
            }
            $msg_type = 'success';
        }
    }

    if ($action === 'delete') {
        $eid = (int)$_POST['event_id'];
        $pdo->prepare("DELETE FROM registrations WHERE event_id=?")->execute([$eid]);
        try { $pdo->prepare("DELETE FROM waitlists WHERE event_id=?")->execute([$eid]); } catch (PDOException $ignored) {}
        $pdo->prepare("DELETE FROM events WHERE event_id=?")->execute([$eid]);
        audit_log($pdo, $admin['id'], 'DELETE', 'events', $eid, 'Deleted event ID: '.$eid);
        $msg = 'Event deleted.';
        $msg_type = 'success';
    }
}

/* ── Filters ─────────────────────────────────────────────── */
$search    = trim($_GET['q'] ?? '');
$status_f  = $_GET['status'] ?? 'all';
$cat_f     = (int)($_GET['category_id'] ?? 0);
$creator_f = (int)($_GET['creator_id'] ?? 0);
$page      = max(1, (int)($_GET['page'] ?? 1));

$where  = [];
$params = [];
if ($search)             { $where[] = "(e.title LIKE ? OR e.venue LIKE ? OR e.description LIKE ?)";
                           $params  = array_merge($params, ["%$search%","%$search%","%$search%"]); }
if ($status_f !== 'all') { $where[] = "e.status=?";       $params[] = $status_f; }
if ($cat_f > 0)          { $where[] = "e.category_id=?";  $params[] = $cat_f; }
if ($creator_f > 0)      { $where[] = "e.created_by=?";   $params[] = $creator_f; }
$ws = $where ? 'WHERE '.implode(' AND ', $where) : '';

// Resolve creator name for display when filtering by creator
$creator_name = '';
if ($creator_f > 0) {
    $cr = $pdo->prepare("SELECT full_name, role FROM users WHERE user_id=? LIMIT 1");
    $cr->execute([$creator_f]);
    $crow = $cr->fetch();
    $creator_name = $crow ? $crow['full_name'] : '';
}

$cnt = $pdo->prepare("SELECT COUNT(*) FROM events e $ws");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$pg    = paginate($total, 15, $page);

$q = $pdo->prepare(
    "SELECT e.*,
            ec.category_name,
            u.full_name AS creator_name,
            u.role      AS creator_role,
            COUNT(r.registration_id) AS enrolled
     FROM events e
     LEFT JOIN event_categories ec ON ec.category_id = e.category_id
     LEFT JOIN users            u  ON u.user_id      = e.created_by
     LEFT JOIN registrations    r  ON r.event_id     = e.event_id AND r.status != 'cancelled'
     $ws
     GROUP BY e.event_id
     ORDER BY e.date_time DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$q->execute($params);
$events = $q->fetchAll(PDO::FETCH_ASSOC);

$categories = $pdo->query("SELECT category_id, category_name FROM event_categories ORDER BY category_name")
                  ->fetchAll(PDO::FETCH_ASSOC);

/* ── Stats ───────────────────────────────────────────────── */
try {
    $_s = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(status='active') AS active,
                SUM(status='active' AND date_time >= NOW()) AS upcoming,
                COUNT(full.event_id) AS full_count
         FROM events e
         LEFT JOIN (
           SELECT r.event_id FROM registrations r
           JOIN events ev ON ev.event_id = r.event_id
           WHERE r.status != 'cancelled'
           GROUP BY r.event_id, ev.max_slots
           HAVING COUNT(*) >= ev.max_slots
         ) full ON full.event_id = e.event_id"
    )->fetch();
    $stat_total    = (int)$_s['total'];
    $stat_active   = (int)$_s['active'];
    $stat_upcoming = (int)$_s['upcoming'];
    $stat_full     = (int)$_s['full_count'];
} catch (PDOException $e) {
    $stat_total = $stat_active = $stat_upcoming = $stat_full = 0;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Manage Events | ERMS Admin</title>
  <meta name="description" content="Create, edit, and manage campus events.">
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32x32.png">
  <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png">
  <link rel="manifest" href="../assets/img/site.webmanifest">
  <link rel="stylesheet" href="../assets/css/global.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  </head>
<body class="has-sidebar mode-admin">

<?php include 'partials/sidebar.php'; ?>

<!-- TOPBAR -->
<div class="topbar">
  <button id="menuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Manage Events</div>
    <div class="topbar-subtitle">
      <?php if ($creator_name): ?>
        Events by <strong><?= htmlspecialchars($creator_name) ?></strong>
        — <a href="events" class="link-accent">View all</a>
      <?php else: ?>
        Create, edit and monitor all campus events
      <?php endif; ?>
    </div>
  </div>
  <div class="topbar-spacer"></div>
  <div class="topbar-actions">
    <button class="c-btn c-btn--primary" type="button" data-modal-open="createModal">
      <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
      <span>New Event</span>
    </button>
    <button id="themeToggle" class="theme-toggle" type="button" aria-label="Toggle theme"></button>
  </div>
</div>

<!-- MAIN -->
<main class="main">
  <div class="page-content">

    <?php if ($msg): ?>
      <div class="c-alert c-alert--<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="<?= $msg_type === 'success' ? 'Events updated' : 'Event notice' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($msg), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <?php if ($msg_type === 'success'): ?>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
          <?php else: ?>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          <?php endif; ?>
        </svg>
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <!-- Stat cards — same component as all other admin panels -->
    <div class="c-stats c-stats--4">
      <div class="c-stat c-stat--blue">
        <div class="c-stat__label">Total Events</div>
        <div class="c-stat__value"><?= number_format($stat_total) ?></div>
        <div class="c-stat__sub">All time</div>
        <div class="c-stat__icon">
          <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        </div>
      </div>
      <div class="c-stat c-stat--green">
        <div class="c-stat__label">Active</div>
        <div class="c-stat__value"><?= number_format($stat_active) ?></div>
        <div class="c-stat__sub">Published events</div>
        <div class="c-stat__icon">
          <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </div>
      </div>
      <div class="c-stat c-stat--gold">
        <div class="c-stat__label">Upcoming</div>
        <div class="c-stat__value"><?= number_format($stat_upcoming) ?></div>
        <div class="c-stat__sub">Scheduled ahead</div>
        <div class="c-stat__icon">
          <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        </div>
      </div>
      <div class="c-stat c-stat--red">
        <div class="c-stat__label">Fully Booked</div>
        <div class="c-stat__value"><?= number_format($stat_full) ?></div>
        <div class="c-stat__sub">No slots remaining</div>
        <div class="c-stat__icon">
          <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
        </div>
      </div>
    </div>

    <!-- Table card -->
    <div class="c-card">
      <div class="c-card__head">
        <div>
          <div class="c-card__title">All Events</div>
          <div class="c-card__sub">
            <?= number_format($total) ?> record<?= $total !== 1 ? 's' : '' ?>
            <?php if ($search || $status_f !== 'all' || $cat_f): ?>&mdash; filtered<?php endif; ?>
          </div>
        </div>
        <form method="GET" class="c-filter">
          <div class="c-search">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search events, venue…">
          </div>

          <!-- Category dropdown -->
          <div class="rdd rdd--wide" id="rdd-cat">
            <input type="hidden" name="category_id" value="<?= $cat_f ?>">
            <button type="button" class="rdd__btn" data-rdd-toggle="rdd-cat">
              <span id="rdd-cat-lbl"><?php
                if ($cat_f === 0) echo 'All Categories';
                else foreach ($categories as $c) if ($c['category_id'] === $cat_f) { echo htmlspecialchars($c['category_name']); break; }
              ?></span>
              <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div class="rdd__menu">
              <div class="rdd__item <?= $cat_f === 0 ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-cat" data-value="0" data-label="All Categories" data-submit-form="true">All Categories</div>
              <?php foreach ($categories as $c): ?>
                <div class="rdd__item <?= $cat_f === $c['category_id'] ? 'rdd__item--active' : '' ?>"
                  data-rdd-pick="rdd-cat" data-value="<?= $c['category_id'] ?>" data-label="<?= htmlspecialchars($c['category_name'], ENT_QUOTES) ?>" data-submit-form="true">
                  <?= htmlspecialchars($c['category_name']) ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Status dropdown -->
          <div class="rdd" id="rdd-status">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_f) ?>">
            <button type="button" class="rdd__btn" data-rdd-toggle="rdd-status">
              <span id="rdd-status-lbl"><?= $status_f === 'all' ? 'All Status' : ucfirst($status_f) ?></span>
              <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div class="rdd__menu">
              <div class="rdd__item <?= $status_f === 'all' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="all" data-label="All Status" data-submit-form="true">All Status</div>
              <div class="rdd__item <?= $status_f === 'active' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="active" data-label="Active" data-submit-form="true"><span class="rdd__dot rdd__dot--green"></span>Active</div>
              <div class="rdd__item <?= $status_f === 'inactive' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="inactive" data-label="Inactive" data-submit-form="true"><span class="rdd__dot rdd__dot--gold"></span>Inactive</div>
              <div class="rdd__item <?= $status_f === 'cancelled' ? 'rdd__item--active' : '' ?>" data-rdd-pick="rdd-status" data-value="cancelled" data-label="Cancelled" data-submit-form="true"><span class="rdd__dot rdd__dot--red"></span>Cancelled</div>
            </div>
          </div>

          <?php if ($search || $status_f !== 'all' || $cat_f || $creator_f): ?>
            <a href="events<?= $creator_f ? '?creator_id='.$creator_f : '' ?>" class="c-btn c-btn--ghost">Clear</a>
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
              <th class="th-num-sm">#</th>
              <th>Event</th>
              <th class="th-category">Category</th>
              <th class="th-date">Date &amp; Time</th>
              <th>Venue</th>
              <th class="th-slots">Slots</th>
              <th class="th-status">Status</th>
              <th class="th-created-by">Created By</th>
              <th class="th-actions-sm">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($events)): ?>
              <tr>
                <td colspan="9">
                  <div class="c-empty">
                    <svg width="60" height="60" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <h3><?= ($search || $status_f !== 'all' || $cat_f) ? 'No events match your filters' : 'No events yet' ?></h3>
                    <p><?= ($search || $status_f !== 'all' || $cat_f) ? 'Try adjusting your search or filters' : 'Create your first event using the button above' ?></p>
                    <?php if (!$search && $status_f === 'all' && !$cat_f): ?>
                      <button type="button" data-modal-open="createModal" class="c-btn c-btn--primary">
                        <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        New Event
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php else:
              foreach ($events as $i => $ev):
                $pct      = $ev['max_slots'] > 0 ? round($ev['enrolled'] / $ev['max_slots'] * 100) : 0;
                $slot_mod = $pct >= 100 ? 'full' : ($pct >= 75 ? 'warn' : 'ok');
            ?>
              <tr>
                <td class="c-td-seq"><?= $pg['from'] + $i ?></td>

                <!-- Event title + description -->
                <td>
                  <div class="c-name"><?= htmlspecialchars($ev['title']) ?></div>
                  <?php if ($ev['description']): ?>
                    <div class="c-desc">
                      <?= htmlspecialchars($ev['description']) ?>
                    </div>
                  <?php endif; ?>
                  <div class="c-desc">
                    <span class="ev-audience-pill ev-cat-pill">
                      <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                      <?= htmlspecialchars(event_audience_label(
                        (string)($ev['audience_scope'] ?? 'all'),
                        $ev['audience_department'] ?? null,
                        $ev['audience_program'] ?? null
                      )) ?>
                    </span>
                  </div>
                </td>

                <!-- Category -->
                <td>
                  <?php if ($ev['category_name']): ?>
                    <span class="badge badge-blue"><?= htmlspecialchars($ev['category_name']) ?></span>
                  <?php else: ?>
                    <span class="c-desc c-desc--empty">—</span>
                  <?php endif; ?>
                </td>

                <!-- Date & time -->
                <td>
                  <div class="td-date-line1"><?= date('M j, Y', strtotime($ev['date_time'])) ?></div>
                  <div class="td-date-line2"><?= date('g:i A', strtotime($ev['date_time'])) ?></div>
                </td>

                <!-- Venue -->
                <td class="c-desc"><?= htmlspecialchars($ev['venue']) ?></td>

                <!-- Slots + mini progress bar -->
                <td>
                  <div class="ev-slots-wrap">
                    <div class="ev-slots-nums">
                      <span class="ev-slots-cur ev-slots-cur--<?= $slot_mod ?>"><?= $ev['enrolled'] ?></span>
                      <span class="ev-slots-sep">/</span>
                      <span class="ev-slots-max"><?= $ev['max_slots'] ?></span>
                    </div>
                    <div class="ev-slots-bar">
                      <div class="ev-slots-fill ev-slots-fill--<?= $slot_mod ?>" data-fill-pct="<?= min($pct,100) ?>"></div>
                    </div>
                  </div>
                </td>

                <!-- Status badge -->
                <td>
                  <?php
                    $badge_map = [
                      'active'    => 'badge badge-active',
                      'inactive'  => 'badge badge-inactive',
                      'cancelled' => 'badge badge-cancelled',
                    ];
                    $badge_cls = $badge_map[$ev['status']] ?? 'badge badge-inactive';
                  ?>
                  <span class="<?= $badge_cls ?>"><?= ucfirst($ev['status']) ?></span>
                </td>

                <!-- Created By -->
                <td>
                  <?php if ($ev['creator_name']): ?>
                    <?php $is_org = ($ev['creator_role'] === 'organizer'); ?>
                    <a href="events?creator_id=<?= (int)$ev['created_by'] ?>"
                       class="ev-creator ev-creator--<?= $is_org ? 'org' : 'admin' ?>"
                       title="View all events by <?= htmlspecialchars($ev['creator_name']) ?>">
                      <span class="ev-creator-icon"><?= $is_org ? 'Org' : 'Admin' ?></span>
                      <?= htmlspecialchars($ev['creator_name']) ?>
                    </a>
                  <?php else: ?>
                    <span class="c-desc c-desc--empty">—</span>
                  <?php endif; ?>
                </td>

                <!-- Actions — same c-btn classes as all other panels -->
                <td>
                  <div class="c-actions">
                    <button type="button" class="c-btn c-btn--edit" data-event-edit="<?= htmlspecialchars(json_encode($ev), ENT_QUOTES) ?>">
                      <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                      Edit
                    </button>
                    <form method="POST"
                          class="d-inline"
                          data-confirm-form="<?= htmlspecialchars('Delete \'' . $ev['title'] . '\'? All registrations attached to it will also be removed.', ENT_QUOTES) ?>"
                          data-confirm-title="Delete event"
                          data-confirm-subtext="This will remove the event and every registration attached to it.">
                      <?= csrf_token_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="event_id" value="<?= $ev['event_id'] ?>">
                      <button type="submit" class="c-btn c-btn--del">
                        <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Delete
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <?php if ($pg['total_pages'] > 1): ?>
        <div class="c-pager">
          <span>Showing <?= $pg['from'] ?>–<?= $pg['to'] ?> of <?= number_format($pg['total']) ?></span>
          <div class="c-pager__btns">
            <?php for ($p = 1; $p <= $pg['total_pages']; $p++):
              $link = '?' . http_build_query(array_filter(['q' => $search, 'status' => $status_f !== 'all' ? $status_f : null, 'category_id' => $cat_f ?: null, 'creator_id' => $creator_f ?: null, 'page' => $p]));
            ?>
              <a href="<?= $link ?>" class="c-pager__btn <?= $p === $pg['current'] ? 'c-pager__btn--active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

  </div>
</main>

<!-- CREATE MODAL -->
<div class="c-overlay" id="createModal">
  <div class="c-modal c-modal--wide">
    <div class="c-modal__bar"></div>
    <div class="c-modal__head">
      <div>
        <div class="c-modal__title">New Event</div>
        <div class="c-modal__sub">Fill in the details to create a new campus event</div>
      </div>
      <button class="c-modal__close" type="button" data-modal-close="createModal" aria-label="Close modal">
        <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M6 6l12 12M18 6L6 18"/>
        </svg>
      </button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="c-modal__body">
        <div class="c-field">
          <label class="c-label">Title <span class="c-req">*</span></label>
          <input type="text" name="title" class="c-input" required placeholder="e.g. Annual Science Fair">
        </div>
        <div class="c-modal__2col">
          <div class="c-field">
            <label class="c-label">Date &amp; Time <span class="c-req">*</span></label>
            <input type="datetime-local" name="date_time" id="create_date_time" class="c-input" required>
          </div>
          <div class="c-field">
            <label class="c-label">Max Slots</label>
            <input type="number" name="max_slots" class="c-input" value="50" min="1">
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Venue <span class="c-req">*</span></label>
          <input type="text" name="venue" class="c-input" required placeholder="e.g. Main Auditorium">
        </div>
        <div class="c-modal__2col">
          <div class="c-field">
            <label class="c-label">Category</label>
            <select name="category_id" class="c-input">
              <option value="">— None —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= $c['category_id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="c-field">
            <label class="c-label">Status</label>
            <select name="status" class="c-input">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Audience</label>
          <select name="audience_scope" class="c-input js-event-audience-scope">
            <?php foreach (event_audience_scope_options() as $scope_value => $scope_label): ?>
              <option value="<?= htmlspecialchars($scope_value) ?>" <?= $scope_value === 'all' ? 'selected' : '' ?>>
                <?= htmlspecialchars($scope_label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="c-modal__2col" data-audience-scope-group="department" hidden>
          <div class="c-field">
            <label class="c-label">Department</label>
            <select name="audience_department" class="c-input js-academic-department" data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES) ?>" data-selected="">
              <option value="">Select department</option>
              <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                <option value="<?= htmlspecialchars($dept_code) ?>"><?= htmlspecialchars($dept_label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="c-modal__2col" data-audience-scope-group="program" hidden>
          <div class="c-field">
            <label class="c-label">Program</label>
            <select name="audience_program" class="c-input js-academic-program" data-placeholder="Select department first" data-selected="">
              <option value="">Select department first</option>
            </select>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Description</label>
          <textarea name="description" class="c-input c-textarea" rows="3" placeholder="Event details…"></textarea>
        </div>
      </div>
      <div class="c-modal__foot">
        <button type="button" class="c-btn c-btn--ghost" data-modal-close="createModal">Cancel</button>
        <button type="submit" class="c-btn c-btn--primary">
          <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
          Create Event
        </button>
      </div>
    </form>
  </div>
</div>

<!-- EDIT MODAL -->
<div class="c-overlay" id="editModal">
  <div class="c-modal c-modal--wide">
    <div class="c-modal__bar"></div>
    <div class="c-modal__head">
      <div>
        <div class="c-modal__title">Edit Event</div>
        <div class="c-modal__sub">Update the event details</div>
      </div>
      <button class="c-modal__close" type="button" data-modal-close="editModal" aria-label="Close modal">
        <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M6 6l12 12M18 6L6 18"/>
        </svg>
      </button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="event_id" id="edit_event_id">
      <div class="c-modal__body">
        <div class="c-field">
          <label class="c-label">Title <span class="c-req">*</span></label>
          <input type="text" name="title" id="edit_title" class="c-input" required>
        </div>
        <div class="c-modal__2col">
          <div class="c-field">
            <label class="c-label">Date &amp; Time <span class="c-req">*</span></label>
            <input type="datetime-local" name="date_time" id="edit_date_time" class="c-input" required>
          </div>
          <div class="c-field">
            <label class="c-label">Max Slots</label>
            <input type="number" name="max_slots" id="edit_max_slots" class="c-input" min="1">
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Venue <span class="c-req">*</span></label>
          <input type="text" name="venue" id="edit_venue" class="c-input" required>
        </div>
        <div class="c-modal__2col">
          <div class="c-field">
            <label class="c-label">Category</label>
            <select name="category_id" id="edit_category_id" class="c-input">
              <option value="">— None —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= $c['category_id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="c-field">
            <label class="c-label">Status</label>
            <select name="status" id="edit_status" class="c-input">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="cancelled">Cancelled</option>
            </select>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Audience</label>
          <select name="audience_scope" id="edit_audience_scope" class="c-input js-event-audience-scope">
            <?php foreach (event_audience_scope_options() as $scope_value => $scope_label): ?>
              <option value="<?= htmlspecialchars($scope_value) ?>">
                <?= htmlspecialchars($scope_label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="c-modal__2col" data-audience-scope-group="department" hidden>
          <div class="c-field">
            <label class="c-label">Department</label>
            <select name="audience_department" id="edit_audience_department" class="c-input js-academic-department" data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES) ?>" data-selected="">
              <option value="">Select department</option>
              <?php foreach (student_department_options() as $dept_code => $dept_label): ?>
                <option value="<?= htmlspecialchars($dept_code) ?>"><?= htmlspecialchars($dept_label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="c-modal__2col" data-audience-scope-group="program" hidden>
          <div class="c-field">
            <label class="c-label">Program</label>
            <select name="audience_program" id="edit_audience_program" class="c-input js-academic-program" data-placeholder="Select department first" data-selected="">
              <option value="">Select department first</option>
            </select>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">Description</label>
          <textarea name="description" id="edit_description" class="c-input c-textarea" rows="3"></textarea>
        </div>
      </div>
      <div class="c-modal__foot">
        <button type="button" class="c-btn c-btn--ghost" data-modal-close="editModal">Cancel</button>
        <button type="submit" class="c-btn c-btn--primary">
          <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin-events.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html(); ?>
</body>
