/* ============================================================
   ERMS Organizer Panel — organizer.js
   Single JS file for all organizer pages.
   Load after global.js on every organizer page.

   Sections:
     1.  Sidebar toggle (mobile hamburger + overlay close)
     2.  Sidebar clock (realtime HH:MM:SS + date)
     3.  Modal helpers (orgOpenModal / orgCloseModal)
     4.  Event form helpers (orgEvEdit, orgSetCreateMin)
     5.  Category form helper (orgCatEdit)
     6.  Registration quick-status AJAX
     7.  Profile: tab switching, password strength, show/hide toggle
   ============================================================ */

/* ── 1. SIDEBAR TOGGLE ──────────────────────────────────────
   Wires the hamburger button (#orgMenuToggle) and the dark
   backdrop (#orgSidebarOverlay) on every organizer page.
   The overlay close handler is also in sidebar.php inline,
   but we keep it here too so pages that don't use the partial
   still work correctly.
   ---------------------------------------------------------- */
(function () {
  var btn = document.getElementById("orgMenuToggle");
  var sidebar = document.getElementById("sidebar");
  var overlay = document.getElementById("orgSidebarOverlay");

  function openSidebar() {
    if (sidebar) sidebar.classList.add("open");
    if (overlay) overlay.classList.add("open");
  }
  function closeSidebar() {
    if (sidebar) sidebar.classList.remove("open");
    if (overlay) overlay.classList.remove("open");
  }

  if (btn) btn.addEventListener("click", openSidebar);
  if (overlay) overlay.addEventListener("click", closeSidebar);
})();

/* ── 2. SIDEBAR CLOCK ───────────────────────────────────────
   Drives #sbTime and #sbDate in the sidebar partial.
   Runs on every page that includes the sidebar.
   ---------------------------------------------------------- */
(function () {
  var tEl = document.getElementById("sbTime");
  var dEl = document.getElementById("sbDate");
  if (!tEl && !dEl) return;

  var DAYS = [
    "Sunday",
    "Monday",
    "Tuesday",
    "Wednesday",
    "Thursday",
    "Friday",
    "Saturday",
  ];
  var MONTHS = [
    "Jan",
    "Feb",
    "Mar",
    "Apr",
    "May",
    "Jun",
    "Jul",
    "Aug",
    "Sep",
    "Oct",
    "Nov",
    "Dec",
  ];

  function tick() {
    var now = new Date();
    var h = String(now.getHours()).padStart(2, "0");
    var m = String(now.getMinutes()).padStart(2, "0");
    var s = String(now.getSeconds()).padStart(2, "0");
    if (tEl) tEl.textContent = h + ":" + m + ":" + s;
    if (dEl)
      dEl.textContent =
        DAYS[now.getDay()] +
        ", " +
        MONTHS[now.getMonth()] +
        " " +
        String(now.getDate()).padStart(2, "0") +
        " " +
        now.getFullYear();
  }

  tick();
  setInterval(tick, 1000);
})();

/* ── 3. MODAL HELPERS ───────────────────────────────────────
   orgOpenModal(id)  — show the overlay + modal
   orgCloseModal(id) — hide it
   Auto-wires backdrop click + Escape key on all .org-overlay
   elements on the current page.
   ---------------------------------------------------------- */
function orgOpenModal(id) {
  var el = document.getElementById(id);
  if (!el) return;
  if (
    window.ermsPageLoader &&
    typeof window.ermsPageLoader.hide === "function"
  ) {
    window.ermsPageLoader.hide();
  }
  el.classList.add("open");
  el.style.display = "flex";
}

function orgCloseModal(id) {
  var el = document.getElementById(id);
  if (!el) return;
  if (
    window.ermsPageLoader &&
    typeof window.ermsPageLoader.hide === "function"
  ) {
    window.ermsPageLoader.hide();
  }
  el.classList.remove("open");
  el.style.display = "none";
}

document.querySelectorAll(".org-overlay").forEach(function (el) {
  el.addEventListener("click", function (e) {
    if (e.target === el) orgCloseModal(el.id);
  });
});

document.addEventListener("keydown", function (e) {
  if (e.key !== "Escape") return;
  document.querySelectorAll(".org-overlay.open").forEach(function (el) {
    orgCloseModal(el.id);
  });
});

/* ── 4. EVENT FORM HELPERS ──────────────────────────────────
   orgSetCreateMin()  — sets the minimum datetime on the create
                         modal's date input to "now" (prevents
                         creating events in the past).
   orgEvEdit(ev)      — pre-fills the edit modal with the data
                         from the clicked row's JSON object.
   ---------------------------------------------------------- */
