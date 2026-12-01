/* profile.js — personal account: details, edit form (with photo upload), enrollment history */

UI.ready(function (initialUser) {
  let user = initialUser;
  const nameRe = /^[\p{L}][\p{L}\s'-]{1,59}$/u;
  const view = $('#profile-view');
  const form = $('#profile-form');
  const tbody = $('#enrollments-body');
  const editBtn = $('#edit-btn');

  function renderView() {
    view.innerHTML =
      '<img class="avatar-lg" src="' + UI.avatar(user) + '" alt="Profile photo">' +
      '<h2>' + esc(user.first_name + ' ' + user.last_name) + '</h2>' +
      '<p class="muted">' + (user.role === 'admin' ? 'Administrator' : 'Student') + '</p>' +
      '<dl class="details-list">' +
      '<dt>Email</dt><dd>' + esc(user.email) + '</dd>' +
      '<dt>Phone</dt><dd>' + (esc(user.phone) || '—') + '</dd>' +
      '<dt>Date of birth</dt><dd>' + (user.dob ? UI.fmtDate(user.dob + 'T00:00:00') : '—') + '</dd>' +
      '<dt>Member since</dt><dd>' + UI.fmtDate(user.created_at) + '</dd></dl>';
  }

  async function loadEnrollments() {
    tbody.innerHTML = '<tr><td colspan="6" class="empty-cell"><span class="spinner"></span> Loading…</td></tr>';
    try {
      const list = (await API.get('enrollments.php')).enrollments;
      $('#enrollment-total').textContent = list.length;
      if (!list.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="empty-cell">No enrollments yet. <a href="' + url('courses.html') + '">Browse courses</a></td></tr>';
        return;
      }
      tbody.innerHTML = list.map(e =>
        '<tr><td>#' + e.id + '</td>' +
        '<td><a href="' + url('course.html?id=' + e.course_id) + '">' + esc(e.code + ' ' + e.title) + '</a></td>' +
        '<td>' + esc(e.semester) + '</td><td>' + UI.fmtDate(e.created_at) + '</td><td>' + UI.statusBadge(e.status) + '</td>' +
        '<td>' + (['pending', 'confirmed'].includes(e.status) ? '<button class="btn btn-sm btn-danger" data-cancel="' + e.id + '">Cancel</button>' : '') + '</td></tr>').join('');
    } catch (e) {
      tbody.innerHTML = '<tr><td colspan="6" class="empty-cell">' + esc(e.message) + ' <button class="btn btn-sm" id="retry-enr">Try again</button></td></tr>';
      $('#retry-enr').addEventListener('click', loadEnrollments);
    }
  }

  tbody.addEventListener('click', async e => {
    const id = e.target.dataset.cancel;
    if (!id || !confirm('Cancel this enrollment?')) return;
    try {
      await API.post('enrollment_cancel.php', { id: Number(id) });
      UI.toast('Enrollment cancelled');
      loadEnrollments();
    } catch (err) { UI.toast(err.message, 'error'); }
  });

  /* ----- Edit profile ----- */
  function openForm(open) {
    form.hidden = !open;
    view.hidden = open;
    editBtn.hidden = open;
    if (open) {
      form.first_name.value = user.first_name;
      form.last_name.value = user.last_name;
      form.phone.value = user.phone || '';
      form.dob.value = user.dob || '';
      form.avatar.value = '';
      ['current_password', 'new_password', 'confirm'].forEach(n => { form[n].value = ''; });
      Validator.hideAlert(form);
      $$('.has-error', form).forEach(f => f.classList.remove('has-error'));
      $$('.error', form).forEach(el => el.remove());
    }
  }
  editBtn.addEventListener('click', () => openForm(true));
  $('#cancel-edit').addEventListener('click', () => openForm(false));

  const rules = {
    first_name: v => !v ? 'First name is required' : (!nameRe.test(v) ? 'Use letters only (2–60 characters)' : ''),
    last_name: v => !v ? 'Last name is required' : (!nameRe.test(v) ? 'Use letters only (2–60 characters)' : ''),
    phone: v => v && !Validator.isPhone(v) ? 'Invalid phone number (10–15 digits)' : '',
    dob: v => Validator.dateProblem(v, 15),
    avatar: file => {
      if (!file) return '';
      if (!/^image\/(png|jpe?g|webp|gif)$/.test(file.type)) return 'Photo must be a JPG, PNG, WEBP or GIF image';
      return file.size > 2 * 1024 * 1024 ? 'Photo must be smaller than 2 MB' : '';
    },
    new_password: v => v ? Validator.passwordProblem(v) : '',
    current_password: (v, f) => f.new_password.value && !v ? 'Enter your current password' : '',
    confirm: (v, f) => f.new_password.value && v !== f.new_password.value ? 'Passwords do not match' : ''
  };
  Validator.live(form, rules);

  form.addEventListener('submit', async e => {
    e.preventDefault();
    Validator.hideAlert(form);
    if (!Validator.validate(form, rules)) return;
    Validator.busy(form, true);
    try {
      const file = form.avatar.files[0];
      if (file) {
        const fd = new FormData();
        fd.append('avatar', file);
        await API.upload('avatar.php', fd);           // multipart upload, validated again on the server
      }
      const body = { first_name: form.first_name.value, last_name: form.last_name.value, phone: form.phone.value, dob: form.dob.value };
      if (form.new_password.value) {
        body.current_password = form.current_password.value;
        body.new_password = form.new_password.value;
        body.confirm = form.confirm.value;
      }
      await API.put('profile.php', body);
      user = (await API.refresh()).user;
      renderView();
      UI.renderHeader();
      openForm(false);
      UI.toast('Profile saved');
    } catch (err) {
      Validator.applyServerErrors(form, err);
    } finally {
      Validator.busy(form, false);
    }
  });

  $('#profile-logout').addEventListener('click', UI.logout);

  renderView();
  loadEnrollments();
});
