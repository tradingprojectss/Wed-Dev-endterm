/* api.js — one place for every request to the PHP backend (Fetch API + JSON). */

class ApiError extends Error {
  constructor(status, message, fields) {
    super(message);
    this.status = status;
    this.fields = fields || {};
  }
}

const API = (function () {
  let csrf = '';

  async function request(method, path, opts, retried) {
    opts = opts || {};
    let url = APP_CONFIG.API + '/' + path;
    if (opts.query) {
      const qs = new URLSearchParams();
      Object.keys(opts.query).forEach(k => {
        const v = opts.query[k];
        if (v !== '' && v !== null && v !== undefined && v !== false) qs.set(k, v);
      });
      if ([...qs].length) url += '?' + qs.toString();
    }
    const headers = { Accept: 'application/json' };
    const init = { method, headers, credentials: 'same-origin' };
    if (method !== 'GET') headers['X-CSRF-Token'] = csrf;
    if (opts.form) {
      init.body = opts.form;                       // FormData (file upload)
    } else if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
    }

    let res;
    try {
      res = await fetch(url, init);
    } catch (e) {
      throw new ApiError(0, 'Cannot reach the server. Check your connection and try again.');
    }
    let data = null;
    try { data = await res.json(); } catch (e) {
      throw new ApiError(res.status, 'The server sent an unexpected response (status ' + res.status + ').');
    }
    // Token out of date (e.g. session expired): fetch a fresh one and retry once
    if (res.status === 403 && /CSRF/.test(data.error || '') && !retried) {
      await API.refresh();
      return request(method, path, opts, true);
    }
    if (!res.ok || data.ok === false) throw new ApiError(res.status, data.error || 'Request failed', data.fields);
    if (data.csrf) csrf = data.csrf;
    return data;
  }

  return {
    get: (path, query) => request('GET', path, { query }),
    post: (path, body) => request('POST', path, { body }),
    put: (path, body) => request('PUT', path, { body }),
    del: (path, body) => request('DELETE', path, { body }),
    upload: (path, form) => request('POST', path, { form }),
    refresh: async function () { const d = await request('GET', 'auth/me.php', {}, true); return d; }
  };
})();
