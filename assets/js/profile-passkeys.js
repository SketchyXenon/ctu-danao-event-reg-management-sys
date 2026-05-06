(function () {
  var addBtn = document.getElementById('addPasskeyBtn');
  var hint = document.getElementById('passkeyStatusHint');
  var labelEl = document.getElementById('passkey_label');
  var tokenInput = document.querySelector('input[name="_csrf_token"]');
  var csrfToken = tokenInput ? tokenInput.value : '';
  var list = document.getElementById('passkeyList');

  if (addBtn && window.ERMSPasskeys) {
    addBtn.addEventListener('click', async function () {
      addBtn.disabled = true;
      if (hint) hint.textContent = 'Waiting for your passkey...';
      try {
        var result = await window.ERMSPasskeys.startRegistration({
          endpoint: 'passkey_api',
          csrfToken: csrfToken,
          label: labelEl ? labelEl.value.trim() : ''
        });
        if (hint) hint.textContent = result.message || 'Passkey added successfully.';
        if (result.credentials && list) {
          window.location.reload();
        }
      } catch (err) {
        if (hint) hint.textContent = err.message || 'Passkey registration failed.';
      } finally {
        addBtn.disabled = false;
      }
    });
  }

  document.querySelectorAll('.passkey-delete-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      var ok = await window.ermsConfirm({
        title: 'Remove passkey?',
        message: 'Remove this passkey?',
        subtext: 'You will need to register a new passkey to sign in with it again.',
        confirmText: 'Remove',
        cancelText: 'Keep',
        tone: 'danger'
      });
      if (!ok) return;
      btn.disabled = true;
      try {
        var result = await fetch('passkey_api', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            action: 'delete_credential',
            csrf_token: csrfToken,
            credential_id: btn.getAttribute('data-credential-id')
          })
        });
        var data = await result.json();
        if (!result.ok || !data.success) throw new Error(data.message || 'Could not remove passkey.');
        window.location.reload();
      } catch (err) {
        await window.ermsAlert({
          title: 'Passkey error',
          message: err.message || 'Could not remove passkey.',
          subtext: 'Please try again.',
          confirmText: 'OK',
          tone: 'primary'
        });
      } finally {
        btn.disabled = false;
      }
    });
  });
})();
