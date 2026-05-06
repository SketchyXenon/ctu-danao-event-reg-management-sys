/* ============================================================
   ERMS Login Page
   Handles login mode switching, lockout countdown, and passkey
   wiring for login.php.
   ============================================================ */

(function () {
  function getBody() {
    return document.body;
  }

  function getMode() {
    var body = getBody();
    return (body && body.dataset.loginMode) || "student";
  }

  function getErrorType() {
    var body = getBody();
    return (body && body.dataset.loginErrorType) || "";
  }

  function getErrorMessage() {
    var body = getBody();
    return (body && body.dataset.loginErrorMessage) || "";
  }

  function setSubmitButton(mode, label) {
    var btn = document.getElementById("submitBtn");
    if (!btn) return;
    btn.className =
      "btn-submit " + (mode === "organizer" ? "gold-btn" : "student-btn");
    btn.innerHTML =
      label ||
      (mode === "organizer" ? "&#128203; Sign In as Organizer" : "Sign In");
  }

  function switchMode(mode) {
    try {
      var isOrg = mode === "organizer";
      var body = getBody();
      var brandPanel = document.getElementById("brandPanel");
      var loginModeInput = document.getElementById("loginModeInput");
      var passkeyBtn = document.getElementById("passkeyBtn");
      var googleBlock = document.getElementById("googleAuthBlock");
      var googleDivider = document.getElementById("googleAuthDivider");
      var formTitle = document.getElementById("formTitle");
      var formSub = document.getElementById("formSub");
      var emailEl = document.getElementById("email");
      var formFooter = document.getElementById("formFooter");
      var orgFooter = document.getElementById("orgFooter");
      var mobileBanner = document.getElementById("mobileOrgBanner");
      var studentPerks = document.getElementById("studentPerks");
      var orgPerks = document.getElementById("orgPerks");
      var brandTitle = document.getElementById("brandTitle");
      var brandDesc = document.getElementById("brandDesc");
      var brandQuote = document.getElementById("brandQuote");
      var tabStudent = document.getElementById("tabStudent");
      var tabOrganizer = document.getElementById("tabOrganizer");

      if (body) {
        body.className = "auth-layout mode-" + mode;
        body.dataset.loginMode = mode;
      }
      if (brandPanel) brandPanel.className = "auth-brand mode-" + mode;
      if (loginModeInput) loginModeInput.value = mode;
      if (passkeyBtn) passkeyBtn.dataset.context = mode;

      if (tabStudent) {
        tabStudent.className = "mode-tab" + (isOrg ? "" : " active-student");
      }
      if (tabOrganizer) {
        tabOrganizer.className =
          "mode-tab" + (isOrg ? " active-organizer" : "");
      }

      if (googleBlock) googleBlock.classList.toggle("hidden", isOrg);
      if (googleDivider) googleDivider.classList.toggle("hidden", isOrg);
      if (formTitle)
        formTitle.textContent = isOrg ? "Organizer Sign In" : "Sign In";
      if (formSub) {
        formSub.innerHTML = isOrg
          ? 'Organizer access only. <a href="https://portfolio-virid-omega-15.vercel.app/">Contact admin</a> for access.'
          : 'Don&#39;t have an account? <a href="register">Create one free</a>';
      }
      if (emailEl) {
        emailEl.placeholder = isOrg ? "organizer@ctu.edu.ph" : "you@gmail.com";
      }
      if (formFooter) formFooter.classList.toggle("hidden", isOrg);
      if (orgFooter) orgFooter.classList.toggle("hidden", !isOrg);
      if (mobileBanner) mobileBanner.style.display = isOrg ? "flex" : "none";
      if (studentPerks)
        studentPerks.classList.toggle("brand-perks-hidden", isOrg);
      if (orgPerks) orgPerks.classList.toggle("org-perks-hidden", !isOrg);

      var copy = isOrg
        ? {
            title: "Event <em>Organizer</em><br>Portal",
            desc: "Manage your campus events, track registrations, and oversee event capacity.",
            quote:
              "<p>&ldquo;A great event doesn&rsquo;t happen by accident &mdash; it&rsquo;s organized with purpose.&rdquo;</p><cite>&mdash; CTU ERMS</cite>",
          }
        : {
            title: "Welcome back to<br>CTU <em>ERMS</em>",
            desc: "Your academic event hub. Sign in to discover and register for campus events.",
            quote:
              "<p>&ldquo;Every campus event is a chance to learn, connect, and grow.&rdquo;</p><cite>&mdash; CTU ERMS</cite>",
          };

      if (brandTitle) brandTitle.innerHTML = copy.title;
      if (brandDesc) brandDesc.textContent = copy.desc;
      if (brandQuote) brandQuote.innerHTML = copy.quote;
    } catch (err) {
      console.error("switchMode error:", err);
    }
  }

  function startCountdown() {
    var cdEl = document.getElementById("countdown");
    var barEl = document.getElementById("lockBar");
    var loginModeInput = document.getElementById("loginModeInput");
    if (!cdEl) return;

    var secs = parseInt(cdEl.dataset.seconds, 10);
    if (isNaN(secs) || secs <= 0) return;
    var total = secs;

    (function tick() {
      if (secs <= 0) {
        cdEl.textContent = "00:00";
        if (barEl) barEl.style.width = "0%";
        var sb = document.getElementById("submitBtn");
        var mode = (loginModeInput && loginModeInput.value) || getMode();
        if (sb) {
          sb.disabled = false;
          setSubmitButton(mode);
        }
        var lock = document.querySelector(".alert-lock");
        if (lock) {
          lock.style.transition = "opacity 0.5s ease";
          lock.style.opacity = "0";
          setTimeout(function () {
            lock.remove();
          }, 500);
        }
        return;
      }

      var m = String(Math.floor(secs / 60)).padStart(2, "0");
      var s = String(secs % 60).padStart(2, "0");
      cdEl.textContent = m + ":" + s;
      if (barEl) barEl.style.width = (secs / total) * 100 + "%";
      secs--;
      setTimeout(tick, 1000);
    })();
  }

  function wirePasskey() {
    var passkeyBtn = document.getElementById("passkeyBtn");
    if (!passkeyBtn || !window.ERMSPasskeys) return;

    passkeyBtn.addEventListener("click", async function () {
      var hint = document.getElementById("passkeyHint");
      var tokenInput = document.querySelector('input[name="_csrf_token"]');
      var csrfToken = tokenInput ? tokenInput.value : "";
      var context = passkeyBtn.dataset.context || getMode();
      passkeyBtn.disabled = true;
      if (hint) hint.textContent = "Waiting for your passkey...";

      try {
        var result = await window.ERMSPasskeys.startAuthentication({
          endpoint: "passkey_api",
          csrfToken: csrfToken,
          context: context,
        });
        if (hint) hint.textContent = "Passkey confirmed. Redirecting...";
        if (window.ermsPageLoader) window.ermsPageLoader.show();
        window.location.href =
          result.redirect ||
          (context === "organizer" ? "organizer/dashboard" : "dashboard");
      } catch (err) {
        if (hint) hint.textContent = err.message || "Passkey sign-in failed.";
      } finally {
        passkeyBtn.disabled = false;
      }
    });
  }

  function wireForm() {
    var form = document.getElementById("loginForm");
    if (!form) return;

    form.addEventListener("submit", function (e) {
      var btn = document.getElementById("submitBtn");
      if (!btn) return;
      if (btn.disabled) {
        e.preventDefault();
        return;
      }
      btn.disabled = true;
      btn.textContent = "Signing in...";
    });
  }

  function autoSwitchWrongTab() {
    var errorType = getErrorType();
    var errorMsg = getErrorMessage();
    var mode = getMode();

    if (errorType !== "access_denied") return;
    if (mode === "student" && errorMsg.indexOf("Organizer tab") !== -1) {
      switchMode("organizer");
    } else if (mode === "organizer" && errorMsg.indexOf("Student tab") !== -1) {
      switchMode("student");
    }
  }

  function init() {
    document
      .querySelectorAll(".mode-tab[data-mode]")
      .forEach(function (tabBtn) {
        tabBtn.addEventListener("click", function () {
          switchMode(tabBtn.getAttribute("data-mode") || "student");
        });
      });

    wireForm();
    wirePasskey();
    startCountdown();
    autoSwitchWrongTab();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }

  window.switchMode = switchMode;
})();
