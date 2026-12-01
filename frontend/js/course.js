/* course.js — course details page (pages/course.html?id=...): data, schedule, reviews, enroll button, review form */

UI.ready(async function (user) {
  const box = $('#course');
  const id = new URLSearchParams(location.search).get('id');
  if (!/^\d+$/.test(id || '')) { UI.notFound(box, 'Course not found'); return; }

  async function load() {
    UI.loading(box, 'Loading course…');
    let c;
    try {
      c = (await API.get('course.php', { id })).course;
    } catch (e) {
      if (e.status === 404) UI.notFound(box, 'Course not found'); else UI.error(box, e.message, load);
      return;
    }
    document.title = c.title + ' · ' + SITE.short;
    render(c);
  }

  function render(c) {
    const used = c.capacity - c.seats_left;
    const pct = Math.min(100, Math.round(used / c.capacity * 100));
    const mine = c.my_enrollment && ['pending', 'confirmed'].includes(c.my_enrollment.status) ? c.my_enrollment : null;

    let action;
    if (mine) {
      action = '<p class="notice">You are already enrolled (status: ' + UI.statusBadge(mine.status) + ')</p>' +
        '<a class="btn btn-lg" href="' + url('profile.html') + '#enrollments">View my enrollments</a>';
    } else if (c.seats_left <= 0) {
      action = '<button class="btn btn-lg" disabled>Course is full</button>';
    } else if (user) {
      action = '<a class="btn btn-primary btn-lg" href="' + url('enroll.html?id=' + c.id) + '">Enroll now</a>';
    } else {
      action = '<a class="btn btn-primary btn-lg" href="' + ROOT + 'login.html?next=' + encodeURIComponent((ROOT ? 'pages/' : '') + 'enroll.html?id=' + c.id) + '">Log in to enroll</a>';
    }

    const reviews = c.reviews.length
      ? c.reviews.map(r => '<article class="review"><p class="stars">' + UI.stars(r.rating) + '</p><p>' + esc(r.comment || '—') + '</p>' +
          '<p class="muted small">' + esc(r.author) + ' · ' + UI.fmtDate(r.created_at) + '</p></article>').join('')
      : '<p class="muted">No reviews yet.</p>';

    const reviewForm = c.can_review
      ? '<form id="review-form" class="card panel" novalidate><h3>' + (c.my_review ? 'Update your review' : 'Leave a review') + '</h3>' +
        '<div class="field"><label for="rating">Rating</label><select id="rating" name="rating"><option value="">Choose…</option>' +
        [5, 4, 3, 2, 1].map(n => '<option value="' + n + '"' + (c.my_review && c.my_review.rating === n ? ' selected' : '') + '>' + n + ' — ' + '★'.repeat(n) + '</option>').join('') + '</select></div>' +
        '<div class="field"><label for="comment">Comment <span class="opt">(optional)</span></label><textarea id="comment" name="comment" maxlength="500">' + esc(c.my_review ? c.my_review.comment : '') + '</textarea></div>' +
        '<button type="submit" class="btn btn-primary">Save review</button></form>'
      : '';

    box.innerHTML =
      '<nav class="breadcrumb" aria-label="Breadcrumb"><a href="' + url('courses.html') + '">Courses</a> / <span>' + esc(c.code) + '</span></nav>' +
      '<div class="details"><div class="details-main">' +
      '<img class="details-img" src="' + UI.courseImage(c.faculty_slug) + '" alt="' + esc(c.faculty) + ' illustration">' +
      '<p class="meta"><span class="badge">' + esc(c.faculty) + '</span> ' + esc(c.code) + ' · ' + esc(c.level) + '</p>' +
      '<h1>' + esc(c.title) + '</h1>' +
      '<p class="stars">' + UI.stars(c.avg_rating) + ' <span>' + (c.review_count ? c.avg_rating.toFixed(1) + ' from ' + c.review_count + ' review(s)' : 'no reviews yet') + '</span></p>' +
      '<p class="lead-sm">' + esc(c.description) + '</p>' +
      '<h2>What you will get</h2><ul class="checklist">' + c.features.map(f => '<li>' + esc(f) + '</li>').join('') + '</ul>' +
      '<h2>Instructor</h2><p><strong>' + esc(c.teacher) + '</strong><br><span class="muted">' + esc(c.teacher_bio) + '</span></p>' +
      '<h2>Reviews</h2><div id="reviews">' + reviews + '</div>' + reviewForm +
      '</div>' +
      '<aside class="details-side card"><div class="card-body">' +
      '<p class="price-lg">' + c.credits + ' credits</p>' +
      '<table class="info-table"><tbody>' +
      '<tr><th scope="row">Semester</th><td>' + esc(c.semester) + '</td></tr>' +
      c.schedule.map(s => '<tr><th scope="row">' + esc(s.day) + '</th><td>' + esc(s.start) + '–' + esc(s.end) + ', room ' + esc(s.room) + '</td></tr>').join('') +
      '</tbody></table>' +
      '<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '"><span style="width:' + pct + '%"></span></div>' +
      '<p class="small muted">' + (c.seats_left > 0 ? c.seats_left + ' of ' + c.capacity + ' seats left' : 'No seats left') + '</p>' +
      action + '</div></aside></div>' +
      '<section class="section"><h2>More in ' + esc(c.faculty) + '</h2><div class="grid grid-3" id="related"></div></section>';

    // Related courses: a second, independent AJAX request
    const related = $('#related');
    API.get('courses.php', { faculty_id: c.faculty_id, per_page: 4 }).then(d => {
      const list = d.courses.filter(x => x.id !== c.id).slice(0, 3);
      related.innerHTML = list.length ? list.map(UI.courseCard).join('') : '<p class="muted">No other courses in this faculty yet.</p>';
    }).catch(() => { related.innerHTML = ''; });

    const form = $('#review-form');
    if (form) {
      const rules = { rating: v => !v ? 'Please choose a rating' : '', comment: v => v.length > 500 ? 'Comment is too long (max 500 characters)' : '' };
      Validator.live(form, rules);
      form.addEventListener('submit', async e => {
        e.preventDefault();
        Validator.hideAlert(form);
        if (!Validator.validate(form, rules)) return;
        Validator.busy(form, true);
        try {
          await API.post('reviews.php', { course_id: c.id, rating: Number(form.rating.value), comment: form.comment.value });
          UI.toast('Thank you for your review!');
          load();                                   // re-render with the new review and rating
        } catch (err) {
          Validator.busy(form, false);
          Validator.applyServerErrors(form, err);
        }
      });
    }
  }

  load();
});
