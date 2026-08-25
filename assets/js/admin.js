/* ============================================================
   ERMS Admin Panel — admin.js
   Shared across all admin pages. Loaded after global.js.
   ============================================================ */

/* ── 1. MOBILE SIDEBAR ──────────────────────────────────────── */
(function () {
  var sidebar = document.querySelector('.sidebar');
  var toggle  = document.getElementById('menuToggle');
  var overlay = document.getElementById('sidebarOverlay');

  function openSidebar() {
    if (sidebar) sidebar.classList.add('open');
    if (overlay) overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function closeSidebar() {
    if (sidebar) sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('open');
    document.body.style.overflow = '';
  }

  if (toggle)  toggle.addEventListener('click', function(e) { e.stopPropagation(); openSidebar(); });
  if (overlay) overlay.addEventListener('click', closeSidebar);

  // Close on Escape key
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && sidebar && sidebar.classList.contains('open')) closeSidebar();
  });
})();

/* ── 1b. SIDEBAR CLOCK ─────────────────────────────────────── */
(function () {
  var tEl = document.getElementById('sbTime');
  var dEl = document.getElementById('sbDate');
  if (!tEl && !dEl) return;

  var days   = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
  var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

  function tick() {
    var now = new Date();
    var h = String(now.getHours()).padStart(2, '0');
    var m = String(now.getMinutes()).padStart(2, '0');
    var s = String(now.getSeconds()).padStart(2, '0');
    if (tEl) tEl.textContent = h + ':' + m + ':' + s;
    if (dEl) dEl.textContent = days[now.getDay()] + ', '
      + months[now.getMonth()] + ' '
      + String(now.getDate()).padStart(2, '0') + ' '
      + now.getFullYear();
  }

  tick();
  setInterval(tick, 1000);
})();

/* ── 2. C-ALERT AUTO-DISMISS ───────────────────────────────── */
document.querySelectorAll('.c-alert[data-auto-dismiss]').forEach(function (el) {
  setTimeout(function () {
    el.style.transition = 'opacity .4s ease';
    el.style.opacity    = '0';
    setTimeout(function () { if (el.parentNode) el.remove(); }, 400);
  }, 4000);
});

/* ── 3. MODAL HELPERS (c-overlay system) ───────────────────── */
function modalOpen(id) {
  var el = document.getElementById(id);
  if (!el) return;
  if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
    window.ermsPageLoader.hide();
  }
  el.style.display = 'flex';
  requestAnimationFrame(function () { el.classList.add('c-overlay--open'); });
}

function modalClose(id) {
  var el = document.getElementById(id);
  if (!el) return;
  if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
    window.ermsPageLoader.hide();
  }
  el.classList.remove('c-overlay--open');
  el.addEventListener('transitionend', function done() {
    el.style.display = 'none';
    el.removeEventListener('transitionend', done);
  });
}

/* Wire backdrop clicks */
document.querySelectorAll('.c-overlay').forEach(function (el) {
  el.addEventListener('click', function (e) {
    if (e.target === el) modalClose(el.id);
  });
});

/* Wire Escape key */
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('.c-overlay--open').forEach(function (el) {
    modalClose(el.id);
  });
});

/* ── 4. CUSTOM DROPDOWN (rdd) ──────────────────────────────── */
function rddToggle(id) {
  var el     = document.getElementById(id);
  var isOpen = el.classList.contains('rdd--open');
  document.querySelectorAll('.rdd--open').forEach(function (d) { d.classList.remove('rdd--open'); });
  if (!isOpen) el.classList.add('rdd--open');
}

function rddPick(id, value, label, submitForm) {
  var el = document.getElementById(id);
  el.querySelector('input[type=hidden]').value       = value;
  el.querySelector('.rdd__btn span').textContent     = label;
  el.querySelectorAll('.rdd__item').forEach(function (i) { i.classList.remove('rdd__item--active'); });
  el.classList.remove('rdd--open');
  if (submitForm) el.closest('form').submit();
}

function rddSetValue(id, value, label, lblId) {
  document.getElementById(id).querySelector('input[type=hidden]').value = value;
  document.getElementById(lblId || id + '-lbl').textContent = label;
}

/* Close dropdowns on outside click */
document.addEventListener('click', function (e) {
  if (!e.target.closest('.rdd')) {
    document.querySelectorAll('.rdd--open').forEach(function (d) { d.classList.remove('rdd--open'); });
  }
});

