(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Notice(props) {
    const p = props || {};
    if (!p.message) return null;
    const tone = p.tone || 'info';
    return h(
      'div',
      { className: `spia-notice spia-notice--${tone}`, role: 'status' },
      h('div', null, p.message),
      p.onDismiss
        ? h(
            'button',
            {
              type: 'button',
              className: 'spia-notice-close',
              'aria-label': 'Dismiss notice',
              onClick: p.onDismiss,
            },
            '×'
          )
        : null
    );
  }

  ui.molecules.Notice = Notice;
})(window);
