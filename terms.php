<?php
require_once __DIR__ . '/backend/db_connect.php';
require_once __DIR__ . '/backend/security_headers.php';
require_once __DIR__ . '/backend/consent_helper.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$is_logged_in = isset($_SESSION['user_id']);
$role  = $_SESSION['role'] ?? '';
$dash  = $role === 'admin' ? 'admin/dashboard' : ($role === 'organizer' ? 'organizer/dashboard' : 'dashboard');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Terms &amp; Conditions — ERMS | CTU Danao</title>
  <meta name="description" content="Terms and Conditions for the CTU Danao Event Registration and Management System.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="legal-page">

<!-- ── Top navbar ─────────────────────────────────────────── -->
<header class="legal-topbar">
  <div class="legal-topbar-inner">
    <a href="index" class="legal-topbar-brand">
      <div class="legal-topbar-crest">CTU</div>
      <span class="legal-topbar-name">ERMS</span>
    </a>
    <nav class="legal-topbar-links">
      <a href="terms" class="active">Terms</a>
      <a href="privacy">Privacy</a>
      <?php if ($is_logged_in): ?>
        <a href="<?= $dash ?>">Dashboard</a>
      <?php else: ?>
        <a href="login">Sign In</a>
      <?php endif; ?>
      <button class="theme-toggle-btn" id="themeToggle" aria-label="Toggle theme"></button>
    </nav>
  </div>
</header>

