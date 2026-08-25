<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/audit_log.php';
require_once __DIR__ . '/../backend/paginate.php';
require_once __DIR__ . '/../backend/avatar_helper.php';
require_once __DIR__ . '/../backend/student_academic_helper.php';
admin_only();

$admin   = current_user();
$self_id = (int)($_SESSION['user_id'] ?? 0);
$msg = ''; $msg_type = '';

/* ── POST actions ────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);

    try {
        if ($action === 'update_role') {
            $role = in_array($_POST['role'] ?? '', ['admin','student','organizer'])
                    ? $_POST['role'] : 'student';
            if ($uid === $self_id) {
                $msg = 'You cannot change your own role.'; $msg_type = 'error';
            } else {
                $pdo->prepare("UPDATE users SET role=? WHERE user_id=?")->execute([$role, $uid]);
                audit_log($pdo, $self_id, 'UPDATE', 'users', $uid, 'Changed role to '.$role);
                $msg = 'Role updated to '.ucfirst($role).'.'; $msg_type = 'success';
            }
        }

        if ($action === 'update_academic') {
            if ($uid === $self_id) {
                $msg = 'You cannot edit your own academic info.'; $msg_type = 'error';
            } else {
                $chk = $pdo->prepare("SELECT full_name, role FROM users WHERE user_id=? LIMIT 1");
                $chk->execute([$uid]);
                $target = $chk->fetch(PDO::FETCH_ASSOC);

                if (!$target) {
                    $msg = 'User not found.'; $msg_type = 'error';
                } elseif (($target['role'] ?? '') !== 'student') {
                    $msg = 'Academic info can only be updated for student accounts.'; $msg_type = 'error';
                } else {
                    $department = student_department_code((string)($_POST['department'] ?? ''));
                    $program    = student_program_code($department, (string)($_POST['program'] ?? ''));

                    if (!student_department_is_valid($department)) {
                        $msg = 'Please choose a valid department.'; $msg_type = 'error';
                    } elseif (!student_program_is_valid($department, $program)) {
                        $msg = 'Please choose a valid program for the selected department.'; $msg_type = 'error';
                    } else {
                        $pdo->prepare("UPDATE users SET department=?, program=? WHERE user_id=?")
                            ->execute([$department, $program, $uid]);
                        audit_log(
                            $pdo,
                            $self_id,
                            'UPDATE',
                            'users',
                            $uid,
                            'Updated academic info to '.$department.' / '.$program
                        );
                        $msg = 'Academic info updated to '
                            . student_department_label($department) . ' / '
                            . student_program_label($department, $program) . '.';
                        $msg_type = 'success';
                    }
                }
            }
        }

        if ($action === 'toggle_status') {
            if ($uid === $self_id) {
                $msg = 'You cannot deactivate yourself.'; $msg_type = 'error';
            } else {
                $pdo->prepare("UPDATE users SET is_active = NOT is_active WHERE user_id=?")->execute([$uid]);
                audit_log($pdo, $self_id, 'STATUS_CHANGE', 'users', $uid, 'Toggled active status');
                $msg = 'Account status updated.'; $msg_type = 'success';
            }
        }

        if ($action === 'delete') {
            if ($uid === $self_id) {
                $msg = 'You cannot delete yourself.'; $msg_type = 'error';
            } else {
                $uname = $pdo->prepare("SELECT full_name FROM users WHERE user_id=?");
                $uname->execute([$uid]); $urow = $uname->fetch();
                $pdo->prepare("DELETE FROM users WHERE user_id=?")->execute([$uid]);
                audit_log($pdo, $self_id, 'DELETE', 'users', $uid,
                    'Deleted user: '.($urow['full_name'] ?? $uid));
                $msg = 'User deleted.'; $msg_type = 'success';
            }
        }
    } catch (PDOException $e) {
        error_log('admin/users POST: ' . $e->getMessage());
        $msg = 'A database error occurred. Please try again.'; $msg_type = 'error';
    }
}

/* ── Filters ─────────────────────────────────────────────── */
$role_f  = in_array($_GET['role'] ?? '', ['all','student','organizer','admin'])
           ? ($_GET['role'] ?? 'all') : 'all';
