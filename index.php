<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
require_once __DIR__ . '/backend/auth_guard.php';

// If user is not logged in and hasn't passed the landing checkpoint
// (or it expired >10 minutes ago), redirect to the checkpoint page.
if (
    !(function_exists('app_is_local_request') && app_is_local_request()) &&
    !isset($_SESSION['user_id']) &&
    (empty($_SESSION['landing_checkpoint_passed_at']) || (time() - $_SESSION['landing_checkpoint_passed_at'] > 600))
) {
    header('Location: cloudflare-check');
    exit;
}

// Check if user is already logged in
$is_logged_in = isset($_SESSION['user_id']);
$user_role    = $_SESSION['role'] ?? '';
$app_base_url = rtrim(defined('APP_BASE_URL') ? APP_BASE_URL : '', '/');
$page_url     = $app_base_url !== '' ? $app_base_url . '/' : 'index';
$page_title   = 'ERMS | CTU Danao - Event Registration & Management System';
$page_desc    = 'Discover and register for academic events, seminars, and workshops at Cebu Technological University - Danao Campus. One platform for all campus activities.';
$page_image   = $app_base_url !== '' ? $app_base_url . '/assets/img/android-chrome-512x512.png' : 'assets/img/android-chrome-512x512.png';

// Safely fetch events - works regardless of event_categories structure
$featured = [];
try {
    $featured = $pdo->query(
      "SELECT e.event_id, e.title, e.description, e.date_time, e.venue,
              e.max_slots, e.category_id,
              COALESCE(reg.enrolled, 0) AS enrolled,
              ec.category_name
       FROM events e
       LEFT JOIN event_categories ec ON ec.category_id = e.category_id
       LEFT JOIN (
           SELECT event_id, COUNT(*) AS enrolled
           FROM registrations
           WHERE status != 'cancelled'
           GROUP BY event_id
       ) reg ON reg.event_id = e.event_id
       WHERE e.status = 'active' AND e.date_time >= NOW()
       ORDER BY e.date_time ASC
       LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $featured = []; }

// Stats for counter section - wrapped in try/catch so a DB hiccup won't crash the page
$stat_students = 0;
$stat_events   = 0;
$stat_regs     = 0;
$stat_cats     = 0;
try {
    $stats = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE role='student') AS students,
            (SELECT COUNT(*) FROM events) AS events,
            (SELECT COUNT(*) FROM registrations WHERE status='confirmed') AS regs,
            (SELECT COUNT(*) FROM event_categories) AS cats"
    )->fetch(PDO::FETCH_ASSOC);
    $stat_students = (int)($stats['students'] ?? 0);
    $stat_events   = (int)($stats['events'] ?? 0);
    $stat_regs     = (int)($stats['regs'] ?? 0);
    $stat_cats     = (int)($stats['cats'] ?? 0);
} catch (PDOException $e) { /* non-fatal - counters show 0 */ }
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($page_title) ?></title>
  <meta name="description" content="<?= htmlspecialchars($page_desc) ?>">
  <meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1">
  <meta name="author" content="CTU Danao">
  <meta name="application-name" content="ERMS">
  <meta name="theme-color" content="#1b5e20">
  <link rel="canonical" href="<?= htmlspecialchars($page_url) ?>">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="en_PH">
  <meta property="og:site_name" content="<?= htmlspecialchars($page_title) ?>">
  <meta property="og:title" content="<?= htmlspecialchars($page_title) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($page_desc) ?>">
  <meta property="og:url" content="<?= htmlspecialchars($page_url) ?>">
  <meta property="og:image" content="<?= htmlspecialchars($page_image) ?>">
  <meta property="og:image:width" content="512">
  <meta property="og:image:height" content="512">
  <meta name="twitter:card" content="summary">
  <meta name="twitter:title" content="<?= htmlspecialchars($page_title) ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($page_desc) ?>">

  <!-- Favicons -->
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16x16.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="manifest" href="assets/img/site.webmanifest">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="dns-prefetch" href="//fonts.googleapis.com">
  <link rel="dns-prefetch" href="//fonts.gstatic.com">

  <script src="assets/js/theme-init.js" <?= csp_nonce_attr() ?>></script>
  <link rel="stylesheet" href="assets/css/global.css">
  <link rel="stylesheet" href="assets/css/home.css">
</head>
<body class="home-page"
  data-page-title="<?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?>"
  data-page-desc="<?= htmlspecialchars($page_desc, ENT_QUOTES, 'UTF-8') ?>"
  data-page-url="<?= htmlspecialchars($page_url, ENT_QUOTES, 'UTF-8') ?>"
  data-page-image="<?= htmlspecialchars($page_image, ENT_QUOTES, 'UTF-8') ?>"
  data-org-name="CTU Danao ERMS">