<!-- ── Two-column layout ───────────────────────────────────── -->
<div class="legal-layout">

  <!-- Sidebar TOC -->
  <aside class="legal-sidebar">
    <nav class="legal-toc-card">
      <div class="legal-toc-title">Contents</div>
      <ul class="legal-toc-list" id="tocList">
        <li><a href="#s1">1. Acceptance of Terms</a></li>
        <li><a href="#s2">2. Who May Use ERMS</a></li>
        <li><a href="#s3">3. Account Registration</a></li>
        <li><a href="#s4">4. Event Registration Rules</a></li>
        <li><a href="#s5">5. Cancellation Policy</a></li>
        <li><a href="#s6">6. Acceptable Use</a></li>
        <li><a href="#s7">7. Intellectual Property</a></li>
        <li><a href="#s8">8. Limitation of Liability</a></li>
        <li><a href="#s9">9. Account Termination</a></li>
        <li><a href="#s10">10. Changes to Terms</a></li>
        <li><a href="#s11">11. Contact</a></li>
      </ul>
    </nav>
  </aside>

  <!-- Main content -->
  <main class="legal-main">

    <div class="legal-header">
      <div class="legal-badge legal-badge--terms">
        <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Version <?= htmlspecialchars(TERMS_VERSION) ?>
      </div>
      <h1 class="legal-title">Terms &amp; Conditions</h1>
      <p class="legal-meta">
        <span class="legal-meta-item">Effective <?= htmlspecialchars(TERMS_DATE) ?></span>
        <span class="legal-meta-item">Cebu Technological University - Danao Campus</span>
        <span class="legal-meta-item">ERMS — Event Registration &amp; Management System</span>
      </p>
    </div>

    <div class="legal-highlight legal-highlight--warn">
      <p><strong>Please read carefully.</strong> By creating an account or using ERMS, you confirm that you have read, understood, and agree to be bound by these Terms and our <a href="privacy"><strong>Privacy Policy</strong></a>.</p>
    </div>

    <div class="legal-section" id="s1">
      <h2>Acceptance of Terms</h2>
      <p>These Terms &amp; Conditions ("Terms") govern your access to and use of the ERMS platform ("Platform") operated by Administrator ("Student from CTU Danao") ("we", "us", or "our").</p>
      <p>By registering for an account, ticking the consent checkbox on the registration form, or continuing to use the Platform after an update to these Terms, you agree to be bound by them. If you do not agree, do not register or use the Platform.</p>
    </div>

    <div class="legal-section" id="s2">
      <h2>Who May Use ERMS</h2>
      <p>ERMS is intended solely for:</p>
      <ul>
        <li><strong>Currently enrolled students</strong> of CTU - Danao Campus with a valid 7-digit Student ID.</li>
        <li><strong>CTU Danao faculty and staff</strong> invited by a system administrator to create an organizer account.</li>
        <li><strong>System administrators</strong> designated by CTU Danao.</li>
      </ul>
      <p>By registering, you confirm you are a currently enrolled student or invited faculty/staff member. Providing false information - including a Student ID that does not belong to you — is a violation of these Terms and may result in immediate account termination.</p>
    </div>

    <div class="legal-section" id="s3">
      <h2>Account Registration &amp; Security</h2>
      <p>When you register, you agree to:</p>
      <ul>
        <li>Provide accurate, current, and complete information.</li>
        <li>Keep your password confidential and not share it with anyone.</li>
        <li>Notify us immediately of any suspected unauthorised access.</li>
        <li>Accept responsibility for all activity that occurs under your account.</li>
      </ul>
      <p>You may only register one account. Creating multiple accounts or registering on behalf of another person is prohibited.</p>
      <p><strong>Password security:</strong> Passwords are stored using bcrypt with a work factor of 12. We never store your password in plain text. You are responsible for choosing a strong, unique password.</p>
    </div>

    <div class="legal-section" id="s4">
      <h2>Event Registration Rules</h2>
      <p>When registering for a campus event, you agree to:</p>
      <ul>
        <li>Register only for events you genuinely intend to attend.</li>
        <li>Register only once per event — the system enforces this at the database level.</li>
        <li>Not register on behalf of another student or allow others to use your account.</li>
        <li>Comply with any additional rules set by the event organizer.</li>
      </ul>
      <p>Confirming your slot reserves a place and prevents other students from registering for that spot. <strong>If you cannot attend, cancel your registration promptly</strong> so the slot can be given to another student or to the next person on the waitlist.</p>
    </div>

    <div class="legal-section" id="s5">
      <h2>Cancellation Policy</h2>
      <p>You may cancel your registration for any upcoming event at any time before its scheduled start. Cancellations for past events are not permitted.</p>
      <p>When you cancel:</p>
      <ul>
        <li>Your slot is immediately freed for other students.</li>
        <li>If a waitlist exists, the first person in the queue is automatically promoted and notified.</li>
        <li>You may re-register for the same event if slots remain available.</li>
      </ul>
      <p>There is no penalty for cancellation. However, repeated registrations followed by no-shows may result in an account review by a system administrator.</p>
    </div>

    <div class="legal-section" id="s6">
      <h2>Acceptable Use</h2>
      <p>You agree not to use the Platform to:</p>
      <ul>
        <li>Violate any applicable law, regulation, or CTU Danao policy.</li>
        <li>Attempt to gain unauthorised access to other accounts, systems, or data.</li>
        <li>Submit false, misleading, or fraudulent information.</li>
        <li>Interfere with or disrupt the integrity or performance of the Platform.</li>
        <li>Engage in automated, scripted, or bot-based interaction without prior written permission.</li>
        <li>Reverse-engineer or attempt to extract the source code of the Platform.</li>
      </ul>
      <p>Violations may result in immediate suspension, and account termination or deletion.</p>
    </div>

    <div class="legal-section" id="s7">
      <h2>Intellectual Property</h2>
      <p>The ERMS platform — including its design, code, content, logos, and branding — is the property of Administrator. All rights are reserved.</p>
      <p>Content you submit (such as profile information) remains yours. By submitting it, you grant CTU Danao a limited licence to store and display it solely for operating the Platform.</p>
    </div>

    <div class="legal-section" id="s8">
      <h2>Limitation of Liability</h2>
      <p>The Platform is provided on an "as-is" and "as-available" basis. CTU Danao does not warrant that the Platform will be uninterrupted, error-free, or free from harmful components.</p>
      <p>To the maximum extent permitted by applicable law, CTU Danao shall not be liable for any indirect, incidental, special, or consequential damages arising from your use of — or inability to use — the Platform.</p>
    </div>

    <div class="legal-section" id="s9">
      <h2>Account Termination</h2>
      <p>Administrator may suspend or terminate your account if you violate these Terms, your enrollment ends, or we are required to do so by law. You may request deletion of your account at any time by contacting a system administrator.</p>
    </div>

    <div class="legal-section" id="s10">
      <h2>Changes to These Terms</h2>
      <p>When we update these Terms, we will increment the version number and update the effective date. <strong>You will be required to review and re-agree before you can continue using the Platform.</strong> If you do not agree to the updated Terms, you must stop using the Platform and request account deletion.</p>
    </div>

    <div class="legal-section" id="s11">
      <h2>Contact</h2>
      <p>For questions about these Terms or to request account deletion:</p>
      <ul>
        <li><strong>Institution:</strong> Cebu Technological University - Danao Campus</li>
        <li><strong>Address:</strong> Sabang, Danao City, Cebu, Philippines</li>
        <li><strong>Website:</strong> <a href="https://portfolio-virid-omega-15.vercel.app/">Administrator</a></li>
      </ul>
      <p>We aim to respond to all requests within 5 working days.</p>
    </div>

    <div class="legal-footer">
      <span>Terms &amp; Conditions · Version <?= htmlspecialchars(TERMS_VERSION) ?> · Effective <?= htmlspecialchars(TERMS_DATE) ?></span>
      <a href="privacy">Privacy Policy</a>
      <span>CTU Danao ERMS</span>
    </div>

  </main>
</div><!-- /legal-layout -->

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/legal.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>


