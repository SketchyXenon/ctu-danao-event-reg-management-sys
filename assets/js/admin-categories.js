(function () {
  function catEditFn(id, name, desc) {
    var idEl = document.getElementById('e_id');
    var nameEl = document.getElementById('e_name');
    var descEl = document.getElementById('e_desc');
    if (idEl) idEl.value = id;
    if (nameEl) nameEl.value = name;
    if (descEl) descEl.value = desc;

    var overlay = document.getElementById('editModal');
    if (!overlay) return;
    overlay.style.display = 'flex';
    requestAnimationFrame(function () {
      overlay.classList.add('c-overlay--open');
    });
  }

  function catOpenModalFn(id) {
    var overlay = document.getElementById(id);
    if (!overlay) return;
    overlay.style.display = 'flex';
    requestAnimationFrame(function () {
      overlay.classList.add('c-overlay--open');
    });
  }

  function catCloseFn(id) {
    var overlay = document.getElementById(id);
    if (!overlay) return;
    overlay.classList.remove('c-overlay--open');
    setTimeout(function () { overlay.style.display = 'none'; }, 220);
  }

  window.catEditFn = catEditFn;
  window.catOpenModalFn = catOpenModalFn;
  window.catCloseFn = catCloseFn;

  document.querySelectorAll('.c-overlay').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (e.target === el) catCloseFn(el.id);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.c-overlay--open').forEach(function (el) {
        catCloseFn(el.id);
      });
    }
  });
})();