/* ── 5. CONFIRM DELETE (data-confirm) ──────────────────────── */
document.querySelectorAll('[data-confirm]').forEach(function (btn) {
  btn.addEventListener('click', async function (e) {
    e.preventDefault();
    var message = btn.dataset.confirm || 'Are you sure?';
    var title = btn.getAttribute('data-confirm-title') || 'Review delete';
    var subtext = btn.getAttribute('data-confirm-subtext') || 'This action will take effect immediately and cannot be undone.';
    var ok = await window.ermsConfirm({
      title: title,
      message: message,
      subtext: subtext,
      confirmText: 'Delete',
      cancelText: 'Cancel',
      tone: 'danger'
    });
    if (!ok) return;

    if (btn.tagName === 'A' && btn.href) {
      window.location.href = btn.href;
      return;
    }

    var form = btn.closest('form');
    if (form) {
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(btn);
      } else {
        form.submit();
      }
    }
  });
});

document.addEventListener('click', function (e) {
  var copyBtn = e.target.closest('[data-copy-invite]');
  if (!copyBtn) return;
  var targetId = copyBtn.getAttribute('data-copy-invite');
  var source = document.getElementById(targetId);
  if (!source) return;
  var url = source.textContent.trim();
  var original = copyBtn.textContent;

  function restore() {
    window.setTimeout(function () {
      copyBtn.textContent = original;
    }, 2000);
  }

  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(url).then(function () {
      copyBtn.textContent = 'Copied!';
      restore();
    }).catch(function () {
      prompt('Copy this link:', url);
    });
  } else {
    prompt('Copy this link:', url);
  }
});

document.addEventListener('click', function (e) {
  var openBtn = e.target.closest('[data-modal-open]');
  if (openBtn) {
    modalOpen(openBtn.getAttribute('data-modal-open'));
    return;
  }

  var closeBtn = e.target.closest('[data-modal-close]');
  if (closeBtn) {
    modalClose(closeBtn.getAttribute('data-modal-close'));
    return;
  }

  var toggleBtn = e.target.closest('[data-rdd-toggle]');
  if (toggleBtn) {
    rddToggle(toggleBtn.getAttribute('data-rdd-toggle'));
    return;
  }

  var pickBtn = e.target.closest('[data-rdd-pick]');
  if (pickBtn) {
    rddPick(
      pickBtn.getAttribute('data-rdd-pick'),
      pickBtn.getAttribute('data-value') || '',
      pickBtn.getAttribute('data-label') || '',
      pickBtn.getAttribute('data-submit-form') === 'true'
    );
    return;
  }

  var eventEditBtn = e.target.closest('[data-event-edit]');
  if (eventEditBtn && typeof evEdit === 'function') {
    try {
      evEdit(JSON.parse(eventEditBtn.getAttribute('data-event-edit')));
    } catch (err) {
      console.error('evEdit payload error:', err);
    }
    return;
  }

  var categoryEditBtn = e.target.closest('[data-category-edit]');
  if (categoryEditBtn && typeof catEditFn === 'function') {
    catEditFn(
      categoryEditBtn.getAttribute('data-category-id'),
      categoryEditBtn.getAttribute('data-category-name') || '',
      categoryEditBtn.getAttribute('data-category-desc') || ''
    );
  }
});

/* ── 6. CATEGORY ICON COLORS (data-color attr) ─────────────── */
document.querySelectorAll('.c-icon[data-color]').forEach(function (el) {
  var c = el.getAttribute('data-color');
  el.style.background  = c + '1e';
  el.style.borderColor = c + '44';
});

function adminApplyDimensionStyles() {
  document.querySelectorAll('[data-bar-pct]').forEach(function (el) {
    var pct = parseFloat(el.getAttribute('data-bar-pct') || '0');
    el.style.height = Math.max(0, pct) + '%';
  });

  document.querySelectorAll('[data-fill-pct]').forEach(function (el) {
    var pct = parseFloat(el.getAttribute('data-fill-pct') || '0');
    el.style.width = Math.max(0, pct) + '%';
    if (el.getAttribute('data-fill-min') === '1') {
      el.style.minWidth = '6px';
    }
  });
}

