(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function EmptyState(props) {
    const p = props || {};
    return h(
      'div',
      { className: 'spia-empty' },
      h('h3', { className: 'spia-empty-title' }, p.title || 'Nothing to display'),
      p.description ? h('p', { className: 'spia-empty-desc' }, p.description) : null,
      p.action || null
    );
  }

  ui.molecules.EmptyState = EmptyState;
})(window);
