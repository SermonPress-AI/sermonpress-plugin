(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;

  function h(tag, attrs, ...children) {
    const el = document.createElement(tag);
    if (attrs && typeof attrs === 'object') {
      Object.entries(attrs).forEach(([key, val]) => {
        if (val === null || val === undefined || val === false) {
          return;
        }
        if (key === 'className' || key === 'class') {
          el.className = String(val);
        } else if (key === 'style' && typeof val === 'object') {
          Object.assign(el.style, val);
        } else if (key.startsWith('on') && typeof val === 'function') {
          el.addEventListener(key.slice(2).toLowerCase(), val);
        } else if (key === 'dataset' && typeof val === 'object') {
          Object.entries(val).forEach(([dk, dv]) => {
            el.dataset[dk] = String(dv);
          });
        } else if (key === 'checked' || key === 'disabled' || key === 'selected' || key === 'readOnly') {
          el[key] = Boolean(val);
        } else if (key === 'html') {
          el.innerHTML = String(val);
        } else {
          el.setAttribute(key, val === true ? '' : String(val));
        }
      });
    }

    const appendChild = (child) => {
      if (child === null || child === undefined || child === false) {
        return;
      }
      if (Array.isArray(child)) {
        child.forEach(appendChild);
      } else if (child instanceof Node) {
        el.appendChild(child);
      } else {
        el.appendChild(document.createTextNode(String(child)));
      }
    };

    children.forEach(appendChild);
    return el;
  }

  function clear(el) {
    if (!el) return;
    while (el.firstChild) {
      el.removeChild(el.firstChild);
    }
  }

  ui.foundation.dom = { h, clear };
})(window);
