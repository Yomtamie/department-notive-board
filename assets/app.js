/* Board shell: login via Telegram, menu from enabled modules, shared UI helpers.
   Modules register themselves with DB.register(key, {render(container)}). */
(function () {
  'use strict';
  var tg = window.Telegram && window.Telegram.WebApp;
  var DB = window.DB = { modules: {}, state: {}, ui: {} };
  var appEl = document.getElementById('app');
  var navEl = document.getElementById('nav');
  var toastEl = document.getElementById('toast');
  var backHandler = null;

  // ---------- tiny DOM helper (text is always inserted as text, never as HTML) ----------
  function h(tag, props) {
    var el = document.createElement(tag);
    props = props || {};
    Object.keys(props).forEach(function (k) {
      var v = props[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
      else if (k === 'value') el.value = v;
      else if (k === 'checked') el.checked = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    });
    for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
    return el;
  }
  function add(el, c) {
    if (c === null || c === undefined || c === false) return;
    if (Array.isArray(c)) { c.forEach(function (x) { add(el, x); }); return; }
    el.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
  }
  function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); return el; }

  // ---------- API ----------
  function api(module, action, body) {
    return fetch('api.php?m=' + encodeURIComponent(module) + '&a=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-TG-InitData': (tg && tg.initData) || '' },
      body: JSON.stringify(body || {})
    }).then(function (r) {
      return r.json().catch(function () { return { error: 'Unexpected server response.' }; }).then(function (j) {
        if (!r.ok || j.error) { var e = new Error(j.error || 'Request failed.'); e.code = j.code; throw e; }
        return module === 'core' ? j : j.data;
      });
    });
  }

  // ---------- UI helpers ----------
  var toastTimer;
  function toast(msg) {
    toastEl.textContent = msg; toastEl.classList.remove('hidden');
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.classList.add('hidden'); }, 3200);
  }
  function fail(e) { toast(e && e.message ? e.message : 'Something went wrong.'); }
  function confirmBox(msg) {
    return new Promise(function (res) {
      if (tg && tg.showConfirm) tg.showConfirm(msg, function (ok) { res(!!ok); });
      else res(window.confirm(msg));
    });
  }
  function fmt(iso) {
    if (!iso) return '';
    var d = new Date(iso);
    return d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
  }
  function fmtDate(iso) { return iso ? new Date(iso).toLocaleDateString(undefined, { dateStyle: 'medium' }) : ''; }
  function badge(text, kind) { return h('span', { class: 'badge ' + (kind || '') , text: text }); }
  function field(label, input, hint) {
    return h('div', { class: 'field' }, h('label', { text: label }), input, hint ? h('div', { class: 'muted small', text: hint }) : null);
  }
  function select(options, value) {
    var s = h('select');
    options.forEach(function (o) { var op = h('option', { value: o.value, text: o.label }); if (String(o.value) === String(value)) op.selected = true; s.appendChild(op); });
    return s;
  }
  function setBack(fn) {
    backHandler = fn || null;
    if (!tg || !tg.BackButton) return;
    if (fn) tg.BackButton.show(); else tg.BackButton.hide();
  }
  function busy(btn, promiseFn) {
    btn.disabled = true;
    return promiseFn().then(function (r) { btn.disabled = false; return r; }, function (e) { btn.disabled = false; fail(e); throw e; });
  }

  DB.h = h; DB.clear = clear; DB.api = api; DB.toast = toast; DB.fail = fail; DB.confirm = confirmBox;
  DB.fmt = fmt; DB.fmtDate = fmtDate; DB.badge = badge; DB.field = field; DB.select = select; DB.setBack = setBack; DB.busy = busy;
  DB.register = function (key, mod) { DB.modules[key] = mod; };
  DB.openLink = function (url) { if (tg && tg.openLink) tg.openLink(url); else window.open(url, '_blank'); };

  // ---------- shell ----------
  function gate(title, text) {
    clear(appEl).appendChild(h('div', { class: 'center pad' }, h('h2', { text: title }), h('p', { class: 'muted', text: text })));
  }

  function loadScript(src) {
    return new Promise(function (res, rej) {
      var s = document.createElement('script'); s.src = src; s.onload = res; s.onerror = function () { rej(new Error('Could not load ' + src)); };
      document.head.appendChild(s);
    });
  }

  function open(key) {
    var mod = DB.modules[key];
    if (!mod) return;
    DB.state.current = key;
    Array.prototype.forEach.call(navEl.children, function (b) { b.classList.toggle('on', b.getAttribute('data-k') === key); });
    setBack(null);
    clear(appEl);
    mod.render(appEl);
    window.scrollTo(0, 0);
  }
  DB.open = open;

  function buildNav(menu) {
    clear(navEl);
    menu.forEach(function (m) {
      navEl.appendChild(h('button', { 'data-k': m.key, onclick: function () { open(m.key); } }, h('span', { class: 'ic', text: m.icon }), m.label));
    });
    navEl.classList.toggle('hidden', menu.length < 2);
  }

  function boot() {
    if (tg) { tg.ready(); tg.expand(); if (tg.BackButton) tg.BackButton.onClick(function () { if (backHandler) backHandler(); }); }
    if (!tg || !tg.initData) { gate('Open from Telegram', 'This board only works inside Telegram. Open your hospital bot and tap "Open board".'); return; }
    api('core', 'bootstrap').then(function (b) {
      DB.state = { user: b.user, departments: b.departments || [], hospital: b.hospital };
      if (b.state === 'unregistered') return gate('Request access', 'Go back to the bot chat and send /start to register.');
      if (b.state === 'pending') return gate('Waiting for approval', 'Your department head or the admin has to approve your request. You will get a Telegram message.');
      if (b.state === 'disabled') return gate('Access disabled', 'Please contact the board administrator.');
      var menu = b.menu || [];
      return Promise.all(menu.map(function (m) { return loadScript(m.script); })).then(function () {
        buildNav(menu);
        if (menu.length) open(menu[0].key); else gate('Nothing here yet', 'No modules are available for your role.');
      });
    }).catch(function (e) { gate('Could not load', e.message || 'Please try again.'); });
  }
  boot();
})();
