(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function DependencyGate(props) {
    const dep = (props && props.dependency) || {};
    if (dep.church_content_active) {
      return null;
    }

    const { Button } = ui.atoms;
    const isInstalled = Boolean(dep.church_content_installed);

    return h(
      'section',
      { className: 'spia-card spia-dep-gate', role: 'alert' },
      h(
        'div',
        { className: 'spia-dep-gate-row' },
        h(
          'div',
          { className: 'spia-dep-gate-copy' },
          h(
            'h2',
            null,
            isInstalled
              ? 'Activate "Church Content – Sermons, Events and More" to Import Sermons'
              : 'Required Plugin Missing: "Church Content – Sermons, Events and More"'
          ),
          h(
            'p',
            null,
            isInstalled
              ? 'SermonPress AI imports sermons directly into Church Content (ctc_sermon) with speakers, series, scripture books, media links, and Gutenberg transcripts. Please activate Church Content to enable sermon imports.'
              : 'SermonPress AI works exclusively with the Church Content – Sermons, Events and More plugin. Install and activate it first to unlock sermon imports and automated syncing.'
          )
        ),
        h(
          'div',
          { className: 'spia-dep-gate-actions' },
          isInstalled && dep.activate_url
            ? Button({
                label: 'Activate Church Content',
                variant: 'primary',
                href: dep.activate_url,
              })
            : null,
          !isInstalled && dep.install_url
            ? Button({
                label: 'Install Church Content',
                variant: 'primary',
                href: dep.install_url,
              })
            : null,
          Button({
            label: 'Refresh Status',
            variant: 'secondary',
            onClick: props.onRefresh,
          })
        )
      )
    );
  }

  ui.organisms.DependencyGate = DependencyGate;
})(window);
