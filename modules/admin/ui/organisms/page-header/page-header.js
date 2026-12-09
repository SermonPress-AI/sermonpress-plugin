(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function PageHeader(props) {
    const p = props || {};
    const settings = p.settings || {};
    const dependency = p.dependency || {};
    const { Badge, Button } = ui.atoms;

    const logoSvg =
      '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" x2="12" y1="19" y2="22"/></svg>';

    return h(
      'header',
      { className: 'spia-header' },
      h(
        'div',
        { className: 'spia-header-brand' },
        h('div', { className: 'spia-logo-mark', html: logoSvg }),
        h(
          'div',
          null,
          h(
            'h1',
            { className: 'spia-header-title' },
            'SermonPress AI',
            Badge({
              label: settings.connected ? 'SermonAudio Connected' : 'Setup Required',
              tone: settings.connected ? 'success' : 'warning',
            })
          ),
          h(
            'p',
            { className: 'spia-header-sub' },
            'SermonAudio Sync, Gutenberg Transcript Injection & Automated Scheduling for Church Content'
          )
        )
      ),
      h(
        'div',
        { className: 'spia-header-meta' },
        settings.broadcaster_id
          ? h(
              'div',
              { className: 'spia-broadcaster-pill' },
              settings.broadcaster_image_url
                ? h('img', {
                    className: 'spia-broadcaster-avatar',
                    src: settings.broadcaster_image_url,
                    alt: settings.broadcaster_name || settings.broadcaster_id,
                  })
                : null,
              h(
                'div',
                { className: 'spia-broadcaster-info' },
                h(
                  'span',
                  { className: 'spia-broadcaster-name' },
                  settings.broadcaster_name || settings.broadcaster_id
                ),
                h(
                  'span',
                  { className: 'spia-broadcaster-sub' },
                  settings.broadcaster_sermon_count
                    ? `${settings.broadcaster_sermon_count.toLocaleString()} sermons on SermonAudio`
                    : `ID: ${settings.broadcaster_id}`
                )
              )
            )
          : null,
        Badge({
          label: dependency.church_content_active
            ? 'Church Content Active'
            : dependency.church_content_installed
              ? 'Church Content Inactive'
              : 'Church Content Missing',
          tone: dependency.church_content_active ? 'sage' : 'danger',
        }),
        dependency.sermons_admin_url
          ? Button({
              label: 'View WP Sermons',
              variant: 'secondary',
              size: 'sm',
              href: dependency.sermons_admin_url,
            })
          : null
      )
    );
  }

  ui.organisms.PageHeader = PageHeader;
})(window);
