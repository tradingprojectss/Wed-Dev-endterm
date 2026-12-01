/* schedule.js — weekly timetable built by PHP from the user's active enrollments (JOIN of 4 tables) */

UI.ready(async function () {
  const board = $('#timetable');
  const info = $('#schedule-info');
  UI.loading(board, 'Loading your schedule…');
  try {
    const data = await API.get('schedule.php');
    if (!data.lessons.length) {
      info.textContent = 'You have no active enrollments yet.';
      board.innerHTML = '<div class="empty"><h3>Your timetable is empty</h3><p><a class="btn btn-primary" href="' + url('courses.html') + '">Find a course</a></p></div>';
      return;
    }
    const courses = new Set(data.lessons.map(l => l.course_id)).size;
    info.textContent = courses + ' course(s) · ' + data.credits + ' credits';
    board.innerHTML = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map(day => {
      const items = data.lessons.filter(l => l.day === day);
      return '<section class="day-col"><h3>' + day + '</h3>' +
        (items.length ? items.map(l =>
          '<a class="lesson status-' + esc(l.status) + '" href="' + url('course.html?id=' + l.course_id) + '">' +
          '<strong>' + esc(l.start) + '–' + esc(l.end) + '</strong><span>' + esc(l.code) + ' · ' + esc(l.title) + '</span>' +
          '<small>Room ' + esc(l.room) + ' · ' + esc(l.status) + '</small></a>').join('')
          : '<p class="muted small">No classes</p>') + '</section>';
    }).join('');
  } catch (e) {
    info.textContent = '';
    UI.error(board, e.message, () => location.reload());
  }
});
