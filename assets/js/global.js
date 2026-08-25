/* ============================================================
   ERMS — global.js  (place at: assets/js/global.js)
   Shared JS for all pages. Load BEFORE admin.js.
   ============================================================ */

/* ── 1. THEME ────────────────────────────────────────────────
   Applies saved theme immediately, wires the toggle control.
   Expects: #themeToggle
   ----------------------------------------------------------- */
(function () {
  const html = document.documentElement;
  const toggle = document.getElementById("themeToggle");

  function readTheme() {
    try {
      return localStorage.getItem("erms-theme") || "dark";
    } catch (err) {
      return "dark";
    }
  }

  function saveTheme(theme) {
    try {
      localStorage.setItem("erms-theme", theme);
    } catch (err) {
      // Ignore browsers or privacy modes that block storage access.
    }
  }

  const saved = readTheme();
  html.setAttribute("data-theme", saved);

  if (toggle) {
    toggle.addEventListener("click", () => {
      const next =
        html.getAttribute("data-theme") === "dark" ? "light" : "dark";
      html.setAttribute("data-theme", next);
      saveTheme(next);
    });
  }
})();

/* ── 1b. FORM CONFIRMATIONS ───────────────────────────────────
   Forms can opt in with data-confirm-form="Message here".
   The page-loader respects cancelled submissions via defaultPrevented.
   ----------------------------------------------------------- */
