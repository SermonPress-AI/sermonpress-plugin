(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function TabNav(props) {
    const p = props || {};
    const tabs = Array.isArray(p.tabs) ? p.tabs : [];

    return h(
      'nav',
      { className: 'spia-tabs', 'aria-label': 'SermonPress AI Sections' },
      tabs.map((tab) =>
        h(
          'button',
          {
            type: 'button',
            className: `spia-tab${p.activeTab === tab.id ? ' is-active' : ''}`,
            onClick: () => p.onSelect && p.onSelect(tab.id),
          },
          tab.label,
          tab.count > 0 ? h('span', { className: 'spia-tab-count' }, String(tab.count)) : null
        )
      )
    );
  }

  ui.molecules.TabNav = TabNav;
})(window);
