(function () {
  function renderAvatar(container, user, size, roleClass) {
    if (!container) return;

    var userId = parseInt(user.id, 10) || 0;
    var name = user.name || 'User';
    var seed = encodeURIComponent(String(userId));
    var px = String(size || 40);
    var fallback = (name || 'U').charAt(0).toUpperCase();
    var img = document.createElement('img');

    img.src = 'https://api.dicebear.com/9.x/thumbs/svg?seed=' + seed + '&size=' + px;
    img.alt = name;
    img.loading = 'lazy';
    img.decoding = 'async';
    img.style.cssText = 'display:block;width:100%;height:100%;object-fit:cover;border-radius:50%;image-rendering:pixelated;';
    img.onerror = function () {
      this.onerror = null;
      container.textContent = fallback;
    };

    container.textContent = '';
    container.appendChild(img);
    container.className = 'u-avatar' + (roleClass ? ' ' + roleClass : '');
  }

  function cloneRowAvatar(container, triggerBtn, roleClass) {
    if (!container || !triggerBtn) return false;

    var row = triggerBtn.closest('tr');
    var source = row ? row.querySelector('.av-circle') : null;
    if (!source) return false;

    var clone = source.cloneNode(true);
    container.innerHTML = '';
    while (clone.firstChild) {
      container.appendChild(clone.firstChild);
    }
    container.className = 'u-avatar' + (roleClass ? ' ' + roleClass : '');
    return true;
  }

  function openRole(user, triggerBtn) {
    var uid = document.getElementById('role_uid');
    var name = document.getElementById('role_name');
    var current = document.getElementById('role_current');
    var select = document.getElementById('role_select');
    var avatar = document.getElementById('role_avatar');

    if (!uid || !name || !current || !select || !avatar) return;

    uid.value = user.id || '';
    name.textContent = user.name || '—';
    current.textContent = (user.role || 'student').charAt(0).toUpperCase() + (user.role || 'student').slice(1);
    select.value = user.role || 'student';

    if (!cloneRowAvatar(avatar, triggerBtn, 'u-avatar--' + (user.role || 'student'))) {
      renderAvatar(avatar, user, 40, 'u-avatar--' + (user.role || 'student'));
    }

    select.onchange = roleWarn;
    roleWarn();

    if (typeof modalOpen === 'function') {
      modalOpen('roleModal');
    } else {
      var el = document.getElementById('roleModal');
      if (el) {
        el.style.display = 'flex';
        requestAnimationFrame(function () { el.classList.add('c-overlay--open'); });
      }
    }
  }

  function roleWarn() {
    var select = document.getElementById('role_select');
    var warn = document.getElementById('roleWarning');
    var text = document.getElementById('roleWarningText');
    if (!select || !warn || !text) return;

    var role = select.value;
    if (role === 'admin') {
      text.textContent = 'Admins have full access to the system, including all events and user accounts.';
      warn.classList.add('visible');
    } else if (role === 'organizer') {
      text.textContent = 'Organizers can create and manage their own events and view their registrations.';
      warn.classList.add('visible');
    } else {
      warn.classList.remove('visible');
    }
  }

  function openAcademic(user, triggerBtn) {
    var uid = document.getElementById('academic_uid');
    var name = document.getElementById('academic_name');
    var meta = document.getElementById('academic_meta');
    var avatar = document.getElementById('academic_avatar');
    var dept = document.getElementById('academic_department');
    var prog = document.getElementById('academic_program');

    if (!uid || !name || !meta || !avatar || !dept || !prog) return;

    uid.value = user.id || '';
    name.textContent = user.name || '—';
    meta.textContent = [
      user.student_id ? 'ID ' + user.student_id : '',
      user.dept_label || user.department || 'No department',
      user.prog_label || user.program || 'No course'
    ].filter(Boolean).join(' • ');

    if (!cloneRowAvatar(avatar, triggerBtn, 'u-avatar--student')) {
      renderAvatar(avatar, user, 40, 'u-avatar--student');
    }

    dept.value = user.department || '';
    prog.setAttribute('data-selected', user.program || '');
    if (dept) {
      dept.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (typeof modalOpen === 'function') {
      modalOpen('academicModal');
    } else {
      var el = document.getElementById('academicModal');
      if (el) {
        el.style.display = 'flex';
        requestAnimationFrame(function () { el.classList.add('c-overlay--open'); });
      }
    }
  }

  document.querySelectorAll('.js-role-open').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var raw = btn.getAttribute('data-user');
      if (!raw) return;
      try {
        openRole(JSON.parse(raw), btn);
      } catch (err) {
        console.error('Failed to open role modal:', err);
      }
    });
  });

  document.querySelectorAll('.js-academic-open').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var raw = btn.getAttribute('data-user');
      if (!raw) return;
      try {
        openAcademic(JSON.parse(raw), btn);
      } catch (err) {
        console.error('Failed to open academic modal:', err);
      }
    });
  });

  document.querySelectorAll('.js-confirm-submit[data-confirm]').forEach(function (btn) {
    btn.addEventListener('click', async function (e) {
      e.preventDefault();

      var form = btn.closest('form');
      if (!form) return;

      var message = btn.getAttribute('data-confirm') || 'Are you sure?';
      var title = btn.getAttribute('data-confirm-title') || 'Review account action';
      var subtext = btn.getAttribute('data-confirm-subtext') || 'This will update the selected account immediately.';
      var confirmText = btn.getAttribute('data-confirm-confirm-text') || btn.textContent.trim() || 'Continue';
      var ok = await window.ermsConfirm({
        title: title,
        message: message,
        subtext: subtext,
        confirmText: confirmText,
        cancelText: 'Cancel',
        tone: 'danger'
      });
      if (!ok) return;

      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  });

  document.querySelectorAll('.user-action-form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', async function (e) {
      if (form.dataset.confirmBypass === '1') {
        delete form.dataset.confirmBypass;
        return;
      }

      e.preventDefault();
      var message = form.getAttribute('data-confirm') || 'Are you sure?';
      var title = form.getAttribute('data-confirm-title') || 'Review account action';
      var subtext = form.getAttribute('data-confirm-subtext') || 'This will update the selected account immediately.';
      var ok = await window.ermsConfirm({
        title: title,
        message: message,
        subtext: subtext,
        confirmText: form.getAttribute('data-confirm-confirm-text') || 'Continue',
        cancelText: 'Cancel',
        tone: 'danger'
      });
      if (!ok) return;

      form.dataset.confirmBypass = '1';
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  });
})();