function orgSetCreateMin() {
  var inp = document.getElementById("create_dt");
  if (!inp) return;
  var now = new Date();
  now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
  inp.min = now.toISOString().slice(0, 16);
}

function orgEvEdit(ev) {
  var get = function (id) {
    return document.getElementById(id);
  };
  var pad = function (n) {
    return String(n).padStart(2, "0");
  };

  if (get("edit_event_id")) get("edit_event_id").value = ev.event_id;
  if (get("edit_title")) get("edit_title").value = ev.title;
  if (get("edit_venue")) get("edit_venue").value = ev.venue;
  if (get("edit_max_slots")) get("edit_max_slots").value = ev.max_slots;
  if (get("edit_description"))
    get("edit_description").value = ev.description || "";
  if (get("edit_status")) get("edit_status").value = ev.status;
  if (get("edit_category_id"))
    get("edit_category_id").value = ev.category_id || "";
  if (get("edit_audience_scope")) {
    get("edit_audience_scope").value = ev.audience_scope || "all";
  }
  if (get("edit_audience_department")) {
    get("edit_audience_department").value = ev.audience_department || "";
  }
  if (get("edit_audience_program")) {
    get("edit_audience_program").value = "";
    get("edit_audience_program").setAttribute(
      "data-selected",
      ev.audience_program || "",
    );
  }

  var dt = new Date(ev.date_time.replace(" ", "T"));
  if (get("edit_dt")) {
    get("edit_dt").value =
      dt.getFullYear() +
      "-" +
      pad(dt.getMonth() + 1) +
      "-" +
      pad(dt.getDate()) +
      "T" +
      pad(dt.getHours()) +
      ":" +
      pad(dt.getMinutes());
  }

  if (get("edit_audience_department")) {
    get("edit_audience_department").dispatchEvent(
      new Event("change", { bubbles: true }),
    );
  }
  if (get("edit_audience_scope")) {
    get("edit_audience_scope").dispatchEvent(
      new Event("change", { bubbles: true }),
    );
  }

  orgOpenModal("editModal");
}

/* Run setCreateMin once on pages that have the create form */
orgSetCreateMin();

/* ── 5. CATEGORY FORM HELPER ────────────────────────────────
   orgCatEdit(row) — pre-fills the category edit modal.
   ---------------------------------------------------------- */
function orgCatEdit(row) {
  var idEl = document.getElementById("edit_cat_id");
  var nameEl = document.getElementById("edit_cat_name");
  var descEl = document.getElementById("edit_cat_desc");
  if (idEl) idEl.value = row.category_id;
  if (nameEl) nameEl.value = row.category_name;
  if (descEl) descEl.value = row.description || "";
  orgOpenModal("editModal");
}

function orgExportGetValues(type) {
  var form = document.querySelector(".org-header-filter");
  var params = new URLSearchParams();

  params.set("type", type);

  if (!form) return params;

  var qInput = form.querySelector('input[name="q"]');
  var statusInput = form.querySelector('select[name="status"]');

  if (qInput && qInput.value.trim() !== "") {
    params.set("q", qInput.value.trim());
  }
  if (statusInput) {
    params.set("status", statusInput.value || "all");
  }

  if (type === "registrations") {
    var eventInput = form.querySelector('select[name="event_id"]');
    if (eventInput) {
      params.set("event_id", eventInput.value || "0");
    }
  } else if (type === "events") {
    var catInput = form.querySelector('select[name="category_id"]');
    if (catInput) {
      params.set("category_id", catInput.value || "0");
    }
  }

  return params;
}

function orgExportDownload(type, format) {
  if (!type || !format) return;

  var params = orgExportGetValues(type);
  params.set("format", format);
  var url = "export_download?" + params.toString();

  if (format === "pdf") {
    window.open(url, "_blank", "noopener");
  } else {
    if (window.ermsPageLoader) window.ermsPageLoader.show();
    window.location.href = url;
    // Hide loader after timeout since file downloads don't trigger page navigation
    if (
      window.ermsPageLoader &&
      typeof window.ermsPageLoader.hide === "function"
    ) {
      window.setTimeout(function () {
        window.ermsPageLoader.hide();
      }, 2000);
    }
  }
}

