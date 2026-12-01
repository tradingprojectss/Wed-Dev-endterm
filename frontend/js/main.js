/* main.js — shared layout (header / footer), helpers, route guards and the home page.
   To rename the university, change SITE below. */

const SITE = { name: 'UniHub University', short: 'UniHub', year: 2026 };

const ROOT = document.body.dataset.root || '';      // '' for root pages, '../' for pages/
const PAGE = document.body.dataset.page || '';
const ROOT_FILES = ['index.html', 'login.html', 'register.html', 'profile.html', 'admin.html'];

const $ = (sel, el) => (el || document).querySelector(sel);
const $$ = (sel, el) => Array.from((el || document).querySelectorAll(sel));

function esc(v) {
  return String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// Build a link that works from both the root and the pages/ folder
function url(file) {
  return ROOT_FILES.includes(file.split('?')[0]) ? ROOT + file : ROOT + 'pages/' + file;
}

/* ---------- Session state (loaded once from PHP: who is logged in + CSRF token) ---------- */
const App = { user: null, blocked: false };

const READY = (async function () {
  try {
    const d = await API.refresh();
    App.user = d.user;
  } catch (e) {
    App.user = null;
    App.loadError = e;
  }

  // Backend unreachable: show a clear message instead of redirecting to the login page
  if (App.loadError) {
    App.blocked = true;
    UI.renderHeader();
    UI.renderFooter();
    const m = $('#main');
    if (m) UI.error(m, App.loadError.message, () => location.reload());
    return false;
  }

  // Route guards: data-guard="auth" | "admin" | "guest" (the server checks permissions again on every request)
  const guard = document.body.dataset.guard;
  const here = (ROOT ? 'pages/' : '') + location.pathname.split('/').pop() + location.search;
  if ((guard === 'auth' || guard === 'admin') && !App.user) {
    App.blocked = true;
    location.replace(ROOT + 'login.html?next=' + encodeURIComponent(here));
  } else if (guard === 'admin' && App.user.role !== 'admin') {
    App.blocked = true;
    location.replace(ROOT + 'index.html');
  } else if (guard === 'guest' && App.user) {
    App.blocked = true;
    location.replace(ROOT + 'index.html');
  }
  if (!App.blocked) { UI.renderHeader(); UI.renderFooter(); }
  return !App.blocked;
})();

/* ---------- UI helpers ---------- */
const UI = {
  // Runs a page script after the session is known (and only if the guard did not redirect)
  ready(fn) { READY.then(ok => { if (ok) return fn(App.user); }); },

  stars(rating) {
    const full = Math.round(rating);
    return '★'.repeat(full) + '☆'.repeat(5 - full);
  },

  courseImage(slug) { return ROOT + 'images/courses/' + (slug || 'cs') + '.svg'; },

  avatar(user) { return user && user.avatar ? APP_CONFIG.UPLOADS + '/' + encodeURIComponent(user.avatar) : ROOT + 'images/avatar.svg'; },

  fmtDate(value) {
    const d = new Date(String(value).replace(' ', 'T'));
    if (isNaN(d)) return '';
    return String(d.getDate()).padStart(2, '0') + '.' + String(d.getMonth() + 1).padStart(2, '0') + '.' + d.getFullYear();
  },

  statusBadge(status) {
    const label = status.charAt(0).toUpperCase() + status.slice(1);
    return '<span class="badge status-' + esc(status) + '">' + esc(label) + '</span>';
  },

  courseCard(c) {
    const left = c.seats_left;
    const seats = left <= 0 ? '<span class="seats full">Full</span>'
      : '<span class="seats' + (left <= 5 ? ' low' : '') + '">' + left + ' seats left</span>';
    const link = url('course.html?id=' + c.id);
    return '<article class="card course-card">' +
      '<a class="card-img" href="' + link + '" tabindex="-1" aria-hidden="true">' +
      '<img src="' + UI.courseImage(c.faculty_slug) + '" alt="" loading="lazy"><span class="badge badge-over">' + esc(c.faculty) + '</span></a>' +
      '<div class="card-body">' +
      '<p class="meta">' + esc(c.code) + ' · ' + esc(c.level) + '</p>' +
      '<h3><a href="' + link + '">' + esc(c.title) + '</a></h3>' +
      '<p class="stars" aria-label="Rating ' + c.avg_rating + ' out of 5">' + UI.stars(c.avg_rating) + ' <span>' + (c.review_count ? c.avg_rating.toFixed(1) + ' (' + c.review_count + ')' : 'no reviews yet') + '</span></p>' +
      '<p class="muted small">' + esc(c.teacher) + '</p>' +
      '<div class="card-foot"><span class="price">' + c.credits + ' credits</span>' + seats + '</div>' +
      '<a class="btn btn-block" href="' + link + '">View details</a>' +
      '</div></article>';
  },

  newsCard(n) {
    return '<article class="card news-card"><div class="card-body">' +
      '<p class="meta"><span class="badge">' + esc(n.tag) + '</span> ' + UI.fmtDate(n.published_at) + '</p>' +
      '<h3>' + esc(n.title) + '</h3><p>' + esc(n.summary) + '</p>' +
      '<details><summary>Read more</summary><p>' + esc(n.body) + '</p></details>' +
      '</div></article>';
  },

  /* Loading / error / empty states used by every AJAX section */
  loading(el, text) {
    el.innerHTML = '<div class="loading" role="status"><span class="spinner" aria-hidden="true"></span> ' + esc(text || 'Loading…') + '</div>';
  },

  error(el, message, retry) {
    el.innerHTML = '<div class="empty error-box" role="alert"><h3>Something went wrong</h3><p>' + esc(message) + '</p>' +
      (retry ? '<p><button type="button" class="btn btn-sm" data-retry>Try again</button></p>' : '') + '</div>';
    const b = $('[data-retry]', el);
    if (b) b.addEventListener('click', retry);
  },

  empty(el, title, text) {
    el.innerHTML = '<div class="empty"><h3>' + esc(title) + '</h3><p>' + esc(text || '') + '</p></div>';
  },

  notFound(container, text) {
    container.innerHTML = '<div class="empty"><h2>' + esc(text) + '</h2><p><a class="btn" href="' + url('courses.html') + '">Back to courses</a></p></div>';
  },

  /* Pagination bar: meta = {page, pages, total} */
  pager(el, meta, onPage) {
    if (!meta || meta.pages <= 1) { el.innerHTML = ''; return; }
    let html = '<button type="button" class="chip" data-p="' + (meta.page - 1) + '"' + (meta.page <= 1 ? ' disabled' : '') + '>← Prev</button>';
    for (let p = 1; p <= meta.pages; p++) {
      html += '<button type="button" class="chip' + (p === meta.page ? ' active' : '') + '" data-p="' + p + '"' + (p === meta.page ? ' aria-current="page"' : '') + '>' + p + '</button>';
    }
    html += '<button type="button" class="chip" data-p="' + (meta.page + 1) + '"' + (meta.page >= meta.pages ? ' disabled' : '') + '>Next →</button>';
    el.innerHTML = html;
    el.onclick = e => {
      const b = e.target.closest('[data-p]');
      if (b && !b.disabled) onPage(Number(b.dataset.p));
    };
  },

  toast(message, type) {
    let box = $('#toasts');
    if (!box) { box = document.createElement('div'); box.id = 'toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    const t = document.createElement('div');
    t.className = 'toast toast-' + (type || 'ok');
    t.textContent = message;
    box.appendChild(t);
    setTimeout(() => { t.classList.add('hide'); setTimeout(() => t.remove(), 300); }, 3500);
  },

  debounce(fn, ms) {
    let t;
    return function () { const a = arguments; clearTimeout(t); t = setTimeout(() => fn.apply(null, a), ms); };
  },

  async logout() {
    try { await API.post('auth/logout.php', {}); } catch (e) { /* session may already be gone */ }
    location.href = url('login.html') + '?loggedout=1';
  },

  renderHeader() {
    const header = $('#site-header');
    if (!header) return;
    const user = App.user;
    const links = [['index.html', 'Home'], ['about.html', 'About'], ['courses.html', 'Courses'], ['faculties.html', 'Faculties']];
    if (user) links.push(['schedule.html', 'Schedule']);
    links.push(['news.html', 'News']);
    if (user) {
      links.push(['profile.html', 'Profile']);
      if (user.role === 'admin') links.push(['admin.html', 'Admin']);
    } else {
      links.push(['contact.html', 'Contact']);
    }
    const alias = { 'course.html': 'courses.html', 'enroll.html': 'courses.html', 'confirmation.html': 'courses.html' };
    let file = location.pathname.split('/').pop() || 'index.html';
    file = alias[file] || file;

    const items = links.map(l =>
      '<li><a href="' + url(l[0]) + '"' + (l[0] === file ? ' aria-current="page"' : '') + '>' + l[1] + '</a></li>').join('');
    const auth = user
      ? '<li><button type="button" class="btn btn-sm btn-outline" id="logout-btn">Logout</button></li>'
      : '<li><a class="btn btn-sm btn-outline" href="' + url('login.html') + '"' + (file === 'login.html' ? ' aria-current="page"' : '') + '>Login</a></li>' +
        '<li><a class="btn btn-sm btn-primary" href="' + url('register.html') + '">Register</a></li>';

    header.innerHTML =
      '<div class="container header-inner">' +
      '<a class="brand" href="' + url('index.html') + '"><img src="' + ROOT + 'images/logo.svg" alt="" width="40" height="40">' +
      '<span>' + esc(SITE.short) + '<small>University</small></span></a>' +
      '<button type="button" class="nav-toggle" aria-expanded="false" aria-controls="nav" aria-label="Open menu">☰</button>' +
      '<nav id="nav" class="nav" aria-label="Main"><ul>' + items + auth + '</ul></nav></div>';

    const toggle = $('.nav-toggle', header), nav = $('#nav', header);
    toggle.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open);
      toggle.textContent = open ? '✕' : '☰';
    });
    const out = $('#logout-btn', header);
    if (out) out.addEventListener('click', UI.logout);
  },

  renderFooter() {
    const footer = $('#site-footer');
    if (!footer) return;
    footer.className = 'site-footer';
    footer.innerHTML =
      '<div class="container">' +
      '<div class="footer-top"><div><strong class="footer-brand">' + esc(SITE.name) + '</strong>' +
      '<p class="muted">Almaty, Kazakhstan · info@unihub.kz</p></div>' +
      '<ul class="footer-links" aria-label="Footer">' +
      '<li><a href="' + url('about.html') + '">About</a></li><li><a href="' + url('contact.html') + '">Contact</a></li>' +
      '<li><a href="' + url('privacy.html') + '">Privacy</a></li><li><a href="' + url('terms.html') + '">Terms</a></li></ul>' +
      '<ul class="footer-links" aria-label="Social media">' +
      '<li><a href="https://instagram.com" target="_blank" rel="noopener">Instagram</a></li>' +
      '<li><a href="https://facebook.com" target="_blank" rel="noopener">Facebook</a></li>' +
      '<li><a href="https://telegram.org" target="_blank" rel="noopener">Telegram</a></li></ul></div>' +
      '<p class="copyright">© ' + SITE.year + ' ' + esc(SITE.name) + ' · Student Project</p></div>';
  }
};

