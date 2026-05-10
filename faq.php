<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$is_logged_in = isset($_SESSION['user_id']);
$role = $_SESSION['role'] ?? '';
$dash = $role === 'admin' ? 'admin/dashboard' : ($role === 'organizer' ? 'organizer/dashboard' : 'dashboard');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>FAQ - ERMS | CTU Danao</title>
  <meta name="description" content="Frequently asked questions for the CTU Danao Event Registration and Management System.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <script src="assets/js/theme-init.js" <?= csp_nonce_attr() ?>></script>
  <link rel="stylesheet" href="assets/css/global.css">
  <link rel="stylesheet" href="assets/css/faq.css">
</head>
<body class="legal-page faq-page">

<header class="legal-topbar">
  <div class="legal-topbar-inner">
    <a href="index" class="legal-topbar-brand">
      <div class="legal-topbar-crest">CTU</div>
      <span class="legal-topbar-name">ERMS</span>
    </a>
    <nav class="legal-topbar-links">
      <a href="terms">Terms</a>
      <a href="privacy">Privacy</a>
      <a href="faq" class="active">FAQ</a>
      <?php if ($is_logged_in): ?>
        <a href="<?= $dash ?>">Dashboard</a>
      <?php else: ?>
        <a href="login">Sign In</a>
      <?php endif; ?>
      <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
    </nav>
  </div>
</header>

<div class="legal-layout">
  <aside class="legal-sidebar">
    <nav class="legal-toc-card">
      <div class="legal-toc-title">Sections</div>
      <ul class="legal-toc-list" id="tocList">
        <li><a href="#student">Student FAQs</a></li>
        <li><a href="#organizer">Organizer FAQs</a></li>
        <li><a href="#account">Account &amp; Access</a></li>
        <li><a href="#contact">Contact</a></li>
      </ul>
    </nav>
  </aside>

  <main class="legal-main">
    <div class="legal-header">
      <div class="faq-badge">
        <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9a4 4 0 118 0c0 2.5-3 3.5-3 5m0 4h.01"/></svg>
        Help Center
      </div>
      <h1 class="legal-title">Frequently Asked Questions</h1>
      <p class="legal-meta">
        <span class="legal-meta-item">Quick answers for students and organizers</span>
        <span class="legal-meta-item">CTU Danao Campus</span>
        <span class="legal-meta-item">ERMS - Event Registration &amp; Management System</span>
      </p>
    </div>

    <div class="legal-highlight legal-highlight--info">
      <p>This FAQ covers the most common questions about event browsing, registration, cancellations, audience restrictions, and organizer tools. If you still need help, contact your campus administrator or organizer.</p>
    </div>

    <section id="student" class="legal-section">
      <h2>Student FAQs</h2>
      <div class="faq-grid">
        <details class="faq-item" open>
          <summary>How do I register for an event?</summary>
          <div class="faq-answer">
            <p>Open <a href="events">Browse Events</a>, choose an active event, and click the register button. If the event matches your department or program, the system will confirm your slot right away.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>Why can&apos;t I see some events?</summary>
          <div class="faq-answer">
            <p>Some events are limited by audience scope. You may only see events open to all students, your department, or your specific program.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>Can I cancel my registration?</summary>
          <div class="faq-answer">
            <p>Yes. Go to <a href="my-registrations">My Registrations</a> and cancel the event before it starts. Canceling early helps free the slot for another student or a waitlist member.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>What do the registration statuses mean?</summary>
          <div class="faq-answer">
            <p><strong>Confirmed</strong> means your slot is reserved, <strong>Pending</strong> means the organizer has not finalized the registration, and <strong>Cancelled</strong> means the registration has been withdrawn.</p>
          </div>
        </details>
      </div>
    </section>

    <section id="organizer" class="legal-section">
      <h2>Organizer FAQs</h2>
      <div class="faq-grid">
        <details class="faq-item">
          <summary>How do I manage event registrations?</summary>
          <div class="faq-answer">
            <p>Open the Organizer Panel, go to <a href="organizer/registrations">Registrations</a>, and use the quick actions to confirm, cancel, or revert a student's status.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>How do I control who can attend my event?</summary>
          <div class="faq-answer">
            <p>When creating or editing an event, set the audience to <strong>All</strong>, <strong>Department</strong>, or <strong>Program</strong>. The audience label shown on the event card comes from that selection.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>Can I export my event data?</summary>
          <div class="faq-answer">
            <p>Yes. The export menu in the Organizer Panel lets you download event or registration data in CSV, Excel, or PDF format.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>What happens when an event is full?</summary>
          <div class="faq-answer">
            <p>Once the maximum slot count is reached, new registrations are blocked. If waitlists are enabled for that event, students may join the waitlist instead.</p>
          </div>
        </details>
      </div>
    </section>

    <section id="account" class="legal-section">
      <h2>Account &amp; Access</h2>
      <div class="faq-grid">
        <details class="faq-item">
          <summary>What if I forgot my password?</summary>
          <div class="faq-answer">
            <p>Use the <a href="forgot-password">Forgot Password</a> page to request a reset link. If your account uses a linked login provider, follow the same sign-in method you used during signup.</p>
          </div>
        </details>
        <details class="faq-item">
          <summary>Who should I contact if something looks wrong?</summary>
          <div class="faq-answer">
            <p>Contact your campus organizer or administrator. Include the event name, your student ID, and a screenshot if possible so the issue can be checked quickly.</p>
          </div>
        </details>
      </div>
    </section>

    <section id="contact" class="legal-section">
      <h2>Need More Help?</h2>
      <div class="legal-highlight legal-highlight--warning">
        <p>If you still need assistance, start from the <a href="index">landing page</a> or your <a href="dashboard">student dashboard</a> and use the available links to reach the right portal.</p>
      </div>
      <div class="faq-cta">
        <a href="index" class="btn btn-primary">Back to Home</a>
        <a href="dashboard" class="btn btn-outline">Go to Dashboard</a>
      </div>
    </section>
  </main>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>
