<?php
/* Organizer sidebar — included by all organizer pages.
   Requires $organizer = current_user() to already be set. */
require_once __DIR__ . '/../../backend/avatar_helper.php';
$cur = basename($_SERVER['PHP_SELF']);

function _org_nav(string $file, string $label, string $icon_path): void {
    global $cur;
    $active = ($cur === $file) ? ' active' : '';
    echo "<a href=\"{$file}\" class=\"org-nav-item{$active}\">
    <svg class=\"org-nav-icon\" fill=\"none\" stroke=\"currentColor\" viewBox=\"0 0 24 24\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"{$icon_path}\"/></svg>
    {$label}</a>\n";
}
?>
<aside class="sidebar" id="sidebar">

  <!-- Brand / Clock -->
  <div class="org-brand">
    <div class="org-brand-top">
      <div class="brand-crest">CTU</div>
      <div class="org-brand-text">
        <h1>ERMS Organizer</h1>
        <p>Event Portal</p>
      </div>
    </div>
    <div class="sb-clock">
      <div class="sb-clock__time" id="sbTime">--:--:--</div>
      <div class="sb-clock__date" id="sbDate">--- --, ----</div>
    </div>
  </div>

  <!-- Navigation -->
  <nav class="org-nav">
    <div class="org-nav-label">Overview</div>
    <?php _org_nav('dashboard', 'Dashboard',
      'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'
    ); ?>

    <div class="org-nav-label">My Events</div>
    <?php _org_nav('events', 'Manage Events',
      'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'
    ); ?>
    <?php _org_nav('registrations', 'Registrations',
      'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'
    ); ?>
    <?php _org_nav('categories', 'Categories',
      'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'
    ); ?>
    <?php _org_nav('export', 'Export Data',
      'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4'
    ); ?>

    <div class="org-nav-label">Account</div>
    <?php _org_nav('profile', 'My Profile',
      'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'
    ); ?>
  </nav>

  <!-- Footer -->
  <div class="org-sidebar-footer">
    <div class="org-user-card">
      <div class="av-circle"><?= avatar_img((int)$organizer['id'], 36, $organizer['full_name']) ?></div>
      <div class="org-user-info">
        <div class="name"><?= htmlspecialchars($organizer['full_name']) ?></div>
        <div class="role">Organizer</div>
      </div>
    </div>
    <a href="../backend/logout" class="logout-btn">
      <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
      </svg>
      Sign Out
    </a>
  </div>

</aside>

<div class="org-sidebar-overlay" id="orgSidebarOverlay"></div>