$dept_f  = student_department_code((string)($_GET['department'] ?? ''));
$prog_f  = strtoupper(trim($_GET['program'] ?? ''));
$search  = trim($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$filter_qs = array_filter([
    'q' => $search !== '' ? $search : null,
    'department' => $dept_f !== '' ? $dept_f : null,
    'program' => $prog_f !== '' ? $prog_f : null,
]);

$where  = [];
$params = [];
if ($role_f !== 'all')  { $where[] = "u.role = ?"; $params[] = $role_f; }
if ($dept_f !== '')     { $where[] = "u.department = ?"; $params[] = $dept_f; }
if ($prog_f !== '') {
    $where[] = "u.program = ?";
    $params[] = $dept_f !== '' ? student_program_code($dept_f, $prog_f) : $prog_f;
}
if ($search)            { $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR u.student_id LIKE ?)";
                          $params  = array_merge($params, ["%$search%","%$search%","%$search%"]); }
$ws = $where ? 'WHERE '.implode(' AND ', $where) : '';

/* Count for pagination */
try {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM users u $ws");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();
    $pg    = paginate($total, 20, $page);
    
    /* Main user query
       own_reg_count    = registrations the user made themselves (students)
       managed_reg_count = registrations students made on this user's events (organizers)
       event_count      = events created by this user */
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.full_name, u.student_id, u.department, u.program, u.email,
                u.role, u.is_active, u.created_at,
                COUNT(DISTINCT r_own.registration_id)     AS own_reg_count,
                COUNT(DISTINCT r_managed.registration_id) AS managed_reg_count,
                COUNT(DISTINCT e.event_id)                AS event_count
         FROM users u
         LEFT JOIN registrations r_own     ON r_own.user_id      = u.user_id
                                           AND r_own.status      != 'cancelled'
         LEFT JOIN events        e         ON e.created_by        = u.user_id
         LEFT JOIN registrations r_managed ON r_managed.event_id = e.event_id
                                           AND r_managed.status  != 'cancelled'
         $ws
         GROUP BY u.user_id
         ORDER BY u.created_at DESC
         LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
    );
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    /* Stats */
    $_s = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(role='student')   AS students,
                SUM(role='organizer') AS organizers,
                SUM(role='admin')     AS admins,
                SUM(is_active=1)      AS active
         FROM users"
    )->fetch();
    $stat_total     = (int)$_s['total'];
    $stat_student   = (int)$_s['students'];
    $stat_organizer = (int)$_s['organizers'];
    $stat_admin     = (int)$_s['admins'];
    $stat_active    = (int)$_s['active'];
} catch (PDOException $e) {
    error_log('admin/users GET: ' . $e->getMessage());
    $rows = []; $total = 0; $pg = paginate(0, 20, 1);
    if (!$msg) { $msg = 'A database error occurred.'; $msg_type = 'error'; }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Manage Users | ERMS Admin</title>
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="stylesheet" href="../assets/css/global.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="has-sidebar mode-admin">
<?php include 'partials/sidebar.php'; ?>

<div class="topbar">
  <button id="menuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
  </button>
  <div>
    <div class="topbar-title">Manage Users</div>
    <div class="topbar-subtitle">Students, organizers, and administrators</div>
  </div>
  <div class="topbar-spacer"></div>
  <div class="topbar-actions">
    <a href="invite" class="c-btn c-btn--primary">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="13" height="13">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
      </svg>
      <span>Invite Organizer</span>
    </a>
    <button id="themeToggle" class="theme-toggle" type="button" aria-label="Toggle theme"></button>
  </div>
</div>

<main class="main">
<div class="page-content">

<?php if ($msg): ?>
  <div class="c-alert c-alert--<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="<?= $msg_type === 'success' ? 'Users updated' : 'User notice' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($msg), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <?= $msg_type === 'success'
        ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>'
        : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>' ?>
    </svg>
    <?= htmlspecialchars($msg) ?>
  </div>
<?php endif; ?>

<!-- Stats: 5 cards -->
<div class="c-stats c-stats--5">
  <div class="c-stat c-stat--blue">
    <div class="c-stat__label">Total Users</div>
    <div class="c-stat__value"><?= number_format($stat_total) ?></div>
    <div class="c-stat__sub">All accounts</div>
    <div class="c-stat__icon"><svg fill="currentColor" viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg></div>
  </div>
  <a href="?<?= http_build_query(array_merge($filter_qs, ['role' => 'student'])) ?>" class="c-stat c-stat--gold">
    <div class="c-stat__label">Students</div>
    <div class="c-stat__value"><?= number_format($stat_student) ?></div>
    <div class="c-stat__sub">Registered students</div>
    <div class="c-stat__icon"><svg fill="currentColor" viewBox="0 0 24 24"><path d="M5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82zM12 3L1 9l11 6 9-4.91V17h2V9L12 3z"/></svg></div>
  </a>
  <a href="?<?= http_build_query(array_merge($filter_qs, ['role' => 'organizer'])) ?>" class="c-stat c-stat--green">
    <div class="c-stat__label">Organizers</div>
    <div class="c-stat__value"><?= number_format($stat_organizer) ?></div>
    <div class="c-stat__sub">Event organizers</div>
    <div class="c-stat__icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg></div>
  </a>
  <a href="?<?= http_build_query(array_merge($filter_qs, ['role' => 'admin'])) ?>" class="c-stat c-stat--red">
    <div class="c-stat__label">Admins</div>
    <div class="c-stat__value"><?= number_format($stat_admin) ?></div>
    <div class="c-stat__sub">Admin accounts</div>
    <div class="c-stat__icon"><svg fill="currentColor" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg></div>
  </a>
  <div class="c-stat c-stat--green">
    <div class="c-stat__label">Active</div>
    <div class="c-stat__value"><?= number_format($stat_active) ?></div>
    <div class="c-stat__sub">Enabled accounts</div>
    <div class="c-stat__icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div>
  </div>
</div>

<div class="c-card">
  <div class="c-card__head">
    <div>
      <div class="c-card__title">All Users</div>
      <div class="c-card__sub">
        <?= number_format($total) ?> user<?= $total !== 1 ? 's' : '' ?>
        <?= ($search || $role_f !== 'all') ? ' — filtered' : '' ?>
      </div>
    </div>
    <form method="GET" class="c-filter">
      <?php if ($role_f !== 'all'): ?>
        <input type="hidden" name="role" value="<?= htmlspecialchars($role_f) ?>">
      <?php endif; ?>
      <div class="c-search">
        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text" name="q" value="<?= htmlspecialchars($search) ?>"
               placeholder="Search name, email, student ID…">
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
          <option value=""><?= $dept_f === '' ? 'All courses' : 'All courses' ?></option>
          <?php foreach (student_program_options($dept_f) as $progCode => $progLabel): ?>
            <option value="<?= htmlspecialchars($progCode) ?>" <?= $prog_f === $progCode ? 'selected' : '' ?>>
              <?= htmlspecialchars($progLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($search || $role_f !== 'all'): ?>
        <a href="users" class="c-btn c-btn--ghost">Clear</a>
      <?php else: ?>
        <button type="submit" class="c-btn c-btn--ghost">Search</button>
      <?php endif; ?>
    </form>
  </div>

  <!-- Role filter tabs -->
  <div class="u-tabs">
    <?php
    $qs = http_build_query($filter_qs);
    $qs = $qs !== '' ? '?' . $qs . '&role=' : '?role=';
    $tabs = [
        'all'       => "All ({$stat_total})",
        'student'   => "Students ({$stat_student})",
        'organizer' => "Organizers ({$stat_organizer})",
        'admin'     => "Admins ({$stat_admin})",
    ];
    foreach ($tabs as $val => $label):
    ?>
      <a href="<?= $qs . $val ?>" class="u-tab <?= $role_f === $val ? 'u-tab--active' : '' ?>">
        <?= $label ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="table-overflow">
    <table class="c-table">
      <thead>
        <tr>
          <th class="th-num-sm">#</th>
          <th class="th-name">Name</th>
          <th class="th-email">Email</th>
          <th class="th-id">ID</th>
          <th class="th-dept">Department</th>
          <th class="th-program">Program</th>
          <th class="th-role">Role</th>
          <th class="th-regs">Regs</th>
          <th class="th-regs">Events</th>
          <th class="th-status">Status</th>
          <th class="th-joined">Joined</th>
          <th class="th-actions-lg">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($users)): ?>
          <tr><td colspan="12">
            <div class="c-empty">
              <svg width="56" height="56" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2"
                  d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
              </svg>
              <h3>No users found</h3>
              <p><?= $search ? 'Try a different search term.' : 'No accounts match these filters.' ?></p>
            </div>
          </td></tr>
        <?php else: foreach ($users as $i => $u):
          $isSelf     = ((int)$u['user_id'] === $self_id);
          $isOrg      = ($u['role'] === 'organizer');
          $isAdmin    = ($u['role'] === 'admin');
          $rowOffset  = $pg['offset'] + $i + 1;
        ?>
          <tr>
            <td class="c-td-seq"><?= $rowOffset ?></td>

            <td>
              <div class="u-user">
                <div class="av-circle"><?= avatar_img((int)$u['user_id'], 36, $u['full_name']) ?></div>
                <div class="u-user__name">
                  <?= htmlspecialchars($u['full_name']) ?>
                  <?php if ($isSelf): ?><span class="u-you">You</span><?php endif; ?>
                </div>
              </div>
            </td>

            <td class="u-user__email">
              <?= htmlspecialchars($u['email']) ?>
            </td>

            <td>
              <span class="u-user__id">
                <?= $u['student_id'] ? htmlspecialchars($u['student_id']) : '—' ?>
              </span>
            </td>

            <td>
              <span class="u-user__id">
                <?= !empty($u['department'])
                  ? htmlspecialchars(student_department_label((string)$u['department']))
                  : '—' ?>
              </span>
            </td>

            <td>
              <span class="u-user__id">
                <?= $u['role'] === 'student' && !empty($u['program'])
                  ? htmlspecialchars(student_program_label((string)$u['department'], (string)$u['program']))
                  : '—' ?>
              </span>
            </td>

            <td>
              <span class="u-role u-role--<?= $u['role'] ?>">
                <?= ucfirst($u['role']) ?>
              </span>
            </td>

            <td class="th-center">
              <?php if ($u['role'] === 'student'): ?>
                <a href="registrations?q=<?= urlencode($u['email']) ?>"
                   class="u-count <?= $u['own_reg_count'] > 0 ? 'u-count--pos' : '' ?>"
                   title="View registrations for this student">
                  <?= (int)$u['own_reg_count'] ?>
                </a>
              <?php elseif ($isOrg): ?>
                <a href="registrations?organizer_id=<?= (int)$u['user_id'] ?>"
                   class="u-count <?= $u['managed_reg_count'] > 0 ? 'u-count--pos' : '' ?>"
                   title="View <?= (int)$u['managed_reg_count'] ?> registration<?= $u['managed_reg_count'] != 1 ? 's' : '' ?> on events by <?= htmlspecialchars($u['full_name']) ?>">
                  <?= (int)$u['managed_reg_count'] ?>
                </a>
              <?php else: ?>
                <span class="u-count">—</span>
              <?php endif; ?>
            </td>

            <td class="th-center">
              <?php if ($isOrg): ?>
                <a href="events?creator_id=<?= (int)$u['user_id'] ?>"
                   class="u-count <?= $u['event_count'] > 0 ? 'u-count--pos' : '' ?>"
                   title="View all events created by <?= htmlspecialchars($u['full_name']) ?>">
                  <?= (int)$u['event_count'] ?>
                </a>
              <?php else: ?>
                <span class="u-count u-count--na">—</span>
              <?php endif; ?>
            </td>

            <td>
              <span class="u-active <?= $u['is_active'] ? 'u-active--on' : 'u-active--off' ?>">
                <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>

            <td class="td-date-mono">
              <?= date('M d, Y', strtotime($u['created_at'])) ?>
            </td>

            <td>
              <div class="c-actions">
                <!-- Role button -->
                <button type="button" class="c-btn c-btn--edit js-role-open"
                        <?= $isSelf ? 'disabled' : '' ?>
                        data-user="<?= htmlspecialchars(json_encode([
                          'id'   => (int)$u['user_id'],
                          'name' => $u['full_name'],
                          'role' => $u['role'],
                        ]), ENT_QUOTES) ?>">
                  <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                  </svg>
                  Role
                </button>

                <?php if ($u['role'] === 'student'): ?>
                  <button type="button" class="c-btn c-btn--ghost js-academic-open"
                          data-user="<?= htmlspecialchars(json_encode([
                            'id'         => (int)$u['user_id'],
                            'name'       => $u['full_name'],
                            'student_id' => $u['student_id'],
                            'department'  => (string)($u['department'] ?? ''),
                            'program'     => (string)($u['program'] ?? ''),
                            'dept_label'  => student_department_label((string)($u['department'] ?? '')),
                            'prog_label'  => student_program_label((string)($u['department'] ?? ''), (string)($u['program'] ?? '')),
                          ]), ENT_QUOTES) ?>">
                    <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 19.5V21h1.5L18 8.5l-1.5-1.5L4 19.5zM15.5 5.5l3 3"/>
                    </svg>
                    Academic
                  </button>
                <?php endif; ?>

                <!-- Toggle status -->
                <form method="POST" class="form-inline user-action-form">
                  <?= csrf_token_field() ?>
                  <input type="hidden" name="action"  value="toggle_status">
                  <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                  <button type="button"
                          class="c-btn <?= $u['is_active'] ? 'c-btn--ghost' : 'c-btn--edit' ?> js-confirm-submit"
                          <?= $isSelf ? 'disabled' : '' ?>
                          data-confirm="<?= htmlspecialchars(($u['is_active'] ? 'Deactivate' : 'Activate') . ' ' . $u['full_name'] . '?', ENT_QUOTES) ?>"
                          data-confirm-title="Change account status"
                          data-confirm-subtext="This will update the selected account immediately."
                          data-confirm-confirm-text="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>">
                    <?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>

                <!-- Delete -->
                <?php if (!$isSelf): ?>
                  <form method="POST" class="form-inline user-action-form">
                    <?= csrf_token_field() ?>
                    <input type="hidden" name="action"  value="delete">
                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                    <button type="button"
                            class="c-btn c-btn--del js-confirm-submit"
                            data-confirm="<?= htmlspecialchars('Delete ' . $u['full_name'] . ' permanently? This action cannot be undone and all access for this account will be removed.', ENT_QUOTES) ?>"
                            data-confirm-title="Delete account"
                            data-confirm-subtext="This will permanently remove the account and revoke access."
                            data-confirm-confirm-text="Delete">
                      <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                      </svg>
                      Delete
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pg['total_pages'] > 1): ?>
    <div class="c-pager">
      <span>Showing <?= $pg['from'] ?>–<?= $pg['to'] ?> of <?= number_format($pg['total']) ?></span>
      <div class="c-pager__btns">
        <?php
        $base_qs = array_filter(['q' => $search, 'role' => $role_f !== 'all' ? $role_f : null]);
        if ($dept_f !== '') { $base_qs['department'] = $dept_f; }
        if ($prog_f !== '') { $base_qs['program'] = $prog_f; }
        for ($p = 1; $p <= $pg['total_pages']; $p++): ?>
          <a href="?<?= http_build_query(array_merge($base_qs, ['page' => $p])) ?>"
             class="c-pager__btn <?= $p === $pg['current'] ? 'c-pager__btn--active' : '' ?>">
            <?= $p ?>
          </a>
        <?php endfor; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