<nav class="nav" id="navbar">
  <a href="index" class="nav-brand">
    <div class="nav-crest">CTU</div>
    <div>
      <div class="nav-name">ERMS &mdash; <span>Event Management</span></div>
      <div class="nav-tagline">Cebu Technological University - Danao Campus</div>
    </div>
  </a>

  <!-- Desktop nav links (hidden on mobile via CSS) -->
  <ul class="nav-links">
    <li><a href="#events">Events</a></li>
    <li><a href="#how-it-works">How It Works</a></li>
    <li><a href="faq">FAQ</a></li>
    <?php if ($is_logged_in): ?>
      <?php if ($user_role === 'admin'): ?>
        <li><a href="admin/dashboard">Admin Panel</a></li>
      <?php elseif ($user_role === 'organizer'): ?>
        <li><a href="organizer/dashboard">Organizer Panel</a></li>
      <?php else: ?>
        <li><a href="dashboard">My Dashboard</a></li>
      <?php endif; ?>
    <?php endif; ?>
  </ul>

  <!-- Desktop actions (hidden on mobile via CSS) -->
  <div class="nav-actions">
    <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
    <?php if ($is_logged_in): ?>
      <?php
        if ($user_role === 'admin') $dash = 'admin/dashboard.php';
        elseif ($user_role === 'organizer') $dash = 'organizer/dashboard';
        else $dash = 'dashboard';
      ?>
      <a href="<?= $dash ?>" class="btn btn-outline">Go to Dashboard</a>
      <a href="backend/logout" class="btn btn-primary">Sign Out</a>
    <?php else: ?>
      <a href="login" class="btn btn-outline">Sign In</a>
      <a href="register" class="btn btn-gold">Register Now</a>
    <?php endif; ?>
  </div>

  <!-- Mobile right: theme toggle + hamburger (visible on mobile via CSS) -->
  <div class="nav-mobile-right">
    <button class="theme-toggle-btn" id="themeToggleMobile" aria-label="Toggle theme"></button>
    <button class="nav-hamburger" id="navHamburger" aria-label="Open menu" aria-expanded="false" aria-controls="navDrawer">
      <span></span>
      <span></span>
      <span></span>
    </button>
  </div>
</nav>

<!-- Mobile drawer (slides in from right on small screens) -->
<div class="nav-drawer" id="navDrawer" role="dialog" aria-label="Navigation menu">
  <div class="nav-drawer-inner">
    <div class="nav-drawer-brand">
      <div class="nav-crest">CTU</div>
      <div>
        <div class="nav-name">ERMS</div>
        <div class="nav-tagline">CTU Danao</div>
      </div>
    </div>
    <ul class="nav-drawer-links">
      <li><a href="#events" class="nav-drawer-link">Events</a></li>
      <li><a href="#how-it-works" class="nav-drawer-link">How It Works</a></li>
      <li><a href="faq" class="nav-drawer-link">FAQ</a></li>
      <?php if ($is_logged_in): ?>
        <?php if ($user_role === 'admin'): ?>
          <li><a href="admin/dashboard" class="nav-drawer-link">Admin Panel</a></li>
        <?php elseif ($user_role === 'organizer'): ?>
          <li><a href="organizer/dashboard" class="nav-drawer-link">Organizer Panel</a></li>
        <?php else: ?>
          <li><a href="dashboard" class="nav-drawer-link">My Dashboard</a></li>
          <li><a href="events" class="nav-drawer-link">Browse Events</a></li>
          <li><a href="my-registrations" class="nav-drawer-link">My Registrations</a></li>
          <li><a href="profile" class="nav-drawer-link">My Profile</a></li>
        <?php endif; ?>
      <?php endif; ?>
    </ul>
    <div class="nav-drawer-actions">
      <?php if ($is_logged_in): ?>
        <?php
        if ($user_role === 'admin') $dash = 'admin/dashboard.php';
        elseif ($user_role === 'organizer') $dash = 'organizer/dashboard';
        else $dash = 'dashboard';
      ?>
      <a href="<?= $dash ?>" class="btn btn-outline btn-block">Go to Dashboard</a>
      <a href="backend/logout" class="btn btn-primary btn-block">Sign Out</a>
    <?php else: ?>
      <a href="login" class="btn btn-outline btn-block">Sign In</a>
      <a href="register" class="btn btn-gold btn-block">Register Now</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Mobile overlay backdrop -->
<div class="nav-overlay" id="navOverlay"></div>

