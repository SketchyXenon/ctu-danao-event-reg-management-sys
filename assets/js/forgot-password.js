document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('forgotForm');
  if (!form) return;

  form.addEventListener('submit', function () {
    var btn = document.getElementById('submitBtn');
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Sending...';
    }
  });
});