(function () {
  var confirmModal = null;
  var confirmResolver = null;
  var confirmLastFocus = null;
  var confirmToken = 0;
  var toastHost = null;
  var toastCounter = 0;

  function hidePageLoader() {
    if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
      window.ermsPageLoader.hide();
    }
  }

  function ensureConfirmModal() {
    if (confirmModal) return confirmModal;

    confirmModal = document.getElementById('confirmModal');
    if (!confirmModal) {
      confirmModal = document.createElement('div');
      confirmModal.id = 'confirmModal';
      confirmModal.className = 'modal-overlay';
      confirmModal.innerHTML =
        '<div class="modal modal--confirm" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" aria-describedby="confirmModalMessage">' +
          '<div class="modal-header">' +
            '<div>' +
              '<div class="modal-title" id="confirmModalTitle">Review action</div>' +
              '<div class="modal-sub" id="confirmModalSub">Please review before continuing.</div>' +
            '</div>' +
            '<button type="button" class="modal-close" data-confirm-dismiss aria-label="Close confirmation">✕</button>' +
          '</div>' +
          '<div class="modal-body">' +
            '<p class="modal-body-text" id="confirmModalMessage"></p>' +
          '</div>' +
          '<div class="modal-footer">' +
            '<button type="button" class="btn btn-ghost" data-confirm-cancel>Cancel</button>' +
            '<button type="button" class="btn btn-primary" data-confirm-ok>Confirm</button>' +
          '</div>' +
        '</div>';
      document.body.appendChild(confirmModal);
    }

    confirmModal.addEventListener('click', function (event) {
      if (event.target === confirmModal) resolveConfirm(false);
    });

    confirmModal.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        event.preventDefault();
        resolveConfirm(false);
      }
    });

    confirmModal.querySelectorAll('[data-confirm-cancel], [data-confirm-dismiss]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        resolveConfirm(false);
      });
    });

    var okBtn = confirmModal.querySelector('[data-confirm-ok]');
    if (okBtn) {
      okBtn.addEventListener('click', function () {
        resolveConfirm(true);
      });
    }

    return confirmModal;
  }

  function resolveConfirm(result) {
    if (!confirmModal) return;
    hidePageLoader();
    window.setTimeout(hidePageLoader, 0);
    if (confirmResolver) {
      var done = confirmResolver;
      confirmResolver = null;
      confirmModal.classList.remove('open');
      done(result);
    } else {
      confirmModal.classList.remove('open');
    }
    if (confirmLastFocus && typeof confirmLastFocus.focus === 'function') {
      try {
        confirmLastFocus.focus();
      } catch (err) {
        // Ignore focus restoration issues.
      }
    }
    confirmLastFocus = null;
  }

  function buildConfirmConfig(input) {
    var cfg = {};
    if (typeof input === 'string') {
      cfg.message = input;
    } else if (input && typeof input === 'object') {
      cfg = input;
    }

    function inferConfirmText(source) {
      var text = String((source && (source.title || source.message || source.subtext)) || '').toLowerCase();
      if (/(delete|permanently remove|remove.*permanently)/.test(text)) return 'Delete';
      if (/(revoke)/.test(text)) return 'Revoke';
      if (/(deactivate|disable)/.test(text)) return 'Deactivate';
      if (/(activate|enable)/.test(text)) return 'Activate';
      if (/(cancel)/.test(text)) return 'Cancel';
      if (/(remove)/.test(text)) return 'Remove';
      if (/(reload)/.test(text)) return 'Reload';
      if (/(save|submit|create|update|edit|change|continue|proceed)/.test(text)) return 'Continue';
      return 'Confirm';
    }

    return {
      title: cfg.title || 'Review action',
      message: cfg.message || 'Are you sure?',
      subtext: cfg.subtext || 'Please review the action before continuing.',
      confirmText: cfg.confirmText || inferConfirmText(cfg),
      cancelText: cfg.cancelText || 'Cancel',
      tone: cfg.tone || 'danger',
      showCancel: cfg.showCancel !== false
    };
  }

  function buildAlertConfig(input) {
    var cfg = {};
    if (typeof input === 'string') {
      cfg.message = input;
    } else if (input && typeof input === 'object') {
      cfg = input;
    }

    return {
      title: cfg.title || 'Notice',
      message: cfg.message || 'Something happened.',
      subtext: cfg.subtext || '',
      confirmText: cfg.confirmText || 'OK',
      tone: cfg.tone || 'primary'
    };
  }

  function inferNoticeTone(title, message, explicitTone) {
    var tone = explicitTone || 'primary';
    if (tone !== 'primary') return tone;

    var text = (String(title || '') + ' ' + String(message || '')).toLowerCase();
    if (/(success|created|saved|updated|added|removed|verified|welcome|approved|completed|copied|sent|signed in|logged in|account created)/.test(text)) {
      return 'success';
    }
    if (/(warning|risk|limited|attention|expired|locked|soon|review)/.test(text)) {
      return 'warning';
    }
    if (/(error|failed|failure|invalid|deactivated|denied|cannot|unable|missing|rejected|cancelled|blocked)/.test(text)) {
      return 'danger';
    }

    return tone;
  }

  function buildToastConfig(input) {
    var cfg = {};
    if (typeof input === 'string') {
      cfg.message = input;
    } else if (input && typeof input === 'object') {
      cfg = input;
    }
    return {
      title: cfg.title,
      message: cfg.message,
      subtext: cfg.subtext,
      tone: cfg.tone || 'primary',
      duration: cfg.duration,
      actionText: cfg.actionText || cfg.ctaText || '',
      actionHref: cfg.actionHref || cfg.href || ''
    };
  }

  function ensureToastHost() {
    if (toastHost) return toastHost;

    toastHost = document.getElementById('ermsToastHost');
    if (!toastHost) {
      toastHost = document.createElement('div');
      toastHost.id = 'ermsToastHost';
      toastHost.className = 'erms-toast-host';
      toastHost.setAttribute('aria-live', 'polite');
      toastHost.setAttribute('aria-atomic', 'false');
      document.body.appendChild(toastHost);
    }

    return toastHost;
  }

  function dismissToast(toast, done) {
    if (!toast || toast.dataset.ermsToastDismissed === '1') return;
    toast.dataset.ermsToastDismissed = '1';
    toast.classList.remove('is-visible');

    window.setTimeout(function () {
      if (toast && toast.parentNode) {
        toast.parentNode.removeChild(toast);
      }
      if (typeof done === 'function') {
        done();
      }
    }, 220);
  }

  function toastIconSvg(tone) {
    if (tone === 'success') {
      return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';
    }
    if (tone === 'warning') {
      return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
    }
    if (tone === 'danger') {
      return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/></svg>';
  }

  window.ermsToast = function (input) {
    var cfg = buildToastConfig(input);
    var host = ensureToastHost();
    var toast = document.createElement('div');
    var titleText = cfg.title || (cfg.tone === 'success' ? 'Success' : cfg.tone === 'danger' ? 'Error' : cfg.tone === 'warning' ? 'Attention' : 'Notice');
    var message = cfg.message || '';
    var duration = (typeof cfg.duration === 'number' && isFinite(cfg.duration))
      ? cfg.duration
      : (cfg.tone === 'danger' ? 7000 : cfg.tone === 'warning' ? 6000 : 4500);
    var resolveToast;
    var closeBtn;
    var timer;
    var id = 'ermsToast_' + (++toastCounter);

    toast.className = 'erms-toast erms-toast--' + cfg.tone;
    toast.id = id;
    toast.setAttribute('role', cfg.tone === 'danger' ? 'alert' : 'status');
    toast.setAttribute('aria-live', cfg.tone === 'danger' ? 'assertive' : 'polite');
    toast.setAttribute('aria-atomic', 'true');
    toast.innerHTML =
      '<div class="erms-toast__icon" aria-hidden="true">' + toastIconSvg(cfg.tone) + '</div>' +
      '<div class="erms-toast__copy">' +
        '<div class="erms-toast__title"></div>' +
        '<div class="erms-toast__message"></div>' +
        '<div class="erms-toast__subtext"></div>' +
      '</div>' +
      '<button type="button" class="erms-toast__close" aria-label="Dismiss notification" data-toast-close>&times;</button>';

    toast.querySelector('.erms-toast__title').textContent = titleText;
    toast.querySelector('.erms-toast__message').textContent = message;
    toast.querySelector('.erms-toast__subtext').textContent = cfg.subtext || '';
    closeBtn = toast.querySelector('[data-toast-close]');

    if (cfg.actionText && cfg.actionHref) {
      var action = document.createElement('a');
      action.className = 'erms-toast__action';
      action.href = cfg.actionHref;
      action.textContent = cfg.actionText;
      toast.querySelector('.erms-toast__copy').appendChild(action);
    }

    if (host.children.length >= 4) {
      host.removeChild(host.firstElementChild);
    }

    host.appendChild(toast);
    window.setTimeout(function () {
      toast.classList.add('is-visible');
    }, 0);

    function closeToast() {
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      dismissToast(toast, resolveToast);
    }

    if (closeBtn) {
      closeBtn.addEventListener('click', closeToast);
    }

    timer = window.setTimeout(closeToast, duration);

    return new Promise(function (resolve) {
      resolveToast = resolve;
    });
  };

  window.ermsConfirm = function (input) {
    var modal = ensureConfirmModal();
    var cfg = buildConfirmConfig(input);
    var title = modal.querySelector('#confirmModalTitle');
    var sub = modal.querySelector('#confirmModalSub');
    var message = modal.querySelector('#confirmModalMessage');
    var okBtn = modal.querySelector('[data-confirm-ok]');
    var cancelBtns = modal.querySelectorAll('[data-confirm-cancel]');

    if (!title || !sub || !message || !okBtn) {
      return Promise.resolve(window.confirm(cfg.message));
    }

    if (confirmResolver) {
      resolveConfirm(false);
    }

    confirmToken += 1;
    var token = confirmToken;
    confirmLastFocus = document.activeElement;
    hidePageLoader();

    title.textContent = cfg.title;
    sub.textContent = cfg.subtext;
    message.textContent = cfg.message;
    okBtn.textContent = cfg.confirmText;
    okBtn.className = 'btn ' + (cfg.tone === 'primary' ? 'btn-primary' : 'btn-danger');
    cancelBtns.forEach(function (btn) {
      btn.textContent = cfg.cancelText;
      btn.style.display = cfg.showCancel ? '' : 'none';
    });

    modal.classList.add('open');
    window.setTimeout(function () {
      if (token !== confirmToken) return;
      if (okBtn && typeof okBtn.focus === 'function') {
        okBtn.focus();
      }
    }, 0);

    return new Promise(function (resolve) {
      confirmResolver = function (value) {
        if (token !== confirmToken) return;
        resolve(value);
      };
    });
  };

  window.ermsAlert = function (input) {
    var cfg = buildAlertConfig(input);
    return window.ermsConfirm({
      title: cfg.title,
      message: cfg.message,
      subtext: cfg.subtext,
      confirmText: cfg.confirmText,
      cancelText: 'Close',
      tone: cfg.tone,
      showCancel: false
    });
  };

  function readNoticeConfig(el) {
    if (!el) return null;
    var rawTitle = el.getAttribute('data-erms-notice-title') || 'Notice';
    var message = el.getAttribute('data-erms-notice-message') || el.textContent.trim() || 'Something happened.';
    var tone = inferNoticeTone(rawTitle, message, el.getAttribute('data-erms-notice-tone'));
    var title = rawTitle;
    if (rawTitle === 'Notice') {
      title = tone === 'danger' ? 'Error' : 'Information';
    }
    return {
      title: title,
      message: message,
      subtext: el.getAttribute('data-erms-notice-subtext') || '',
      confirmText: el.getAttribute('data-erms-notice-confirm') || 'OK',
      tone: tone,
      mode: el.getAttribute('data-erms-notice-mode') || 'toast',
      duration: parseInt(el.getAttribute('data-erms-notice-duration') || '', 10)
    };
  }

  function showQueuedNotices() {
    var notices = Array.prototype.slice.call(document.querySelectorAll('[data-erms-notice]'));
    if (!notices.length) return;

    notices.forEach(function (el) {
      if (!el || el.dataset.ermsNoticeShown === '1') return;
      el.dataset.ermsNoticeShown = '1';
      var cfg = readNoticeConfig(el);
      if (!cfg) return;
      if (cfg.mode === 'inline') {
        el.dataset.ermsNoticeInline = '1';
        return;
      }
      if (el.style) el.style.display = 'none';
      hidePageLoader();
      if (cfg.mode === 'modal') {
        window.ermsAlert(cfg);
      } else {
        window.ermsToast(cfg);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    showQueuedNotices();
  });

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!form || !form.matches || !form.matches('form[data-confirm-form]')) return;

    if (form.dataset.confirmBypass === '1') {
      delete form.dataset.confirmBypass;
      return;
    }

    event.preventDefault();

    var message = form.getAttribute('data-confirm-form') || 'Are you sure?';
    var title = form.getAttribute('data-confirm-title') || 'Review submission';
    var subtext = form.getAttribute('data-confirm-subtext') || 'Please review the form before sending it.';
    window.ermsConfirm({
      title: title,
      message: message,
      subtext: subtext,
      confirmText: 'Submit',
      cancelText: 'Cancel',
      tone: 'danger'
    }).then(function (ok) {
      if (!ok) return;
      form.dataset.confirmBypass = '1';
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        if (window.ermsPageLoader) window.ermsPageLoader.show();
        form.submit();
      }
    });
  }, true);
})();