</div></main>

<!-- Role Modal -->
<div class="c-overlay" id="roleModal">
  <div class="c-modal">
    <div class="c-modal__bar"></div>
    <div class="c-modal__head">
      <div>
        <div class="c-modal__title">Change Role</div>
        <div class="c-modal__sub">Update the access level for this account</div>
      </div>
      <button class="c-modal__close" type="button" data-modal-close="roleModal" aria-label="Close modal">
        <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M6 6l12 12M18 6L6 18"/>
        </svg>
      </button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action"  value="update_role">
      <input type="hidden" name="user_id" id="role_uid">
      <div class="c-modal__body">
        <div class="u-role-preview">
          <div class="u-avatar" id="role_avatar">?</div>
          <div>
            <div class="u-user__name" id="role_name">—</div>
            <div class="u-user__email u-user__email--mt">
              Current role: <strong id="role_current">—</strong>
            </div>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label">New Role</label>
          <select name="role" id="role_select" class="c-input">
            <option value="student">Student — can register for events</option>
            <option value="organizer">Organizer — can create and manage events</option>
            <option value="admin">Administrator — full system access</option>
          </select>
        </div>
        <div class="c-field" id="roleWarning">
          <div class="c-alert c-alert--error c-alert--no-margin">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span id="roleWarningText"></span>
          </div>
        </div>
      </div>
      <div class="c-modal__foot">
        <button type="button" class="c-btn c-btn--ghost" data-modal-close="roleModal">Cancel</button>
        <button type="submit" class="c-btn c-btn--primary">
          <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          Save Role
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Academic Modal -->
<div class="c-overlay" id="academicModal">
  <div class="c-modal">
    <div class="c-modal__bar"></div>
    <div class="c-modal__head">
      <div>
        <div class="c-modal__title">Edit Academic Info</div>
        <div class="c-modal__sub">Update the student department and course</div>
      </div>
      <button class="c-modal__close" type="button" data-modal-close="academicModal" aria-label="Close modal">
        <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M6 6l12 12M18 6L6 18"/>
        </svg>
      </button>
    </div>
    <form method="POST">
      <?= csrf_token_field() ?>
      <input type="hidden" name="action" value="update_academic">
      <input type="hidden" name="user_id" id="academic_uid">
      <div class="c-modal__body">
        <div class="u-role-preview">
          <div class="u-avatar" id="academic_avatar">?</div>
          <div>
            <div class="u-user__name" id="academic_name">—</div>
            <div class="u-user__email u-user__email--mt" id="academic_meta">—</div>
          </div>
        </div>
        <div class="c-field">
          <label class="c-label" for="academic_department">Department</label>
          <select
            name="department"
            id="academic_department"
            class="c-input js-academic-department"
            data-academic-map="<?= htmlspecialchars(student_academic_catalog_json(), ENT_QUOTES, 'UTF-8') ?>"
            required
          >
            <option value="">Select department</option>
            <?php foreach (student_department_options() as $deptCode => $deptLabel): ?>
              <option value="<?= htmlspecialchars($deptCode) ?>"><?= htmlspecialchars($deptLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="c-field">
          <label class="c-label" for="academic_program">Course</label>
          <select
            name="program"
            id="academic_program"
            class="c-input js-academic-program"
            data-placeholder="Select department first"
            data-selected=""
            required
          >
            <option value="">Select department first</option>
          </select>
        </div>
      </div>
      <div class="c-modal__foot">
        <button type="button" class="c-btn c-btn--ghost" data-modal-close="academicModal">Cancel</button>
        <button type="submit" class="c-btn c-btn--primary">
          <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          Save Academic Info
        </button>
      </div>
    </form>
  </div>
</div>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin-users.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html(); ?>
</body>
</html>
