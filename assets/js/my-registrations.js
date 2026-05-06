document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.mr-cancel-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var regId = document.getElementById('cancelRegId');
      var eventName = document.getElementById('cancelEventName');
      if (regId) regId.value = btn.dataset.regId;
      if (eventName) eventName.textContent = btn.dataset.event;
      openModal('cancelModal');
    });
  });

  document.querySelectorAll('.js-confirm-submit[data-confirm]').forEach(function (btn) {
    btn.addEventListener('click', async function (e) {
      e.preventDefault();
      var message = btn.getAttribute('data-confirm') || 'Are you sure?';
      var ok = await window.ermsConfirm({
        title: 'Confirm action',
        message: message,
        subtext: 'Please confirm before continuing.',
        confirmText: 'Continue',
        cancelText: 'Cancel',
        tone: 'danger'
      });
      if (!ok) return;

      var form = btn.closest('form');
      if (form) {
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit(btn);
        } else {
          form.submit();
        }
      }
    });
  });

  document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      closeModal(btn.getAttribute('data-close-modal'));
    });
  });
});