function orgExportOpenMenu() {
  var wrap = document.getElementById("orgExportWrap");
  var drop = document.getElementById("orgExportDrop");
  if (!wrap || !drop) return;

  document
    .querySelectorAll(".org-export-drop:not([hidden])")
    .forEach(function (menu) {
      if (menu !== drop) {
        menu.hidden = true;
      }
    });

  var willOpen = drop.hidden;
  drop.hidden = !willOpen;
  wrap.classList.toggle("open", willOpen);

  var toggle = wrap.querySelector("[data-org-export-toggle]");
  if (toggle) {
    toggle.setAttribute("aria-expanded", willOpen ? "true" : "false");
  }
}

function orgExportCloseMenu() {
  var wrap = document.getElementById("orgExportWrap");
  var drop = document.getElementById("orgExportDrop");
  if (drop) drop.hidden = true;
  if (wrap) wrap.classList.remove("open");
  var toggle = wrap ? wrap.querySelector("[data-org-export-toggle]") : null;
  if (toggle) toggle.setAttribute("aria-expanded", "false");
}

document.addEventListener("click", function (e) {
  var openBtn = e.target.closest("[data-org-open-modal]");
  if (openBtn) {
    orgOpenModal(openBtn.getAttribute("data-org-open-modal"));
    return;
  }

  var closeBtn = e.target.closest("[data-org-close-modal]");
  if (closeBtn) {
    orgCloseModal(closeBtn.getAttribute("data-org-close-modal"));
    return;
  }

  var exportToggle = e.target.closest("[data-org-export-toggle]");
  if (exportToggle) {
    orgExportOpenMenu();
    return;
  }

  var exportBtn = e.target.closest("[data-org-export-format]");
  if (exportBtn) {
    orgExportDownload(
      exportBtn.getAttribute("data-org-export-type") || "registrations",
      exportBtn.getAttribute("data-org-export-format"),
    );
    return;
  }

  var editEventBtn = e.target.closest("[data-org-edit-event]");
  if (editEventBtn) {
    try {
      orgEvEdit(JSON.parse(editEventBtn.getAttribute("data-org-edit-event")));
    } catch (err) {
      console.error("orgEvEdit payload error:", err);
    }
    return;
  }

  var editCategoryBtn = e.target.closest("[data-org-edit-category]");
  if (editCategoryBtn) {
    try {
      orgCatEdit(
        JSON.parse(editCategoryBtn.getAttribute("data-org-edit-category")),
      );
    } catch (err) {
      console.error("orgCatEdit payload error:", err);
    }
  }
});

document.addEventListener("click", function (e) {
  var wrap = document.getElementById("orgExportWrap");
  if (!wrap || wrap.contains(e.target)) return;
  orgExportCloseMenu();
});

document.addEventListener("keydown", function (e) {
  if (e.key === "Escape") {
    orgExportCloseMenu();
  }
});

document.addEventListener("change", function (e) {
  if (e.target.matches("select[data-org-auto-submit]")) {
    var form = e.target.closest("form");
    if (form) form.submit();
  }
});

