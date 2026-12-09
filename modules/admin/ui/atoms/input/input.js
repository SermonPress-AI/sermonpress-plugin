(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function TextInput(props) {
    const p = props || {};
    return h('input', {
      type: p.type || 'text',
      id: p.id,
      className: `spia-input${p.className ? ' ' + p.className : ''}`,
      value: p.value !== undefined && p.value !== null ? p.value : '',
      placeholder: p.placeholder || '',
      min: p.min,
      max: p.max,
      step: p.step,
      disabled: Boolean(p.disabled),
      readOnly: Boolean(p.readOnly),
      autocomplete: p.autocomplete || 'off',
      onInput: (e) => p.onChange && p.onChange(e.target.value, e),
      onKeydown: p.onKeydown,
    });
  }

  function SelectInput(props) {
    const p = props || {};
    const options = Array.isArray(p.options) ? p.options : [];
    return h(
      'select',
      {
        id: p.id,
        className: `spia-select${p.className ? ' ' + p.className : ''}`,
        disabled: Boolean(p.disabled),
        onChange: (e) => p.onChange && p.onChange(e.target.value, e),
      },
      options.map((opt) =>
        h(
          'option',
          {
            value: opt.value,
            selected: String(opt.value) === String(p.value ?? ''),
          },
          opt.label
        )
      )
    );
  }

  ui.atoms.TextInput = TextInput;
  ui.atoms.SelectInput = SelectInput;
})(window);
