(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function SettingsPanel(props) {
    const p = props || {};
    const draft = p.draft || {};
    const saved = p.settings || {};
    const { Button, Badge, TextInput, SelectInput, Toggle } = ui.atoms;
    const { Field } = ui.molecules;

    const canManage = Boolean(ui.config && ui.config.can && ui.config.can.manage_settings);

    return h(
      'div',
      { className: 'spia-settings-grid' },
      // Left card: SermonAudio Connection
      h(
        'section',
        { className: 'spia-card' },
        h('h2', { className: 'spia-card-title' }, 'SermonAudio API Connection'),
        h(
          'p',
          { className: 'spia-card-subtitle' },
          'Connect your SermonAudio broadcaster account using your Broadcaster API Key and URL or ID.'
        ),
        h(
          'div',
          { className: 'spia-form-stack' },
          saved.api_key_configured
            ? h(
                'div',
                { className: 'spia-key-status' },
                h(
                  'span',
                  null,
                  'Saved API Key: ',
                  h('strong', null, saved.api_key_hint || 'Configured'),
                  saved.api_key_from_constant ? ' (from wp-config.php)' : ''
                ),
                !saved.api_key_from_constant && canManage
                  ? Button({
                      label: 'Clear Key',
                      variant: 'danger',
                      size: 'sm',
                      loading: p.saving,
                      onClick: p.onClearApiKey,
                    })
                  : null
              )
            : null,
          Field({
            label: saved.api_key_configured ? 'Replace Broadcaster API Key (Optional)' : 'SermonAudio Broadcaster API Key',
            htmlFor: 'spia-api-key',
            control: TextInput({
              id: 'spia-api-key',
              type: 'password',
              value: draft.api_key || '',
              placeholder: saved.api_key_configured ? 'Leave blank to keep existing encrypted key' : 'Paste your X-Api-Key from SermonAudio Dashboard',
              disabled: Boolean(saved.api_key_from_constant || !canManage),
              onChange: (val) => p.onChange('api_key', val),
            }),
            help: 'Found in SermonAudio Dashboard → Account → Settings. Stored encrypted on your server and never exposed to browsers.',
          }),
          Field({
            label: 'Broadcaster URL or ID',
            htmlFor: 'spia-broadcaster-input',
            control: TextInput({
              id: 'spia-broadcaster-input',
              value: draft.broadcaster_input ?? '',
              placeholder: 'https://www.sermonaudio.com/broadcasters/yourchurch or yourchurch',
              disabled: !canManage,
              onChange: (val) => p.onChange('broadcaster_input', val),
            }),
            help: 'Accepts a full SermonAudio broadcaster URL (e.g. sermonaudio.com/broadcasters/...) or the broadcaster ID/name.',
          }),
          saved.broadcaster_id && saved.connected
            ? h(
                'div',
                { className: 'spia-broadcaster-preview' },
                saved.broadcaster_image_url
                  ? h('img', {
                      src: saved.broadcaster_image_url,
                      alt: saved.broadcaster_name || saved.broadcaster_id,
                    })
                  : null,
                h(
                  'div',
                  null,
                  h('h4', null, saved.broadcaster_name || saved.broadcaster_id),
                  h(
                    'p',
                    null,
                    [
                      `ID: ${saved.broadcaster_id}`,
                      saved.broadcaster_location || null,
                      saved.broadcaster_sermon_count
                        ? `${saved.broadcaster_sermon_count.toLocaleString()} total sermons`
                        : null,
                    ]
                      .filter(Boolean)
                      .join(' · ')
                  )
                )
              )
            : null
        ),
        h(
          'div',
          { className: 'spia-settings-actions' },
          Button({
            label: 'Test & Connect Broadcaster',
            variant: 'secondary',
            loading: p.testing,
            disabled: !canManage || p.saving,
            onClick: p.onTestConnection,
          }),
          Button({
            label: 'Save Connection Settings',
            variant: 'primary',
            loading: p.saving,
            disabled: !canManage || p.testing,
            onClick: p.onSave,
          })
        )
      ),
      // Right card: Import & Gutenberg Defaults
      h(
        'section',
        { className: 'spia-card' },
        h('h2', { className: 'spia-card-title' }, 'Import & Gutenberg Transcript Defaults'),
        h(
          'p',
          { className: 'spia-card-subtitle' },
          'Configure how sermons and SermonAudio transcripts are published into Church Content.'
        ),
        h(
          'div',
          { className: 'spia-form-stack' },
          Field({
            label: 'Default Publication Status',
            htmlFor: 'spia-default-post-status',
            control: SelectInput({
              id: 'spia-default-post-status',
              value: draft.default_post_status || 'publish',
              disabled: !canManage,
              options: [
                { value: 'publish', label: 'Published (Live immediately)' },
                { value: 'draft', label: 'Draft (Review before publishing)' },
              ],
              onChange: (val) => p.onChange('default_post_status', val),
            }),
            help: 'Applies as the default for manual imports and scheduled syncs (can also be overridden per import).',
          }),
          Field({
            label: 'When a Sermon Already Exists in WordPress',
            htmlFor: 'spia-existing-behavior',
            control: SelectInput({
              id: 'spia-existing-behavior',
              value: draft.existing_behavior || 'inject_missing_transcript',
              disabled: !canManage,
              options: [
                {
                  value: 'inject_missing_transcript',
                  label: 'Inspect & inject transcript if missing (preserve custom blocks)',
                },
                {
                  value: 'skip',
                  label: 'Skip existing sermons (never modify imported posts)',
                },
                {
                  value: 'overwrite',
                  label: 'Overwrite post content & regenerate Gutenberg blocks',
                },
              ],
              onChange: (val) => p.onChange('existing_behavior', val),
            }),
            help: 'Controls how SermonPress AI inspects existing post_content before injecting transcript blocks.',
          }),
          Toggle({
            checked: Boolean(draft.include_transcripts),
            disabled: !canManage,
            label: 'Download SermonAudio transcripts & inject as Gutenberg blocks',
            onChange: (val) => p.onChange('include_transcripts', val),
          }),
          Toggle({
            checked: Boolean(draft.map_taxonomies),
            disabled: !canManage,
            label: 'Map Speakers, Series, Bible Books & Topics to Church Content taxonomies',
            onChange: (val) => p.onChange('map_taxonomies', val),
          }),
          Toggle({
            checked: Boolean(draft.import_featured_image),
            disabled: !canManage,
            label: 'Sideload sermon thumbnail as Featured Image (if none set)',
            onChange: (val) => p.onChange('import_featured_image', val),
          })
        ),
        h(
          'div',
          { className: 'spia-settings-actions' },
          Button({
            label: 'Save Import Preferences',
            variant: 'primary',
            loading: p.saving,
            disabled: !canManage || p.testing,
            onClick: p.onSave,
          }),
          Badge({
            label: 'Target CPT: ctc_sermon',
            tone: 'sage',
          })
        )
      )
    );
  }

  ui.organisms.SettingsPanel = SettingsPanel;
})(window);
