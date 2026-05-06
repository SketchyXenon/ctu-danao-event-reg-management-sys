<?php
/* Shared sidebar — included by all admin pages.
   Requires $admin = current_user() to already be set. */
require_once __DIR__ . '/../../backend/avatar_helper.php';
$cur = basename($_SERVER['PHP_SELF']);

function _nav(string $file, string $label, string $d, string $badge = ''): void {
  global $cur;
  // Support query-string nav items: compare just the filename part
  $file_base = strtok($file, '?');
  $active    = ($cur === $file_base) ? ' active' : '';
  $badgeHtml = $badge ? "<span class=\"badge\">{$badge}</span>" : '';
  echo "<a href=\"{$file}\" class=\"nav-item{$active}\">
    <svg class=\"nav-icon\" fill=\"none\" stroke=\"currentColor\" viewBox=\"0 0 24 24\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"{$d}\"/></svg>
    {$label}{$badgeHtml}</a>\n";
}
?>
<aside class="sidebar" id="sidebar">

  <!-- ── Brand / Clock ──────────────────────────────────── -->
  <div class="adm-brand">
    <div class="sb-brand-top">
      <div class="brand-crest">CTU</div>
      <div class="sb-brand-text">
        <h1>ERMS Admin</h1>
        <p>Control Panel</p>
      </div>
    </div>
    <div class="sb-clock">
      <div class="sb-clock__time" id="sbTime">--:--:--</div>
      <div class="sb-clock__date" id="sbDate">--- --, ----</div>
    </div>
  </div>

  <!-- ── Navigation ─────────────────────────────────────── -->
  <nav class="sidebar-nav">
    <div class="nav-section-label">Overview</div>
    <?php _nav('dashboard', 'Dashboard',
      'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'
    ); ?>

    <div class="nav-section-label">Management</div>
    <?php _nav('events', 'Events',
      'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'
    ); ?>
    <?php _nav('registrations', 'Registrations',
      'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'
    ); ?>
    <?php _nav('categories', 'Categories',
      'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z'
    ); ?>

    <div class="nav-section-label">Users</div>
    <?php _nav('users?role=student', 'Students',
      'M5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82zM12 3L1 9l11 6 9-4.91V17h2V9L12 3z'
    ); ?>
    <?php _nav('users?role=organizer', 'Organizers',
      'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'
    ); ?>
    <?php _nav('invite', 'Invite Organizer',
      'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'
    ); ?>
    <?php _nav('users?role=admin', 'Admins',
      'M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z'
    ); ?>
  </nav>

  <!-- ── Footer / User ──────────────────────────────────── -->
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="av-circle"><?= avatar_img((int)$admin['id'], 36, $admin['full_name']) ?></div>
      <div class="user-info">
        <div class="name"><?= htmlspecialchars($admin['full_name']) ?></div>
        <div class="role">Administrator</div>
      </div>
    </div>
    <a href="../backend/logout" class="logout-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
          d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
      </svg>
      Sign Out
    </a>
  </div>

</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>
