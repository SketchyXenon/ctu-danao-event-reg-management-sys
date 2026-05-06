document.addEventListener('DOMContentLoaded', function () {
  var inp = document.getElementById('totpCode');
  if (inp) {
    inp.addEventListener('input', function () {
      var v = this.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
      if (/[A-Z]/.test(v) && v.length > 4) {
        v = v.slice(0, 4) + '-' + v.slice(4, 8);
      }
      this.value = v;
    });
  }

  var form = document.getElementById('v2faForm');
  if (form) {
    form.addEventListener('submit', function () {
      var btn = document.getElementById('verifyBtn');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Verifying...';
      }
    });
  }
});
