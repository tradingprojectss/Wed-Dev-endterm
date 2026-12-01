/* courses.js — catalog: search, filters, sorting and pagination are done by the PHP API (SQL),
   the page updates without reloading (Fetch + JSON). */

UI.ready(async function () {
  const form = $('#filters');
  const grid = $('#results');
  const count = $('#result-count');
  const pager = $('#pager');
  const params = new URLSearchParams(location.search);
  let page = 1, requestId = 0;

  // Filters come from the database (faculties) — loaded with AJAX
  try {
    const meta = await API.get('meta.php');
    form.faculty_id.innerHTML = '<option value="">All faculties</option>' +
      meta.faculties.map(f => '<option value="' + f.id + '">' + esc(f.name) + ' (' + f.course_count + ')</option>').join('');
    form.level.innerHTML = '<option value="">All levels</option>' + meta.levels.map(l => '<option>' + esc(l) + '</option>').join('');
  } catch (e) {
    UI.error(grid, e.message, () => location.reload());
    return;
  }
  form.q.value = params.get('q') || '';
  if (params.get('faculty_id')) form.faculty_id.value = params.get('faculty_id');

  async function load() {
    const id = ++requestId;                      // ignore answers of outdated requests (fast typing)
    UI.loading(grid, 'Loading courses…');
    count.textContent = '';
    try {
      const data = await API.get('courses.php', {
        q: form.q.value.trim(), faculty_id: form.faculty_id.value, level: form.level.value,
        sort: form.sort.value, available: form.available.checked ? 1 : '', page, per_page: 6
      });
      if (id !== requestId) return;
      count.textContent = data.total + (data.total === 1 ? ' course found' : ' courses found');
      if (!data.courses.length) {
        UI.empty(grid, 'No courses match your search', 'Try a different keyword or reset the filters.');
      } else {
        grid.innerHTML = data.courses.map(UI.courseCard).join('');
      }
      UI.pager(pager, data, p => { page = p; load(); window.scrollTo({ top: 0, behavior: 'smooth' }); });
    } catch (e) {
      if (id !== requestId) return;
      UI.error(grid, e.message, load);
      pager.innerHTML = '';
    }
  }

  const reload = () => { page = 1; load(); };
  form.addEventListener('submit', e => { e.preventDefault(); reload(); });
  form.q.addEventListener('input', UI.debounce(reload, 300));
  ['faculty_id', 'level', 'sort', 'available'].forEach(n => form[n].addEventListener('change', reload));
  $('#reset-filters').addEventListener('click', () => { form.reset(); reload(); });

  load();
});
