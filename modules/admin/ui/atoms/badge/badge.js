(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Badge(props) {
    const p = props || {};
    const tone = p.tone || 'neutral';
    return h('span', { className: `spia-badge spia-badge--${tone}` }, p.label || '');
  }

  ui.atoms.Badge = Badge;
})(window);
