(function () {
  function evOpenModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'flex';
    requestAnimationFrame(function () { el.classList.add('c-overlay--open'); });
  }

  function evCloseModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('c-overlay--open');
    setTimeout(function () { el.style.display = 'none'; }, 220);
  }

  function evSetCreateMin() {
    var inp = document.getElementById('create_date_time');
    if (!inp) return;
    var now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    inp.min = now.toISOString().slice(0, 16);
  }

  function evEdit(ev) {
    document.getElementById('edit_event_id').value = ev.event_id;
    document.getElementById('edit_title').value = ev.title;
    document.getElementById('edit_venue').value = ev.venue;
    document.getElementById('edit_max_slots').value = ev.max_slots;
    document.getElementById('edit_description').value = ev.description || '';
    document.getElementById('edit_status').value = ev.status;
    document.getElementById('edit_category_id').value = ev.category_id || '';
    document.getElementById('edit_audience_scope').value = ev.audience_scope || 'all';
    document.getElementById('edit_audience_department').value = ev.audience_department || '';
    document.getElementById('edit_audience_program').setAttribute('data-selected', ev.audience_program || '');
    var dt = new Date(ev.date_time.replace(' ', 'T'));
    var pad = function (n) { return String(n).padStart(2, '0'); };
    document.getElementById('edit_date_time').value =
      dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate()) +
      'T' + pad(dt.getHours()) + ':' + pad(dt.getMinutes());
    document.getElementById('edit_audience_department').dispatchEvent(new Event('change', { bubbles: true }));
    document.getElementById('edit_audience_scope').dispatchEvent(new Event('change', { bubbles: true }));
    evOpenModal('editModal');
  }

  function rddToggle(id) {
    var el = document.getElementById(id);
    var isOpen = el.classList.contains('rdd--open');
    document.querySelectorAll('.rdd--open').forEach(function (d) { d.classList.remove('rdd--open'); });
    if (!isOpen) el.classList.add('rdd--open');
  }

  function rddPick(id, value, label, submitForm) {
    var el = document.getElementById(id);
    el.querySelector('input[type=hidden]').value = value;
    el.querySelector('.rdd__btn span').textContent = label;
    el.classList.remove('rdd--open');
    if (submitForm) el.closest('form').submit();
  }

  window.evOpenModal = evOpenModal;
  window.evCloseModal = evCloseModal;
  window.evSetCreateMin = evSetCreateMin;
  window.evEdit = evEdit;
  window.rddToggle = rddToggle;
  window.rddPick = rddPick;

  document.querySelectorAll('.c-overlay').forEach(function (el) {
    el.addEventListener('click', function (e) { if (e.target === el) evCloseModal(el.id); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.c-overlay--open').forEach(function (el) {
        evCloseModal(el.id);
      });
    }
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('.rdd')) {
      document.querySelectorAll('.rdd--open').forEach(function (d) { d.classList.remove('rdd--open'); });
    }
  });
  evSetCreateMin();
})();