document.addEventListener("submit", function (e) {
  var form = e.target;
  if (!form.matches("form[data-org-confirm]")) return;
  if (form.dataset.confirmBypass === "1") {
    delete form.dataset.confirmBypass;
    return;
  }

  var msg = form.getAttribute("data-org-confirm") || "Are you sure?";
  var title = form.getAttribute("data-org-confirm-title") || "Review action";
  var subtext =
    form.getAttribute("data-org-confirm-subtext") ||
    "Please review the form before submitting it.";
  e.preventDefault();
  window
    .ermsConfirm({
      title: title,
      message: msg,
      subtext: subtext,
      confirmText: "Submit",
      cancelText: "Cancel",
      tone: "danger",
    })
    .then(function (ok) {
      if (!ok) return;
      form.dataset.confirmBypass = "1";
      if (typeof form.requestSubmit === "function") {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
});

document.addEventListener("click", async function (e) {
  var quickBtn = e.target.closest(".js-quick-status[data-reg-id][data-status]");
  if (!quickBtn) return;
  var nextStatus = quickBtn.getAttribute("data-status");
  var row = quickBtn.closest("tr");
  var student = row
    ? (row.querySelector(".org-student-name") || {}).textContent || ""
    : "";
  var email = row
    ? (row.querySelector(".org-student-email") || {}).textContent || ""
    : "";
  var eventTitle = row
    ? (row.querySelector(".org-reg-event") || {}).textContent || ""
    : "";
  var subject = student
    ? student + (email ? " (" + email + ")" : "")
    : "this registration";
  var confirmMsg =
    nextStatus === "confirmed"
      ? "Confirm " + subject + ' for "' + eventTitle + '"?'
      : nextStatus === "pending"
        ? "Move " + subject + ' back to pending for "' + eventTitle + '"?'
        : nextStatus === "cancelled"
          ? "Cancel " + subject + ' for "' + eventTitle + '"?'
          : "Change " + subject + " to " + nextStatus + "?";
  var ok = await window.ermsConfirm({
    title: "Review status change",
    message: confirmMsg,
    subtext: "This updates the registration immediately.",
    confirmText: "Update",
    cancelText: "Cancel",
    tone: "danger",
  });
  if (!ok) return;
  quickStatus(parseInt(quickBtn.getAttribute("data-reg-id"), 10), nextStatus);
});

function showOrgToast(msg, ok) {
  var toast = document.getElementById("orgToast");
  if (!toast) return;
  toast.textContent = msg;
  toast.style.borderColor = ok ? "rgba(56,142,60,.4)" : "rgba(196,92,92,.4)";
  toast.classList.add("visible");
  clearTimeout(toast._timer);
  toast._timer = setTimeout(function () {
    toast.classList.remove("visible");
  }, 2800);
}

function orgQuickStatusButtons(rid, status) {
  var svgCheck =
    '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';
  var svgX =
    '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';
  var svgClock =
    '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
  var btns = "";

  if (status !== "confirmed") {
    btns +=
      '<button type="button" class="org-btn org-btn--sm org-btn--confirm js-quick-status" data-reg-id="' +
      rid +
      '" data-status="confirmed" title="Confirm this registration">' +
      svgCheck +
      " Confirm</button> ";
  }
  if (status !== "cancelled") {
    btns +=
      '<button type="button" class="org-btn org-btn--sm org-btn--del js-quick-status" data-reg-id="' +
      rid +
      '" data-status="cancelled" title="Cancel this registration">' +
      svgX +
      " Cancel</button> ";
  }
  if (status !== "pending") {
    btns +=
      '<button type="button" class="org-btn org-btn--ghost org-btn--sm js-quick-status" data-reg-id="' +
      rid +
      '" data-status="pending" title="Set back to pending">' +
      svgClock +
      " Pending</button>";
  }

  return btns;
}

/* ── 6. REGISTRATION QUICK-STATUS (AJAX) ────────────────────
   quickStatus(rid, newStatus) — updates a registration status
   without a full page reload. Reads CSRF token from
   #csrfToken hidden input. Updates badge + action buttons
   in-place and flashes the row green on success.
   ---------------------------------------------------------- */
async function quickStatus(rid, newStatus) {
  var row = document.getElementById("reg-row-" + rid);
  var badge = document.getElementById("badge-" + rid);
  var cell = row ? row.querySelector(".org-reg-actions") : null;
  if (!row) return;

  var csrfEl = document.getElementById("csrfToken");
  if (!csrfEl) {
    await window.ermsAlert({
      title: "Session expired",
      message: "Your session token is missing or expired.",
      subtext: "Reload the page to continue safely.",
      confirmText: "OK",
      tone: "danger",
    });
    return;
  }

  var fd = new FormData();
  fd.append("action", "update_status");
  fd.append("reg_id", rid);
  fd.append("status", newStatus);
  fd.append("_csrf_token", csrfEl.value);

  row.style.opacity = "0.5";

  fetch("registrations.php", {
    method: "POST",
    body: fd,
    headers: { "X-Requested-With": "XMLHttpRequest" },
  })
    .then(function (r) {
      return r.json();
    })
    .then(function (data) {
      row.style.opacity = "1";
      // Refresh the CSRF token from the response so subsequent clicks work
      if (data.csrf) {
        var t = document.getElementById("csrfToken");
        if (t) t.value = data.csrf;
      }
      if (!data.ok) {
        if (document.getElementById("orgToast")) {
          showOrgToast(
            data.error || "Unable to save the registration status.",
            false,
          );
        } else {
          window.ermsAlert({
            title: "Status update failed",
            message: "We could not save the registration status.",
            subtext: data.error
              ? "Server message: " + data.error
              : "Please try again.",
            confirmText: "OK",
            tone: "danger",
          });
        }
        return;
      }

      /* Update badge */
      var cls = {
        confirmed: "org-badge--confirmed",
        pending: "org-badge--pending",
        cancelled: "org-badge--cancelled",
      };
      if (badge) {
        badge.className = "org-badge " + (cls[newStatus] || "");
        badge.textContent =
          newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
      }

      /* Rebuild action buttons */
      if (cell) {
        cell.dataset.status = newStatus;
        cell.innerHTML = orgQuickStatusButtons(rid, newStatus);
      }

      /* Flash row + toast */
      row.style.background = "rgba(56,142,60,0.08)";
      setTimeout(function () {
        row.style.background = "";
      }, 1200);
      if (document.getElementById("orgToast")) {
        var label =
          data.label || newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
        showOrgToast(data.message || "Status updated to " + label, true);
      }
    })
    .catch(async function (err) {
      row.style.opacity = "1";
      // SyntaxError means the server returned non-JSON (e.g. expired CSRF token → HTML error page).
      // Reload the page so the user gets a fresh token.
      if (err instanceof SyntaxError) {
        var reloadOk = await window.ermsConfirm({
          title: "Session expired",
          message: "Your session token expired and the page needs to reload.",
          subtext:
            "Reloading will refresh the token and keep your changes protected.",
          confirmText: "Reload",
          cancelText: "Stay",
          tone: "primary",
        });
        if (reloadOk) {
          window.location.reload();
        }
      } else {
        await window.ermsAlert({
          title: "Unable to reach server",
          message: "We could not connect to the server.",
          subtext: "Your changes were not saved. Please try again.",
          confirmText: "OK",
          tone: "danger",
        });
      }
    });
}

/* ── 7. PROFILE PAGE ────────────────────────────────────────
   switchTab(tab)        — show info or password panel
   togglePw(id, btn)     — show/hide password field
   checkStrength(val)    — update 4-bar strength meter
                           (matches server-side rules: len≥8,
                            upper+lower, digit, special char)
   ---------------------------------------------------------- */
function switchTab(tab) {
  document.querySelectorAll(".org-tab").forEach(function (b) {
    b.classList.remove("active");
  });
  document.querySelectorAll(".org-tab-panel").forEach(function (p) {
    p.classList.remove("active");
  });
  var tabBtn = document.querySelector('.org-tab[data-tab="' + tab + '"]');
  var panel = document.getElementById("panel-" + tab);
  if (tabBtn) tabBtn.classList.add("active");
  if (panel) panel.classList.add("active");
}

function togglePw(id, btn) {
  var inp = document.getElementById(id);
  if (!inp) return;
  var show = inp.type === "password"; // true = currently hidden, about to reveal
  inp.type = show ? "text" : "password";
  btn.style.color = show ? "var(--og)" : "";
  btn.setAttribute("aria-label", show ? "Hide password" : "Show password");

  /* Swap icon: open eye when field is visible, slashed eye when hidden */
  var eyeOpen =
    '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>' +
    '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>';
  var eyeSlash =
    '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>';

  var svg = btn.querySelector("svg");
  if (svg) svg.innerHTML = show ? eyeOpen : eyeSlash;
}

function checkStrength(val) {
  var el = document.getElementById("pwStrength");
  var lbl = document.getElementById("pwLabel");
  var bars = ["bar0", "bar1", "bar2", "bar3"].map(function (id) {
    return document.getElementById(id);
  });
  if (!el) return;
  if (!val) {
    el.classList.remove("visible");
    return;
  }
  el.classList.add("visible");

  /* Score rules — must EXACTLY match validate_password_strength() in password_helper.php:
     strlen >= 8, [A-Z], [a-z], [0-9], [^A-Za-z0-9]
     5 rules, mapped onto 4 visual bars (bar fills at 2/4/4/5 rules). */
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
  var passed = rules.filter(function (r) {
    return r.test(val);
  });
  var failed = rules.filter(function (r) {
    return !r.test(val);
  });
  var score = passed.length; // 0–5

  // Map 5-rule score to 4 visual bars
  // 0 bars filled: 0–1 rules  (Weak)
  // 1 bar  filled: 2 rules    (Weak)
  // 2 bars filled: 3 rules    (Fair)
  // 3 bars filled: 4 rules    (Good)
  // 4 bars filled: 5 rules    (Strong)
  var barsToFill = score <= 1 ? 0 : score - 1;

  var colours = ["#c45c5c", "#f57f17", "#f9a825", "#388e3c"];
  var labelMap = ["Weak", "Weak", "Fair", "Good", "Strong"];
  var colourIdx = Math.min(barsToFill, colours.length - 1);

  bars.forEach(function (b, i) {
    if (b) b.style.background = i < barsToFill ? colours[colourIdx] : "";
  });

  if (lbl) {
    if (score === rules.length) {
      lbl.textContent = "Strong";
    } else {
      var missing = failed
        .map(function (r) {
          return r.msg;
        })
        .join(", ");
      lbl.textContent = labelMap[score] + " — needs: " + missing;
    }
    lbl.style.color = colours[colourIdx] || "#c45c5c";
  }
}
