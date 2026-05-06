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
  <title>Privacy Policy — ERMS | CTU Danao</title>
  <meta name="description" content="Privacy Policy for the CTU Danao Event Registration and Management System.">
  <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
  <link rel="stylesheet" href="assets/css/global.css">
</head>
<body class="legal-page">

<header class="legal-topbar">
  <div class="legal-topbar-inner">
    <a href="index" class="legal-topbar-brand">
      <div class="legal-topbar-crest">CTU</div>
      <span class="legal-topbar-name">ERMS</span>
    </a>
    <nav class="legal-topbar-links">
      <a href="terms">Terms</a>
      <a href="privacy" class="active">Privacy</a>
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
      <div class="legal-toc-title">Contents</div>
      <ul class="legal-toc-list" id="tocList">
        <li><a href="#p1">1. Who We Are</a></li>
        <li><a href="#p2">2. Data We Collect</a></li>
        <li><a href="#p3">3. Why We Collect It</a></li>
        <li><a href="#p4">4. Storage &amp; Protection</a></li>
        <li><a href="#p5">5. Who Has Access</a></li>
        <li><a href="#p6">6. Data Retention</a></li>
        <li><a href="#p7">7. Your Rights</a></li>
        <li><a href="#p8">8. Cookies &amp; Sessions</a></li>
        <li><a href="#p9">9. Third-Party Services</a></li>
        <li><a href="#p10">10. Policy Changes</a></li>
        <li><a href="#p11">11. Contact</a></li>
      </ul>
    </nav>
  </aside>

  <main class="legal-main">

    <div class="legal-header">
      <div class="legal-badge legal-badge--privacy">
        <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
        Version <?= htmlspecialchars(TERMS_VERSION) ?>
      </div>
      <h1 class="legal-title">Privacy Policy</h1>
      <p class="legal-meta">
        <span class="legal-meta-item">Effective <?= htmlspecialchars(TERMS_DATE) ?></span>
        <span class="legal-meta-item">Cebu Technological University — Danao Campus</span>
        <span class="legal-meta-item">ERMS — Event Registration &amp; Management System</span>
      </p>
    </div>

    <div class="legal-highlight legal-highlight--info">
      <p>This Privacy Policy explains what personal data ERMS collects, why we collect it, how it is protected, and your rights over your own data. We are committed to handling your information responsibly and transparently.</p>
    </div>

    <div class="legal-section" id="p1">
      <h2>Who We Are</h2>
      <p>The data controller for the ERMS platform is <strong> the Administrator</strong>, located at Cebu, Philippines.</p>
      <p>ERMS is an internal academic platform operated by the Administrator for managing campus event registrations for its students, faculty, and staff.</p>
    </div>

    <div class="legal-section" id="p2">
      <h2>What Data We Collect</h2>
      <p>The table below describes every category of personal data ERMS collects:</p>
      <div class="data-table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Data</th><th>Source</th><th>Purpose</th><th>Required?</th></tr>
        </thead>
        <tbody>
          <tr><td><strong>Full name</strong></td><td>You provide on registration</td><td>Identify account, display in dashboard and reports</td><td>Yes</td></tr>
          <tr><td><strong>Student ID</strong></td><td>You provide on registration</td><td>Verify enrollment, prevent duplicate accounts</td><td>Yes</td></tr>
          <tr><td><strong>Email address</strong></td><td>You provide on registration</td><td>Account login, password reset, notifications</td><td>Yes</td></tr>
          <tr><td><strong>Password (hashed)</strong></td><td>You create on registration</td><td>Authentication. Stored as bcrypt hash — never readable.</td><td>Yes</td></tr>
          <tr><td><strong>Profile avatar</strong></td><td>You upload optionally</td><td>Display in your profile and dashboard</td><td>No</td></tr>
          <tr><td><strong>Event registrations</strong></td><td>Your actions on the platform</td><td>Track sign-ups, capacity management</td><td>Generated by use</td></tr>
          <tr><td><strong>Waitlist entries</strong></td><td>Your actions on the platform</td><td>Queue management for full events</td><td>Generated by use</td></tr>
          <tr><td><strong>Login attempts</strong></td><td>Automatically collected</td><td>Brute-force protection, account lockout</td><td>Automatic</td></tr>
          <tr><td><strong>IP address</strong></td><td>Automatically collected</td><td>Rate-limiting, security, abuse prevention</td><td>Automatic</td></tr>
          <tr><td><strong>Consent timestamp &amp; version</strong></td><td>Recorded on agreement</td><td>Audit trail of your consent</td><td>Automatic on agreement</td></tr>
          <tr><td><strong>Admin action logs</strong></td><td>Automatically recorded for staff</td><td>Audit trail, accountability, dispute resolution</td><td>Automatic for staff</td></tr>
        </tbody>
      </table>
      </div>
      <p>We do not collect any sensitive personal data such as biometric data, financial information, health data, or government ID numbers beyond your CTU Student ID.</p>
    </div>

    <div class="legal-section" id="p3">
      <h2>Why We Collect It (Legal Basis)</h2>
      <ul>
        <li><strong>Your consent</strong> — you explicitly tick the consent checkbox on registration. You may withdraw consent at any time by requesting account deletion.</li>
        <li><strong>Contractual necessity</strong> — your name, student ID, email, and password are necessary to provide you with access and manage your registrations.</li>
        <li><strong>Legitimate interests</strong> — IP addresses and login logs are collected to protect the security of the Platform and its users.</li>
        <li><strong>Legal obligation</strong> — audit logs may be required to comply with institutional policies and applicable laws.</li>
      </ul>
    </div>

    <div class="legal-section" id="p4">
      <h2>How We Store &amp; Protect Your Data</h2>
      <p>Your data is stored in a MySQL/MariaDB database on CTU Danao's web hosting. Security measures in place:</p>
      <ul>
        <li><strong>Passwords</strong> are hashed with bcrypt at cost factor 12. Never stored in plain text, never recoverable by administrators.</li>
        <li><strong>HTTPS</strong> is enforced on all pages — data is encrypted in transit.</li>
        <li><strong>CSRF protection</strong> is applied to every form submission.</li>
        <li><strong>Rate limiting &amp; account lockout</strong> protect against brute-force attacks.</li>
        <li><strong>Role-based access control</strong> — each user role can only access data appropriate to their role.</li>
        <li><strong>Security headers</strong> (CSP, X-Frame-Options, X-Content-Type-Options) are applied on every response.</li>
        <li><strong>The database directory</strong> is protected by <code>.htaccess</code> rules preventing direct browser access.</li>
      </ul>
    </div>

    <div class="legal-section" id="p5">
      <h2>Who Has Access to Your Data</h2>
      <ul>
        <li><strong>You</strong> — can view and edit your own name, email, and avatar at any time via your profile page.</li>
        <li><strong>Event organizers</strong> — can see names, student IDs, and emails of students registered for their events. They cannot see passwords or login history.</li>
        <li><strong>System administrators</strong> — have full access for system management, support, and security. All admin actions are logged.</li>
        <li><strong>Third parties</strong> — we do not sell, rent, or share your personal data with any third party for marketing or commercial purposes.</li>
      </ul>
    </div>

    <div class="legal-section" id="p6">
      <h2>Data Retention</h2>
      <ul>
        <li><strong>Account data</strong> — retained until you request deletion or your account is terminated.</li>
        <li><strong>Event registration records</strong> — retained for the academic year, then anonymised or deleted.</li>
        <li><strong>Login attempt logs</strong> — automatically purged after 30 days.</li>
        <li><strong>Password reset tokens</strong> — expire after 1 hour, purged after 7 days.</li>
        <li><strong>Audit logs</strong> — retained permanently as a legal record; linked user identity may be nullified on account deletion.</li>
        <li><strong>Profile avatar</strong> — deleted immediately when you remove it or when your account is deleted.</li>
      </ul>
    </div>

    <div class="legal-section" id="p7">
      <h2>Your Rights</h2>
      <ul>
        <li><strong>Right of access</strong> — you can request a copy of all personal data we hold about you.</li>
        <li><strong>Right to correction</strong> — update your name and email via your profile page at any time.</li>
        <li><strong>Right to deletion</strong> — request account and data deletion by contacting a system administrator.</li>
        <li><strong>Right to withdraw consent</strong> — withdraw at any time by requesting account deletion.</li>
        <li><strong>Right to data portability</strong> — request a copy of your event registration history in CSV format.</li>
        <li><strong>Right to object</strong> — object to processing based on legitimate interests by contacting us.</li>
      </ul>
      <p>To exercise any of these rights, contact <a href="https://portfolio-virid-omega-15.vercel.app/">Administrator</a>. We will respond within 5 working days.</p>
    </div>

    <div class="legal-section" id="p8">
      <h2>Cookies &amp; Session Data</h2>
      <p>ERMS uses <strong>one session cookie</strong> (<code>PHPSESSID</code>) to keep you logged in. This cookie:</p>
      <ul>
        <li>Is set only when you log in and deleted when you log out or your session expires.</li>
        <li>Does not track you across other websites.</li>
        <li>Contains no personal information — only a random session identifier.</li>
        <li>Is marked <code>HttpOnly</code> and <code>SameSite=Lax</code> to reduce security risks.</li>
      </ul>
      <p>Your theme preference (dark/light mode) is stored in <code>localStorage</code> in your browser. It never leaves your device. We do not use advertising cookies, tracking pixels, or analytics services.</p>
    </div>

    <div class="legal-section" id="p9">
      <h2>Third-Party Services</h2>
      <ul>
        <li><strong>Google Fonts</strong> — loaded by your browser from <code>fonts.googleapis.com</code>. See <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Google's Privacy Policy</a>.</li>
        <li><strong>Cloudflare Turnstile</strong> — used on login and registration forms to detect bots. Does not set cookies in non-interactive mode. See <a href="https://www.cloudflare.com/privacypolicy/" target="_blank" rel="noopener">Cloudflare's Privacy Policy</a>.</li>
        <li><strong>DiceBear Avatars API</strong> — default avatars are loaded by your browser from <code>api.dicebear.com</code>. Custom avatar picker URLs are stored in our database. See <a href="https://www.dicebear.com/legal/privacy-policy/" target="_blank" rel="noopener">DiceBear's Privacy Policy</a>.</li>
      </ul>
      <p>We do not use Google Analytics, Facebook Pixel, or any other advertising or behavioural analytics service.</p>
    </div>

    <div class="legal-section" id="p10">
      <h2>Changes to This Policy</h2>
      <p>When we update this policy we will update the version number and effective date. For material changes — changes that affect how your data is used — you will be required to review and re-agree before continuing to use the Platform.</p>
    </div>

    <div class="legal-section" id="p11">
      <h2>Contact &amp; Complaints</h2>
      <ul>
        <li><strong>Institution:</strong> Cebu Technological University — Danao Campus</li>
        <li><strong>Address:</strong> Poblacion, Danao City, Cebu, Philippines</li>
        <li><strong>Website:</strong> <a href="https://portfolio-virid-omega-15.vercel.app/">Administrator</a></li>
      </ul>
      <p>If you believe your privacy rights have been violated, you also have the right to lodge a complaint with the <strong>National Privacy Commission of the Philippines</strong> at <a href="https://www.privacy.gov.ph" target="_blank" rel="noopener">privacy.gov.ph</a>.</p>
    </div>

    <div class="legal-footer">
      <span>Privacy Policy · Version <?= htmlspecialchars(TERMS_VERSION) ?> · Effective <?= htmlspecialchars(TERMS_DATE) ?></span>
      <a href="terms">Terms &amp; Conditions</a>
      <span>CTU Danao ERMS</span>
    </div>

  </main>
</div>

<script src="assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="assets/js/legal.js" <?= csp_nonce_attr() ?>></script>
</body>
</html>