/* ---------- Home page ---------- */
UI.ready(async function (user) {
  if (PAGE !== 'home') return;

  const cta = $('#cta-main');
  if (user) {
    cta.textContent = 'Browse courses';
    cta.href = url('courses.html');
    $('#cta-second').textContent = 'My schedule';
    $('#cta-second').href = url('schedule.html');
    $('#welcome-line').textContent = 'Welcome back, ' + user.first_name + '!';
    const bottom = $('#cta-bottom');
    if (bottom) { bottom.textContent = 'My profile'; bottom.href = url('profile.html'); }
  }

  // Three independent AJAX blocks: a failure in one does not break the others
  API.get('stats.php').then(d => {
    $$('[data-stat]').forEach(el => { el.textContent = d.stats[el.dataset.stat]; });
  }).catch(() => { $$('[data-stat]').forEach(el => { el.textContent = '–'; }); });

  const popular = $('#popular'), latest = $('#latest-news');
  UI.loading(popular); UI.loading(latest);
  API.get('courses.php', { sort: 'rating', per_page: 3 })
    .then(d => { popular.innerHTML = d.courses.map(UI.courseCard).join(''); })
    .catch(e => UI.error(popular, e.message));
  API.get('news.php', { per_page: 3 })
    .then(d => { latest.innerHTML = d.news.map(UI.newsCard).join(''); })
    .catch(e => UI.error(latest, e.message));
});