function adminRegistrationsDoExport(format) {
  var exportDrop = document.getElementById('exportDrop');
  var exportWrap = document.getElementById('exportDropWrap');
  var exportBtn = document.getElementById('exportDropBtn');
  var downloadFrameId = 'adminExportDownloadFrame';
  var scopeInput = document.querySelector('input[name="exportScope"]:checked');
  var searchInput = document.querySelector('[name="q"]');
  var statusInput = document.querySelector('[name="status"]');
  var eventInput = document.querySelector('[name="event_id"]');
  var organizerInput = document.getElementById('adminRegistrationsOrganizerId');
  var scope = scopeInput ? scopeInput.value : 'filtered';
  var organizerId = organizerInput ? organizerInput.value : '0';
  var base =
    'q=' + encodeURIComponent(searchInput ? searchInput.value : '') +
    '&status=' + encodeURIComponent(statusInput ? statusInput.value : 'all') +
    '&event_id=' + encodeURIComponent(eventInput ? eventInput.value : '0') +
    '&organizer_id=' + encodeURIComponent(organizerId);
  var url = 'export?type=registrations&format=' + format + '&scope=' + scope + '&' + base;

  // Downloads do not navigate away, so do not leave the loader running.
  if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
    window.ermsPageLoader.hide();
  }

  if (format === 'pdf') {
    window.open(url, '_blank');
  } else {
    var frame = document.getElementById(downloadFrameId);
    if (!frame) {
      frame = document.createElement('iframe');
      frame.id = downloadFrameId;
      frame.name = downloadFrameId;
      frame.style.display = 'none';
      frame.setAttribute('aria-hidden', 'true');
      document.body.appendChild(frame);
    }
    frame.src = 'about:blank';
    window.setTimeout(function () {
      frame.src = url;
    }, 0);
  }
  if (exportDrop) exportDrop.hidden = true;
  if (exportWrap) exportWrap.classList.remove('open');
  if (exportBtn) exportBtn.setAttribute('aria-expanded', 'false');
}

function adminRegistrationsUpdatePreview(status) {
  var labels = {
    confirmed: 'Confirmed',
    pending: 'Pending',
    cancelled: 'Cancelled'
  };
  var classes = {
    confirmed: 'r-status--confirmed',
    pending: 'r-status--pending',
    cancelled: 'r-status--cancelled'
  };
  var el = document.getElementById('s_preview');
  if (!el) return;
  el.textContent = labels[status] || status;
  el.className = 'r-status ' + (classes[status] || 'r-status--pending');
}

function adminRegistrationsOpenStatus(id, name, status) {
  var rid = document.getElementById('s_rid');
  var nameEl = document.getElementById('s_name');
  if (!rid || !nameEl) return;

  rid.value = id;
  nameEl.textContent = name;
  rddSetValue('rdd-modal-status', status, {
    confirmed: 'Confirmed',
    pending: 'Pending',
    cancelled: 'Cancelled'
  }[status] || status, 'rdd-modal-lbl');
  adminRegistrationsUpdatePreview(status);
  modalOpen('statusModal');
}

adminApplyDimensionStyles();
window.addEventListener('load', adminApplyDimensionStyles);
window.addEventListener('pageshow', adminApplyDimensionStyles);

document.addEventListener('click', function (e) {
  var exportToggle = e.target.closest('[data-export-toggle]');
  if (exportToggle) {
    var exportWrap = document.getElementById('exportDropWrap');
    var exportDrop = document.getElementById('exportDrop');
    var isOpen = exportDrop && !exportDrop.hidden;
    if (exportDrop) {
      exportDrop.hidden = isOpen;
      if (exportWrap) exportWrap.classList.toggle('open', !isOpen);
      exportToggle.setAttribute('aria-expanded', String(!isOpen));
    }
    return;
  }

  var exportBtn = e.target.closest('[data-export-format]');
  if (exportBtn) {
    adminRegistrationsDoExport(exportBtn.getAttribute('data-export-format'));
    return;
  }

  var openStatusBtn = e.target.closest('.js-reg-status-open');
  if (openStatusBtn) {
    adminRegistrationsOpenStatus(
      parseInt(openStatusBtn.getAttribute('data-reg-id'), 10),
      openStatusBtn.getAttribute('data-reg-name') || '',
      openStatusBtn.getAttribute('data-reg-status') || 'pending'
    );
    return;
  }

  var previewItem = e.target.closest('[data-preview-status]');
  if (previewItem) {
    adminRegistrationsUpdatePreview(previewItem.getAttribute('data-preview-status'));
    return;
  }

  var exportWrap = document.getElementById('exportDropWrap');
  var exportDrop = document.getElementById('exportDrop');
  var exportBtn = document.getElementById('exportDropBtn');
  if (exportWrap && exportDrop && !exportWrap.contains(e.target)) {
    exportDrop.hidden = true;
    exportWrap.classList.remove('open');
    if (exportBtn) exportBtn.setAttribute('aria-expanded', 'false');
  }
});
