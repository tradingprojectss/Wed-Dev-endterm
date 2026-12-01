/* contact.js — contact form (POST to PHP) and the news page (tag filter + pagination without reload) */

UI.ready(function (user) {
  /* ----- Contact form ----- */
  const form = $('#contact-form');
  if (form) {
    if (user) { form.full_name.value = user.first_name + ' ' + user.last_name; form.email.value = user.email; }
    const rules = {
      full_name: v => !v ? 'Name is required' : (v.length < 2 ? 'Name is too short' : ''),
      email: v => !v ? 'Email is required' : (!Validator.isEmail(v) ? 'Please enter a valid email' : ''),
      subject: v => !v ? 'Please choose a subject' : '',
      message: v => !v ? 'Message is required' : (v.length < 10 ? 'Message must be at least 10 characters' : '')
    };
    Validator.live(form, rules);
    form.addEventListener('submit', async e => {
      e.preventDefault();
      Validator.hideAlert(form);
      if (!Validator.validate(form, rules)) return;
      Validator.busy(form, true);
      try {
        const r = await API.post('contact.php', { full_name: form.full_name.value, email: form.email.value, subject: form.subject.value, message: form.message.value });
        form.reset();
        if (user) { form.full_name.value = user.first_name + ' ' + user.last_name; form.email.value = user.email; }
        Validator.showAlert(form, r.message + ' We will reply within two working days.', 'success');
      } catch (err) {
        Validator.applyServerErrors(form, err);
      } finally {
        Validator.busy(form, false);
      }
    });
  }

  /* ----- News page ----- */
  const grid = $('#news-grid');
  if (grid) {
    const bar = $('#news-tags'), pager = $('#pager');
    let tag = '', page = 1;
    bar.innerHTML = ['All', 'Admissions', 'Research', 'Campus', 'Events'].map((t, i) =>
      '<button type="button" class="chip' + (i === 0 ? ' active' : '') + '" data-tag="' + (i === 0 ? '' : t) + '">' + t + '</button>').join('');

    async function load() {
      UI.loading(grid, 'Loading news…');
      try {
        const d = await API.get('news.php', { tag, page, per_page: 6 });
        if (!d.news.length) UI.empty(grid, 'No news in this topic yet'); else grid.innerHTML = d.news.map(UI.newsCard).join('');
        UI.pager(pager, d, p => { page = p; load(); });
      } catch (e) { UI.error(grid, e.message, load); pager.innerHTML = ''; }
    }
    bar.addEventListener('click', e => {
      if (e.target.dataset.tag === undefined) return;
      $$('.chip', bar).forEach(b => b.classList.toggle('active', b === e.target));
      tag = e.target.dataset.tag; page = 1; load();
    });
    load();
  }
});