/* ── PAGE LOADER ─────────────────────────────────────────────
   Shared navigation loader for internal links and form submits.
   Injected once and reused on all pages that load global.js.
   ----------------------------------------------------------- */
(function () {
  var LOADER_ID = 'pageLoader';
  var VISIBLE_CLASS = 'page-loader--visible';
  var BODY_CLASS = 'is-page-loading';
  var loader = null;
  var hideTimer = null;

  function ensureLoader() {
    if (loader) return loader;

    loader = document.getElementById(LOADER_ID);
    if (loader) return loader;

    loader = document.createElement('div');
    loader.id = LOADER_ID;
    loader.className = 'page-loader';
    loader.setAttribute('aria-hidden', 'true');
    loader.innerHTML =
      '<div class="page-loader__card" role="status" aria-live="polite" aria-label="Loading next page">' +
        '<span class="page-loader__spinner" aria-hidden="true"></span>' +
        '<span class="page-loader__text">Loading...</span>' +
      '</div>';
    document.body.appendChild(loader);
    return loader;
  }

  function showLoader() {
    if (!document.body) return;
    ensureLoader();
    if (hideTimer) {
      clearTimeout(hideTimer);
      hideTimer = null;
    }
    document.body.classList.add(BODY_CLASS);
    loader.classList.add(VISIBLE_CLASS);
  }

  function hideLoader() {
    if (!loader) loader = document.getElementById(LOADER_ID);
    if (!loader) return;
    loader.classList.remove(VISIBLE_CLASS);
    document.body.classList.remove(BODY_CLASS);
  }

  function isModifiedClick(event) {
    return event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0;
  }

  function shouldIgnoreLink(link, event) {
    if (!link || isModifiedClick(event)) return true;
    if (link.hasAttribute('download')) return true;
    if (link.getAttribute('target') === '_blank') return true;
    var href = link.getAttribute('href') || '';
    if (!href || href === '#') return true;
    if (href.indexOf('javascript:') === 0) return true;
    if (href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) return true;
    if (href.charAt(0) === '#' && link.pathname === window.location.pathname) return true;
    return false;
  }

  function shouldShowForLink(link, event) {
    if (!link || shouldIgnoreLink(link, event)) return false;
    var url;
    try {
      url = new URL(link.href, window.location.href);
    } catch (err) {
      return false;
    }
    return url.origin === window.location.origin;
  }

  function shouldShowForForm(form) {
    if (!form || form.dataset.noLoader === '1') return false;
    if (form.method && String(form.method).toLowerCase() === 'dialog') return false;
    if (form.target && form.target !== '_self') return false;
    return true;
  }

  document.addEventListener('click', function (event) {
    var link = event.target && event.target.closest ? event.target.closest('a') : null;
    if (!shouldShowForLink(link, event)) return;
    showLoader();
  }, true);

  document.addEventListener('submit', function (event) {
    if (event.defaultPrevented) return;
    if (!shouldShowForForm(event.target)) return;
    showLoader();
  }, true);

  window.addEventListener('beforeunload', function () {
    showLoader();
  });

  window.addEventListener('pageshow', function () {
    hideLoader();
  });

  document.addEventListener('DOMContentLoaded', function () {
    ensureLoader();
    hideTimer = window.setTimeout(hideLoader, 120);
  });

  window.ermsPageLoader = {
    show: showLoader,
    hide: hideLoader,
  };
})();

