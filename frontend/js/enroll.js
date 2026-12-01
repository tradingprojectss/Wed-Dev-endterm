/* enroll.js — enrollment form (enroll.html) and confirmation page (confirmation.html) */

/* ---------- Enrollment form ---------- */
UI.ready(async function (user) {
  if (PAGE !== 'enroll') return;
  const wrap = $('#enroll-wrap');
  const id = new URLSearchParams(location.search).get('id');
  if (!/^\d+$/.test(id || '')) { UI.notFound(wrap, 'Course not found'); return; }

  let c;
  try {
    c = (await API.get('course.php', { id })).course;
  } catch (e) {
    if (e.status === 404) UI.notFound(wrap, 'Course not found'); else UI.error(wrap, e.message, () => location.reload());
    return;
  }

  $('#course-summary').innerHTML =
    '<img src="' + UI.courseImage(c.faculty_slug) + '" alt="">' +
    '<div class="card-body"><p class="meta">' + esc(c.code) + ' · ' + esc(c.level) + '</p>' +
    '<h2>' + esc(c.title) + '</h2><p class="muted small">' + esc(c.teacher) + '</p>' +
    '<ul class="plain"><li>📅 ' + esc(c.semester) + '</li>' +
    c.schedule.map(s => '<li>🗓 ' + esc(s.day) + ' ' + esc(s.start) + '–' + esc(s.end) + ' · room ' + esc(s.room) + '</li>').join('') +
    '<li>🎓 ' + c.credits + ' credits</li><li>💺 ' + c.seats_left + ' seats left</li></ul></div>';

  const form = $('#enroll-form');
  const mine = c.my_enrollment && ['pending', 'confirmed'].includes(c.my_enrollment.status);
  if (mine) Validator.showAlert(form, 'You are already enrolled in this course.');
  else if (c.seats_left <= 0) Validator.showAlert(form, 'This course is full.');

  form.full_name.value = user.first_name + ' ' + user.last_name;
  form.email.value = user.email;
  form.phone.value = user.phone || '';

  const counter = $('#comment-count');
  form.comment.addEventListener('input', () => { counter.textContent = form.comment.value.length + ' / 300'; });

  const rules = {
    phone: v => !v ? 'Phone number is required' : (!Validator.isPhone(v) ? 'Invalid phone number (10–15 digits)' : ''),
    group_label: v => !v ? 'Please choose a seminar group' : '',
    format: v => !v ? 'Please choose a study format' : '',
    comment: v => v.length > 300 ? 'Comment is too long (max 300 characters)' : '',
    agree: v => !v ? 'You must accept the enrollment rules' : ''
  };
  Validator.live(form, rules);

  form.addEventListener('submit', async e => {
    e.preventDefault();
    Validator.hideAlert(form);
    if (!Validator.validate(form, rules)) { Validator.showAlert(form, 'Please fix the highlighted fields.'); return; }
    Validator.busy(form, true);
    try {
      const r = await API.post('enrollments.php', {
        course_id: c.id, group_label: form.group_label.value, format: form.format.value,
        phone: form.phone.value, comment: form.comment.value, agree: form.agree.checked
      });
      location.href = 'confirmation.html?id=' + r.id;
    } catch (err) {
      Validator.busy(form, false);
      Validator.applyServerErrors(form, err);       // seats / duplicate / schedule-conflict messages come from PHP
    }
  });
});

/* ---------- Confirmation ---------- */
UI.ready(async function () {
  if (PAGE !== 'confirmation') return;
  const box = $('#confirmation');
  const id = new URLSearchParams(location.search).get('id');
  if (!/^\d+$/.test(id || '')) { UI.notFound(box, 'Enrollment not found'); return; }
  UI.loading(box);
  try {
    const en = (await API.get('enrollments.php', { id })).enrollments[0];
    box.innerHTML =
      '<div class="success-card card"><div class="card-body">' +
      '<div class="success-icon" aria-hidden="true">✓</div>' +
      '<h1>Success!</h1><p class="lead-sm">Your enrollment request has been submitted.</p>' +
      '<table class="info-table"><tbody>' +
      '<tr><th scope="row">Enrollment ID</th><td>#' + en.id + '</td></tr>' +
      '<tr><th scope="row">Course</th><td>' + esc(en.code + ' — ' + en.title) + '</td></tr>' +
      '<tr><th scope="row">Semester</th><td>' + esc(en.semester) + '</td></tr>' +
      '<tr><th scope="row">Seminar group</th><td>' + esc(en.group_label) + '</td></tr>' +
      '<tr><th scope="row">Format</th><td>' + esc(en.format) + '</td></tr>' +
      '<tr><th scope="row">Submitted</th><td>' + UI.fmtDate(en.created_at) + '</td></tr>' +
      '<tr><th scope="row">Status</th><td>' + UI.statusBadge(en.status) + '</td></tr></tbody></table>' +
      '<p class="muted small">The administration will review your request. You can follow its status in your profile.</p>' +
      '<div class="btn-row"><a class="btn btn-primary" href="' + url('profile.html') + '#enrollments">View my enrollments</a>' +
      '<a class="btn btn-outline" href="' + url('courses.html') + '">Browse more courses</a></div></div></div>';
  } catch (e) {
    if (e.status === 404) UI.notFound(box, 'Enrollment not found'); else UI.error(box, e.message, () => location.reload());
  }
});
