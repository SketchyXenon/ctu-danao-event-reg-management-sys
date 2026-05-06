document.addEventListener('DOMContentLoaded', function () {
  var agree = document.getElementById('agreeTerms');
  var btn = document.getElementById('reagreeBtn');
  if (!agree || !btn) return;

  function syncButtonState() {
    btn.classList.toggle('btn-reagree--ready', !!agree.checked);
  }

  syncButtonState();

  ['change', 'input', 'click', 'keyup', 'pointerup'].forEach(function (eventName) {
    agree.addEventListener(eventName, syncButtonState);
  });

  window.addEventListener('pageshow', syncButtonState);
});