/* ── 2. MODALS ───────────────────────────────────────────────
   openModal(id) / closeModal(id) — global functions.
   Also wires backdrop click to close.
   ----------------------------------------------------------- */
function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
    window.ermsPageLoader.hide();
  }
  el.classList.add("open");
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  if (window.ermsPageLoader && typeof window.ermsPageLoader.hide === 'function') {
    window.ermsPageLoader.hide();
  }
  el.classList.remove("open");
}

document.querySelectorAll(".modal-overlay").forEach(function (overlay) {
  overlay.addEventListener("click", function (e) {
    if (e.target === overlay) overlay.classList.remove("open");
  });
});

/* ── 3. ALERT AUTO-DISMISS ───────────────────────────────────
   .alert[data-auto-dismiss] fades out after 4 seconds.
   ----------------------------------------------------------- */
document.querySelectorAll(".alert[data-auto-dismiss]").forEach(function (el) {
  setTimeout(function () {
    el.style.transition = "opacity 0.4s ease";
    el.style.opacity = "0";
    setTimeout(function () {
      if (el.parentNode) el.remove();
    }, 400);
  }, 4000);
});

/* ── 4. MOBILE SIDEBAR (student pages) ───────────────────────
   Expects: #sidebar, #menuBtn, #sidebarBackdrop
   Admin pages use #menuToggle handled by admin.js instead.
   ----------------------------------------------------------- */
