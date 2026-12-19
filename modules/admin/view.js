(function () {
  'use strict';
  var DB = window.DB, h = DB.h;
  var tab = 'users';
  var ROLES = [{ value: 'staff', label: 'Staff' }, { value: 'viewer', label: 'Viewer' }, { value: 'head', label: 'Department head' }, { value: 'admin', label: 'Admin' }];

  function render(root) {
    DB.clear(root);
    var isAdmin = DB.state.user.role === 'admin';
    var tabs = h('div', { class: 'tabs' });
    var defs = [['users', 'Users']].concat(isAdmin ? [['depts', 'Depts'], ['log', 'Log'], ['export', 'Export']] : []);
    defs.forEach(function (t) { tabs.appendChild(h('div', { class: 'tab' + (tab === t[0] ? ' on' : ''), text: t[1], onclick: function () { tab = t[0]; render(root); } })); });
    var box = h('div');
    root.appendChild(h('h2', { text: 'Admin' })); root.appendChild(tabs); root.appendChild(box);
    ({ users: users, depts: depts, log: log, export: exportTab })[tab](box, isAdmin);
  }

  function users(box, isAdmin) {
    var status = DB.select([{ value: '', label: 'All users' }, { value: 'pending', label: 'Waiting for approval' }, { value: 'active', label: 'Active' }, { value: 'disabled', label: 'Disabled' }], 'pending');
    var search = h('input', { type: 'search', placeholder: 'Search by name…' });
    var list = h('div'), t;
    box.appendChild(h('div', { class: 'row' }, h('div', { class: 'grow' }, status), h('div', { class: 'grow' }, search)));
    box.appendChild(list);
    status.addEventListener('change', load);
    search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(load, 350); });
    function act(u, body) { DB.api('admin', 'user_update', Object.assign({ id: u.id }, body)).then(function () { DB.toast('Saved.'); load(); }).catch(DB.fail); }
    function load() {
      DB.api('admin', 'users', { status: status.value, q: search.value }).then(function (r) {
        DB.clear(list);
        if (!r.items.length) list.appendChild(h('p', { class: 'muted center pad', text: 'No users found.' }));
        r.items.forEach(function (u) {
          var card = h('div', { class: 'card' },
            h('div', { class: 'row between' }, h('strong', { text: u.full_name }), DB.badge(u.status, u.status)),
            h('div', { class: 'muted small', text: (u.department_name || 'No department') + ' · ' + u.role + (u.phone ? ' · ' + u.phone : '') }));
          var row = h('div', { class: 'row' });
          if (u.status !== 'active') row.appendChild(h('button', { class: 'btn small', text: 'Approve', onclick: function () { act(u, { status: 'active' }); } }));
          if (u.status === 'active' && u.id !== DB.state.user.id) row.appendChild(h('button', { class: 'btn sec small', text: 'Disable', onclick: function () {
            DB.confirm('Disable ' + u.full_name + '?').then(function (ok) { if (ok) act(u, { status: 'disabled' }); }); } }));
          if (u.id !== DB.state.user.id && (isAdmin || (u.role !== 'admin' && u.role !== 'head'))) {
            var rs = DB.select(isAdmin ? ROLES : ROLES.slice(0, 2), u.role);
            rs.addEventListener('change', function () { act(u, { role: rs.value }); });
            row.appendChild(rs);
          }
          if (isAdmin) {
            var ds = DB.select(DB.state.departments.map(function (d) { return { value: d.id, label: d.name }; }), u.department_id);
            ds.addEventListener('change', function () { act(u, { department_id: ds.value }); });
            row.appendChild(ds);
          }
          card.appendChild(row); list.appendChild(card);
        });
      }).catch(DB.fail);
    }
    load();
  }

  function depts(box) {
    var list = h('div');
    var name = h('input', { type: 'text', placeholder: 'Department name' });
    var code = h('input', { type: 'text', placeholder: 'Short code, e.g. SURG', maxlength: 12 });
    var add = h('button', { class: 'btn', text: 'Add department' });
    add.addEventListener('click', function () {
      DB.busy(add, function () { return DB.api('admin', 'dept_save', { name: name.value, code: code.value, active: true }); })
        .then(function () { name.value = ''; code.value = ''; load(); DB.toast('Added. Reopen the app to see it in menus.'); }).catch(function () {});
    });
    box.appendChild(h('div', { class: 'card' }, h('h3', { text: 'Add a department' }), DB.field('Name', name), DB.field('Code', code), add));
    box.appendChild(list);
    box.appendChild(h('p', { class: 'muted small', text: 'To link a Telegram group: add the bot to the group, then a department head (or admin: /linkgroup CODE) sends /linkgroup in the group.' }));
    function load() {
      DB.api('admin', 'depts').then(function (r) {
        DB.clear(list);
        r.items.forEach(function (d) {
          var nm = h('input', { type: 'text', value: d.name });
          var on = h('input', { type: 'checkbox', checked: !!Number(d.active) });
          var save = h('button', { class: 'btn sec small', text: 'Save', onclick: function () {
            DB.api('admin', 'dept_save', { id: d.id, name: nm.value, code: d.code, active: on.checked, sort: d.sort }).then(function () { DB.toast('Saved.'); }).catch(DB.fail);
          } });
          list.appendChild(h('div', { class: 'card' }, h('div', { class: 'muted small', text: d.code + (d.telegram_chat_id ? ' · group linked' : ' · no group linked') }),
            nm, h('div', { class: 'row' }, h('label', { class: 'check' }, on, 'Active'), save)));
        });
      }).catch(DB.fail);
    }
    load();
  }

  function log(box) {
    DB.api('admin', 'log').then(function (r) {
      r.items.forEach(function (l) {
        box.appendChild(h('div', { class: 'card' }, h('div', { class: 'row between' }, h('strong', { text: l.action }), h('span', { class: 'muted small', text: DB.fmt(l.created_at) })),
          h('div', { class: 'small', text: (l.who || 'system') + (l.entity ? ' · ' + l.entity + (l.entity_id ? ' #' + l.entity_id : '') : '') + (l.detail ? ' · ' + l.detail : '') })));
      });
    }).catch(DB.fail);
  }

  function exportTab(box) {
    box.appendChild(h('p', { class: 'muted', text: 'Downloads open in your phone browser as CSV. Consult exports contain timing and status only: no patient reference and no question text.' }));
    [['consults', 'Consults (timing and status)'], ['users', 'Users'], ['activity', 'Activity log']].forEach(function (e) {
      box.appendChild(h('div', { class: 'row' }, h('button', { class: 'btn sec', text: e[1], onclick: function () {
        DB.api('admin', 'export_link', { kind: e[0] }).then(function (r) { DB.openLink(r.url); }).catch(DB.fail);
      } })));
    });
  }

  DB.register('admin', { render: render });
})();
