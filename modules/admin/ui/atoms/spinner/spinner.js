(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Spinner(props) {
    const p = props || {};
    const sizeClass = p.size ? ` spia-spinner--${p.size}` : '';
    return h('span', { className: `spia-spinner${sizeClass}`, 'aria-hidden': 'true' });
  }

  ui.atoms.Spinner = Spinner;
})(window);
