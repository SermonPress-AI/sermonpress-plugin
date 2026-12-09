(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Button(props) {
    const p = props || {};
    const variant = p.variant || 'primary';
    const size = p.size === 'sm' ? ' spia-btn--sm' : '';
    const classes = `spia-btn spia-btn--${variant}${size}${p.className ? ' ' + p.className : ''}`;

    if (p.href) {
      return h(
        'a',
        {
          className: classes,
          href: p.href,
          target: p.target || undefined,
          rel: p.target === '_blank' ? 'noopener noreferrer' : undefined,
        },
        p.label || ''
      );
    }

    return h(
      'button',
      {
        type: p.type || 'button',
        className: classes,
        disabled: Boolean(p.disabled || p.loading),
        onClick: p.onClick,
      },
      p.loading ? ui.atoms.Spinner({ size: 'sm' }) : null,
      p.label || ''
    );
  }

  ui.atoms.Button = Button;
})(window);
