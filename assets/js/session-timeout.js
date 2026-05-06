(function () {
  var modal = document.getElementById('sessionModal');
  var countdown = document.getElementById('sessionCountdown');
  var extendBtn = document.getElementById('sessionExtendBtn');

  if (!modal || !countdown) return;

  var secondsLeft = parseInt(modal.dataset.secondsLeft || countdown.textContent, 10);
  var warnAt = parseInt(modal.dataset.warnAt || '300', 10);
  var loginUrl = modal.dataset.loginUrl || '/login';

  function formatTime(s) {
    var m = Math.floor(s / 60);
    var sec = s % 60;
    return m + ':' + String(sec).padStart(2, '0');
  }

  var timer = setInterval(function () {
    secondsLeft--;

    if (secondsLeft <= 0) {
      clearInterval(timer);
      if (window.ermsPageLoader) window.ermsPageLoader.show();
      window.location.href = loginUrl;
      return;
    }

    if (secondsLeft <= warnAt) {
      modal.classList.add('open');
      countdown.textContent = formatTime(secondsLeft);
    }
  }, 1000);

  function extendSession() {
    var extendUrl = window.location.pathname.includes('/organizer/')
      ? '../backend/extend_session'
      : (window.location.pathname.includes('/admin/')
        ? '../backend/extend_session'
        : 'backend/extend_session');

    fetch(extendUrl, { method: 'POST' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.success) {
          secondsLeft = data.seconds_remaining;
          modal.classList.remove('open');
        }
      })
      .catch(function () {
        modal.classList.remove('open');
      });
  }

  if (extendBtn) {
    extendBtn.addEventListener('click', extendSession);
  }
})();
