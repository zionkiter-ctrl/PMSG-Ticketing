// Progressive enhancement only: every page still works with JavaScript off.
// No inline scripts anywhere (the Content-Security-Policy blocks them).
(function () {
  'use strict';
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  // Has the person changed this list? With no option marked "selected" in the page, the browser shows the first one,
  // so the first one is the unchanged value (otherwise an untouched list would count as changed and warn on leaving).
  var selectChanged = function (el) {
    var opts = Array.prototype.slice.call(el.options);
    if (!opts.length) return false;
    var hasDefault = opts.some(function (o) { return o.defaultSelected; });
    return opts.some(function (o, i) { return o.selected !== (hasDefault ? o.defaultSelected : i === 0); });
  };

  // ---- Show / hide password ----
  $$('[data-reveal]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('data-reveal'));
    if (!input) return;
    var iconOnly = btn.classList.contains('reveal-icon');   // eye icon: CSS swaps the icon, we swap the label
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      if (iconOnly) btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      else btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      input.focus();
    });
  });

  // ---- Sign in: check for empty boxes before sending (the server checks again) ----
  var loginForm = $('[data-login-form]');
  if (loginForm) {
    var loginFields = $$('#email, #password', loginForm);
    var setFieldError = function (input, show) {
      var box = document.getElementById(input.id + '-error');
      input.classList.toggle('is-invalid', show);
      if (show) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
      if (box) {
        if (show) $('span', box).textContent = box.getAttribute('data-empty-msg');
        box.hidden = !show;
      }
    };
    loginForm.addEventListener('submit', function (ev) {
      var firstEmpty = null;
      loginFields.forEach(function (f) {
        var empty = f.value.trim() === '';
        setFieldError(f, empty);
        if (empty && !firstEmpty) firstEmpty = f;
      });
      if (firstEmpty) { ev.preventDefault(); firstEmpty.focus(); }
    });
    loginFields.forEach(function (f) {
      f.addEventListener('input', function () { if (f.value !== '') setFieldError(f, false); });
    });
  }

  // ---- Sign-in messages: a close button, and success messages close by themselves ----
  $$('.auth-alert').forEach(function (box) {
    var close = $('[data-dismiss-alert]', box);
    var hide = function () {
      box.classList.add('is-leaving');
      setTimeout(function () { box.hidden = true; }, 250);
    };
    if (close) { close.hidden = false; close.addEventListener('click', hide); }
    if (box.hasAttribute('data-autodismiss')) {
      var timer = setTimeout(hide, 6000);
      // Keep it while the person is reading it with the mouse or keyboard.
      box.addEventListener('mouseenter', function () { clearTimeout(timer); });
      box.addEventListener('focusin', function () { clearTimeout(timer); });
    }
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

  // ---- Change password: tick each rule as it is met (guidance only; the server checks again) ----
  $$('[data-pw-rules]').forEach(function (list) {
    var form = list.closest('form'), min = parseInt(list.getAttribute('data-min'), 10) || 0;
    var cur = $('#current', form), nw = $('#new', form), conf = $('#confirm', form);
    if (!nw || !conf) return;
    var mark = function (rule, met) { var li = $('[data-rule="' + rule + '"]', list); if (li) li.classList.toggle('is-met', met); };
    var update = function () {
      mark('length', nw.value.length >= min);
      mark('different', !!nw.value && (!cur || nw.value !== cur.value));
      mark('match', !!conf.value && conf.value === nw.value);
    };
    [cur, nw, conf].forEach(function (el) { if (el) el.addEventListener('input', update); });
    update();
  });

  // ---- Reports: the From / To dates only matter for "Custom dates" (without JavaScript they stay visible) ----
  var periodSelect = $('[data-period-select]');
  if (periodSelect) {
    var showDates = function () {
      $$('[data-custom-dates]').forEach(function (el) { el.hidden = periodSelect.value !== 'custom'; });
      var hint = $('[data-report-filters] .hint');
      if (hint) hint.hidden = true;
    };
    periodSelect.addEventListener('change', function () {
      showDates();
      // A fixed period applies at once (like the Users filter); "Custom dates" waits for the dates and Show.
      if (periodSelect.value !== 'custom' && periodSelect.form) {
        if (periodSelect.form.requestSubmit) periodSelect.form.requestSubmit(); else periodSelect.form.submit();
      }
    });
    showDates();
  }

  // ---- Live bell (module 3): about every 30 s while the page is visible (and at once when you come back to the
  // tab), refresh the unread count, the profile-menu count, the tab title and the bell list, and pop up what is new.
  // The list is only replaced while the bell is closed (nothing moves under the pointer). Nothing pops up for the
  // ticket you are looking at (its chat shows it). Passive: it never keeps an idle person signed in. ----
  var bell = $('[data-bell]');
  if (bell && window.fetch) {
    var pollUrl = bell.getAttribute('data-bell-poll');
    var since = parseInt(bell.getAttribute('data-bell-since') || '0', 10);
    var countEl = $('[data-bell-count]', bell), labelEl = $('[data-bell-label]', bell);
    var bodyEl = $('[data-bell-body]', bell), readAllEl = $('[data-bell-readall]', bell);
    var badgeEl = $('[data-unread-badge]');
    var baseTitle = document.title.replace(/^\(\d+\+?\)\s+/, '');
    var chatLog = $('[data-chat-poll]');   // the ticket page's live conversation shows its own news
    var hereRef = chatLog ? (new URL(chatLog.getAttribute('data-chat-poll'), location.href).searchParams.get('ref') || '') : '';
    var baseline = since, shown = {};       // ids up to the page's start were on the page already; shown = popped
    var EVERY = 30000, timer = 0, busy = false, stopped = false, fails = 0, pending = null;
    var showCount = function (n) {
      if (countEl) { countEl.textContent = n > 9 ? '9+' : String(n); countEl.hidden = n === 0; }
      if (badgeEl) { badgeEl.textContent = String(n); badgeEl.hidden = n === 0; }
      if (labelEl) labelEl.setAttribute('aria-label', 'Notifications, ' + n + ' unread');
      document.title = (n > 0 ? '(' + (n > 99 ? '99+' : n) + ') ' : '') + baseTitle;
    };
    var fillList = function (data) {
      if (bell.open) { pending = data; return; }   // wait until the bell is closed
      pending = null;
      if (bodyEl) bodyEl.innerHTML = data.listHtml || '';
      if (readAllEl) readAllEl.innerHTML = data.readAllHtml || '';
    };
    bell.addEventListener('toggle', function () { if (!bell.open && pending) fillList(pending); });
    // One pop-up card (top centre of the screen): title, text and a link. Stays about 9 s, longer while it is read.
    var noteToast = function (titleText, bodyText, href, linkText, iconEl) {
      var box = $('.toasts');
      if (!box) { box = document.createElement('div'); box.className = 'toasts'; document.body.appendChild(box); }
      var toast = document.createElement('div');
      toast.className = 'toast toast-info toast-note';
      toast.setAttribute('role', 'status');
      toast.setAttribute('data-toast', '');
      var ic = iconEl || $('.bell-btn > .icon', bell);
      if (ic) toast.appendChild(ic.cloneNode(true));
      var msg = document.createElement('span');
      msg.className = 'toast-msg';
      var title = document.createElement('strong');
      var text = document.createElement('span');
      var link = document.createElement('a');
      title.textContent = titleText;
      text.textContent = bodyText;
      link.href = href;
      link.textContent = linkText;
      msg.appendChild(title); msg.appendChild(text); msg.appendChild(link);
      toast.appendChild(msg);
      var close = document.createElement('button');
      close.type = 'button'; close.className = 'toast-close'; close.setAttribute('aria-label', 'Dismiss message');
      close.textContent = '\u00d7';
      close.addEventListener('click', function () { toast.parentNode && toast.parentNode.removeChild(toast); });
      toast.appendChild(close);
      box.appendChild(toast);
      var later = function () {
        if (!toast.isConnected) return;
        if (toast.matches(':hover, :focus-within')) { setTimeout(later, 3000); return; }   // still being read
        toast.parentNode.removeChild(toast);
      };
      setTimeout(later, 9000);
    };
    // Test mailbox (admins, email in test mode): the menu count, and a pop-up when a new email is saved.
    var mailSince = bell.getAttribute('data-mail-since');
    var mailUrl = bell.getAttribute('data-mail-url');
    var mailBadge = $('[data-mail-badge]'), mailCount = $('[data-mail-count]');
    var mailIcon = $('.nav-item[href$="admin/mailbox.php"] > .icon');
    var showMail = function (m) {
      if (mailSince === null || !m) return;
      if (mailBadge) { mailBadge.hidden = !m.count; if (mailCount) mailCount.textContent = m.count >= 99 ? '99+' : String(m.count); }
      if (m.newest && m.newest > mailSince) {
        mailSince = m.newest;
        if (m.count > 0 && !/admin\/mailbox\.php$/.test(location.pathname)) {
          noteToast(m.count === 1 ? 'New email in the Test mailbox' : m.count + ' new emails in the Test mailbox',
            m.subject || '(no subject)', mailUrl, 'Open mailbox', mailIcon);
        }
      }
    };
    var popUp = function (fresh, allUrl, total) {
      var items = fresh.filter(function (f) {
        if (f.id <= baseline || shown[f.id]) return false;
        shown[f.id] = true;
        return !hereRef || f.reference !== hereRef;
      });
      if (!items.length) return;
      if (items.length === 1) {
        noteToast(items[0].title, items[0].message, items[0].url, items[0].reference ? 'Open ticket' : 'View');
      } else {
        noteToast(Math.max(items.length, total || 0) + ' new notifications', items[0].title + ': ' + items[0].message, allUrl, 'View all');
      }
    };
    var schedule = function (ms) { clearTimeout(timer); if (!stopped && !document.hidden) timer = setTimeout(poll, ms); };
    var poll = function () {
      if (busy || stopped || document.hidden) return;
      busy = true;
      var q = '?since=' + since + '&back=' + encodeURIComponent(location.pathname + location.search);
      fetch(pollUrl + q, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) {
          if (r.status === 401) { stopped = true; return null; }
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (data) {
          busy = false; fails = 0;
          if (data) {
            showCount(data.unread || 0);
            fillList(data);
            if (data.fresh && data.fresh.length) popUp(data.fresh, data.allUrl, data.freshCount);
            showMail(data.mail);
            since = Math.max(since, data.latest || 0);
          }
          schedule(EVERY);
        })
        .catch(function () { busy = false; fails++; schedule(Math.min(300000, EVERY * Math.pow(2, fails))); });
    };
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) clearTimeout(timer); else { clearTimeout(timer); poll(); }
    });
    document.addEventListener('pmsg:bell-refresh', function () { clearTimeout(timer); poll(); });
    showCount(parseInt(bell.getAttribute('data-bell-unread') || '0', 10));
    schedule(EVERY);
  }

  // ---- Categories admin (admin/categories.php): Add / Edit in a dialog, and "Find a category". Without
  // JavaScript the Add / Edit links open the same dialog through the page address (?add=1 / ?edit=ID). ----
  var catDialog = $('[data-cat-dialog]');
  if (catDialog && catDialog.showModal) {
    var dForm = $('form', catDialog);
    var dField = function (sel) { return $(sel, catDialog); };
    var cleanUrl = function () {
      var u = new URL(location.href);
      if (u.searchParams.has('add') || u.searchParams.has('edit')) {
        u.searchParams.delete('add'); u.searchParams.delete('edit');
        history.replaceState(null, '', u.pathname + u.search + u.hash);
      }
    };
    var openDialog = function (data) {
      var edit = !!data;
      dField('[data-cat-action]').value = edit ? 'edit' : 'add';
      dField('[data-cat-id]').value = edit ? data.id : 0;
      dField('[data-cat-openfield]').value = edit && data.open ? data.open : 0;
      dField('[data-cat-title]').textContent = edit ? 'Edit category' : 'Add category';
      dField('[data-cat-submit]').textContent = edit ? 'Save' : 'Add category';
      dField('input[name="name"]').value = edit ? data.name : '';
      dField('input[name="description"]').value = edit ? data.description : '';
      dField('input[name="requires_approval"]').checked = edit ? !!data.approval : false;
      dField('[data-cat-approval]').hidden = edit && !!data.heading;
      dField('[data-cat-headingnote]').hidden = !(edit && data.heading);
      $$('.field-error', catDialog).forEach(function (el) { el.remove(); });
      dField('input[name="name"]').removeAttribute('aria-invalid');
      dField('input[name="name"]').removeAttribute('aria-describedby');
      if (catDialog.open) catDialog.close();
      catDialog.showModal();
      dField('input[name="name"]').focus();
    };
    $$('[data-cat-add]').forEach(function (a) {
      a.addEventListener('click', function (ev) { ev.preventDefault(); openDialog(null); });
    });
    $$('[data-cat-edit]').forEach(function (a) {
      a.addEventListener('click', function (ev) {
        ev.preventDefault();
        var menu = a.closest('details'); if (menu) menu.open = false;
        var data = {};
        try { data = JSON.parse(a.getAttribute('data-cat-edit')); } catch (err) { return; }
        data.open = parseInt(a.getAttribute('data-cat-open') || '0', 10);
        var row = a.closest('li.catx'), det = row && $('details.catx-item', row);
        if (!data.open && det && det.open && !a.closest('.catx-sub')) data.open = data.id;
        openDialog(data);
      });
    });
    $$('[data-dialog-close]', catDialog).forEach(function (a) {
      a.addEventListener('click', function (ev) { ev.preventDefault(); catDialog.close(); });
    });
    catDialog.addEventListener('close', cleanUrl);
    var pressedOnBackdrop = false;   // a drag that starts in a field and ends outside must not close it
    catDialog.addEventListener('mousedown', function (ev) { pressedOnBackdrop = ev.target === catDialog; });
    catDialog.addEventListener('click', function (ev) { if (ev.target === catDialog && pressedOnBackdrop) catDialog.close(); });
    if (catDialog.hasAttribute('data-autoshow')) {   // ?add=1 / ?edit=ID / after a mistake: show it as a real dialog
      catDialog.close();
      catDialog.showModal();
      var bad = $('[aria-invalid="true"]', catDialog) || dField('input[name="name"]');
      if (bad) bad.focus();
    }
  }
  $$('input[data-open-main]').forEach(function (inp) {
    inp.form.addEventListener('submit', function () {
      var row = inp.closest('li.catx'), det = row && $('details.catx-item', row);
      inp.value = det && det.open ? inp.getAttribute('data-open-main') : '0';
    });
  });
  // An open row menu lifts its row above the rows below it (also where CSS :has() is missing)
  $$('.catx .row-menu').forEach(function (m) {
    m.addEventListener('toggle', function () {
      var row = m.closest('.catx-sub') || m.closest('.catx');
      if (row) row.classList.toggle('menu-open', m.open);
    });
  });
  var catFind = $('[data-cat-filter]');
  if (catFind) {
    var noMatch = $('[data-cat-nomatch]');
    catFind.addEventListener('input', function () {
      var q = catFind.value.trim().toLowerCase(), shown = 0;
      $$('li.catx').forEach(function (li) {
        var names = li.getAttribute('data-cat-names') || '';
        var hit = !q || names.indexOf(q) >= 0;
        li.hidden = !hit;
        if (hit) shown++;
        var own = ($('.catx-row .catx-name', li) || {}).textContent || '';
        var det = $('details.catx-item', li);
        var bySub = !!(q && hit && own.toLowerCase().indexOf(q) < 0);   // found in a sub-category: show it open
        if (det && bySub && !det.open) { det.open = true; det.setAttribute('data-search-opened', ''); }
        else if (det && !bySub && det.hasAttribute('data-search-opened')) { det.open = false; det.removeAttribute('data-search-opened'); }
      });
      if (noMatch) noMatch.hidden = shown > 0;
    });
  }

  // ---- Dialogs (<dialog data-modal>), e.g. User management. Openers: [data-modal-open="<dialog id>"] with
  // data-modal-mode (shown titles / action from "mode:value,mode:value" lists) and data-modal-fill (JSON: field name
  // -> value; [data-modal-text="key"] gets the text). Without JavaScript the openers are plain links to a page
  // address that shows the same dialog. Closes with Escape, Cancel / ×, or a click on the dimmed background. ----
  $$('dialog[data-modal]').forEach(function (dlg) {
    if (!dlg.showModal) return;
    var params = (dlg.getAttribute('data-modal-params') || '').split(',').filter(Boolean);
    var pick = function (list, mode) {
      var out = null;
      list.split(',').forEach(function (pair) { var i = pair.indexOf(':'); if (pair.slice(0, i) === mode) out = pair.slice(i + 1); });
      return out;
    };
    var syncRole = function () {   // fields that only apply to one role (support team: agents)
      var r = $('input[name="role"]:checked', dlg);
      $$('[data-role-only]', dlg).forEach(function (el) { el.hidden = !r || el.getAttribute('data-role-only') !== r.value; });
    };
    $$('input[name="role"]', dlg).forEach(function (r) { r.addEventListener('change', syncRole); });
    var syncTeam = function () {   // Expertise: only the chosen support team's categories ("All teams": every team)
      var t = $('select[name="support_group"]', dlg);
      $$('[data-team-only]', dlg).forEach(function (el) { el.hidden = !!(t && t.value && el.getAttribute('data-team-only') !== t.value); });
    };
    $$('select[name="support_group"]', dlg).forEach(function (t) { t.addEventListener('change', syncTeam); });
    var cleanUrl = function () {
      var u = new URL(location.href), changed = false;
      params.forEach(function (p) { if (u.searchParams.has(p)) { u.searchParams.delete(p); changed = true; } });
      if (changed) history.replaceState(null, '', u.pathname + u.search + u.hash);
    };
    var open = function (mode, data) {
      if (mode) {
        $$('[data-modal-title]', dlg).forEach(function (el) { var v = pick(el.getAttribute('data-modal-title'), mode); if (v !== null) el.textContent = v; });
        $$('[data-modal-mode-field]', dlg).forEach(function (el) { var v = pick(el.getAttribute('data-modal-mode-field'), mode); if (v !== null) el.value = v; });
        // Parts for one mode only (e.g. the department code can only be typed when adding): hidden and switched off otherwise
        $$('[data-modal-only]', dlg).forEach(function (el) {
          var off = el.getAttribute('data-modal-only') !== mode;
          el.hidden = off;
          $$('input, select, textarea', el).forEach(function (f) { f.disabled = off; });
        });
      }
      $$('[aria-invalid="true"]', dlg).forEach(function (el) { el.removeAttribute('aria-invalid'); });
      Object.keys(data || {}).forEach(function (key) {
        $$('[name="' + key + '"]', dlg).forEach(function (el) {
          if (el.type === 'radio') { el.checked = String(el.value) === String(data[key]); }
          else if (el.type === 'checkbox') {   // a list (name="x[]"): ticked when its value is in the list
            el.checked = Array.isArray(data[key]) ? data[key].map(String).indexOf(el.value) >= 0 : !!data[key];
          }
          else if (el.tagName === 'SELECT') {
            $$('option[data-modal-extra]', el).forEach(function (o) { o.remove(); });
            var has = $$('option', el).some(function (o) { return o.value === String(data[key]); });
            if (!has && data[key + '_label']) {   // a value that can no longer be chosen (e.g. a switched-off department)
              var o = document.createElement('option');
              o.value = data[key]; o.textContent = data[key + '_label']; o.setAttribute('data-modal-extra', '');
              el.appendChild(o);
            }
            el.value = data[key];
          } else { el.value = data[key]; }
        });
        $$('[data-modal-text="' + key + '"]', dlg).forEach(function (el) { el.textContent = data[key]; });
      });
      $$('select[data-modal-hide-own] option', dlg).forEach(function (o) {   // not the person themselves
        o.hidden = o.disabled = !!(data && data.user_id && o.value === String(data.user_id));
      });
      if (data && 'self' in data) {   // your own role cannot be changed
        $$('input[name="role"]', dlg).forEach(function (r) { r.disabled = !!data.self && !r.checked; });
      }
      $$('.field-error', dlg).forEach(function (el) { el.remove(); });
      syncRole();
      syncTeam();
      if (dlg.open) dlg.close();
      dlg.showModal();
      var first = $('input:not([type=hidden]):not([disabled]), select', dlg);
      if (first) first.focus();
    };
    $$('[data-modal-open="' + dlg.id + '"]').forEach(function (a) {
      a.addEventListener('click', function (ev) {
        ev.preventDefault();
        var menu = a.closest('details[data-dropdown]'); if (menu) menu.open = false;
        var data = {};
        try { data = JSON.parse(a.getAttribute('data-modal-fill') || '{}'); } catch (err) { data = {}; }
        opener = menu ? menu.querySelector('summary') : a;   // focus goes back here when the dialog closes
        open(a.getAttribute('data-modal-mode'), data);
      });
    });
    $$('[data-modal-close]', dlg).forEach(function (a) {
      a.addEventListener('click', function (ev) { ev.preventDefault(); dlg.close(); });
    });
    var pressed = false;
    dlg.addEventListener('mousedown', function (ev) { pressed = ev.target === dlg; });
    dlg.addEventListener('click', function (ev) { if (ev.target === dlg && pressed) dlg.close(); });
    var opener = null;
    dlg.addEventListener('close', function () {
      cleanUrl();
      if (opener && document.contains(opener)) opener.focus();
      opener = null;
    });
    syncRole();
    if (dlg.hasAttribute('data-autoshow')) {   // shown by the page (address or after a mistake): make it a real dialog
      dlg.close();
      dlg.showModal();
      var bad = $('[aria-invalid="true"], input:not([type=hidden]):not([disabled])', dlg);
      if (bad) bad.focus();
    }
  });

  // ---- Pop-up messages: show the close button (CSS fades normal messages out by itself) ----
  $$('[data-toast-close]').forEach(function (btn) {
    btn.hidden = false;
    btn.addEventListener('click', function () {
      var toast = btn.closest('[data-toast]');
      if (toast) toast.remove();
    });
  });

  // ---- Links that open a folded <details> (e.g. "Still a problem?" -> reopen box) ----
  function openDetails(id) {
    var box = document.getElementById(id);
    if (!box || box.tagName !== 'DETAILS') return;
    box.open = true;
    var field = $('textarea, input:not([type=hidden])', box);
    if (field) field.focus({ preventScroll: true });
    box.scrollIntoView({ block: 'start', behavior: 'smooth' });
  }
  $$('[data-open-details]').forEach(function (link) {
    link.addEventListener('click', function (ev) {
      ev.preventDefault();
      openDetails(link.getAttribute('data-open-details'));
    });
  });
  if (location.hash.length > 1) openDetails(location.hash.slice(1));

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
      if (ev.defaultPrevented) return;   // e.g. the sign-in check found an empty box
      if (form.getAttribute('data-busy') === '1') { ev.preventDefault(); return; }
      form.setAttribute('data-busy', '1');
      var btn = (ev.submitter && ev.submitter.tagName === 'BUTTON') ? ev.submitter : $('button[type=submit]', form);
      if (btn && btn.getAttribute('data-busy-label')) {
        var label = $('span', btn);   // buttons with an icon keep their layout; CSS shows a spinner
        if (label) {
          btn.setAttribute('data-idle-label', label.textContent);
          label.textContent = btn.getAttribute('data-busy-label');
        } else {
          btn.textContent = btn.getAttribute('data-busy-label');
        }
        btn.classList.add('is-busy');
        btn.setAttribute('aria-disabled', 'true');
      }
    }
  });

  // ---- Coming back with the browser's Back button: un-freeze buttons left in the "busy" state ----
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) return;
    $$('form[data-busy="1"]').forEach(function (form) {
      form.removeAttribute('data-busy');
      var btn = $('button.is-busy', form), label = btn && $('span', btn);
      if (!btn) return;
      if (label && btn.getAttribute('data-idle-label')) label.textContent = btn.getAttribute('data-idle-label');
      btn.classList.remove('is-busy');
      btn.removeAttribute('aria-disabled');
    });
  });

  // ---- Table rows that open a page when clicked anywhere (the link inside still works by keyboard) ----
  document.addEventListener('click', function (ev) {
    var row = ev.target.closest && ev.target.closest('tr[data-href]');
    if (!row || ev.target.closest('a, button, input, select, textarea, label')) return;
    if (window.getSelection && String(window.getSelection())) return;   // selecting text, not clicking
    window.location.href = row.getAttribute('data-href');
  });

  // ---- Confirm one particular submit button (e.g. "Don't approve") ----
  $$('[data-confirm-click]').forEach(function (btn) {
    btn.addEventListener('click', function (ev) {
      if (!window.confirm(btn.getAttribute('data-confirm-click'))) ev.preventDefault();
    });
  });

  // ---- Role dropdowns save on change (with confirmation) ----
  $$('select[data-autosubmit]').forEach(function (sel) {
    sel.setAttribute('data-original', sel.value);
    sel.addEventListener('change', function () {
      if (sel.form.requestSubmit) sel.form.requestSubmit();
      else sel.form.submit();
    });
  });

  // ---- Knowledge base suggestions while the subject is typed (Create New Ticket, migration 014) ----
  var kbBox = $('[data-kb-suggest]');
  var kbSubject = $('#subject');
  if (kbBox && kbSubject && window.fetch) {
    var kbList = $('[data-kb-suggest-list]', kbBox), kbTimer = null, kbLast = '';
    var kbAsk = function () {
      var q = kbSubject.value.trim();
      if (q.length < 4) { kbBox.hidden = true; kbLast = ''; return; }
      if (q === kbLast) return;
      kbLast = q;
      fetch(kbBox.getAttribute('data-kb-suggest') + '?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : { articles: [] }; })
        .then(function (data) {
          if (q !== kbLast) return;   // a newer question is on its way
          kbList.textContent = '';
          (data.articles || []).forEach(function (a) {
            var li = document.createElement('li');
            var link = document.createElement('a');
            link.href = a.url; link.target = '_blank'; link.rel = 'noopener';
            link.textContent = a.title;
            var snip = document.createElement('span');
            snip.className = 'muted small';
            snip.textContent = a.snippet;
            li.appendChild(link); li.appendChild(snip);
            kbList.appendChild(li);
          });
          kbBox.hidden = !kbList.children.length;
        })
        .catch(function () { kbBox.hidden = true; });
    };
    kbSubject.addEventListener('input', function () { clearTimeout(kbTimer); kbTimer = setTimeout(kbAsk, 400); });
    kbAsk();
  }

  // ---- Live word count for a field with a word target (data-word-count; not used at the moment) ----
  $$('[data-word-count]').forEach(function (out) {
    var field = document.getElementById(out.getAttribute('data-word-count'));
    if (!field) return;
    var need = 50;
    var show = function () {
      var n = field.value.trim() === '' ? 0 : field.value.trim().split(/\s+/).length;
      out.textContent = n + ' of ' + need + ' words' + (n >= need ? ' ✓' : '');
    };
    field.addEventListener('input', show);
    show();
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

  // ---- Dashboard banner: live clock (the server shows the time the page was made; this keeps it current) ----
  var clock = $('[data-clock]');
  if (clock) {
    var clockText = $('span', clock);
    var tick = function () {
      var now = new Date();
      clockText.textContent = now.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
      clock.setAttribute('datetime', now.toTimeString().slice(0, 5));
    };
    tick();
    setInterval(tick, 15000);
  }

  // ---- Help centre: search the answers as you type (without JavaScript every answer is listed) ----
  var helpSearch = $('[data-help-search]');
  if (helpSearch) {
    helpSearch.hidden = false;
    var helpInput = $('input[type=search]', helpSearch), helpNone = $('[data-help-none]');
    var faqs = $$('[data-faq]');
    helpInput.addEventListener('input', function () {
      var words = helpInput.value.toLowerCase().split(/\s+/).filter(Boolean);
      var shown = 0;
      faqs.forEach(function (f) {
        var text = f.textContent.toLowerCase();
        var hit = words.every(function (w) { return text.indexOf(w) >= 0; });
        f.hidden = !hit;
        f.open = words.length > 0 && hit;      // open the matches so the answer is visible
        if (hit) shown++;
      });
      $$('[data-help-topic]').forEach(function (s) { s.hidden = !$$('[data-faq]', s).some(function (f) { return !f.hidden; }); });
      helpNone.hidden = shown > 0;
    });
  }

  // ---- Queue filters apply as soon as a choice changes (UI-REVIEW item 3). Search still uses Enter. ----
  $$('form[data-autofilter]').forEach(function (form) {
    var apply = $('[data-autofilter-apply]', form);
    if (apply) apply.hidden = true;
    $$('select', form).forEach(function (sel) {
      sel.addEventListener('change', function () { form.submit(); });
    });
  });

  // ---- Boxes that fold on phones (ticket Details, queue filters): open on wide screens, closed on phones ----
  if (window.matchMedia && window.matchMedia('(max-width: 820px)').matches) {
    $$('details[data-fold-mobile]').forEach(function (d) { d.open = false; });
  }

  // ---- "Reply to ..." and other next-step links: put the cursor in the right box ----
  $$('[data-focus-target]').forEach(function (a) {
    a.addEventListener('click', function () {
      var el = document.getElementById(a.getAttribute('data-focus-target'));
      if (el) setTimeout(function () { el.focus(); }, 50);
    });
  });

  // ---- Tab rows that scroll sideways on phones: fade the edge while there is more (UI-REVIEW E11) ----
  $$('.tabs').forEach(function (tabs) {
    var update = function () {
      var more = tabs.scrollWidth - tabs.clientWidth - tabs.scrollLeft > 4;
      tabs.classList.toggle('has-more', more);
    };
    tabs.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
    var cur = $('[aria-current="page"]', tabs);
    // Bring the current tab fully into view (only when it is not), measured inside the tab row; again once the
    // web font has loaded, because the tab widths change then.
    var showCurrent = function () {
      if (!cur || tabs.scrollWidth <= tabs.clientWidth) return;
      var tr = tabs.getBoundingClientRect(), cr = cur.getBoundingClientRect();
      if (cr.right > tr.right) tabs.scrollLeft += cr.right - tr.right + 16;
      else if (cr.left < tr.left) tabs.scrollLeft -= tr.left - cr.left + 16;
      update();
    };
    showCurrent();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(showCurrent);
  });

  // ---- Form mistakes: go to the field that needs fixing (message under the field, UI-REVIEW E5) ----
  var focusError = function () {
    var bad = $('[aria-invalid="true"]');
    var target = bad && bad.tagName === 'FIELDSET' ? $('input', bad) : bad;
    var msg = $('.field-error');
    if (!target && msg) target = msg.previousElementSibling;
    if (!target) return;
    (msg || target).scrollIntoView({ block: 'center' });
    try { target.focus({ preventScroll: true }); } catch (err) { target.focus(); }
  };
  if ($('.field-error')) focusError();
  $$('[data-jump-error]').forEach(function (a) {
    a.addEventListener('click', function (ev) { ev.preventDefault(); focusError(); });
  });

  // ---- Attachments: picker + drag-and-drop + paste (Ctrl+V), listed with a remove button (Part C) ----
  // The chosen files live in the normal <input type=file>, so the form posts them exactly as before and the server
  // checks type and size again. Without JavaScript (or an old browser) the plain picker is used.
  var canSetFiles = (function () {
    try { var dt = new DataTransfer(); return !!dt.items; } catch (err) { return false; }
  })();
  var fmtSize = function (b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : (b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' bytes'); };
  $$('[data-file-field]').forEach(function (field) {
    var input = $('input[type=file]', field);
    var problem = $('.file-problem', field), list = $('[data-file-list]', field), status = $('[data-file-status]', field);
    var drop = $('[data-file-drop]', field);
    var maxFiles = parseInt(input.getAttribute('data-max-files'), 10);
    var maxBytes = parseInt(input.getAttribute('data-max-mb'), 10) * 1048576;
    var allowed = (input.getAttribute('accept') || '').toLowerCase().split(',');
    var files = [];          // what will be sent
    var setting = false;     // true while this script changes input.files itself

    var check = function () {
      var msg = '';
      if (files.length > maxFiles) {
        msg = 'You can attach up to ' + maxFiles + ' files at a time. Remove ' + (files.length - maxFiles) + '.';
      } else {
        files.some(function (f) {
          var ext = '.' + (f.name.split('.').pop() || '').toLowerCase();
          if (allowed.indexOf(ext) < 0) { msg = '"' + f.name + '" is not a file type you can attach.'; return true; }
          if (f.size > maxBytes) { msg = '"' + f.name + '" is larger than ' + (maxBytes / 1048576) + ' MB.'; return true; }
          return false;
        });
      }
      input.setCustomValidity(msg);
      if (problem) { problem.textContent = msg; problem.hidden = !msg; }
    };
    var render = function () {
      if (!list) return;
      list.innerHTML = '';
      files.forEach(function (f, i) {
        var li = document.createElement('li');
        var name = document.createElement('span');
        name.className = 'file-name';
        name.textContent = f.name;
        var size = document.createElement('span');
        size.className = 'muted small';
        size.textContent = fmtSize(f.size);
        var rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'file-remove';
        rm.setAttribute('aria-label', 'Remove ' + f.name);
        rm.textContent = '×';
        rm.addEventListener('click', function () {
          files.splice(i, 1);
          sync();
          if (status) status.textContent = f.name + ' removed.';
          input.focus();
        });
        li.appendChild(name); li.appendChild(size); li.appendChild(rm);
        list.appendChild(li);
      });
      list.hidden = files.length === 0;
    };
    var sync = function () {     // files[] -> the real input, then check and list
      if (canSetFiles) {
        var dt = new DataTransfer();
        files.forEach(function (f) { dt.items.add(f); });
        setting = true;
        input.files = dt.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        setting = false;
      }
      check();
      render();
    };
    var add = function (newFiles, how) {
      var added = [];
      Array.prototype.forEach.call(newFiles, function (f) {
        var dupe = files.some(function (g) { return g.name === f.name && g.size === f.size; });
        if (!dupe) { files.push(f); added.push(f.name); }
      });
      sync();
      if (status && added.length) status.textContent = added.join(', ') + ' added' + (how ? ' (' + how + ')' : '') + '.';
    };

    input.addEventListener('change', function () {
      if (setting) return;
      if (canSetFiles) {
        add(input.files, '');            // the picker adds to the files already chosen
      } else {
        files = Array.prototype.slice.call(input.files || []);
        check(); render();
      }
    });
    if (!canSetFiles) return;            // old browser: plain picker with the limits check only

    var hint = $('[data-drop-hint]', field);
    if (hint) hint.hidden = false;
    field.classList.add('file-field-enhanced');
    drop = field.closest('[data-drop-zone]') || drop;   // chat composer: drop files anywhere on it
    ['dragenter', 'dragover'].forEach(function (type) {
      drop.addEventListener(type, function (ev) {
        if (!ev.dataTransfer || Array.prototype.indexOf.call(ev.dataTransfer.types || [], 'Files') < 0) return;
        ev.preventDefault();
        drop.classList.add('is-dragover');
      });
    });
    ['dragleave', 'dragend', 'drop'].forEach(function (type) {
      drop.addEventListener(type, function () { drop.classList.remove('is-dragover'); });
    });
    drop.addEventListener('drop', function (ev) {
      if (!ev.dataTransfer || !ev.dataTransfer.files.length) return;
      ev.preventDefault();
      add(ev.dataTransfer.files, 'dropped');
    });

    // Paste anywhere in this form (e.g. in the message box): pasted files and screenshots are attached.
    var form = input.form;
    if (form) {
      form.addEventListener('paste', function (ev) {
        var cd = ev.clipboardData;
        if (!cd || !cd.files || !cd.files.length) return;
        var stamp = new Date().toISOString().replace(/[-:]/g, '').replace('T', '-').slice(0, 15);
        var pasted = Array.prototype.map.call(cd.files, function (f, i) {
          if (/^image\//.test(f.type) && (!f.name || /^image\.\w+$/i.test(f.name))) {   // a screenshot has no real name
            var ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            return new File([f], 'screenshot-' + stamp + (i ? '-' + (i + 1) : '') + '.' + ext, { type: f.type });
          }
          return f;
        });
        if (!(cd.getData && cd.getData('text/plain'))) ev.preventDefault();   // keep pasted text working
        add(pasted, 'pasted');
      });
    }
  });

  // ---- Ticket conversation (tickets/view.php): newest message in view, a message box that grows as you type,
  // Ctrl/Cmd + Enter sends ----
  $$('[data-chat-log]').forEach(function (log) {
    if (!location.hash || location.hash === '#reply') log.scrollTop = log.scrollHeight;
  });
  // Live chat: while the page is open and visible, ask every 5 s for the conversation (tickets/messages.php) and
  // add only the items not shown yet (each has a data-key). Following along at the bottom: it scrolls with the
  // new message; scrolled up to read: a "New messages" pill instead. Paused while the tab is hidden, slower after
  // errors, stopped when signed out. The poll is "passive": it does not keep an idle person signed in.
  $$('[data-chat-poll]').forEach(function (log) {
    var url = log.getAttribute('data-chat-poll'), status = log.getAttribute('data-status');
    var list = $('[data-chat-list]', log), pill = $('[data-chat-new]', log), panel = log.closest('.chat');
    var countEl = panel ? $('[data-chat-count]', panel) : null, updated = panel ? $('[data-chat-updated]', panel) : null;
    if (!list || !window.fetch) return;
    var timer = 0, busy = false, stopped = false, fails = 0, EVERY = 5000;
    var scrolls = function () { return log.scrollHeight > log.clientHeight + 2; };   // phones: the page scrolls instead
    var atBottom = function () {
      return scrolls() ? log.scrollHeight - log.clientHeight - log.scrollTop < 80
                       : log.getBoundingClientRect().bottom <= window.innerHeight + 80;
    };
    var toBottom = function (last) {
      if (scrolls()) log.scrollTo({ top: log.scrollHeight, behavior: 'smooth' });
      else if (last) last.scrollIntoView({ behavior: 'smooth', block: 'end' });
      if (pill) pill.hidden = true;
    };
    var schedule = function (ms) { clearTimeout(timer); if (!stopped && !document.hidden) timer = setTimeout(poll, ms); };
    var apply = function (data) {
      var tpl = document.createElement('template');
      tpl.innerHTML = data.html || '';
      var have = {};
      $$('[data-key]', list).forEach(function (li) { have[li.getAttribute('data-key')] = true; });
      var wasBottom = atBottom(), added = [], mine = false;
      Array.prototype.slice.call(tpl.content.children).forEach(function (li) {
        var key = li.getAttribute('data-key');
        if (!key || have[key]) return;
        li.classList.add('is-new');
        list.appendChild(li);
        added.push(li);
        if (li.hasAttribute('data-mine')) mine = true;
      });
      if (added.length) {
        document.dispatchEvent(new Event('pmsg:bell-refresh'));   // seen here: the bell count drops at once
        if (countEl && data.countText) countEl.textContent = data.countText;
        if (wasBottom || mine) toBottom(added[added.length - 1]);
        else if (pill) pill.hidden = false;
      }
      if (data.status && data.status !== 'resolved' && data.status !== 'closed') {   // reopened: no solution any more
        $$('.msg-solution', list).forEach(function (li) {
          li.classList.remove('msg-solution');
          $$('.msg-tag-solution', li).forEach(function (tag) { tag.remove(); });
        });
      }
      if (updated && data.status && data.status !== status) {
        var txt = $('[data-chat-updated-text]', updated);
        if (txt) txt.textContent = 'This ticket is now "' + data.statusLabel + '". Reload to see the latest options.';
        updated.hidden = false;
      }
    };
    var poll = function () {
      if (busy || stopped || document.hidden) return;
      busy = true;
      fetch(url + '&seen=1', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) {
          if (r.status === 401 || r.status === 404) { stopped = true; return null; }
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (data) { busy = false; fails = 0; if (data) apply(data); schedule(EVERY); })
        .catch(function () { busy = false; fails++; schedule(Math.min(60000, EVERY * Math.pow(2, fails))); });
    };
    if (pill) pill.addEventListener('click', function () { toBottom($('li:last-child', list)); });
    log.addEventListener('scroll', function () { if (pill && !pill.hidden && atBottom()) pill.hidden = true; });
    window.addEventListener('scroll', function () { if (pill && !pill.hidden && !scrolls() && atBottom()) pill.hidden = true; }, { passive: true });
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) clearTimeout(timer); else { clearTimeout(timer); poll(); }   // back on the tab: catch up at once
    });
    schedule(EVERY);
  });
  // Ticket page, staff (module 1): resolving needs a solution note. In the Manage box the note opens (and becomes
  // required) when "Resolved" is chosen; in the message box a hint says the reply is the solution note. Without
  // JavaScript the note field is simply always shown, and the server checks it either way.
  $$('[data-resolve-select]').forEach(function (sel) {
    var box = $('[data-resolve-note]', sel.form);
    if (!box) return;
    var ta = $('textarea', box);
    var sync = function () {
      var on = sel.value === 'resolved';
      box.hidden = !on;
      if (ta) ta.required = on;
      if (on && ta && document.activeElement === sel) ta.focus();
    };
    sel.addEventListener('change', sync);
    sync();
  });
  $$('[data-composer-status]').forEach(function (sel) {
    var form = sel.form, hint = $('[data-composer-resolve]', form), body = $('textarea[name="body"]', form);
    var internal = $('input[name="internal"]', form);
    var original = body ? body.getAttribute('placeholder') : '';
    var sync = function () {
      var on = sel.value === 'resolved';
      if (hint) hint.hidden = !on;
      if (body) body.setAttribute('placeholder', on ? 'What was done to fix it… (the requester reads this)' : original);
      if (on && internal && internal.checked) internal.checked = false;   // a solution note is never internal
    };
    sel.addEventListener('change', sync);
    if (internal) internal.addEventListener('change', function () { if (internal.checked && sel.value === 'resolved') sel.value = ''; sync(); });
    sync();
  });

  $$('textarea[data-autogrow]').forEach(function (ta) {
    var grow = function () {
      ta.style.height = 'auto';
      ta.style.height = Math.min(ta.scrollHeight + 2, 260) + 'px';
    };
    ta.addEventListener('input', grow);
    grow();
  });
  $$('textarea[data-send-shortcut]').forEach(function (ta) {
    ta.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter' || !(ev.ctrlKey || ev.metaKey) || !ta.form) return;
      ev.preventDefault();
      var btn = $('button[type=submit].btn-send', ta.form);
      if (ta.form.requestSubmit) ta.form.requestSubmit(btn || undefined); else if (btn) btn.click();
    });
  });

  // ---- Saved replies (module 10): picking one puts its text in the message box, ready to edit. Nothing is sent. ----
  // Text already in the box is kept; the reply goes after it. The hidden canned_id lets the server count its use.
  $$('select[data-canned-pick]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      var ta = document.getElementById(sel.getAttribute('data-canned-target'));
      if (!opt || !opt.value || !ta) return;
      var text = opt.getAttribute('data-canned-text') || '';
      var current = ta.value.replace(/\s+$/, '');
      ta.value = current ? current + '\n\n' + text : text;
      var id = sel.form && $('[data-canned-id]', sel.form);
      if (id) id.value = opt.value;
      sel.value = '';
      ta.dispatchEvent(new Event('input', { bubbles: true }));   // grows the box
      ta.focus();
      ta.setSelectionRange(ta.value.length, ta.value.length);
    });
  });

  // ---- Warn before leaving a page with text that was not sent (Part C) ----
  // Forms with data-warn-unsaved: new ticket, reply, reopen. No warning once the form is sent or saved as a draft.
  // data-warn-unsaved="dirty": the page came back with a mistake, so its text is not sent yet either.
  var unsavedForms = $$('form[data-warn-unsaved]');
  if (unsavedForms.length) {
    var leaving = false;
    var isDirty = function (form) {
      if (form.getAttribute('data-warn-unsaved') === 'dirty') return true;
      var all = form.hasAttribute('data-warn-all-fields');   // settings forms: numbers, times, ticks and lists too
      return $$('textarea, input[type=text], input[type=search], input[type=file]' + (all ? ', input[type=number], input[type=time]' : ''), form).some(function (el) {
        if (el.type === 'file') return el.files && el.files.length > 0;
        return el.value.trim() !== el.defaultValue.trim();
      }) || (all && ($$('input[type=checkbox]', form).some(function (el) { return el.checked !== el.defaultChecked; })
        || $$('select', form).some(selectChanged)));
    };
    window.addEventListener('beforeunload', function (ev) {
      if (leaving) return;
      if (unsavedForms.some(isDirty)) {
        ev.preventDefault();
        ev.returnValue = '';    // the browser shows its own "Leave site? Changes may not be saved" box
      }
    });
    document.addEventListener('submit', function (ev) {
      if (!ev.defaultPrevented && unsavedForms.indexOf(ev.target) >= 0) leaving = true;
    });
  }

  // ---- Settings > Traffic light colours: the preview badge follows the chosen colour ----
  var lightNames = { red: 'Red: urgent', yellow: 'Yellow: normal', green: 'Green: can wait' };
  $$('select[data-light-pick]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var badge = $('#' + sel.getAttribute('data-light-pick') + ' .badge-prio');
      if (!badge || !lightNames[sel.value]) return;
      badge.classList.remove('badge-light-red', 'badge-light-yellow', 'badge-light-green');
      badge.classList.add('badge-light-' + sel.value);
      badge.setAttribute('data-light', sel.value);
      badge.setAttribute('title', lightNames[sel.value]);
    });
  });

  // ---- Roles & permissions: ticking a box ticks what it needs; unticking one unticks what depends on it ----
  // (e.g. Export needs View). The server applies the same rule (permission_normalize()). Counts unsaved changes.
  var permForm = $('[data-perm-grid]');
  if (permForm) {
    var permBoxes = $$('input[data-perm]', permForm);
    var permBox = function (key) { return $('input[data-perm="' + key + '"]', permForm); };
    var permNeeds = function (el) { return (el.getAttribute('data-needs') || '').split(' ').filter(Boolean); };
    var permOn = function (el) {
      permNeeds(el).forEach(function (k) {
        var b = permBox(k);
        if (b && !b.checked) { b.checked = true; permOn(b); }
      });
    };
    var permOff = function (key) {
      permBoxes.forEach(function (b) {
        if (b.checked && permNeeds(b).indexOf(key) >= 0) { b.checked = false; permOff(b.getAttribute('data-perm')); }
      });
    };
    var permPending = $('[data-perm-pending]', permForm);
    var permCount = function () {
      if (!permPending) return;
      var n = permBoxes.filter(function (b) { return b.checked !== b.defaultChecked; }).length;
      permPending.textContent = n ? n + (n === 1 ? ' unsaved change' : ' unsaved changes') : '';
      var bar = $('[data-perm-savebar]', permForm);
      if (bar) bar.classList.toggle('is-dirty', n > 0);
    };
    permForm.addEventListener('change', function (ev) {
      var el = ev.target;
      if (!el.matches || !el.matches('input[data-perm]')) return;
      if (el.checked) permOn(el); else permOff(el.getAttribute('data-perm'));
      permCount();
    });
    permForm.addEventListener('reset', function () { setTimeout(permCount, 0); });
  }

  // ---- New ticket: team → request type → category → sub-category ----
  // Each step only lists what fits the step above it; changing a step clears everything below it.
  // The server checks the same chain again (tickets/new.php, resolve_request()).
  var requestForm = $('[data-request-form]');
  if (requestForm) {
    var catalog = {};
    try { catalog = JSON.parse(requestForm.getAttribute('data-catalog') || '{}'); } catch (err) { catalog = {}; }
    var step = function (name) { return $('[data-step="' + name + '"]', requestForm); };
    var catSelect = $('#category', requestForm), subSelect = $('#subcategory', requestForm);
    var catLabel = $('[data-category-label]', requestForm), catHint = $('[data-category-hint]', requestForm);
    var note = $('[data-approval-note]', requestForm);
    var checked = function (name) {
      var r = $('input[name="' + name + '"]:checked', requestForm);
      return r ? r.value : '';
    };
    var option = function (value, text) {
      var o = document.createElement('option');
      o.value = value; o.textContent = text;
      return o;
    };
    var groupTypes = {};
    try { groupTypes = JSON.parse(requestForm.getAttribute('data-group-types') || '{}'); } catch (err) { groupTypes = {}; }
    var currentGroup = function () { return checked('support_group'); };
    var typesFor = function (g) { return groupTypes[g] || []; };
    var currentType = function () {
      var types = typesFor(currentGroup());
      if (types.length === 1) return types[0];   // e.g. CCG and TSG only take service requests
      var t = checked('request_type');
      return types.indexOf(t) >= 0 ? t : '';
    };
    var categoryList = function () {
      var g = currentGroup(), t = currentType();
      return (g && t && catalog[g] && catalog[g][t]) || [];
    };
    var findCategory = function () {
      var id = parseInt(catSelect.value, 10);
      return categoryList().filter(function (c) { return c.id === id; })[0] || null;
    };

    var fillCategories = function () {
      var keep = catSelect.value;
      catSelect.innerHTML = '';
      catSelect.appendChild(option('0', 'Choose a category…'));
      categoryList().forEach(function (c) { catSelect.appendChild(option(String(c.id), c.name)); });
      catSelect.value = $('option[value="' + keep + '"]', catSelect) ? keep : '0';
    };
    var fillSubcategories = function (cat) {
      var keep = subSelect.value;
      subSelect.innerHTML = '';
      subSelect.appendChild(option('0', 'Choose a sub-category…'));
      if (cat) {
        [[false, 'No approval needed'], [true, 'IT Manager/Admin approval required']].forEach(function (pair) {
          var items = cat.children.filter(function (ch) { return ch.approval === pair[0]; });
          if (!items.length) return;
          var og = document.createElement('optgroup');
          og.label = pair[1];
          items.forEach(function (ch) { og.appendChild(option(String(ch.id), ch.name)); });
          subSelect.appendChild(og);
        });
      }
      subSelect.value = $('option[value="' + keep + '"]', subSelect) ? keep : '0';
    };

    // Clear everything below the step that changed.
    var clearBelow = function (changed) {
      if (changed === 'group') {
        $$('input[name="request_type"]', requestForm).forEach(function (r) { r.checked = false; });
      }
      if (changed === 'group' || changed === 'type') catSelect.value = '0';
      if (changed !== 'subcategory') subSelect.value = '0';
    };

    var summary = $('[data-request-summary]');
    var currentApproval = null;
    var setSummary = function (key, text, badgeClass) {
      var dd = summary ? $('[data-sum="' + key + '"]', summary) : null;
      if (!dd) return;
      dd.innerHTML = '';
      if (!text) {
        var none = document.createElement('span');
        none.className = 'muted';
        none.textContent = 'Not chosen yet';
        dd.appendChild(none);
      } else if (badgeClass) {
        var b = document.createElement('span');
        b.className = 'badge ' + badgeClass;
        b.textContent = text;
        dd.appendChild(b);
      } else {
        dd.textContent = text;
      }
    };
    var showPriority = function () {};   // replaced below once the Impact x Urgency preview is set up

    var render = function () {
      var g = currentGroup(), t = currentType(), types = typesFor(g);
      step('type').hidden = types.length < 2;
      $$('[data-type-option]', requestForm).forEach(function (opt) {
        opt.hidden = types.indexOf(opt.getAttribute('data-type-option')) < 0;
      });
      fillCategories();
      var cats = categoryList();
      step('category').hidden = cats.length === 0;
      catLabel.textContent = t === 'incident' ? 'Incident category' : (types.length === 1 ? 'Request category' : 'Category');

      var cat = findCategory();
      catHint.textContent = (cat && cat.description) || '';
      catHint.hidden = !catHint.textContent;
      fillSubcategories(cat);
      step('subcategory').hidden = !(cat && cat.children.length);

      // The final choice decides whether approval is needed.
      var approval = null;
      if (cat && !cat.children.length) {
        approval = cat.approval;
      } else if (cat) {
        var sid = parseInt(subSelect.value, 10);
        cat.children.forEach(function (ch) { if (ch.id === sid) approval = ch.approval; });
      }
      note.hidden = approval === null;
      if (approval !== null) {
        note.innerHTML = '';
        var strong = document.createElement('strong');
        strong.textContent = approval ? 'IT Manager/Admin approval required.' : 'No approval needed.';
        note.appendChild(strong);
        note.appendChild(document.createTextNode(approval
          ? ' Your ticket goes to the IT Manager/Admin first, then to ' + g + ' support once approved.'
          : ' Your ticket goes straight to ' + g + ' support.'));
      }
      step('details').hidden = approval === null;
      // Phase 4: the business justification is asked only for requests that need approval.
      var just = $('[data-justification]', requestForm);
      if (just) {
        just.hidden = approval !== true;
        $('textarea', just).required = approval === true;
      }
      // Step indicator and "Your request" summary (UI-REVIEW E8)
      var states = {
        team: g ? 'done' : 'current',
        type: t ? 'done' : (g ? 'current' : 'todo'),
        category: approval !== null ? 'done' : (t ? 'current' : 'todo'),
        details: approval !== null ? 'current' : 'todo'
      };
      $$('[data-fstep]', requestForm).forEach(function (li, i) {
        var st = states[li.getAttribute('data-fstep')];
        li.className = 'fstep is-' + st;
        if (st === 'current') li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
        var num = $('.fstep-num', li);
        if (num) num.textContent = st === 'done' ? '\u2713' : String(i + 1);
      });
      var teamOpt = g ? $('input[name="support_group"][value="' + g + '"]', requestForm) : null;
      var typeOpt = t ? $('[data-type-option="' + t + '"] strong', requestForm) : null;
      var catText = cat ? cat.name : '';
      if (cat && cat.children.length) {
        var sub = subSelect.options[subSelect.selectedIndex];
        catText += subSelect.value !== '0' && sub ? ' \u203a ' + sub.text : '';
      }
      setSummary('team', teamOpt ? $('strong', teamOpt.parentNode).textContent : '');
      setSummary('type', typeOpt ? typeOpt.textContent : '');
      setSummary('category', approval !== null || cat ? catText : '');
      setSummary('approval', approval === null ? '' : (approval ? 'Needed first' : 'Not needed'), approval ? 'badge-warn' : 'badge-ok');
      currentApproval = approval;
      showPriority();
    };

    // Phase 4: show the priority that follows from Impact x Urgency (the server works it out again).
    var matrix = {};
    try { matrix = JSON.parse(requestForm.getAttribute('data-priority-matrix') || '{}'); } catch (err) { matrix = {}; }
    var preview = $('[data-priority-preview]', requestForm);
    var badgeFor = { critical: 'badge-error', high: 'badge-warn', low: 'badge-off' };
    showPriority = function () {
      // Phase 4: from Impact x Urgency; before it: the chosen priority.
      var p = preview ? (matrix[checked('impact')] || {})[checked('urgency')] : checked('priority');
      setSummary('priority', p && currentApproval !== null ? p.charAt(0).toUpperCase() + p.slice(1) : '', badgeFor[p] || 'badge-info');
      if (!preview) return;
      preview.hidden = !p;
      if (p) {
        var badge = document.createElement('span');
        badge.className = 'badge ' + ({ critical: 'badge-error', high: 'badge-warn', low: 'badge-off' }[p] || 'badge-info');
        badge.textContent = p.charAt(0).toUpperCase() + p.slice(1);
        var slot = $('[data-priority-value]', preview);
        slot.innerHTML = '';
        slot.appendChild(badge);
      }
    };
    $$('input[name="impact"], input[name="urgency"], input[name="priority"]', requestForm).forEach(function (r) {
      r.addEventListener('change', function () { showPriority(); });
    });

    // ---- Review screen ("Your request"): "Proceed" checks the form, then shows everything entered in place of
    // the form, with "Send ticket" and "Cancel". It is part of the same form, so the attachments go with it.
    // Without JavaScript the button stays "Send ticket" and sends at once. ----
    var review = $('[data-request-review]', requestForm);
    var proceedBtn = $('[data-review-open]', requestForm);
    if (review && proceedBtn) {
      var reviewing = false, pushed = false;
      var hero = $('.page-head h1'), heroSub = $('.page-head p.sub');
      var heroText = hero ? hero.textContent : '', heroSubText = heroSub ? heroSub.textContent : '';
      proceedBtn.type = 'button';
      var pLabel = $('span', proceedBtn);
      if (pLabel) pLabel.textContent = 'Proceed';
      proceedBtn.removeAttribute('data-busy-label');

      var rv = function (key) { return $('[data-rv="' + key + '"]', review); };
      var row = function (key, show) { var r = $('[data-rv-row="' + key + '"]', review); if (r) r.hidden = !show; };
      var choiceTitle = function (name) {
        var r = $('input[name="' + name + '"]:checked', requestForm);
        var s = r ? $('strong', r.closest('label')) : null;
        return s ? s.textContent.trim() : '';
      };
      var val = function (sel) { var el = $(sel, requestForm); return el ? el.value.trim() : ''; };
      var badge = function (slot, text, cls) {
        var el = $('[data-rv-badge="' + slot + '"]', review);
        el.innerHTML = '';
        if (!text) return;
        var b = document.createElement('span');
        b.className = 'badge ' + cls;
        b.textContent = text;
        el.appendChild(b);
      };
      var size = function (n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : (n >= 1024 ? Math.round(n / 1024) + ' KB' : n + ' bytes'); };

      var fillReview = function () {
        var g = currentGroup(), teamInput = $('input[name="support_group"]:checked', requestForm);
        var teamLabel = teamInput ? teamInput.closest('label') : null;
        var icon = teamLabel ? $('.team-icon', teamLabel) : null;
        var iconSlot = $('[data-rv-icon]', review);
        iconSlot.innerHTML = icon ? icon.innerHTML : '';
        review.className = 'request-review' + (g ? ' team-option-' + g.toLowerCase() : '');
        rv('team').textContent = teamLabel ? $('strong', teamLabel).textContent.trim() : '';
        rv('subject').textContent = val('#subject');

        var typeShown = !step('type').hidden;
        row('type', typeShown);
        rv('type').textContent = typeShown ? choiceTitle('request_type') : '';
        var cat = findCategory(), catText = cat ? cat.name : '';
        if (cat && cat.children.length && subSelect.value !== '0') catText += ' › ' + subSelect.options[subSelect.selectedIndex].text;
        rv('category').textContent = catText;

        var dept = $('#department_id', requestForm);
        row('department', !!dept);
        if (dept) rv('department').textContent = dept.options[dept.selectedIndex].text;
        var loc = $('#location', requestForm);
        row('location', !!loc);
        if (loc) rv('location').textContent = loc.value.trim() || 'Not given';
        ['contact_number', 'affected_user', 'affected_asset', 'device_name'].forEach(function (k) {   // Process Map fields
          var f = $('#' + k, requestForm), out = rv(k);
          if (!f || !out) return;
          out.textContent = f.value.trim();
          row(k, f.value.trim() !== '');
        });
        var hasImpact = !!$('input[name="impact"]', requestForm);
        row('impact', hasImpact); row('urgency', hasImpact);
        if (hasImpact) { rv('impact').textContent = choiceTitle('impact'); rv('urgency').textContent = choiceTitle('urgency'); }

        rv('description').textContent = val('#description');
        var just = $('[data-justification]', requestForm);
        var justShown = !!just && !just.hidden;
        row('justification', justShown);
        rv('justification').textContent = justShown ? val('#justification') : '';

        var list = $('[data-rv-files]', review), files = ($('input[type=file]', requestForm) || {}).files || [];
        list.innerHTML = '';
        if (!files.length) {
          var none = document.createElement('li');
          none.className = 'muted';
          none.textContent = 'No files attached';
          list.appendChild(none);
        }
        Array.prototype.forEach.call(files, function (f) {
          var li = document.createElement('li'), name = document.createElement('span'), sz = document.createElement('span');
          name.className = 'review-file-name'; name.textContent = f.name;
          sz.className = 'muted'; sz.textContent = size(f.size);
          li.appendChild(name); li.appendChild(sz);
          list.appendChild(li);
        });

        badge('approval', currentApproval === null ? '' : (currentApproval ? 'Approval needed first' : 'No approval needed'),
              currentApproval ? 'badge-warn' : 'badge-ok');
        var p = $('input[name="impact"]', requestForm) ? (matrix[checked('impact')] || {})[checked('urgency')] : checked('priority');
        badge('priority', p ? p.charAt(0).toUpperCase() + p.slice(1) + ' priority' : '', badgeFor[p] || 'badge-info');
        rv('route').textContent = note ? note.textContent.trim() : '';
        rv('route').hidden = !note || !note.textContent.trim();
      };

      var showReview = function (on) {
        reviewing = on;
        requestForm.classList.toggle('is-reviewing', on);
        review.hidden = !on;
        if (hero) hero.textContent = on ? 'Review your request' : heroText;
        if (heroSub) heroSub.textContent = on ? 'One last look before it goes to the support team.' : heroSubText;
        window.scrollTo(0, 0);
        if (on) review.focus({ preventScroll: true }); else proceedBtn.focus({ preventScroll: true });
      };
      var openReview = function () {
        if (step('details').hidden) return;
        var fileProblem = $('.file-problem:not([hidden])', requestForm);
        if (fileProblem && fileProblem.textContent.trim()) { fileProblem.scrollIntoView({ block: 'center' }); return; }
        if (!requestForm.reportValidity()) return;
        fillReview();
        showReview(true);
        try { history.pushState({ pmsgReview: 1 }, ''); pushed = true; } catch (err) { pushed = false; }
      };
      var closeReview = function () {
        if (!reviewing) return;
        if (pushed) { pushed = false; history.back(); return; }   // popstate below shows the form again
        showReview(false);
      };
      window.addEventListener('popstate', function () { pushed = false; if (reviewing) showReview(false); });

      proceedBtn.addEventListener('click', openReview);
      $$('[data-review-edit]', review).forEach(function (b) { b.addEventListener('click', closeReview); });
      // The page's "← Back" link returns to the form while reviewing (registered before the generic Back handler)
      $$('[data-back]').forEach(function (link) {
        link.addEventListener('click', function (ev) {
          if (!reviewing) return;
          ev.preventDefault(); ev.stopImmediatePropagation(); closeReview();
        });
      });
      // Enter in a text box must not skip the review (the browser would press the first submit button, the hidden
      // no-JS "Continue", which reloads the form). Only "Save as draft" submits from the form itself.
      requestForm.addEventListener('submit', function (ev) {
        if (reviewing) return;
        var s = ev.submitter;
        if (s && s.name === 'save_draft') return;
        ev.preventDefault();
        openReview();
      });
    }

    $$('[data-nojs]', requestForm).forEach(function (el) { el.hidden = true; });
    $$('input[name="support_group"]', requestForm).forEach(function (r) {
      r.addEventListener('change', function () { clearBelow('group'); render(); });
    });
    $$('input[name="request_type"]', requestForm).forEach(function (r) {
      r.addEventListener('change', function () { clearBelow('type'); render(); });
    });
    catSelect.addEventListener('change', function () { clearBelow('category'); render(); });
    subSelect.addEventListener('change', render);
    render();
  }

  // ---- App shell (sidebar + top bar). Without JavaScript the menu button opens the sidebar
  // through #app-sidebar:target and the profile menu is a plain <details>. ----
  var sidebar = $('#app-sidebar'), opener = $('[data-sidebar-open]');
  if (sidebar && opener) {
    var setDrawer = function (open) {
      document.body.classList.toggle('nav-open', open);
      opener.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) { var first = $('.nav-item', sidebar); if (first) first.focus(); } else { opener.focus(); }
    };
    opener.addEventListener('click', function (ev) { ev.preventDefault(); setDrawer(true); });
    $$('[data-sidebar-close]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.preventDefault(); setDrawer(false); });
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && document.body.classList.contains('nav-open')) setDrawer(false);
    });

    // Desktop icon rail (style.css, "Desktop ... icon rail"): opens on hover after 150ms, closes 300ms after
    // the pointer leaves (no flicker when passing over it), opens at once on keyboard focus. The page is pushed.
    var body = document.body;
    body.classList.add('has-js');   // turns off the no-JavaScript :hover fallback
    var desktop = window.matchMedia('(min-width: 1025px)');
    var openTimer = 0, closeTimer = 0;
    var setPeek = function (open, delay) {
      clearTimeout(openTimer); clearTimeout(closeTimer);
      var apply = function () { body.classList.toggle('sidebar-peek', open); };
      if (!delay) { apply(); return; }
      if (open) openTimer = setTimeout(apply, delay); else closeTimer = setTimeout(apply, delay);
    };
    var keyboardInside = function () { return !!sidebar.querySelector(':focus-visible'); };
    sidebar.addEventListener('mouseenter', function () { if (desktop.matches) setPeek(true, 150); });
    sidebar.addEventListener('mouseleave', function () { if (!keyboardInside()) setPeek(false, 300); });
    sidebar.addEventListener('focusin', function () {
      if (desktop.matches && sidebar.querySelector(':focus-visible')) setPeek(true, 0);
    });
    sidebar.addEventListener('focusout', function (ev) {
      if (!sidebar.contains(ev.relatedTarget) && !sidebar.matches(':hover')) setPeek(false, 300);
    });
    desktop.addEventListener && desktop.addEventListener('change', function () { setPeek(false, 0); });

    // Pin: keeps the menu open. Remembered for a year in a preference cookie the server reads (header.php).
    var pinBtn = $('[data-sidebar-pin]');
    if (pinBtn) {
      pinBtn.addEventListener('click', function () {
        var pinned = body.classList.toggle('sidebar-pinned');
        var path = (document.querySelector('link[rel=stylesheet]').getAttribute('href') || '/').replace(/assets\/.*$/, '');
        document.cookie = 'pmsg_sidebar_pin=' + (pinned ? '1' : '0') + '; path=' + path + '; max-age=31536000; SameSite=Lax'
          + (location.protocol === 'https:' ? '; Secure' : '');
        pinBtn.setAttribute('aria-pressed', pinned ? 'true' : 'false');
        pinBtn.title = pinned ? 'Let the menu fold away' : 'Keep the menu open';
        $('.sidebar-pin-label', pinBtn).textContent = pinned ? 'Menu kept open' : 'Keep menu open';
        if (!pinned) setPeek(true, 0);   // still under the pointer: fold away when it leaves
      });
    }

    // When the page width has changed (rail opened or closed), tell anything that draws to its width (charts).
    var appMain = $('.app-main');
    if (appMain) {
      appMain.addEventListener('transitionend', function (ev) {
        if (ev.target === appMain && ev.propertyName === 'margin-left') window.dispatchEvent(new Event('resize'));
      });
    }

    // Fold / unfold menu sections; remembered per browser tab.
    $$('[data-nav-group]', sidebar).forEach(function (group) {
      var btn = $('.nav-group-title', group);
      if (!btn) return;
      var key = 'pmsg-nav-' + group.getAttribute('data-nav-group');
      var set = function (closed) {
        group.classList.toggle('is-closed', closed);
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      };
      try { if (sessionStorage.getItem(key) === 'closed' && !$('[aria-current="page"]', group)) set(true); } catch (e) {}
      btn.addEventListener('click', function () {
        var closed = !group.classList.contains('is-closed');
        set(closed);
        try { sessionStorage.setItem(key, closed ? 'closed' : 'open'); } catch (e) {}
      });
    });
  }

  // ---- Theme: Light / Dark / System from the profile menu. Switches instantly, no reload. ----
  // Saved in the same preference cookie theme.php sets, so the server draws the next page in the right theme
  // straight away (no flash). Without JavaScript the buttons post to theme.php instead.
  // Every switch on the page (profile menu, My Profile) stays in step.
  var themeBtns = $$('[data-theme-toggle]');
  if (themeBtns.length) {
    var root = document.documentElement;
    var meta = $('meta[name="color-scheme"]');
    var deviceDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    var cookiePath = (document.querySelector('link[rel=stylesheet]').getAttribute('href') || '/').replace(/assets\/.*$/, '');
    // What is on screen now: the saved choice, or the device setting if the switch was never used.
    var isDark = function () {
      var chosen = root.getAttribute('data-theme');
      return chosen ? chosen === 'dark' : !!(deviceDark && deviceDark.matches);
    };
    var showState = function () {
      var dark = isDark();
      themeBtns.forEach(function (b) { b.setAttribute('aria-checked', dark ? 'true' : 'false'); });
      $$('[data-theme-label]').forEach(function (l) { l.textContent = dark ? 'Dark mode' : 'Light mode'; });
    };
    themeBtns.forEach(function (themeBtn) {
      themeBtn.addEventListener('click', function (ev) {
        ev.preventDefault();
        var choice = isDark() ? 'light' : 'dark';
        root.setAttribute('data-theme', choice);
        if (meta) meta.setAttribute('content', choice);
        document.cookie = 'pmsg_theme=' + choice + '; path=' + cookiePath + '; max-age=31536000; SameSite=Lax'
          + (location.protocol === 'https:' ? '; Secure' : '');
        showState();
      });
    });
    if (deviceDark && deviceDark.addEventListener) deviceDark.addEventListener('change', showState);
    showState();
  }

  // ---- "← Back": one step back along the pages visited in this tab, ending at home (the dashboard).
  // A trail is kept in sessionStorage. Going back removes the page you leave, so Back never bounces between two pages;
  // the same page twice in a row (e.g. after sending a reply) counts once. With an empty trail Back goes home.
  // Without JavaScript the link goes to the sensible page it names. ----
  (function () {
    var home = document.body.getAttribute('data-home');
    if (!home) return;                       // sign-in pages: no trail
    var KEY = 'pmsg-trail', FLAG = 'pmsg-going-back';
    var norm = function (href) { var u = new URL(href, location.href); return u.pathname + u.search; };
    var here = norm(location.href), homePath = norm(home), trail = [];
    try { trail = JSON.parse(sessionStorage.getItem(KEY) || '[]'); if (!Array.isArray(trail)) trail = []; } catch (e) { trail = []; }
    var goingBack = false;
    try { goingBack = sessionStorage.getItem(FLAG) === '1'; sessionStorage.removeItem(FLAG); } catch (e) {}
    if (here === homePath) {
      trail = [here];                        // home starts the trail again
    } else if (goingBack && trail.lastIndexOf(here) >= 0) {
      trail = trail.slice(0, trail.lastIndexOf(here) + 1);
    } else if (trail[trail.length - 1] !== here) {
      trail.push(here);
    }
    if (trail.length > 30) trail = trail.slice(-30);
    try { sessionStorage.setItem(KEY, JSON.stringify(trail)); } catch (e) {}

    $$('[data-back]').forEach(function (link) {
      link.addEventListener('click', function (ev) {
        if (ev.defaultPrevented || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;   // new tab etc.: the plain link
        ev.preventDefault();
        var target = home;
        for (var i = trail.length - 2; i >= 0; i--) {
          if (trail[i] !== here) { target = trail[i]; break; }
        }
        try { sessionStorage.setItem(FLAG, '1'); } catch (e) {}
        location.href = target;
      });
    });
  })();

  // ---- Phones: the search icon in the top bar opens the search box below the bar ----
  var searchToggle = $('[data-search-toggle]'), searchForm = $('#gsearch');
  if (searchToggle && searchForm) {
    var searchInput = $('input[type=search]', searchForm);
    var setSearch = function (open, refocus) {
      document.body.classList.toggle('search-open', open);
      searchToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open && searchInput) searchInput.focus();
      if (!open && refocus) searchToggle.focus();
    };
    searchToggle.addEventListener('click', function (ev) {
      ev.preventDefault();
      setSearch(!document.body.classList.contains('search-open'), true);
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && document.body.classList.contains('search-open')) setSearch(false, true);
    });
    document.addEventListener('click', function (ev) {
      if (document.body.classList.contains('search-open') && !searchForm.contains(ev.target) && !searchToggle.contains(ev.target)) {
        setSearch(false, false);
      }
    });
  }

  // ---- Drop-down menus (<details data-dropdown>): close on outside click or Escape ----
  $$('details[data-dropdown]').forEach(function (dd) {
    document.addEventListener('click', function (ev) { if (dd.open && !dd.contains(ev.target)) dd.open = false; });
    dd.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && dd.open) { dd.open = false; $('summary', dd).focus(); }
    });
  });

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
  // ---- Ticket lists: tick several tickets, then assign them or change their priority (tickets/bulk.php) ----
  var bulkForm = $('[data-bulk-form]');
  if (bulkForm) {
    var bulkBar = $('[data-bulk-bar]', bulkForm), bulkCount = $('[data-bulk-count]', bulkForm);
    var bulkAll = $('[data-bulk-all]'), bulkItems = $$('[data-bulk-item]');
    var bulkSync = function () {
      var n = bulkItems.filter(function (c) { return c.checked; }).length;
      bulkCount.textContent = n === 0 ? 'Tick tickets to change several at once' : (n === 1 ? '1 ticket selected' : n + ' tickets selected');
      bulkBar.classList.toggle('is-active', n > 0);
      if (bulkAll) { bulkAll.checked = n > 0 && n === bulkItems.length; bulkAll.indeterminate = n > 0 && n < bulkItems.length; }
      bulkItems.forEach(function (c) { var tr = c.closest('tr'); if (tr) tr.classList.toggle('is-selected', c.checked); });
    };
    bulkItems.forEach(function (c) { c.addEventListener('change', bulkSync); });
    if (bulkAll) bulkAll.addEventListener('change', function () { bulkItems.forEach(function (c) { c.checked = bulkAll.checked; }); bulkSync(); });
    var bulkClear = $('[data-bulk-clear]', bulkForm);
    if (bulkClear) bulkClear.addEventListener('click', function () { bulkItems.forEach(function (c) { c.checked = false; }); bulkSync(); });
    bulkForm.addEventListener('submit', function (ev) {   // say what is missing instead of sending an empty change
      var n = bulkItems.filter(function (c) { return c.checked; }).length;
      var picked = $$('select', bulkForm).some(function (s) { return s.value !== ''; });
      if (!n || !picked) {
        ev.preventDefault();
        bulkCount.textContent = !n ? 'Tick at least one ticket first' : 'Choose who to assign them to or a new priority';
        bulkBar.classList.add('is-warn');
        setTimeout(function () { bulkBar.classList.remove('is-warn'); }, 1600);
      }
    }, true);
    bulkSync();
  }

  // ---- Ticket page, Manage: each field has its own Save. A changed but unsaved field is highlighted ("Not saved"),
  // and leaving the page or saving another field first asks, so a change is never lost by accident. ----
  var manage = $('.manage');
  if (manage) {
    var watched = $$('form', manage).filter(function (f) { return $('.row-form', f); });
    var dirtyOf = function (f) {
      return $$('select, input:not([type=hidden]), textarea', f).some(function (el) {
        if (el.tagName === 'SELECT') return selectChanged(el);
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked !== el.defaultChecked;
        return el.value !== el.defaultValue;
      });
    };
    var labelOf = function (f) { var l = $('label', f); return l ? l.textContent.replace(/\(.*\)/, '').trim() : 'a field'; };
    var leaving = false;
    watched.forEach(function (f) {
      var btn = $('.row-form button[type=submit]', f);
      var mark = function () {
        var d = dirtyOf(f);
        f.classList.toggle('is-dirty', d);
        if (btn) { btn.classList.toggle('btn-quiet', !d); btn.textContent = d ? 'Save change' : 'Save'; }
      };
      f.addEventListener('input', mark);
      f.addEventListener('change', mark);
      f.addEventListener('submit', function (ev) {
        var others = watched.filter(function (o) { return o !== f && dirtyOf(o); });
        if (others.length && !window.confirm('You also changed ' + others.map(labelOf).join(' and ')
            + ' but did not save it. Save only ' + labelOf(f) + ' now? (The other change is lost.)')) {
          ev.preventDefault();
          return;
        }
        leaving = true;
      });
    });
    window.addEventListener('beforeunload', function (ev) {
      if (leaving || !watched.some(dirtyOf)) return;
      ev.preventDefault();
      ev.returnValue = '';
    });
    document.addEventListener('submit', function (ev) { if (!manage.contains(ev.target)) leaving = true; });
  }
  // ---- Numbers count up when a page opens (about 0.8 s, slowing down at the end): stat cards, report figures
  // (12, 85%, 2.5 h, 4.3 / 5), tab counts, the dashboard workload and chart values. Only the first number of each
  // element is animated and its text after it is kept; the real value is in the page from the start (screen readers
  // and no-JavaScript see it). Skipped for people who ask for less motion, and for 0 and "—". ----
  if (window.requestAnimationFrame && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
    var COUNT_SEL = '.stat-num, .tabs .count, .seg .count, .workload-table .num strong, .hbar-value, .rep-stats .stat-num';
    var firstText = function (el) {
      for (var n = el.firstChild; n; n = n.nextSibling) {
        if (n.nodeType === 3 && n.nodeValue.trim() !== '') return n;
      }
      return null;
    };
    var counted = 0;
    $$(COUNT_SEL, document.getElementById('main') || document).forEach(function (el) {
      if (el.closest('dialog, [hidden]')) return;
      var node = firstText(el);
      if (!node) return;
      var m = /^(\s*)(\d{1,6})(\.\d{1,2})?(\D{0,8})$/.exec(node.nodeValue);
      if (!m || /\d/.test(m[4])) return;
      var end = parseFloat(m[2] + (m[3] || ''));
      if (!end) return;
      var dec = m[3] ? m[3].length - 1 : 0, original = node.nodeValue;
      var delay = Math.min(counted++, 8) * 45 + 90, dur = 800, start = null;
      if (!el.hasAttribute('aria-label') && el.children.length === 0) el.setAttribute('aria-label', el.textContent.trim());
      var labelled = el.hasAttribute('aria-label');
      var tick = function (now) {
        if (start === null) start = now + delay;
        var t = Math.min(1, Math.max(0, (now - start) / dur));
        var v = end * (1 - Math.pow(1 - t, 3));
        node.nodeValue = m[1] + (dec ? v.toFixed(dec) : String(Math.round(v))) + m[4];
        if (t < 1) { requestAnimationFrame(tick); return; }
        node.nodeValue = original;
        if (labelled && el.children.length === 0) el.removeAttribute('aria-label');
      };
      node.nodeValue = m[1] + (dec ? (0).toFixed(dec) : '0') + m[4];
      requestAnimationFrame(tick);
    });
  }
  // ---- Knowledge Base page: topic chips filter the list (together with the search box) ----
  var kbChips = $('[data-kb-topics]');
  if (kbChips) {
    var kbRows = $$('#kb-table tbody tr'), kbNone = $('#no-results'), kbFind = $('#kb-find');
    var kbApply = function () {
      var on = $('.kb-chip.is-active', kbChips), topic = on ? on.getAttribute('data-kb-topic') : '';
      var q = kbFind ? kbFind.value.trim().toLowerCase() : '', shown = 0;
      kbRows.forEach(function (r) {
        var hit = (!topic || r.getAttribute('data-topic') === topic) && (!q || (r.getAttribute('data-search') || '').indexOf(q) !== -1);
        r.hidden = !hit;
        if (hit) shown++;
      });
      if (kbNone) kbNone.hidden = shown !== 0;
    };
    $$('.kb-chip', kbChips).forEach(function (b) {
      b.addEventListener('click', function () {
        $$('.kb-chip', kbChips).forEach(function (o) { o.classList.toggle('is-active', o === b); o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
        kbApply();
      });
    });
    if (kbFind) kbFind.addEventListener('input', function () { setTimeout(kbApply, 0); });   // after the plain search
  }
})();
