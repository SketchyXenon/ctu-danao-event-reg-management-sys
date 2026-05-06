(function () {
  document.addEventListener('click', function (e) {
    var toggleBtn = e.target.closest('.js-org-pw-toggle[data-toggle-input]');
    if (!toggleBtn) return;
    togglePw(toggleBtn.getAttribute('data-toggle-input'), toggleBtn);
  });

  document.addEventListener('input', function (e) {
    if (!e.target.matches('.js-org-pw-strength')) return;
    checkStrength(e.target.value);
  });
})();
