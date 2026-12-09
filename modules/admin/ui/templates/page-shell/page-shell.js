(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function PageShell(props) {
    const p = props || {};
    const version = (ui.config && ui.config.plugin_version) ? `v${ui.config.plugin_version}` : '';

    return h(
      'div',
      { className: 'spia-shell' },
      p.header || null,
      p.notice || null,
      p.gate || null,
      p.tabs || null,
      h('main', { className: 'spia-main' }, p.content || null),
      h(
        'footer',
        { className: 'spia-footer' },
        h(
          'div',
          null,
          `SermonPress AI ${version} · Created and supported by the `,
          h(
            'a',
            {
              href: 'https://sermonpress.ai/directors-of-sermonpress-ai/',
              target: '_blank',
              rel: 'noopener noreferrer',
            },
            'SermonPress AI Team'
          ),
          '.'
        ),
        h(
          'div',
          { className: 'spia-footer-links' },
          h(
            'a',
            {
              href: 'https://sermonpress.ai/directors-of-sermonpress-ai/',
              target: '_blank',
              rel: 'noopener noreferrer',
            },
            'Directors & Team'
          ),
          h(
            'a',
            {
              href: 'https://sermonpress.ai/contact-us/',
              target: '_blank',
              rel: 'noopener noreferrer',
            },
            'Get Support'
          ),
          h(
            'a',
            {
              href: 'https://github.com/SermonPress-AI',
              target: '_blank',
              rel: 'noopener noreferrer',
            },
            'GitHub'
          )
        )
      )
    );
  }

  ui.templates.PageShell = PageShell;
})(window);
