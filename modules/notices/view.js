(function () {
  'use strict';
  var DB = window.DB, h = DB.h;
  var filters = { q: '', dept: '' };

  function render(root) {
    DB.clear(root);
    var listBox = h('div');
    var head = h('div', { class: 'row between' }, h('h2', { text: 'Notices' }));
    var search = h('input', { type: 'search', placeholder: 'Search notices…', value: filters.q });
    var deptSel = DB.select([{ value: '', label: 'All departments' }].concat(DB.state.departments.map(function (d) { return { value: d.id, label: d.name }; })), filters.dept);
    var t;
    search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { filters.q = search.value; load(); }, 350); });
    deptSel.addEventListener('change', function () { filters.dept = deptSel.value; load(); });
    root.appendChild(head);
    root.appendChild(h('div', { class: 'row' }, h('div', { class: 'grow' }, search), h('div', { class: 'grow' }, deptSel)));
    root.appendChild(listBox);

    function load() {
      DB.api('notices', 'list', { q: filters.q, dept: filters.dept || null }).then(function (r) {
        if (r.can_post && !head.querySelector('button')) {
          head.appendChild(h('button', { class: 'btn small', text: '+ New notice', onclick: function () { form(root); } }));
        }
        DB.clear(listBox);
        if (!r.items.length) listBox.appendChild(h('p', { class: 'muted center pad', text: 'No notices to show.' }));
        r.items.forEach(function (n) { listBox.appendChild(card(n, r.can_post, load)); });
      }).catch(DB.fail);
    }
    load();
  }

  function card(n, canPost, reload) {
    var open = false;
    var body = h('div', { class: 'body hidden', text: n.body });
    var c = h('div', { class: 'card tap' + (n.pinned ? ' pinned' : '') },
      h('div', { class: 'row' },
        n.pinned ? DB.badge('📌 Pinned') : null,
        n.priority === 'important' ? DB.badge('Important', 'important') : null),
      h('h3', { text: n.title }),
      h('div', { class: 'muted small', text: n.department_name + ' · ' + n.author + ' · ' + DB.fmt(n.created_at) + (n.expires_at ? ' · until ' + DB.fmtDate(n.expires_at) : '') }),
      body);
    c.addEventListener('click', function () { open = !open; body.classList.toggle('hidden', !open); });
    if (canPost) {
      var acts = h('div', { class: 'row hidden' });
      acts.appendChild(h('button', { class: 'btn sec small', text: n.pinned ? 'Unpin' : 'Pin', onclick: function (e) { e.stopPropagation(); DB.api('notices', 'pin', { id: n.id }).then(reload).catch(DB.fail); } }));
      acts.appendChild(h('button', { class: 'btn danger small', text: 'Delete', onclick: function (e) {
        e.stopPropagation();
        DB.confirm('Delete this notice?').then(function (ok) { if (ok) DB.api('notices', 'delete', { id: n.id }).then(reload).catch(DB.fail); });
      } }));
      c.appendChild(acts);
      c.addEventListener('click', function () { acts.classList.toggle('hidden', !open); });
    }
    return c;
  }

  function form(root) {
    DB.clear(root);
    DB.setBack(function () { DB.open('notices'); });
    var title = h('input', { type: 'text', maxlength: 160, placeholder: 'Short, clear title' });
    var body = h('textarea', { maxlength: 4000, placeholder: 'Notice text' });
    var prio = DB.select([{ value: 'normal', label: 'Normal' }, { value: 'important', label: 'Important' }], 'normal');
    var expires = h('input', { type: 'date' });
    var pinned = h('input', { type: 'checkbox' });
    var push = h('input', { type: 'checkbox', checked: true });
    var allBox = h('input', { type: 'checkbox', checked: true });
    var deptBoxes = DB.state.departments.map(function (d) { var cb = h('input', { type: 'checkbox' }); cb.__id = d.id; return cb; });
    var deptList = h('div', { class: 'hidden' });
    DB.state.departments.forEach(function (d, i) { deptList.appendChild(h('label', { class: 'check' }, deptBoxes[i], d.name)); });
    allBox.addEventListener('change', function () { deptList.classList.toggle('hidden', allBox.checked); });

    var send = h('button', { class: 'btn', text: 'Post notice' });
    send.addEventListener('click', function () {
      var aud = allBox.checked ? [] : deptBoxes.filter(function (b) { return b.checked; }).map(function (b) { return b.__id; });
      if (!allBox.checked && !aud.length) { DB.toast('Choose at least one department.'); return; }
      DB.busy(send, function () {
        return DB.api('notices', 'create', { title: title.value, body: body.value, priority: prio.value, expires: expires.value || null, pinned: pinned.checked, push: push.checked, audience: aud });
      }).then(function () { DB.toast('Notice posted.'); DB.open('notices'); }).catch(function () {});
    });

    root.appendChild(h('h2', { text: 'New notice' }));
    root.appendChild(h('div', { class: 'warn', text: 'Do not put patient names, full MRNs or phone numbers in notices.' }));
    root.appendChild(DB.field('Title', title));
    root.appendChild(DB.field('Text', body));
    root.appendChild(DB.field('Priority', prio));
    root.appendChild(DB.field('Hide after (optional)', expires, 'The notice disappears from the board after this date.'));
    root.appendChild(h('div', { class: 'field' }, h('label', { text: 'Audience' }),
      h('label', { class: 'check' }, allBox, 'All departments'), deptList));
    root.appendChild(h('label', { class: 'check' }, pinned, 'Pin to top'));
    root.appendChild(h('label', { class: 'check' }, push, 'Send Telegram alert (title only)'));
    root.appendChild(h('div', { class: 'row' }, send));
  }

  DB.register('notices', { render: render });
})();