<!-- ══ HERO ═══════════════════════════════════════════════════ -->
<section class="hero">
  <!-- CTU seal watermark -->
  <div class="hero-seal">
    <div class="hero-seal-text">CTU</div>
  </div>

  <div class="hero-content">
    <div class="hero-eyebrow">Cebu Technological University - Danao</div>

    <h1 class="hero-title">
      Your Campus Events,
      <em>One Platform.</em>
      <span class="line-accent">Register. Attend. Grow.</span>
    </h1>

    <div class="hero-title-underline"></div>

    <p class="hero-desc">
      Discover upcoming academic events, seminars, and workshops across all
      CTU departments. Register in seconds and manage your campus journey
      from a single dashboard.
    </p>

    <div class="hero-actions">
      <?php if ($is_logged_in): ?>
        <?php
        $hero_dash = $user_role === 'admin' ? 'admin/dashboard' 
                   : (($user_role === 'organizer') ? 'organizer/dashboard' : 'dashboard');
      ?>
        <a href="<?= $hero_dash ?>" class="btn btn-gold btn-lg">Go to Dashboard</a>
        <a href="#events" class="btn btn-outline btn-lg">Browse Events</a>
      <?php else: ?>
        <a href="register" class="btn btn-gold btn-lg">Create Student Account</a>
        <a href="#events" class="btn btn-outline btn-lg">Browse Events</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="hero-scroll">
    <div class="scroll-line"></div>
    Scroll
  </div>
</section>

<!-- ══ STATS BAND ═════════════════════════════════════════════ -->
<div class="stats-band">
  <div class="stats-inner">
    <div class="stat-item reveal">
      <div class="stat-label-text">Students Enrolled</div>
      <div class="stat-num" data-target="<?= $stat_students ?>"><span class="accent">
        <?= number_format($stat_students) ?></span>
      </div>
      <div class="stat-subtext">Active student accounts</div>
    </div>
    <div class="stat-item reveal">
      <div class="stat-label-text">Events Hosted</div>
      <div class="stat-num" data-target="<?= $stat_events ?>"><span class="accent">
        <?= number_format($stat_events) ?></span>
      </div>
      <div class="stat-subtext">Recorded event listings</div>
    </div>
    <div class="stat-item reveal">
      <div class="stat-label-text">Registrations Made</div>
      <div class="stat-num" data-target="<?= $stat_regs ?>"><span class="accent">
        <?= number_format($stat_regs) ?></span>
      </div>
      <div class="stat-subtext">Successful event sign-ups</div>
    </div>
    <div class="stat-item reveal">
      <div class="stat-label-text">Event Categories</div>
      <div class="stat-num" data-target="<?= $stat_cats ?>"><span class="accent">
        <?= number_format($stat_cats) ?></span>
      </div>
      <div class="stat-subtext">Grouping labels for events</div>
    </div>
  </div>
</div>

<!-- ══ FEATURED EVENTS ════════════════════════════════════════ -->
<section class="events-section" id="events">
  <div class="section-inner">
    <div class="events-header reveal">
      <div>
        <span class="section-label">Upcoming Events</span>
        <h2 class="section-title">Events Happening <em>Soon</em></h2>
        <p class="section-desc">Browse and register for the latest academic and campus events at CTU.</p>
      </div>
      <?php if ($is_logged_in): ?>
        <a href="events" class="btn btn-outline">View All Events</a>
      <?php else: ?>
        <a href="register" class="btn btn-outline">Sign up to See All →</a>
      <?php endif; ?>
    </div>

    <div class="events-grid">
      <?php if (!empty($featured)): ?>
        <?php foreach ($featured as $ev):
          $slots_left = $ev['max_slots'] - $ev['enrolled'];
          $is_full    = $slots_left <= 0;
        ?>
          <div class="event-card available reveal">
            <div class="event-card-body">
              <div class="event-meta event-meta-row">
                <span class="event-category"><?= htmlspecialchars($ev['category_name'] ?? 'General') ?></span>
                <span class="event-slots <?= $is_full ? 'full' : '' ?>">
                  <?= $is_full ? 'Full' : $slots_left . ' slots left' ?>
                </span>
              </div>
              <div class="event-title-card"><?= htmlspecialchars($ev['title']) ?></div>
              <?php if ($ev['description']): ?>
                <div class="event-desc-card"><?= htmlspecialchars($ev['description']) ?></div>
              <?php endif; ?>
            </div>
            <div class="event-card-footer">
              <div class="event-date-loc">
                <div class="event-date">
                  <?= date('M d, Y · g:i A', strtotime($ev['date_time'])) ?>
                </div>
                <div class="event-venue">
                  <?= htmlspecialchars($ev['venue']) ?>
                </div>
              </div>
              <?php if ($is_logged_in): ?>
                <a href="events?id=<?= $ev['event_id'] ?>"
                   class="event-register-btn <?= $is_full ? 'disabled' : '' ?>">
                  <?= $is_full ? 'Full' : 'Register →' ?>
                </a>
              <?php else: ?>
                <a href="login" class="event-register-btn">Sign In →</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="no-events">
          <div class="no-events-icon">CTU</div>
          <p>No upcoming events at the moment.</p>
          <span>Check back soon or contact your administrator.</span>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ══ HOW IT WORKS ═══════════════════════════════════════════ -->