(function () {
  var sidebar  = document.getElementById("sidebar");
  var menuBtn  = document.getElementById("menuBtn");
  var backdrop = document.getElementById("sidebarBackdrop");
  if (!sidebar || !menuBtn) return;

  function openSidebar() {
    sidebar.classList.add("open");
    if (backdrop) backdrop.classList.add("visible");
    document.body.style.overflow = "hidden";
  }

  function closeSidebar() {
    sidebar.classList.remove("open");
    if (backdrop) backdrop.classList.remove("visible");
    document.body.style.overflow = "";
  }

  menuBtn.addEventListener("click", function (e) {
    e.stopPropagation();
    sidebar.classList.contains("open") ? closeSidebar() : openSidebar();
  });

  // Tap backdrop to close
  if (backdrop) backdrop.addEventListener("click", closeSidebar);

  // Escape key to close
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && sidebar.classList.contains("open")) closeSidebar();
  });
})();

/* ── 5. PASSWORD STRENGTH ────────────────────────────────────
   Expects: #password, #strengthBar OR #strengthFill, #strengthLabel
   Rules: 8+ chars, uppercase, lowercase, number, special char.
   Used on register.php and admin-register.php.
   ----------------------------------------------------------- */
(function () {
  var pw = document.getElementById("password");
  var bar =
    document.getElementById("strengthBar") ||
    document.getElementById("strengthFill");
  var label = document.getElementById("strengthLabel");
  if (!pw || !bar) return;

  var rules = [
    {
      test: function (v) {
        return v.length >= 8;
      },
      msg: "8+ characters",
    },
    {
      test: function (v) {
        return /[A-Z]/.test(v);
      },
      msg: "uppercase letter",
    },
    {
      test: function (v) {
        return /[a-z]/.test(v);
      },
      msg: "lowercase letter",
    },
    {
      test: function (v) {
        return /[0-9]/.test(v);
      },
      msg: "number",
    },
    {
      test: function (v) {
        return /[^A-Za-z0-9]/.test(v);
      },
      msg: "special character",
    },
  ];

  var colors = [
    "#c45c5c",         // 0 rules — very weak (was "" which made bar/label invisible)
    "#c45c5c",         // 1 rule
    "#c45c5c",         // 2 rules
    "var(--ctu-gold)", // 3 rules
    "var(--ctu-green-l)", // 4 rules
    "var(--ctu-green)", // 5 rules — strong
  ];
  var labels = [
    "Very weak",   // 0 rules (was "Enter a password" which appeared in failure message)
    "Very weak",
    "Weak",
    "Fair",
    "Good",
    "Strong",
  ];
  var defaultMessage = label && label.textContent.trim()
    ? label.textContent.trim()
    : "Enter a password";

  function updateStrength() {
    var v = pw.value;
    if (!v) {
      bar.style.width = "0%";
      bar.style.background = "transparent";
      if (label) {
        label.textContent = defaultMessage;
        label.style.color = "";
      }
      return;
    }

    var passed = rules.filter(function (r) {
      return r.test(v);
    });
    var score = passed.length; // 0-5
    var failed = rules.filter(function (r) {
      return !r.test(v);
    });

    bar.style.width = (score / rules.length) * 100 + "%";
    bar.style.background = colors[score];
    if (label) label.style.color = colors[score];

    if (label) {
      if (score === rules.length) {
        label.textContent = labels[score];
      } else {
        var missing = failed
          .map(function (r) {
            return r.msg;
          })
          .join(", ");
        label.textContent = labels[score] + " — needs: " + missing;
      }
    }

    // Trigger confirm-match recheck
    var confirm = document.getElementById("confirm_password");
    if (confirm && confirm.value) confirm.dispatchEvent(new Event("input"));
  }

  pw.addEventListener("input", updateStrength);
  pw.addEventListener("change", updateStrength);
  pw.addEventListener("keyup", updateStrength);
  pw.addEventListener("paste", function () {
    window.setTimeout(updateStrength, 0);
  });
  window.addEventListener("pageshow", updateStrength);

  // Run once on load so autofill and restored values are reflected.
  if (label && !label.textContent.trim()) {
    label.textContent = defaultMessage;
  }
  window.setTimeout(updateStrength, 0);
})();

