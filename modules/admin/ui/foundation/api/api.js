(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;

  function buildUrl(path, query) {
    const base = (ui.config && ui.config.api_base) ? ui.config.api_base : '/wp-json/sermonpress-ia/v1';
    const url = new URL(base, window.location.origin);
    const cleanPath = path.startsWith('/') ? path : '/' + path;

    if (url.searchParams.has('rest_route')) {
      const currentRoute = url.searchParams.get('rest_route') || '';
      url.searchParams.set('rest_route', currentRoute.replace(/\/$/, '') + cleanPath);
    } else {
      url.pathname = url.pathname.replace(/\/$/, '') + cleanPath;
    }

    if (query && typeof query === 'object') {
      Object.entries(query).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') {
          url.searchParams.set(k, String(v));
        }
      });
    }

    return url.toString();
  }

  async function request(method, path, options) {
    const opts = options || {};
    const url = buildUrl(path, opts.query);
    const headers = {
      'X-WP-Nonce': (ui.config && ui.config.nonce) ? ui.config.nonce : '',
      'Accept': 'application/json',
    };

    const fetchOpts = {
      method,
      headers,
      credentials: 'same-origin',
    };

    if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(opts.body);
    }

    const res = await fetch(url, fetchOpts);
    let data = null;
    try {
      data = await res.json();
    } catch (_err) {
      data = null;
    }

    if (!res.ok) {
      const msg = (data && (data.message || data.error)) || ('Request failed with status ' + res.status);
      const err = new Error(msg);
      err.status = res.status;
      err.data = data;
      throw err;
    }

    return data;
  }

  ui.foundation.api = {
    get: (path, query) => request('GET', path, { query }),
    post: (path, body) => request('POST', path, { body }),
  };
})(window);