<section class="how-section" id="how-it-works">
  <div class="section-inner">
    <div class="how-inner">
      <div>
        <span class="section-label reveal">How It Works</span>
        <h2 class="section-title reveal">Four Steps to <em>Get Started</em></h2>
        <p class="section-desc reveal">From sign-up to event day — the entire process takes under two minutes.</p>

        <div class="steps-list">
          <div class="step reveal">
            <div class="step-num">01</div>
            <div class="step-body">
              <div class="step-title">Create Your Account</div>
              <div class="step-desc">Register with your CTU Student ID and institutional email. Verification is instant.</div>
            </div>
          </div>
          <div class="step reveal">
            <div class="step-num">02</div>
            <div class="step-body">
              <div class="step-title">Browse Events</div>
              <div class="step-desc">Explore upcoming seminars, workshops, and campus activities across all CTU departments.</div>
            </div>
          </div>
          <div class="step reveal">
            <div class="step-num">03</div>
            <div class="step-body">
              <div class="step-title">Register in One Click</div>
              <div class="step-desc">Select your event and confirm your slot. Your dashboard tracks everything automatically.</div>
            </div>
          </div>
          <div class="step reveal">
            <div class="step-num">04</div>
            <div class="step-body">
              <div class="step-title">Attend &amp; Engage</div>
              <div class="step-desc">Show up, participate, and build your academic portfolio event by event.</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Decorative mock UI card -->
      <div class="how-visual reveal">
        <div class="how-card how-card-main">
          <div class="hc-title">
            <div class="hc-title-dot"></div>
            My Registered Events
          </div>
          <div class="hc-row">
            <span class="label">Annual Science Fair</span>
            <span class="hc-badge confirmed">Confirmed</span>
          </div>
          <div class="hc-row">
            <span class="label">Tech Leadership Summit</span>
            <span class="hc-badge confirmed">Confirmed</span>
          </div>
          <div class="hc-row">
            <span class="label">Research Symposium</span>
            <span class="hc-badge pending">Pending</span>
          </div>
          <div class="hc-row">
            <span class="label">Campus Cultural Night</span>
            <span class="hc-badge confirmed">Confirmed</span>
          </div>
        </div>

        <div class="how-card how-card-float">
          <div class="hc-title-sm">Quick Stats</div>
          <div class="hc-row">
            <span class="label">Events Joined</span>
            <span class="val">4</span>
          </div>
          <div class="hc-row">
            <span class="label">This Semester</span>
            <span class="val hc-val-gold">3 Active</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ══ CTA ════════════════════════════════════════════════════ -->
<?php if (!$is_logged_in): ?>
<section class="cta-section">
  <div class="cta-inner">
    <span class="section-label reveal">Ready to Join?</span>
    <h2 class="cta-title reveal">
      Don't Miss Your Next<br>
      <em>Campus Opportunity</em>
    </h2>
    <p class="cta-desc reveal">
      Join CTU students already using ERMS to stay connected with
      academic events that shape careers and build communities.
    </p>
    <div class="hero-actions-center reveal">
      <a href="register" class="btn btn-gold btn-lg">Create Student Account</a>
      <a href="login" class="btn btn-outline btn-lg">Sign In</a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ══ FOOTER ═════════════════════════════════════════════════ -->
<footer>
  <div class="footer-brand">
    <div class="footer-crest">CTU</div>
    <div>
      <div class="footer-name">Event Registration &amp; Management System</div>
      <div class="footer-tagline">Cebu Technological University — Danao Campus</div>
    </div>
  </div>
  <div class="footer-copy">
    &copy; <?= date('Y') ?> CTU ERMS. All rights reserved.
  </div>
  <ul class="footer-links">
    <li><a href="#events">Events</a></li>
    <li><a href="#how-it-works">How It Works</a></li>
    <li><a href="login">Sign In</a></li>
    <li><a href="register">Register</a></li>
    <li><a href="terms">Terms &amp; Conditions</a></li>
    <li><a href="privacy">Privacy Policy</a></li>
  </ul>
</footer>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/home.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