/* ── 6. CONFIRM PASSWORD MATCH ───────────────────────────────
   Expects: #password, #confirm_password,
            #confirmHint (register) OR #matchHint (admin-register)
   ----------------------------------------------------------- */
(function () {
  var pw = document.getElementById("password");
  var confirm = document.getElementById("confirm_password");
  var hint =
    document.getElementById("confirmHint") ||
    document.getElementById("matchHint");
  if (!pw || !confirm || !hint) return;

  confirm.addEventListener("input", function () {
    if (!confirm.value) {
      hint.textContent = "";
      return;
    }
    var match = confirm.value === pw.value;
    hint.textContent = match ? "Passwords match" : "Passwords do not match";
    if (hint.id === "matchHint") {
      hint.className = match ? "hint ok" : "hint err";
    } else {
      hint.className = match ? "input-hint valid" : "input-hint invalid";
      confirm.classList.toggle("is-ok", match);
      confirm.classList.toggle("is-error", !match);
    }
  });
})();

/* ── 7. PASSWORD SHOW/HIDE ───────────────────────────────────
   Wires #pwToggle  → #password  (login page)
         #pwToggle1 → #password  (register pages)
   Confirm password intentionally has no toggle.
   ----------------------------------------------------------- */
(function () {
  var EYE_OPEN =
    '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>';
  var EYE_CLOSED =
    '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>';

  var map = {
    pwToggle: ["current_password", "password"],
    pwToggle1: ["password"],
  };
  Object.keys(map).forEach(function (btnId) {
    var btn = document.getElementById(btnId);
    var inp = null;
    map[btnId].some(function (inputId) {
      inp = document.getElementById(inputId);
      return !!inp;
    });
    if (!btn || !inp) return;
    btn.addEventListener("click", function () {
      var show = inp.type === "password";
      inp.type = show ? "text" : "password";
      var svg = btn.querySelector("svg");
      if (svg) svg.innerHTML = show ? EYE_CLOSED : EYE_OPEN;
      btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
    });
  });
})();

/* ── 8. STUDENT ID HINT ──────────────────────────────────────
   Expects: #student_id, #idHint. Used on register.php.
   ----------------------------------------------------------- */
(function () {
  var input = document.getElementById("student_id");
  var hint = document.getElementById("idHint");
  if (!input || !hint) return;

  input.addEventListener("input", function () {
    var v = input.value.trim();
    if (!v) {
      hint.textContent = "7-digit number, e.g. 3240000";
      hint.className = "input-hint";
      return;
    }
    if (/^\d{7}$/.test(v)) {
      hint.textContent = "Valid format";
      hint.className = "input-hint valid";
      input.classList.remove("is-error");
      input.classList.add("is-ok");
    } else {
      hint.textContent = "Must be exactly 7 digits";
      hint.className = "input-hint invalid";
      input.classList.remove("is-ok");
    }
  });
})();

/* ── 9. SUBMIT LOADING STATE ─────────────────────────────────
   Covers registerForm and regForm (admin-register).
   login.php handles its own submit due to mode-switching logic.
   ----------------------------------------------------------- */
(function () {
  var pairs = [
    ["registerForm", "Creating account…"],
    ["regForm", "Creating account…"],
  ];
  pairs.forEach(function (pair) {
    var form = document.getElementById(pair[0]);
    var btn = document.getElementById("submitBtn");
    if (!form || !btn) return;
    form.addEventListener("submit", function () {
      btn.disabled = true;
      btn.textContent = pair[1];
    });
  });
})();

