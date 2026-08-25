<?php
require_once __DIR__ . '/../backend/auth_guard.php';
require_once __DIR__ . '/../backend/session_manager.php';
require_once __DIR__ . '/../backend/db_connect.php';
require_once __DIR__ . '/../backend/csrf_helper.php';
require_once __DIR__ . '/../backend/audit_log.php';
admin_only();

$admin = current_user();
$msg   = '';
$msg_type = '';
$new_invite_url = '';

// ── Handle POST ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'generate') {
            $email   = trim($_POST['email'] ?? '');
            $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));
            $token   = bin2hex(random_bytes(24));

            $pdo->prepare("INSERT INTO organizer_invites (token, email, created_by, expires_at) VALUES (?,?,?,?)")
                ->execute([$token, $email ?: null, $admin['id'], $expires]);

            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host     = $_SERVER['HTTP_HOST'];
            $base     = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
            $new_invite_url = "{$protocol}://{$host}{$base}/organizer/register?token={$token}";

            audit_log($pdo, $admin['id'], 'CREATE', 'organizer_invites', (int)$pdo->lastInsertId(),
                'Generated organizer invite' . ($email ? " for {$email}" : ''));

            $msg      = 'Invite link generated. Share it with the organizer — it expires in 48 hours.';
            $msg_type = 'success';
        }

        if ($action === 'revoke') {
            $inv_id = (int)($_POST['invite_id'] ?? 0);
            $pdo->prepare("UPDATE organizer_invites SET used = 1 WHERE invite_id = ? AND used = 0")
                ->execute([$inv_id]);
            audit_log($pdo, $admin['id'], 'DELETE', 'organizer_invites', $inv_id, 'Revoked invite ID: ' . $inv_id);
            $msg = 'Invite revoked.'; $msg_type = 'success';
        }
    } catch (PDOException $e) {
        error_log('admin/invite POST: ' . $e->getMessage());
        $msg = 'A database error occurred. Please try again.'; $msg_type = 'error';
    }
}

