(function () {
  'use strict';
  var DB = window.DB, h = DB.h;
  var st = { box: 'inbox', status: 'open', urgency: '', q: '' };
  var STATUS = { sent: 'Sent', seen: 'Seen', answered: 'Answered', closed: 'Closed' };

  function render(root) {
    DB.clear(root);
    var isAdmin = DB.state.user.role === 'admin';
    var box = h('div');
    var head = h('div', { class: 'row between' }, h('h2', { text: 'Consults' }),
      h('button', { class: 'btn small', text: '+ New consult', onclick: function () { form(root); } }));
    var tabs = h('div', { class: 'tabs' });
    [['inbox', 'Inbox'], ['outbox', 'Sent']].concat(isAdmin ? [['all', 'All']] : []).forEach(function (t) {
      tabs.appendChild(h('div', { class: 'tab' + (st.box === t[0] ? ' on' : ''), text: t[1], onclick: function () { st.box = t[0]; render(root); } }));
    });
    var status = DB.select([{ value: 'open', label: 'Open' }, { value: '', label: 'All statuses' }, { value: 'sent', label: 'Sent' }, { value: 'seen', label: 'Seen' }, { value: 'answered', label: 'Answered' }, { value: 'closed', label: 'Closed' }], st.status);
    var urg = DB.select([{ value: '', label: 'Any urgency' }, { value: 'urgent', label: 'Urgent' }, { value: 'routine', label: 'Routine' }], st.urgency);
    var search = h('input', { type: 'search', placeholder: 'Search question text…', value: st.q });
    var t;
    status.addEventListener('change', function () { st.status = status.value; load(); });
    urg.addEventListener('change', function () { st.urgency = urg.value; load(); });
    search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { st.q = search.value; load(); }, 350); });
    root.appendChild(head); root.appendChild(tabs);
    root.appendChild(h('div', { class: 'row' }, h('div', { class: 'grow' }, status), h('div', { class: 'grow' }, urg)));
    root.appendChild(h('div', { class: 'field' }, search));
    root.appendChild(box);

    function load() {
      DB.api('consults', 'list', { box: st.box, status: st.status, urgency: st.urgency, q: st.q }).then(function (r) {
        DB.clear(box);
        if (!r.has_dept && st.box !== 'all') box.appendChild(h('p', { class: 'warn', text: 'Your account has no department yet. Ask an admin to assign one.' }));
        else if (!r.items.length) box.appendChild(h('p', { class: 'muted center pad', text: 'No consults here.' }));
        r.items.forEach(function (c) {
          box.appendChild(h('div', { class: 'card tap' + (c.urgency === 'urgent' && c.status !== 'closed' ? ' urgent' : ''), onclick: function () { detail(root, c.id); } },
            h('div', { class: 'row between' },
              h('strong', { text: '#' + c.id + ' · ' + c.from_name + ' → ' + c.to_name }),
              DB.badge(STATUS[c.status], c.status)),
            h('div', { class: 'row' }, c.urgency === 'urgent' ? DB.badge('Urgent', 'urgent') : null, h('span', { class: 'muted small', text: DB.fmt(c.created_at) })),
            h('div', { text: c.preview + (c.preview.length >= 120 ? '…' : '') })));
        });
      }).catch(DB.fail);
    }
    load();
  }

  function form(root) {
    DB.clear(root);
    DB.setBack(function () { DB.open('consults'); });
    var me = DB.state.user;
    var to = DB.select([{ value: '', label: 'Choose department…' }].concat(DB.state.departments.filter(function (d) { return d.id !== me.department_id; }).map(function (d) { return { value: d.id, label: d.name }; })), '');
    var urg = DB.select([{ value: 'routine', label: 'Routine' }, { value: 'urgent', label: 'Urgent' }], 'routine');
    var ini = h('input', { type: 'text', maxlength: 8, placeholder: 'e.g. A.K.T.', autocomplete: 'off' });
    var mrn = h('input', { type: 'text', inputmode: 'numeric', maxlength: 4, placeholder: 'last 3-4 digits', autocomplete: 'off' });
    var qn = h('textarea', { maxlength: 1500, placeholder: 'Clinical question. Be specific about what you need and by when.' });
    var send = h('button', { class: 'btn', text: 'Send consult' });
    send.addEventListener('click', function () {
      DB.busy(send, function () { return DB.api('consults', 'create', { to: to.value, urgency: urg.value, initials: ini.value, mrn_last: mrn.value, question: qn.value }); })
        .then(function (r) { DB.toast('Consult sent.'); detail(root, r.id); }).catch(function () {});
    });
    root.appendChild(h('h2', { text: 'New consult' }));
    root.appendChild(h('div', { class: 'warn' }, h('strong', { text: 'No patient names. ' }), 'Identify the patient ONLY by initials (max 3 letters) and the LAST 3-4 digits of the MRN. Never type the full MRN, phone numbers or names.'));
    root.appendChild(DB.field('Consult department', to));
    root.appendChild(DB.field('Urgency', urg));
    root.appendChild(h('div', { class: 'row' },
      h('div', { class: 'grow' }, DB.field('Patient initials', ini)),
      h('div', { class: 'grow' }, DB.field('MRN (last digits)', mrn))));
    root.appendChild(DB.field('Question', qn));
    root.appendChild(h('div', { class: 'row' }, send));
  }

  function detail(root, id) {
    DB.clear(root);
    DB.setBack(function () { DB.open('consults'); });
    DB.api('consults', 'get', { id: id }).then(function (c) {
      var thread = h('div');
      c.messages.forEach(function (m) {
        thread.appendChild(h('div', { class: 'msg' + (m.mine ? ' mine' : '') },
          h('div', { class: 'who', text: m.author + ' · ' + (m.department_name || '') + ' · ' + DB.fmt(m.created_at) }),
          h('div', { class: 'body', text: m.body })));
      });
      root.appendChild(h('div', { class: 'row between' }, h('h2', { text: 'Consult #' + c.id }), DB.badge(STATUS[c.status], c.status)));
      root.appendChild(h('div', { class: 'card' },
        h('div', { class: 'row' }, c.urgency === 'urgent' ? DB.badge('Urgent', 'urgent') : DB.badge('Routine')),
        h('div', { class: 'kv' },
          h('span', { text: 'From' }), h('span', { text: c.from_name + ' (' + c.author + ')' }),
          h('span', { text: 'To' }), h('span', { text: c.to_name }),
          h('span', { text: 'Sent' }), h('span', { text: DB.fmt(c.created_at) }),
          c.seen_at ? h('span', { text: 'Seen' }) : null, c.seen_at ? h('span', { text: DB.fmt(c.seen_at) }) : null,
          h('span', { text: 'Patient' }), h('span', { text: (c.patient_initials || '—') + '  ' + (c.patient_mrn || '') })),
        h('div', { class: 'body', text: c.question })));
      root.appendChild(thread);
      if (c.can_reply) {
        var body = h('textarea', { maxlength: 1500, placeholder: c.is_receiver ? 'Write your answer…' : 'Write a follow-up…' });
        var send = h('button', { class: 'btn', text: 'Send' });
        send.addEventListener('click', function () {
          DB.busy(send, function () { return DB.api('consults', 'reply', { id: c.id, body: body.value }); })
            .then(function () { detail(root, c.id); }).catch(function () {});
        });
        root.appendChild(h('div', { class: 'field' }, body));
        var row = h('div', { class: 'row' }, send);
        if (c.can_close) row.appendChild(h('button', { class: 'btn sec', text: 'Close consult', onclick: function () {
          DB.confirm('Close this consult? Its patient reference is cleared automatically some days after closing.').then(function (ok) {
            if (ok) DB.api('consults', 'close', { id: c.id }).then(function () { detail(root, c.id); }).catch(DB.fail);
          });
        } }));
        root.appendChild(row);
      } else if (c.status === 'closed') {
        root.appendChild(h('p', { class: 'muted center', text: 'Closed ' + DB.fmt(c.closed_at) }));
      }
    }).catch(function (e) { DB.fail(e); DB.open('consults'); });
  }

  DB.register('consults', { render: render });
})();