/* ── 10. NAVBAR SCROLL EFFECT ────────────────────────────────
   Expects: #navbar. Used on index.php only.
   ----------------------------------------------------------- */
(function () {
  var navbar = document.getElementById("navbar");
  if (!navbar) return;
  window.addEventListener("scroll", function () {
    navbar.classList.toggle("scrolled", window.scrollY > 30);
  });
})();

/* ── 11. SCROLL REVEAL ───────────────────────────────────────
   Animates .reveal elements. Used on index.php.
   ----------------------------------------------------------- */
(function () {
  var els = document.querySelectorAll(".reveal");
  if (!els.length || !window.IntersectionObserver) return;

  var observer = new IntersectionObserver(
    function (entries) {
      entries.forEach(function (entry, i) {
        if (entry.isIntersecting) {
          setTimeout(function () {
            entry.target.classList.add("visible");
          }, i * 80);
          observer.unobserve(entry.target);
        }
      });
    },
    { threshold: 0.12 },
  );

  els.forEach(function (el) {
    observer.observe(el);
  });
})();

/* ── 12. COUNTER ANIMATION ───────────────────────────────────
   Animates .stat-num[data-target]. Used on index.php.
   ----------------------------------------------------------- */
(function () {
  var els = document.querySelectorAll(".stat-num[data-target]");
  if (!els.length || !window.IntersectionObserver) return;

  var ease = function (t) {
    return t < 0.5 ? 2 * t * t : -1 + (4 - 2 * t) * t;
  };

  function animateCounter(el) {
    var target = parseInt(el.dataset.target, 10);
    if (isNaN(target) || target === 0) return;
    var duration = 1200;
    var start = performance.now();
    (function tick(now) {
      var progress = Math.min((now - start) / duration, 1);
      el.childNodes[0].textContent = Math.round(
        ease(progress) * target,
      ).toLocaleString();
      if (progress < 1) requestAnimationFrame(tick);
    })(start);
  }

  var observer = new IntersectionObserver(
    function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          animateCounter(entry.target);
          observer.unobserve(entry.target);
        }
      });
    },
    { threshold: 0.5 },
  );

  els.forEach(function (el) {
    observer.observe(el);
  });
})();

/* ── 13. TOGGLE PASSWORD (onclick API) ───────────────────────
   Called via onclick="togglePw('inputId')" in admin-register.php.
   ----------------------------------------------------------- */
function togglePw(inputId) {
  var inp = document.getElementById(inputId);
  if (inp) inp.type = inp.type === "password" ? "text" : "password";
}

/* ── 14. CATEGORY PAGE MODALS (c-overlay system) ─────────────
   catOpenModal(id) / catCloseModal(id) — animate opacity + scale.
   catEdit(id, name, desc)             — pre-fill & open edit modal.
   Auto-wires backdrop click + Escape key on DOMContentLoaded.
   ----------------------------------------------------------- */
function catOpenModal(id) {
  var el = document.getElementById(id);
  if (!el) return;
  el.style.display = "flex";
  requestAnimationFrame(function () {
    el.classList.add("c-overlay--open");
  });
}

function catCloseModal(id) {
  var el = document.getElementById(id);
  if (!el) return;
  el.classList.remove("c-overlay--open");
  el.addEventListener("transitionend", function onEnd() {
    el.style.display = "none";
    el.removeEventListener("transitionend", onEnd);
  });
}

function catEdit(id, name, desc) {
  var elId = document.getElementById("e_id");
  var elName = document.getElementById("e_name");
  var elDesc = document.getElementById("e_desc");
  if (elId) elId.value = id;
  if (elName) elName.value = name;
  if (elDesc) elDesc.value = desc;
  catOpenModal("editModal");
}

document.addEventListener("DOMContentLoaded", function () {
  /* Backdrop click closes the overlay */
  document.querySelectorAll(".c-overlay").forEach(function (el) {
    el.addEventListener("click", function (e) {
      if (e.target === el) catCloseModal(el.id);
    });
  });

  /* Escape key closes any open overlay */
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    document.querySelectorAll(".c-overlay--open").forEach(function (el) {
      catCloseModal(el.id);
    });
  });
});

/* ── 15. SIDEBAR CLOCK ───────────────────────────────────────
   Drives the realtime clock in every student sidebar.
   Expects: #sbTime, #sbDate
   Used on: dashboard.php, events.php, my-registrations.php,
            profile.php (admin sidebar has its own in sidebar.php)
   ----------------------------------------------------------- */