// ── Fetch all invites ──────────────────────────────────────
try {
    $invites = $pdo->query(
    "SELECT i.*, u_creator.full_name AS creator_name,
            u_used.full_name AS used_by_name
     FROM organizer_invites i
     JOIN users u_creator ON u_creator.user_id = i.created_by
     LEFT JOIN users u_used ON u_used.user_id = i.used_by
     ORDER BY i.created_at DESC
     LIMIT 50"
)->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/invite GET: ' . $e->getMessage());
    $invites = null;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Organizer Invites | ERMS Admin</title>
  <meta name="description" content="Generate and manage organizer invite links.">
  <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
  <link rel="stylesheet" href="../assets/css/global.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="has-sidebar mode-admin">
<?php include 'partials/sidebar.php'; ?>

<div class="topbar">
  <button id="menuToggle" class="topbar-btn">
    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
  </button>
  <div>
    <div class="topbar-title">Organizer Invites</div>
    <div class="topbar-subtitle">Generate one-time invite links for new organizers</div>
  </div>
  <div class="topbar-spacer"></div>
  <div class="topbar-actions">
    <button id="themeToggle" class="theme-toggle" type="button" aria-label="Toggle theme"></button>
  </div>
</div>

<main class="main">
  <div class="page-content">

    <?php if ($msg): ?>
      <div class="c-alert c-alert--<?= $msg_type ?>" data-auto-dismiss data-erms-notice data-erms-notice-mode="toast" data-erms-notice-title="<?= $msg_type === 'success' ? 'Invites updated' : 'Invite notice' ?>" data-erms-notice-message="<?= htmlspecialchars(strip_tags($msg), ENT_QUOTES, 'UTF-8') ?>" data-erms-notice-tone="primary">
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <?php if ($new_invite_url): ?>
        <div class="org-invite-box invite-new-box">
        <div class="invite-new-title">New invite link generated</div>
        <div class="org-invite-url" id="inviteUrl"><?= htmlspecialchars($new_invite_url) ?></div>
        <div class="invite-new-actions">
          <button type="button" data-copy-invite="inviteUrl" class="c-btn c-btn--primary c-btn--sm-text">Copy Link</button>
          <span class="org-invite-meta">Expires in 48 hours · Single use only</span>
        </div>
      </div>
    <?php endif; ?>

    <!-- Generate form -->
    <div class="table-card table-card--mb">
      <div class="table-header">
        <span class="table-card__heading">Generate New Invite</span>
      </div>
      <div class="table-card__body">
        <form method="POST" class="invite-form">
          <?= csrf_token_field() ?>
          <input type="hidden" name="action" value="generate">
          <div class="invite-form__field">
            <label class="invite-form__label">Pre-fill Email (optional)</label>
            <input type="email" name="email" class="form-control invite-form__input" placeholder="organizer@ctu.edu.ph">
          </div>
          <button type="submit" class="c-btn c-btn--primary">Generate Invite Link</button>
        </form>
        <p class="invite-form__hint">Links expire after 48 hours and can only be used once. Share privately with the intended organizer.</p>
      </div>
    </div>

    <!-- Invites table -->
    <div class="table-card">
      <div class="table-header table-header--flex">
        <span class="table-card__heading">Recent Invites</span>
        <span class="table-header__count"><?= count($invites) ?> records</span>
      </div>
      <div class="table-overflow">
        <table class="data-table">
          <thead><tr>
            <th>Created</th>
            <th>Pre-filled Email</th>
            <th>Created By</th>
            <th>Expires</th>
            <th>Status</th>
            <th>Used By</th>
            <th></th>
          </tr></thead>
          <tbody>
            <?php if (empty($invites)): ?>
              <tr><td colspan="7" class="td-empty-cell td-meta">No invites generated yet.</td></tr>
            <?php else: foreach ($invites as $inv):
              $now     = time();
              $expired = strtotime($inv['expires_at']) < $now;
              $used    = (bool)$inv['used'];
              $status  = $used ? 'used' : ($expired ? 'expired' : 'active');
            ?>
            <tr>
              <td class="td-meta"><?= date('M j, Y g:i A', strtotime($inv['created_at'])) ?></td>
              <td><?= $inv['email'] ? htmlspecialchars($inv['email']) : '<span class="td-dash">—</span>' ?></td>
              <td><?= htmlspecialchars($inv['creator_name']) ?></td>
              <td class="td-meta"><?= date('M j, Y g:i A', strtotime($inv['expires_at'])) ?></td>
              <td>
                <?php if ($status==='active'): ?>
                  <span class="status-badge status-badge--confirmed">Active</span>
                <?php elseif ($status==='used'): ?>
                  <span class="status-badge status-badge--cancelled">Used</span>
                <?php else: ?>
                  <span class="status-badge status-badge--pending">Expired</span>
                <?php endif; ?>
              </td>
              <td><?= $inv['used_by_name'] ? htmlspecialchars($inv['used_by_name']) : '<span class="td-dash">—</span>' ?></td>
              <td>
                <?php if ($status === 'active'): ?>
                  <form method="POST" class="form-inline">
                    <?= csrf_token_field() ?>
                    <input type="hidden" name="action" value="revoke">
                    <input type="hidden" name="invite_id" value="<?= $inv['invite_id'] ?>">
                    <button type="submit" class="c-btn c-btn--ghost c-btn--danger-sm"
                            data-confirm="Revoke this invite link?"
                            data-confirm-title="Revoke invite"
                            data-confirm-subtext="This will disable the invite link right away and stop new sign-ups.">Revoke</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</main>

<script src="../assets/js/global.js" <?= csp_nonce_attr() ?>></script>
<script src="../assets/js/admin.js" <?= csp_nonce_attr() ?>></script>

<?php echo session_timeout_warning_html(); ?>
</body>
</html>
