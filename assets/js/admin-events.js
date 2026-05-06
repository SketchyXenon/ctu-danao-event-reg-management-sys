/* ============================================================
   ERMS Admin — event page helpers
   Keeps event-page-only logic out of the PHP template.
   ============================================================ */

(function () {
  function evSetCreateMin() {
    var inp = document.getElementById('create_date_time');
    if (!inp) return;
    var now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    inp.min = now.toISOString().slice(0, 16);
  }

  function evEdit(ev) {
    var eventIdEl = document.getElementById('edit_event_id');
    var titleEl = document.getElementById('edit_title');
    var venueEl = document.getElementById('edit_venue');
    var maxSlotsEl = document.getElementById('edit_max_slots');
    var descriptionEl = document.getElementById('edit_description');
    var statusEl = document.getElementById('edit_status');
    var categoryEl = document.getElementById('edit_category_id');
    var scopeEl = document.getElementById('edit_audience_scope');
    var departmentEl = document.getElementById('edit_audience_department');
    var programEl = document.getElementById('edit_audience_program');
    var dateTimeEl = document.getElementById('edit_date_time');

    if (eventIdEl) eventIdEl.value = ev.event_id;
    if (titleEl) titleEl.value = ev.title;
    if (venueEl) venueEl.value = ev.venue;
    if (maxSlotsEl) maxSlotsEl.value = ev.max_slots;
    if (descriptionEl) descriptionEl.value = ev.description || '';
    if (statusEl) statusEl.value = ev.status;
    if (categoryEl) categoryEl.value = ev.category_id || '';
    if (scopeEl) scopeEl.value = ev.audience_scope || 'all';
    if (departmentEl) departmentEl.value = ev.audience_department || '';
    if (programEl) programEl.setAttribute('data-selected', ev.audience_program || '');

    if (dateTimeEl && ev.date_time) {
      var dt = new Date(ev.date_time.replace(' ', 'T'));
      var pad = function (n) {
        return String(n).padStart(2, '0');
      };
      dateTimeEl.value =
        dt.getFullYear() + '-' +
        pad(dt.getMonth() + 1) + '-' +
        pad(dt.getDate()) +
        'T' +
        pad(dt.getHours()) + ':' +
        pad(dt.getMinutes());
    }

    if (departmentEl) {
      departmentEl.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (scopeEl) {
      scopeEl.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (typeof modalOpen === 'function') {
      modalOpen('editModal');
    } else {
      var overlay = document.getElementById('editModal');
      if (overlay) {
        overlay.style.display = 'flex';
        requestAnimationFrame(function () {
          overlay.classList.add('c-overlay--open');
        });
      }
    }
  }

  window.evEdit = evEdit;
  window.evSetCreateMin = evSetCreateMin;

  evSetCreateMin();
})();