(function () {
  var tEl = document.getElementById('sbTime');
  var dEl = document.getElementById('sbDate');
  if (!tEl && !dEl) return;

  var days   = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
  var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

  function tick() {
    var now = new Date();
    var h = String(now.getHours()).padStart(2,'0');
    var m = String(now.getMinutes()).padStart(2,'0');
    var s = String(now.getSeconds()).padStart(2,'0');
    if (tEl) tEl.textContent = h + ':' + m + ':' + s;
    if (dEl) dEl.textContent = days[now.getDay()] + ', '
      + months[now.getMonth()] + ' '
      + String(now.getDate()).padStart(2,'0') + ' '
      + now.getFullYear();
  }

  tick();
  setInterval(tick, 1000);
})();

/* ── 16. STUDENT ACADEMIC SELECTS ─────────────────────────────
   Department select drives the available program options.
   Expects: .js-academic-department, .js-academic-program
   Data: data-academic-map='{"COT":{"label":"...","programs":{...}}}'
   ----------------------------------------------------------- */
(function () {
  var departmentSelects = document.querySelectorAll('.js-academic-department');
  if (!departmentSelects.length) return;

  function parseMap(select) {
    try {
      return JSON.parse(select.getAttribute('data-academic-map') || '{}');
    } catch (err) {
      return {};
    }
  }

  function getProgramSelect(departmentSelect) {
    var form = departmentSelect.form || departmentSelect.closest('form');
    if (!form) return null;
    return form.querySelector('.js-academic-program');
  }

  function fillPrograms(departmentSelect) {
    var programSelect = getProgramSelect(departmentSelect);
    if (!programSelect) return;

    var catalog = parseMap(departmentSelect);
    var deptCode = departmentSelect.value;
    var deptData = catalog[deptCode] || {};
    var programs = deptData.programs || {};
    var placeholder = programSelect.getAttribute('data-placeholder') || 'Select program';
    var selected = programSelect.getAttribute('data-selected') || programSelect.value || '';

    programSelect.innerHTML = '';

    var emptyOption = document.createElement('option');
    emptyOption.value = '';
    emptyOption.textContent = deptCode ? 'Select program' : placeholder;
    programSelect.appendChild(emptyOption);

    Object.keys(programs).forEach(function (code) {
      var opt = document.createElement('option');
      opt.value = code;
      opt.textContent = programs[code];
      if (code === selected) {
        opt.selected = true;
      }
      programSelect.appendChild(opt);
    });

    programSelect.disabled = !deptCode;

    if (!deptCode) {
      programSelect.value = '';
      programSelect.setAttribute('data-selected', '');
      return;
    }

    if (!programs[selected]) {
      programSelect.value = '';
      programSelect.setAttribute('data-selected', '');
      return;
    }

    programSelect.value = selected;
  }

  departmentSelects.forEach(function (departmentSelect) {
    fillPrograms(departmentSelect);
    departmentSelect.addEventListener('change', function () {
      var programSelect = getProgramSelect(departmentSelect);
      if (programSelect) {
        programSelect.setAttribute('data-selected', '');
      }
      fillPrograms(departmentSelect);
    });
  });
})();

/*  17. EVENT AUDIENCE FIELDS 
   Audience scope selects drive department/program field visibility.
   Expects: select.js-event-audience-scope
            [data-audience-scope-group="department"]
            [data-audience-scope-group="program"]
   ----------------------------------------------------------- */
(function () {
  var scopeSelects = document.querySelectorAll('.js-event-audience-scope');
  if (!scopeSelects.length) return;

  function setGroupState(group, visible) {
    if (!group) return;
    group.hidden = !visible;
    group.setAttribute('aria-hidden', visible ? 'false' : 'true');
    group.querySelectorAll('select, input, textarea, button').forEach(function (field) {
      if (field.classList.contains('js-event-audience-scope')) return;
      field.disabled = !visible;
    });
  }

  function updateScope(scopeSelect) {
    var form = scopeSelect.form || scopeSelect.closest('form');
    if (!form) return;

    var scope = scopeSelect.value || 'all';
    var deptGroup = form.querySelector('[data-audience-scope-group="department"]');
    var progGroup = form.querySelector('[data-audience-scope-group="program"]');

    setGroupState(deptGroup, scope === 'department' || scope === 'program');
    setGroupState(progGroup, scope === 'program');
  }

  scopeSelects.forEach(function (scopeSelect) {
    updateScope(scopeSelect);
    scopeSelect.addEventListener('change', function () {
      updateScope(scopeSelect);
    });
  });
})();
