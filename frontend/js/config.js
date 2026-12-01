/* config.js — where the PHP backend lives.
   Default layout:   <site root>/frontend/...   and   <site root>/backend/api/...
   The prefix is detected automatically, so the project also works from a sub-folder
   (e.g. http://localhost:8888/unihub/frontend/ under MAMP).
   If you deploy the folders differently, set the two values by hand. */
window.APP_CONFIG = (function () {
  const path = location.pathname;
  const i = path.indexOf('/frontend/');
  const prefix = i >= 0 ? path.slice(0, i) : '';
  return {
    API: prefix + '/backend/api',
    UPLOADS: prefix + '/backend/uploads/avatars'
  };
})();
