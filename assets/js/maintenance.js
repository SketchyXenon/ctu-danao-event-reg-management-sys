(function () {
  var btn = document.getElementById('themeBtn');
  var root = document.documentElement;
  var saved = localStorage.getItem('erms_theme')
    || (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
  root.setAttribute('data-theme', saved);

  if (btn) {
    btn.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      localStorage.setItem('erms_theme', next);
    });
  }

  var cdEl = document.getElementById('countdown');
  if (cdEl) {
    var target = parseInt(cdEl.dataset.target, 10) * 1000;
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
      var diff = Math.max(0, target - Date.now());
      var h = Math.floor(diff / 3600000);
      var m = Math.floor((diff % 3600000) / 60000);
      var s = Math.floor((diff % 60000) / 1000);
      document.getElementById('cd-h').textContent = pad(h);
      document.getElementById('cd-m').textContent = pad(m);
      document.getElementById('cd-s').textContent = pad(s);
      if (diff > 0) setTimeout(tick, 1000);
    }
    tick();
  }

  setTimeout(function () { location.reload(); }, 5 * 60 * 1000);
})();
