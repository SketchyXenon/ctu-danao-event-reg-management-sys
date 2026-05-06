<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/organizer_helpers.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/paginate.php';
organizer_only();

$organizer = current_user();
$org_id    = $organizer['id'];
$msg = ''; $msg_type = '';

/* ── POST ────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $msg = 'Categories are read-only for organizers.';
    $msg_type = 'info';
}

/* ── Query ────────────────────────────────────────────────── */
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$rows   = []; $total = 0;
$pg = paginate(0, 15, 1);

try {
    // Note: description column search skipped for DB compatibility
    $where  = $search ? 'WHERE ec.category_name LIKE ?' : '';
    $params = $search ? ["%$search%"] : [];

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM event_categories ec $where");
    $cnt->execute($params); $total = (int)$cnt->fetchColumn();
    $pg = paginate($total, 15, $page);

    $q = $pdo->prepare(
        "SELECT ec.category_id, ec.category_name,
                IFNULL(ec.description, '') AS description,
                COUNT(e.event_id) AS event_count,
                SUM(e.status='active') AS active_count
         FROM event_categories ec
         LEFT JOIN events e ON e.category_id=ec.category_id
         $where GROUP BY ec.category_id ORDER BY ec.category_name
         LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
    );
    $q->execute($params);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Organizer categories GET: '.$e->getMessage());
    if (!$msg) { $msg = 'A database error occurred. Please try again.'; $msg_type = 'error'; }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Categories | ERMS Organizer</title>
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
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Event Categories</div>
    <div class="topbar-subtitle">Organise your events by category</div>
  </div>
  <div class="topbar-spacer"></div>
  <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
</header>

<main class="main">
  <div class="org-page">

    <?php if ($msg): ?>
      <div class="org-alert org-alert--<?= $msg_type ?>"><?= $msg ?></div>
    <?php endif; ?>

    <div class="org-card">
      <div class="org-card-header">
        <div>
          <div class="org-card-title">All Categories</div>
          <div class="org-card-sub"><?= number_format($total) ?> categor<?= $total !== 1 ? 'ies' : 'y' ?><?= $search ? ' — filtered' : '' ?></div>
        </div>
        <form method="GET" class="org-header-filter">
          <div class="org-search">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search categories…">
          </div>
          <?php if ($search): ?>
            <a href="categories" class="org-btn org-btn--ghost org-btn--sm">Clear</a>
          <?php else: ?>
            <button type="submit" class="org-btn org-btn--ghost org-btn--sm">Search</button>
          <?php endif; ?>
        </form>
      </div>

      <div class="org-table-wrap">
        <table class="org-table">
          <thead>
            <tr>
              <th>Category Name</th>
              <th>Description</th>
              <th class="th-actions-sm th-center">Events</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)): ?>
              <tr><td colspan="3">
                <div class="org-empty">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                  <div class="org-empty-title"><?= $search ? 'No categories match your search' : 'No categories yet' ?></div>
                  <div class="org-empty-desc"><?= $search ? 'Try a different search term.' : 'Categories are managed by admins and shown here for reference.' ?></div>
                </div>
              </td></tr>
            <?php else: foreach ($rows as $row):
              $cnt  = (int)$row['event_count'];
              $act  = (int)($row['active_count'] ?? 0);
            ?>
              <tr>
                <td>
                  <div class="org-event-title"><?= htmlspecialchars($row['category_name']) ?></div>
                </td>
                <td class="org-cell-sm">
                  <?= $row['description']
                    ? htmlspecialchars($row['description'])
                    : '<span class="org-muted">—</span>' ?>
                </td>
                <td class="th-center">
                  <?php if ($cnt > 0): ?>
                    <a href="events?category_id=<?= $row['category_id'] ?>"
                       class="org-cat-count"
                       title="View <?= $cnt ?> event<?= $cnt!==1?'s':'' ?> in this category">
                      <?= $cnt ?> event<?= $cnt !== 1 ? 's' : '' ?>
                      <?php if ($act > 0): ?>
                        <span class="org-cat-active">(<?= $act ?> active)</span>
                      <?php endif; ?>
                    </a>
                  <?php else: ?>
                    <span class="org-cat-count org-cat-count--zero">0 events</span>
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
            <?php $base = array_filter(['q' => $search]);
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

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<?= org_sidebar_js() ?>
<?php echo session_timeout_warning_html(); ?>
</body>
</html>
