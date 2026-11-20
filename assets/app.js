// Progressive enhancement only: every page still works with JavaScript off.
// No inline scripts anywhere (the Content-Security-Policy blocks them).
(function () {
  'use strict';
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  // ---- Show / hide password ----
  $$('[data-reveal]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('data-reveal'));
    if (!input) return;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      input.focus();
    });
  });

  // ---- Caps Lock warning on sign-in ----
  var pw = $('#password'), caps = $('#caps-warning');
  if (pw && caps) {
    var capsCheck = function (ev) {
      if (ev.getModifierState) caps.hidden = !ev.getModifierState('CapsLock');
    };
    pw.addEventListener('keydown', capsCheck);
    pw.addEventListener('keyup', capsCheck);
    pw.addEventListener('blur', function () { caps.hidden = true; });
  }

  // ---- Password strength meter (guidance only; the server enforces the rules) ----
  var strengthInput = $('[data-strength]'), bar = $('#meter-bar');
  if (strengthInput && bar) {
    strengthInput.addEventListener('input', function () {
      var v = strengthInput.value, score = 0;
      if (v.length >= 10) score++;
      if (v.length >= 14) score++;
      if (v.length >= 18) score++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
      if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
      if (new Set(v.toLowerCase()).size < 5) score = Math.min(score, 1);
      var levels = ['', 'weak', 'fair', 'good', 'strong', 'strong'];
      bar.style.width = (v ? Math.max(score, 1) * 20 : 0) + '%';
      bar.className = levels[score] || 'weak';
    });
  }

  // ---- "Passwords match" hint ----
  $$('[data-match]').forEach(function (confirmInput) {
    var other = document.getElementById(confirmInput.getAttribute('data-match'));
    var hint = $('#match-hint');
    if (!other || !hint) return;
    var check = function () {
      hint.hidden = !confirmInput.value || confirmInput.value === other.value;
    };
    confirmInput.addEventListener('input', check);
    other.addEventListener('input', check);
  });

  // ---- Confirm before destructive actions, then guard against double submits ----
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
      var sel = $('select[data-autosubmit]', form);
      if (sel) sel.value = sel.getAttribute('data-original') || sel.value;
      return;
    }
    if (form.hasAttribute('data-busy-form')) {
      if (form.getAttribute('data-busy') === '1') { ev.preventDefault(); return; }
      form.setAttribute('data-busy', '1');
      var btn = $('button[type=submit]', form);
      if (btn && btn.getAttribute('data-busy-label')) {
        btn.textContent = btn.getAttribute('data-busy-label');
        btn.setAttribute('aria-disabled', 'true');
      }
    }
  });

  // ---- Role dropdowns save on change (with confirmation) ----
  $$('select[data-autosubmit]').forEach(function (sel) {
    sel.setAttribute('data-original', sel.value);
    sel.addEventListener('change', function () {
      if (sel.form.requestSubmit) sel.form.requestSubmit();
      else sel.form.submit();
    });
  });

  // ---- Copy to clipboard ----
  $$('[data-copy]').forEach(function (btn) {
    var target = document.getElementById(btn.getAttribute('data-copy'));
    if (!target || !navigator.clipboard) { btn.hidden = !navigator.clipboard; return; }
    btn.addEventListener('click', function () {
      navigator.clipboard.writeText(target.textContent.trim()).then(function () {
        btn.textContent = 'Copied';
        setTimeout(function () { btn.textContent = 'Copy'; }, 2000);
      });
    });
  });

  // ---- Instant table search ----
  $$('[data-filter]').forEach(function (input) {
    var rows = $$(input.getAttribute('data-filter'));
    var empty = $('#no-results');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase(), shown = 0;
      rows.forEach(function (row) {
        var hit = !q || (row.getAttribute('data-search') || '').indexOf(q) !== -1;
        row.hidden = !hit;
        if (hit) shown++;
      });
      if (empty) empty.hidden = shown !== 0;
    });
  });

  // ---- Attachment limits: warn before upload (the server checks again) ----
  $$('input[type=file][data-max-files]').forEach(function (input) {
    var problem = input.parentNode.querySelector('.file-problem');
    var maxFiles = parseInt(input.getAttribute('data-max-files'), 10);
    var maxBytes = parseInt(input.getAttribute('data-max-mb'), 10) * 1048576;
    input.addEventListener('change', function () {
      var msg = '';
      var files = Array.prototype.slice.call(input.files || []);
      if (files.length > maxFiles) {
        msg = 'You can attach up to ' + maxFiles + ' files at a time.';
      } else {
        files.some(function (f) {
          if (f.size > maxBytes) { msg = '"' + f.name + '" is larger than ' + (maxBytes / 1048576) + ' MB.'; return true; }
          return false;
        });
      }
      input.setCustomValidity(msg);
      if (problem) { problem.textContent = msg; problem.hidden = !msg; }
    });
  });

  // ---- Mobile menu ----
  var toggle = $('.menu-toggle'), nav = $('#main-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = toggle.getAttribute('aria-expanded') === 'true';
      toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
      nav.classList.toggle('open', !open);
    });
  }

  // ---- Warn before the inactivity sign-out ----
  var idleMin = parseInt(document.body.getAttribute('data-idle-minutes') || '0', 10);
  var keepAliveUrl = document.body.getAttribute('data-keepalive');
  if (idleMin > 2 && keepAliveUrl) {
    var warnTimer, outTimer, banner;
    var schedule = function () {
      clearTimeout(warnTimer); clearTimeout(outTimer);
      warnTimer = setTimeout(showWarning, (idleMin - 2) * 60000);
      outTimer = setTimeout(function () { window.location.reload(); }, idleMin * 60000 + 5000);
    };
    var showWarning = function () {
      if (banner) return;
      banner = document.createElement('div');
      banner.className = 'idle-banner';
      banner.setAttribute('role', 'alertdialog');
      banner.setAttribute('aria-live', 'assertive');
      banner.innerHTML = '<span>You will be signed out in 2 minutes because of inactivity.</span>';
      var stay = document.createElement('button');
      stay.type = 'button';
      stay.className = 'btn';
      stay.textContent = 'Stay signed in';
      stay.addEventListener('click', function () {
        fetch(keepAliveUrl, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
          if (r.status !== 204) { window.location.reload(); return; }
          banner.remove(); banner = null; schedule();
        });
      });
      banner.appendChild(stay);
      document.body.appendChild(banner);
      stay.focus();
    };
    schedule();
  }
})();
