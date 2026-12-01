/* faculties.js — faculty cards come from the database (with course counts) */

UI.ready(async function () {
  const grid = $('#faculty-grid');
  UI.loading(grid);
  try {
    const d = await API.get('meta.php');
    grid.innerHTML = d.faculties.map(f =>
      '<article class="card faculty-card"><div class="card-body">' +
      '<span class="icon" style="font-size:2rem" aria-hidden="true">' + esc(f.icon) + '</span>' +
      '<h3>' + esc(f.name) + '</h3><p class="muted">' + esc(f.description) + '</p>' +
      '<p class="small"><strong>' + f.course_count + '</strong> course(s)</p>' +
      '<a class="btn btn-sm" href="' + url('courses.html?faculty_id=' + f.id) + '">View courses</a></div></article>').join('');
  } catch (e) { UI.error(grid, e.message, () => location.reload()); }
});
