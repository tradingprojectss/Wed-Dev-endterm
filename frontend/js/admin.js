/* admin.js — admin panel. Every section talks to a PHP endpoint under backend/api/admin/ (JSON over Fetch).
   The server checks the admin role on every call; this page only hides what a student should not see. */

UI.ready(function (me) {
  const content = $('#admin-content');
  const tabs = $$('[data-tab]');
  const dialog = $('#form-dialog');
  let dform = $('#dialog-form');

  const state = { users: { page: 1, q: '' }, courses: { page: 1, q: '' }, teachers: { page: 1 }, news: { page: 1 }, enrollments: { page: 1, q: '', status: '' } };
  const opt = (items, sel) => items.map(i => '<option value="' + esc(i.value) + '"' + (String(i.value) === String(sel) ? ' selected' : '') + '>' + esc(i.label) + '</option>').join('');
  const statusOptions = sel => opt(['pending', 'confirmed', 'rejected', 'cancelled'].map(s => ({ value: s, label: s.charAt(0).toUpperCase() + s.slice(1) })), sel);
  const table = (head, rows, empty) =>
    '<div class="table-wrap"><table><thead><tr>' + head.map(h => '<th>' + h + '</th>').join('') + '</tr></thead><tbody>' +
    (rows.length ? rows.join('') : '<tr><td colspan="' + head.length + '" class="empty-cell">' + (empty || 'Nothing to show') + '</td></tr>') + '</tbody></table></div>';
  const searchBox = (id, value, placeholder) =>
    '<input type="search" id="' + id + '" value="' + esc(value) + '" placeholder="' + placeholder + '" aria-label="Search" class="search-inline">';

  async function guarded(el, fn) {
    UI.loading(el);
    try { await fn(); } catch (e) { UI.error(el, e.message, () => guarded(el, fn)); }
  }

  /* ================= Dialog form builder (used for create / edit) ================= */
  function openForm({ title, fields, values, onSave }) {
    values = values || {};
    $('#dialog-title').textContent = title;
    // Fresh <form> on every open, so old event listeners from a previous dialog cannot interfere
    const fresh = dform.cloneNode(false);
    dform.replaceWith(fresh);
    dform = fresh;
    dform.innerHTML = fields.map(f => {
        const v = values[f.name] === undefined || values[f.name] === null ? '' : values[f.name];
        let input;
        if (f.type === 'select') input = '<select id="f_' + f.name + '" name="' + f.name + '"><option value="">Choose…</option>' + opt(f.options, v) + '</select>';
        else if (f.type === 'textarea') input = '<textarea id="f_' + f.name + '" name="' + f.name + '">' + esc(Array.isArray(v) ? v.join('\n') : v) + '</textarea>';
        else if (f.type === 'days') input = '<div class="days">' + ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((d, i) =>
          '<label><input type="checkbox" name="days" value="' + (i + 1) + '"' + ((v || []).includes(i + 1) ? ' checked' : '') + '> ' + d + '</label>').join('') + '</div>';
        else input = '<input id="f_' + f.name + '" name="' + f.name + '" type="' + (f.type || 'text') + '" value="' + esc(v) + '"' + (f.attrs ? ' ' + f.attrs : '') + '>';
        return '<div class="field"><label for="f_' + f.name + '">' + esc(f.label) + (f.hint ? ' <span class="opt">(' + esc(f.hint) + ')</span>' : '') + '</label>' + input + '</div>';
      }).join('') +
      '<div class="btn-row"><button type="submit" class="btn btn-primary">Save</button><button type="button" class="btn btn-outline" id="dialog-cancel">Cancel</button></div>';
    $('#dialog-cancel').addEventListener('click', () => dialog.close());

    const rules = {};
    fields.forEach(f => { if (f.check) rules[f.name] = f.check; });
    Validator.live(dform, rules);
    dform.onsubmit = async e => {
      e.preventDefault();
      Validator.hideAlert(dform);
      if (!Validator.validate(dform, rules)) return;
      const data = {};
      fields.forEach(f => {
        if (f.type === 'days') data.days = $$('input[name=days]:checked', dform).map(c => Number(c.value));
        else data[f.name] = dform.elements[f.name].value;
      });
      Validator.busy(dform, true);
      try {
        await onSave(data);
        dialog.close();
      } catch (err) {
        Validator.applyServerErrors(dform, err);
      } finally {
        Validator.busy(dform, false);
      }
    };
    dialog.showModal();
  }

  const req = msg => v => !v ? msg : '';

  /* ================= Dashboard + Reports ================= */
  let reportCache = null;
  async function loadReports() { reportCache = await API.get('admin/reports.php'); return reportCache; }

  async function dashboard() {
    await guarded(content, async () => {
      const r = await loadReports();
      const k = r.kpi;
      content.innerHTML = '<h2>Dashboard</h2><div class="stat-tiles">' +
        [['students', 'Students'], ['courses', 'Courses'], ['enrollments', 'Enrollments']].map(x => '<div class="tile"><strong>' + k[x[0]] + '</strong><span>' + x[1] + '</span></div>').join('') +
        '<div class="tile accent"><strong>' + k.pending + '</strong><span>Pending requests</span></div></div>' +
        '<p class="muted small">Average course rating: <strong>' + (k.avg_rating === null ? '–' : k.avg_rating) + '</strong> · Contact messages: <strong>' + k.messages + '</strong></p>' +
        '<h3>Seat occupancy</h3><ul class="bars">' + r.fill.map(c =>
          '<li><span title="' + esc(c.title) + '">' + esc(c.code) + '</span><div class="progress"><span style="width:' + Math.min(100, c.fill_percent) + '%"></span></div><em>' + c.taken + '/' + c.capacity + '</em></li>').join('') + '</ul>' +
        '<h3>Enrollments by status</h3>' + table(['Status', 'Total'], r.status.map(s => '<tr><td>' + UI.statusBadge(s.status) + '</td><td>' + s.total + '</td></tr>')) +
        '<p><button class="btn btn-outline btn-sm" id="open-reports">All SQL reports →</button></p>';
      $('#open-reports').addEventListener('click', () => show('reports'));
    });
  }

  async function reports() {
    await guarded(content, async () => {
      const r = await loadReports();
      content.innerHTML = '<h2>SQL reports</h2><p class="muted">Each table below is the result of an aggregate SQL query (see <code>backend/sql/queries.sql</code>).</p>' +
        '<h3>Enrollments per faculty <span class="opt">JOIN · COUNT · SUM · GROUP BY</span></h3>' +
        table(['Faculty', 'Enrollments', 'Students', 'Credits'], r.by_faculty.map(x => '<tr><td>' + esc(x.faculty) + '</td><td>' + x.enrollments + '</td><td>' + x.students + '</td><td>' + x.credits + '</td></tr>')) +
        '<h3>Top teachers by rating <span class="opt">LEFT JOIN · AVG · HAVING</span></h3>' +
        table(['Teacher', 'Faculty', 'Courses', 'Reviews', 'Avg rating'], r.top_teachers.map(x => '<tr><td>' + esc(x.teacher) + '</td><td>' + esc(x.faculty) + '</td><td>' + x.courses + '</td><td>' + x.reviews + '</td><td>' + x.avg_rating + '</td></tr>')) +
        '<h3>Course fill rate <span class="opt">LEFT JOIN · COUNT · MAX</span></h3>' +
        table(['Course', 'Taken / capacity', 'Fill', 'Last enrollment'], r.fill.map(x => '<tr><td>' + esc(x.code + ' ' + x.title) + '</td><td>' + x.taken + ' / ' + x.capacity + '</td><td>' + x.fill_percent + '%</td><td>' + (x.last_enrollment ? UI.fmtDate(x.last_enrollment) : '—') + '</td></tr>')) +
        '<h3>Enrollments per month (last 6 months) <span class="opt">date filter · GROUP BY</span></h3>' +
        table(['Month', 'Total', 'Confirmed', 'Pending', 'Closed'], r.monthly.map(x => '<tr><td>' + esc(x.month) + '</td><td>' + x.total + '</td><td>' + x.confirmed + '</td><td>' + x.pending + '</td><td>' + x.closed + '</td></tr>')) +
        '<h3>Most active students <span class="opt">subquery in HAVING</span></h3>' +
        table(['Student', 'Email', 'Active courses', 'Credits'], r.busy.map(x => '<tr><td>' + esc(x.student) + '</td><td>' + esc(x.email) + '</td><td>' + x.active_courses + '</td><td>' + x.credits + '</td></tr>')) +
        '<h3>Courses without enrollments <span class="opt">LEFT JOIN … IS NULL</span></h3>' +
        table(['Course', 'Faculty'], r.empty.map(x => '<tr><td>' + esc(x.code + ' ' + x.title) + '</td><td>' + esc(x.faculty) + '</td></tr>'), 'Every course has at least one enrollment 🎉');
    });
  }

  /* ================= Users ================= */
  async function users() {
    const s = state.users;
    await guarded(content, async () => {
      const d = await API.get('admin/users.php', { q: s.q, page: s.page, per_page: 10 });
      content.innerHTML = '<div class="toolbar"><h2>Users (' + d.total + ')</h2>' + searchBox('user-search', s.q, 'Search name or email…') + '</div>' +
        table(['ID', 'Name', 'Email', 'Role', 'Enrollments', 'Joined', ''], d.users.map(u => {
          const self = u.id === d.me;
          return '<tr><td>' + u.id + '</td><td>' + esc(u.first_name + ' ' + u.last_name) + '</td><td>' + esc(u.email) + '</td>' +
            '<td><select data-role="' + u.id + '" aria-label="Role"' + (self ? ' disabled' : '') + '>' + opt([{ value: 'student', label: 'Student' }, { value: 'admin', label: 'Admin' }], u.role) + '</select></td>' +
            '<td>' + u.enrollments + '</td><td>' + UI.fmtDate(u.created_at) + '</td>' +
            '<td>' + (self ? '<em class="muted small">you</em>' : '<button class="btn btn-sm btn-danger" data-delete-user="' + u.id + '">Delete</button>') + '</td></tr>';
        }), 'No users found') + '<div class="chips pager" id="admin-pager"></div>';
      UI.pager($('#admin-pager'), d, p => { s.page = p; users(); });
      $('#user-search').addEventListener('input', UI.debounce(e => { s.q = e.target.value.trim(); s.page = 1; users(); }, 350));
      const input = $('#user-search'); input.focus(); input.setSelectionRange(input.value.length, input.value.length);
    });
  }

  /* ================= Courses (full CRUD) ================= */
  async function courses() {
    const s = state.courses;
    await guarded(content, async () => {
      const d = await API.get('admin/courses.php', { q: s.q, page: s.page, per_page: 10 });
      content.innerHTML = '<div class="toolbar"><h2>Courses (' + d.total + ')</h2>' + searchBox('course-search', s.q, 'Search code, title, teacher…') +
        '<button class="btn btn-primary" data-action="add-course">+ Add course</button></div>' +
        table(['Code', 'Title', 'Faculty', 'Teacher', 'Days', 'Seats', ''], d.courses.map(c =>
          '<tr><td>' + esc(c.code) + '</td><td>' + esc(c.title) + '</td><td>' + esc(c.faculty) + '</td><td>' + esc(c.teacher) + '</td><td>' + esc(c.days || '') + '</td>' +
          '<td>' + c.taken + ' / ' + c.capacity + '</td><td class="actions"><button class="btn btn-sm" data-edit-course="' + c.id + '">Edit</button> ' +
          '<button class="btn btn-sm btn-danger" data-delete-course="' + c.id + '">Delete</button></td></tr>'), 'No courses found') + '<div class="chips pager" id="admin-pager"></div>';
      UI.pager($('#admin-pager'), d, p => { s.page = p; courses(); });
      $('#course-search').addEventListener('input', UI.debounce(e => { s.q = e.target.value.trim(); s.page = 1; courses(); }, 350));
      const input = $('#course-search'); input.focus(); input.setSelectionRange(input.value.length, input.value.length);
    });
  }

  async function courseForm(id) {
    try {
      const meta = await API.get('meta.php');
      const existing = id ? (await API.get('admin/courses.php', { id })).course : null;
      const num = (label, min, max) => v => { const n = Number(v); return v === '' ? label + ' is required' : (!Number.isInteger(n) || n < min || n > max ? label + ' must be a whole number from ' + min + ' to ' + max : ''); };
      openForm({
        title: existing ? 'Edit course' : 'Add course',
        values: existing || { start: '09:00', end: '10:30' },
        fields: [
          { name: 'code', label: 'Code', attrs: 'placeholder="CS101"', check: v => !v ? 'Course code is required' : (!/^[A-Za-z]{2,5}\d{2,4}$/.test(v) ? 'Use a code like CS101 (letters + digits)' : '') },
          { name: 'title', label: 'Title', check: v => !v ? 'Title is required' : (v.length < 3 ? 'Title is too short' : '') },
          { name: 'faculty_id', label: 'Faculty', type: 'select', options: meta.faculties.map(f => ({ value: f.id, label: f.name })), check: req('Choose a faculty') },
          { name: 'teacher_id', label: 'Teacher', type: 'select', options: meta.teachers.map(t => ({ value: t.id, label: t.full_name })), check: req('Choose a teacher') },
          { name: 'semester_id', label: 'Semester', type: 'select', options: meta.semesters.map(s => ({ value: s.id, label: s.name })), check: req('Choose a semester') },
          { name: 'level', label: 'Level', type: 'select', options: meta.levels.map(l => ({ value: l, label: l })), check: req('Choose a level') },
          { name: 'credits', label: 'Credits', type: 'number', attrs: 'min="1" max="10"', check: num('Credits', 1, 10) },
          { name: 'capacity', label: 'Capacity', type: 'number', attrs: 'min="1" max="500"', check: num('Capacity', 1, 500) },
          { name: 'days', label: 'Days', type: 'days' },
          { name: 'start', label: 'Start time', type: 'time', check: req('Start time is required') },
          { name: 'end', label: 'End time', type: 'time', check: (v, f) => !v ? 'End time is required' : (f.elements.start.value && v <= f.elements.start.value ? 'End time must be after start time' : '') },
          { name: 'room_id', label: 'Room', type: 'select', options: meta.rooms.map(r => ({ value: r.id, label: r.name + ' — ' + r.building })), check: req('Choose a room') },
          { name: 'description', label: 'Description', type: 'textarea', check: v => v.length < 20 ? 'Description must be at least 20 characters' : '' },
          { name: 'features', label: 'Features', type: 'textarea', hint: 'one per line', check: v => !v.split('\n').some(s => s.trim()) ? 'Add at least one feature (one per line)' : '' }
        ],
        onSave: async data => {
          if (!data.days.length) { const e = new ApiError(422, 'Please fix the highlighted fields.', { days: 'Choose at least one day' }); throw e; }
          if (existing) await API.put('admin/courses.php', Object.assign({ id: existing.id }, data)); else await API.post('admin/courses.php', data);
          UI.toast(existing ? 'Course updated' : 'Course created');
          courses();
        }
      });
    } catch (e) { UI.toast(e.message, 'error'); }
  }

  /* ================= Teachers (CRUD) ================= */
  async function teachers() {
    const s = state.teachers;
    await guarded(content, async () => {
      const d = await API.get('admin/teachers.php', { page: s.page, per_page: 10 });
      content.innerHTML = '<div class="toolbar"><h2>Teachers (' + d.total + ')</h2><button class="btn btn-primary" data-action="add-teacher">+ Add teacher</button></div>' +
        table(['Name', 'Email', 'Faculty', 'Courses', ''], d.teachers.map(t =>
          '<tr><td>' + esc(t.full_name) + '</td><td>' + esc(t.email) + '</td><td>' + esc(t.faculty) + '</td><td>' + t.courses + '</td>' +
          '<td class="actions"><button class="btn btn-sm" data-edit-teacher=\'' + esc(JSON.stringify(t)) + '\'>Edit</button> <button class="btn btn-sm btn-danger" data-delete-teacher="' + t.id + '">Delete</button></td></tr>')) +
        '<div class="chips pager" id="admin-pager"></div>';
      UI.pager($('#admin-pager'), d, p => { s.page = p; teachers(); });
    });
  }

  async function teacherForm(t) {
    try {
      const meta = await API.get('meta.php');
      openForm({
        title: t ? 'Edit teacher' : 'Add teacher', values: t,
        fields: [
          { name: 'full_name', label: 'Full name', check: v => !v ? 'Name is required' : (v.length < 3 ? 'Name is too short' : '') },
          { name: 'email', label: 'Email', type: 'email', check: v => !v ? 'Email is required' : (!Validator.isEmail(v) ? 'Please enter a valid email' : '') },
          { name: 'faculty_id', label: 'Faculty', type: 'select', options: meta.faculties.map(f => ({ value: f.id, label: f.name })), check: req('Choose a faculty') },
          { name: 'bio', label: 'Bio', type: 'textarea', hint: 'optional', check: v => v.length > 500 ? 'Bio is too long (max 500 characters)' : '' }
        ],
        onSave: async data => {
          if (t) await API.put('admin/teachers.php', Object.assign({ id: t.id }, data)); else await API.post('admin/teachers.php', data);
          UI.toast(t ? 'Teacher updated' : 'Teacher added');
          teachers();
        }
      });
    } catch (e) { UI.toast(e.message, 'error'); }
  }

  /* ================= News (CRUD) ================= */
  async function news() {
    const s = state.news;
    await guarded(content, async () => {
      const d = await API.get('admin/news.php', { page: s.page, per_page: 10 });
      content.innerHTML = '<div class="toolbar"><h2>News (' + d.total + ')</h2><button class="btn btn-primary" data-action="add-news">+ Add news</button></div>' +
        table(['Date', 'Topic', 'Title', ''], d.news.map(n =>
          '<tr><td>' + UI.fmtDate(n.published_at) + '</td><td>' + esc(n.tag) + '</td><td>' + esc(n.title) + '</td>' +
          '<td class="actions"><button class="btn btn-sm" data-edit-news=\'' + esc(JSON.stringify(n)) + '\'>Edit</button> <button class="btn btn-sm btn-danger" data-delete-news="' + n.id + '">Delete</button></td></tr>')) +
        '<div class="chips pager" id="admin-pager"></div>';
      UI.pager($('#admin-pager'), d, p => { s.page = p; news(); });
    });
  }

  function newsForm(n) {
    openForm({
      title: n ? 'Edit news' : 'Add news', values: n,
      fields: [
        { name: 'tag', label: 'Topic', type: 'select', options: ['Admissions', 'Research', 'Campus', 'Events'].map(t => ({ value: t, label: t })), check: req('Choose a topic') },
        { name: 'title', label: 'Title', check: v => v.length < 5 ? 'Title must be at least 5 characters' : '' },
        { name: 'summary', label: 'Summary', check: v => v.length < 10 ? 'Summary must be at least 10 characters' : (v.length > 255 ? 'Summary is too long' : '') },
        { name: 'body', label: 'Text', type: 'textarea', check: v => v.length < 20 ? 'Text must be at least 20 characters' : '' }
      ],
      onSave: async data => {
        if (n) await API.put('admin/news.php', Object.assign({ id: n.id }, data)); else await API.post('admin/news.php', data);
        UI.toast(n ? 'News updated' : 'News published');
        news();
      }
    });
  }

  /* ================= Enrollments (status changes) ================= */
  async function enrollments() {
    const s = state.enrollments;
    await guarded(content, async () => {
      const d = await API.get('admin/enrollments.php', { q: s.q, status: s.status, page: s.page, per_page: 10 });
      content.innerHTML = '<div class="toolbar"><h2>Enrollments (' + d.total + ')</h2>' + searchBox('enr-search', s.q, 'Search student or course…') +
        '<label class="inline">Status <select id="status-filter"><option value="">All</option>' + statusOptions(s.status) + '</select></label></div>' +
        table(['ID', 'Student', 'Course', 'Group', 'Date', 'Status'], d.enrollments.map(e =>
          '<tr><td>#' + e.id + '</td><td>' + esc(e.student) + '<br><span class="muted small">' + esc(e.email) + '</span></td><td>' + esc(e.code) + '</td><td>' + esc(e.group_label) + '</td>' +
          '<td>' + UI.fmtDate(e.created_at) + '</td><td><select data-status="' + e.id + '" data-old="' + e.status + '" aria-label="Status">' + statusOptions(e.status) + '</select></td></tr>')) +
        '<div class="chips pager" id="admin-pager"></div>';
      UI.pager($('#admin-pager'), d, p => { s.page = p; enrollments(); });
      $('#enr-search').addEventListener('input', UI.debounce(e => { s.q = e.target.value.trim(); s.page = 1; enrollments(); }, 350));
      const input = $('#enr-search'); input.focus(); input.setSelectionRange(input.value.length, input.value.length);
    });
  }

  /* ================= Tabs and event delegation ================= */
  const views = { dashboard, reports, users, courses, teachers, news, enrollments };
  function show(name) {
    if (!views[name]) name = 'dashboard';
    tabs.forEach(t => t.classList.toggle('active', t.dataset.tab === name));
    history.replaceState(null, '', '#' + name);
    views[name]();
  }
  tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));

  content.addEventListener('click', async e => {
    const d = e.target.dataset;
    if (d.action === 'add-course') courseForm(null);
    if (d.action === 'add-teacher') teacherForm(null);
    if (d.action === 'add-news') newsForm(null);
    if (d.editCourse) courseForm(Number(d.editCourse));
    if (d.editTeacher) teacherForm(JSON.parse(d.editTeacher));
    if (d.editNews) newsForm(JSON.parse(d.editNews));

    const del = async (label, endpoint, id, reload) => {
      if (!confirm('Delete this ' + label + '? This cannot be undone.')) return;
      try { await API.del(endpoint, { id: Number(id) }); UI.toast(label.charAt(0).toUpperCase() + label.slice(1) + ' deleted'); reload(); }
      catch (err) { UI.toast(err.message, 'error'); }       // e.g. "course has enrollments" (409) comes from PHP
    };
    if (d.deleteCourse) del('course', 'admin/courses.php', d.deleteCourse, courses);
    if (d.deleteTeacher) del('teacher', 'admin/teachers.php', d.deleteTeacher, teachers);
    if (d.deleteNews) del('news item', 'admin/news.php', d.deleteNews, news);
    if (d.deleteUser) del('user', 'admin/users.php', d.deleteUser, users);
  });

  content.addEventListener('change', async e => {
    const t = e.target;
    try {
      if (t.dataset.status) {
        await API.put('admin/enrollments.php', { id: Number(t.dataset.status), status: t.value });
        t.dataset.old = t.value;
        UI.toast('Status changed to ' + t.value);
      }
      if (t.dataset.role) { await API.put('admin/users.php', { id: Number(t.dataset.role), role: t.value }); UI.toast('Role updated'); }
    } catch (err) {
      if (t.dataset.old) t.value = t.dataset.old;
      UI.toast(err.message, 'error');
    }
    if (t.id === 'status-filter') { state.enrollments.status = t.value; state.enrollments.page = 1; enrollments(); }
  });

  show(location.hash.slice(1));
});
