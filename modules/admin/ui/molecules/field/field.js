(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Field(props) {
    const p = props || {};
    return h(
      'div',
      { className: `spia-field${p.className ? ' ' + p.className : ''}` },
      p.label ? h('label', { className: 'spia-field-label', for: p.htmlFor }, p.label) : null,
      p.control || null,
      p.help ? h('p', { className: 'spia-field-help' }, p.help) : null
    );
  }

  ui.molecules.Field = Field;
})(window);
