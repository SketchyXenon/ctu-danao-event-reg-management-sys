(function () {
  var cdEl = document.getElementById('countdown');
  var barEl = document.getElementById('lockBar');
  var form = document.getElementById('adminLoginForm');
  var submitBtn = document.getElementById('submitBtn');
  var passkeyBtn = document.getElementById('passkeyBtn');
  var passkeyHint = document.getElementById('passkeyHint');

  if (cdEl) {
    var secs = parseInt(cdEl.dataset.seconds, 10);
    var total = secs;
    (function tick() {
      if (secs <= 0) {
        cdEl.textContent = '00:00';
        if (barEl) barEl.style.width = '0%';
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Sign In as Administrator';
        }
        return;
      }
      cdEl.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
      if (barEl) barEl.style.width = (secs / total * 100) + '%';
      secs--;
      setTimeout(tick, 1000);
    })();
  }

  if (form) {
    form.addEventListener('submit', function (e) {
      if (!submitBtn) return;
      if (submitBtn.disabled) {
        e.preventDefault();
        return;
      }
      submitBtn.disabled = true;
      submitBtn.textContent = 'Verifying admin access…';
    });
  }

  if (passkeyBtn && window.ERMSPasskeys) {
    passkeyBtn.addEventListener('click', async function () {
      var csrfName = form ? form.dataset.csrfName : '';
      var tokenInput = csrfName ? document.querySelector('input[name="' + csrfName + '"]') : null;
      var csrfToken = tokenInput ? tokenInput.value : '';
      var endpoint = passkeyBtn.dataset.passkeyEndpoint || '../passkey_api';
      var context = passkeyBtn.dataset.context || 'admin';

      passkeyBtn.disabled = true;
      if (passkeyHint) passkeyHint.textContent = 'Waiting for your passkey...';

      try {
        var result = await window.ERMSPasskeys.startAuthentication({
          endpoint: endpoint,
          csrfToken: csrfToken,
          context: context,
        });
        if (passkeyHint) passkeyHint.textContent = 'Passkey confirmed. Redirecting...';
        if (window.ermsPageLoader) window.ermsPageLoader.show();
        window.location.href = result.redirect || 'dashboard';
      } catch (err) {
        if (passkeyHint) passkeyHint.textContent = err.message || 'Passkey sign-in failed.';
      } finally {
        passkeyBtn.disabled = false;
      }
    });
  }
})();
