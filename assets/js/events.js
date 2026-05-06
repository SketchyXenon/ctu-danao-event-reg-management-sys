/* ============================================================
   ERMS Events Page
   Search, filters, and event detail/register/waitlist modals.
   ============================================================ */

(function () {
  var st;

  function submitFilterForm() {
    var form = document.getElementById('filterForm');
    if (form) form.submit();
  }

  function buildEventData(ev, extra) {
    var data = {};
    var key;

    for (key in ev) {
      if (Object.prototype.hasOwnProperty.call(ev, key)) {
        data[key] = ev[key];
      }
    }
    if (extra) {
      for (key in extra) {
        if (Object.prototype.hasOwnProperty.call(extra, key)) {
          data[key] = extra[key];
        }
      }
    }
    return data;
  }

  function getCapacityParts(ev) {
    var enrolled = Number(ev.enrolled ?? ev.registered ?? 0);
    var maxSlots = Number(ev.max_slots ?? ev.capacity ?? 0);
    if (!(maxSlots > 0)) maxSlots = 100;
    if (!(enrolled >= 0)) enrolled = 0;
    var slotsLeft = Number(ev.slots_left ?? Math.max(0, maxSlots - enrolled));
    if (!(slotsLeft >= 0)) slotsLeft = 0;
    return {
      enrolled: enrolled,
      maxSlots: maxSlots,
      slotsLeft: slotsLeft
    };
  }

  function openDetail(ev) {
    document.getElementById('detail-title').textContent = ev.title;
    document.getElementById('detail-sub').textContent = ev.is_reg ? 'You are registered for this event' : '';
    document.getElementById('detail-date').textContent = ev.date || ev.date_time || 'Date not set';
    document.getElementById('detail-venue').textContent = ev.venue || ev.location || 'Location not set';
    var capacity = getCapacityParts(ev);
    var enrolled = capacity.enrolled;
    var maxSlots = capacity.maxSlots;
    var slotsLeft = capacity.slotsLeft;
    document.getElementById('detail-capacity').textContent = enrolled + ' / ' + maxSlots + ' registered (' + slotsLeft + ' slots left)';
    document.getElementById('detail-audience').textContent = ev.audience_label || 'All students';

    var descRow = document.getElementById('detail-desc-row');
    if (ev.description) {
      document.getElementById('detail-desc').textContent = ev.description;
      descRow.style.display = 'flex';
    } else {
      descRow.style.display = 'none';
    }

    var warn = document.getElementById('detail-warning');
    if (!ev.is_eligible) {
      warn.innerHTML = '<div class="slots-warning full">Restricted: ' + (ev.eligibility_reason || 'This event is restricted.') + '</div>';
    } else if (ev.on_waitlist) {
      warn.innerHTML = '<div class="slots-warning low">You are on the waitlist for this event.</div>';
    } else if (ev.is_full && !ev.is_reg) {
      warn.innerHTML = '<div class="slots-warning full">This event is full.' + (ev.waitlists_enabled !== false ? ' ' + (ev.waitlist_count > 0 ? ev.waitlist_count + ' student' + (ev.waitlist_count === 1 ? '' : 's') + ' waiting.' : 'Be first on the waitlist!') : '') + '</div>';
    } else if (ev.slots_left <= 5 && !ev.is_reg) {
      warn.innerHTML = '<div class="slots-warning low">Only ' + ev.slots_left + ' slot' + (ev.slots_left === 1 ? '' : 's') + ' left!</div>';
    } else {
      warn.innerHTML = '';
    }

    renderDetailFooter(ev);
    openModal('detailModal');
  }

  function buildDetailFooterButton(label, className, options) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = className;
    btn.textContent = label;
    if (options.closeModalId) btn.setAttribute('data-close-modal', options.closeModalId);
    if (options.action) btn.setAttribute('data-detail-action', options.action);
    if (options.eventData) btn.setAttribute('data-event', JSON.stringify(options.eventData));
    return btn;
  }

  function renderDetailFooter(ev) {
    var footer = document.getElementById('detail-footer');
    if (!footer) return;
    footer.innerHTML = '';

    if (ev.is_reg) {
      footer.appendChild(buildDetailFooterButton('Registered', 'btn btn-success', {}));
      footer.lastChild.disabled = true;
      return;
    }

    footer.appendChild(buildDetailFooterButton('Close', 'btn btn-ghost', { closeModalId: 'detailModal' }));
    if (ev.is_eligible === false) {
      footer.appendChild(buildDetailFooterButton('Restricted', 'btn btn-outline-waitlist', {}));
      footer.lastChild.disabled = true;
      return;
    }
    if (ev.on_waitlist) {
      footer.appendChild(buildDetailFooterButton('On Waitlist', 'btn btn-waitlist', {
        action: 'waitlist-leave',
        eventData: buildEventData(ev, { pos: ev.pos || '#' })
      }));
    } else if (ev.is_full) {
      if (ev.waitlists_enabled !== false) {
        footer.appendChild(buildDetailFooterButton('Join Waitlist', 'btn btn-outline-waitlist', {
          action: 'waitlist-join',
          eventData: buildEventData(ev, { waitlist_count: ev.waitlist_count })
        }));
      } else {
        footer.appendChild(buildDetailFooterButton('Full', 'btn btn-outline-waitlist', {}));
        footer.lastChild.disabled = true;
      }
    } else {
      footer.appendChild(buildDetailFooterButton('Register ->', 'btn btn-primary', {
        action: 'register',
        eventData: buildEventData(ev)
      }));
    }
  }

  function openRegister(ev) {
    if (ev.is_eligible === false) {
      openDetail(ev);
      return;
    }
    document.getElementById('reg-event-name').textContent = ev.title;
    document.getElementById('reg-event-date').textContent = ev.date || ev.date_time || 'Date not set';
    document.getElementById('reg-event-venue').textContent = ev.venue || ev.location || 'Location not set';
    document.getElementById('reg-event-id').value = ev.event_id;
    var capacity = getCapacityParts(ev);
    var enrolled = capacity.enrolled;
    var maxSlots = capacity.maxSlots;
    var slotsLeft = capacity.slotsLeft;
    document.getElementById('reg-event-capacity').textContent = enrolled + ' / ' + maxSlots + ' registered (' + slotsLeft + ' slots left)';
    var warn = document.getElementById('reg-slots-warning');
    warn.innerHTML = ev.slots_left <= 5 ? '<div class="slots-warning low">Only ' + ev.slots_left + ' slot' + (ev.slots_left === 1 ? '' : 's') + ' remaining!</div>' : '';
    openModal('registerModal');
  }

  function openWaitlistJoin(ev) {
    if (ev.is_eligible === false) {
      openDetail(ev);
      return;
    }
    document.getElementById('wj-event-name').textContent = ev.title;
    document.getElementById('wj-event-id').value = ev.event_id;
    var info = document.getElementById('wj-queue-info');
    info.innerHTML = ev.waitlist_count > 0
      ? '<div class="slots-warning low"> ' + ev.waitlist_count + ' student' + (ev.waitlist_count === 1 ? '' : 's') + ' already waiting - you\'ll be #' + (ev.waitlist_count + 1) + ' in the queue.</div>'
      : '';
    openModal('waitlistJoinModal');
  }

  function openWaitlistLeave(ev) {
    document.getElementById('wl-event-name').textContent = ev.title;
    document.getElementById('wl-event-id').value = ev.event_id;
    document.getElementById('wl-position').textContent = ev.pos ? '#' + ev.pos + ' in line' : 'in the queue';
    openModal('waitlistLeaveModal');
  }

  function wireFilters() {
    var searchInput = document.getElementById('searchInput');
    var filterForm = document.getElementById('filterForm');
    if (searchInput && filterForm) {
      searchInput.addEventListener('input', function () {
        clearTimeout(st);
        st = setTimeout(submitFilterForm, 500);
      });
    }

    document.querySelectorAll('.filter-tab[data-filter-value]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var filterInput = document.getElementById('filterInput');
        if (filterInput) filterInput.value = btn.getAttribute('data-filter-value') || 'all';
        submitFilterForm();
      });
    });

    ['categorySelect', 'sortSelect'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('change', submitFilterForm);
    });
  }

  function wireActions() {
    document.querySelectorAll('.js-event-action[data-action][data-event]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        try {
          var ev = JSON.parse(btn.getAttribute('data-event'));
          var action = btn.getAttribute('data-action');
          if (action === 'detail') openDetail(ev);
          if (action === 'register') openRegister(ev);
          if (action === 'waitlist-join') openWaitlistJoin(ev);
          if (action === 'waitlist-leave') openWaitlistLeave(ev);
        } catch (err) {
          console.error('Event action failed:', err);
        }
      });
    });

    document.body.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-close-modal]');
      if (btn) closeModal(btn.getAttribute('data-close-modal'));
    });

    var detailFooter = document.getElementById('detail-footer');
    if (detailFooter) {
      detailFooter.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-detail-action]');
        if (!btn) return;
        var action = btn.getAttribute('data-detail-action');
        if (!action) return;
        try {
          var ev = JSON.parse(btn.getAttribute('data-event') || '{}');
          closeModal('detailModal');
          if (action === 'register') openRegister(ev);
          if (action === 'waitlist-join') openWaitlistJoin(ev);
          if (action === 'waitlist-leave') openWaitlistLeave(ev);
        } catch (err) {
          console.error('Detail footer action failed:', err);
        }
      });
    }
  }

  function init() {
    wireFilters();
    wireActions();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  window.openDetail = openDetail;
  window.openRegister = openRegister;
  window.openWaitlistJoin = openWaitlistJoin;
  window.openWaitlistLeave = openWaitlistLeave;
})();
