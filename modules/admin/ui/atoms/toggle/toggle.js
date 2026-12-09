(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function Toggle(props) {
    const p = props || {};
    return h(
      'label',
      { className: 'spia-toggle' },
      h('input', {
        type: 'checkbox',
        checked: Boolean(p.checked),
        disabled: Boolean(p.disabled),
        onChange: (e) => p.onChange && p.onChange(Boolean(e.target.checked)),
      }),
      h('span', { className: 'spia-toggle-track' }),
      p.label ? h('span', { className: 'spia-toggle-label' }, p.label) : null
    );
  }

  ui.atoms.Toggle = Toggle;
})(window);
