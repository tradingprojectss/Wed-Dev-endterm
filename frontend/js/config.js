window.APP_CONFIG = (function () {
  const path = location.pathname;
  const i = path.indexOf('/frontend/');
  const prefix = i >= 0 ? path.slice(0, i) : '';
  return {
    API: prefix + '/backend/api',
    UPLOADS: prefix + '/backend/uploads/avatars'
  };
})();
