(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;
  const { duration } = ui.foundation.format;

  function SermonsBrowser(props) {
    const p = props || {};
    const settings = p.settings || {};
    const dep = p.dependency || {};
    const schedule = p.schedule || {};
    const filters = p.filters || {};
    const filterOptions = p.filterOptions || {};
    const catalog = p.catalog || {};
    const items = Array.isArray(catalog.items) ? catalog.items : [];
    const selectedIds = p.selectedIds || new Set();
    const activeJob = p.activeJob || null;
    const importScope = p.importScope || { mode: 'date_range', date_from: '', date_to: '' };

    const { Button, Badge, TextInput, SelectInput, Spinner } = ui.atoms;
    const { Field, EmptyState } = ui.molecules;

    const hasConnection = Boolean(settings.connected || (settings.api_key_configured && settings.broadcaster_id));

    if (!hasConnection) {
      return h(
        'section',
        { className: 'spia-card' },
        EmptyState({
          title: 'Connect Your SermonAudio Broadcaster',
          description:
            'Add your SermonAudio Broadcaster API Key and Broadcaster URL or ID in Connection & Settings to query the broadcaster sermon list and schedule imports.',
          action: Button({
            label: 'Go to Connection & Settings',
            variant: 'primary',
            onClick: p.onGoToSettings,
          }),
        })
      );
    }

    const canImport = Boolean(ui.config && ui.config.can && ui.config.can.import_sermons) && Boolean(dep.church_content_active);

    const speakerOpts = [{ value: '', label: 'All Speakers' }].concat(
      (filterOptions.speakers || []).map((s) => ({
        value: s.name,
        label: s.count ? `${s.name} (${s.count})` : s.name,
      }))
    );

    const seriesOpts = [{ value: '', label: 'All Series' }].concat(
      (filterOptions.series || []).map((s) => ({
        value: s.name,
        label: s.count ? `${s.name} (${s.count})` : s.name,
      }))
    );

    const bookOpts = [{ value: '', label: 'All Bible Books' }].concat(
      (filterOptions.books || []).map((b) => ({
        value: b.id,
        label: b.count ? `${b.name} (${b.count})` : b.name,
      }))
    );

    const yearOpts = [{ value: '', label: 'All Years' }].concat(
      (filterOptions.years || []).map((y) => ({
        value: String(y),
        label: String(y),
      }))
    );

    const eventOpts = [{ value: '', label: 'All Event Types' }].concat(
      (filterOptions.event_types || []).map((ev) => ({
        value: ev,
        label: ev,
      }))
    );

    const allOnPageSelected = items.length > 0 && items.every((item) => selectedIds.has(item.sermon_id));
    const totalCount = catalog.total_count || items.length || 0;

    const startDisabled =
      !canImport ||
      p.queueing ||
      (importScope.mode === 'selection' && selectedIds.size === 0);

    let startLabel = 'Start Background Import';
    if (importScope.mode === 'all') {
      startLabel = `Import All ${totalCount ? totalCount.toLocaleString() + ' ' : ''}Sermons in Background`;
    } else if (importScope.mode === 'selection') {
      startLabel = `Import ${selectedIds.size} Selected Sermon(s) in Background`;
    } else {
      startLabel = 'Import Date Range in Background';
    }

    return h(
      'section',
      { className: 'spia-card' },
      h(
        'div',
        { style: { display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: '12px', marginBottom: '16px' } },
        h(
          'div',
          null,
          h('h2', { className: 'spia-card-title' }, 'Broadcaster Sermon Catalog'),
          h(
            'p',
            { className: 'spia-card-subtitle', style: { marginBottom: 0 } },
            'Browse and query sermons published on your SermonAudio broadcaster. Nothing is imported until you choose what to import below.'
          )
        ),
        Button({
          label: 'Refresh Catalog',
          variant: 'secondary',
          size: 'sm',
          loading: p.loading,
          onClick: () => p.onSearch(filters.page || 1),
        })
      ),

      // Inline Live Progress Banner when a background job is running
      activeJob
        ? h(
            'div',
            { className: 'spia-live-job-banner' },
            h(
              'div',
              { className: 'spia-live-job-head' },
              h(
                'div',
                { style: { display: 'flex', alignItems: 'center', gap: '8px' } },
                Spinner({ size: 'sm' }),
                h(
                  'strong',
                  null,
                  `Background Job #${activeJob.id} Running: ${activeJob.processed_items} / ${activeJob.total_items} (${activeJob.progress_percent || 0}%)`
                ),
                activeJob.current_sermon_title
                  ? h('span', null, `— "${activeJob.current_sermon_title}"`)
                  : null
              ),
              Button({
                label: 'View Background Jobs',
                variant: 'ghost',
                size: 'sm',
                onClick: p.onGoToJobs,
              })
            ),
            h(
              'div',
              { className: 'spia-progress-track', style: { marginBottom: 0 } },
              h('div', {
                className: 'spia-progress-fill',
                style: { width: `${activeJob.progress_percent || 0}%` },
              })
            )
          )
        : null,

      // Background Import Scope Card (Date Range / All / Selected)
      h(
        'div',
        { className: 'spia-scope-card' },
        h(
          'div',
          { className: 'spia-scope-header' },
          h('h3', null, 'Choose What to Import (Runs in Background)'),
          Badge({
            label: `${totalCount.toLocaleString()} sermons found on SermonAudio`,
            tone: 'sage',
          })
        ),
        h(
          'div',
          { className: 'spia-scope-modes', role: 'radiogroup', 'aria-label': 'Import Scope' },
          [
            { id: 'date_range', label: 'Import by Date Range' },
            { id: 'all', label: 'Import All Broadcaster Sermons' },
            { id: 'selection', label: `Import Checked Sermons (${selectedIds.size})` },
          ].map((mode) =>
            h(
              'label',
              {
                key: mode.id,
                className: `spia-scope-pill${importScope.mode === mode.id ? ' is-selected' : ''}`,
              },
              h('input', {
                type: 'radio',
                name: 'spia-import-scope',
                checked: importScope.mode === mode.id,
                onChange: () => p.onScopeChange('mode', mode.id),
              }),
              mode.label
            )
          )
        ),
        h(
          'div',
          { className: 'spia-scope-controls' },
          importScope.mode === 'date_range'
            ? h(
                'div',
                { className: 'spia-scope-field' },
                Field({
                  label: 'From Date (Preached)',
                  htmlFor: 'spia-scope-from',
                  control: TextInput({
                    id: 'spia-scope-from',
                    type: 'date',
                    value: importScope.date_from || '',
                    onChange: (v) => p.onScopeChange('date_from', v),
                  }),
                })
              )
            : null,
          importScope.mode === 'date_range'
            ? h(
                'div',
                { className: 'spia-scope-field' },
                Field({
                  label: 'To Date (Preached)',
                  htmlFor: 'spia-scope-to',
                  control: TextInput({
                    id: 'spia-scope-to',
                    type: 'date',
                    value: importScope.date_to || '',
                    onChange: (v) => p.onScopeChange('date_to', v),
                  }),
                })
              )
            : null,
          h(
            'div',
            { className: 'spia-scope-field' },
            Field({
              label: 'WordPress Post Status',
              htmlFor: 'spia-scope-status',
              control: SelectInput({
                id: 'spia-scope-status',
                value: p.importStatusOverride || settings.default_post_status || 'publish',
                options: [
                  { value: 'publish', label: 'Published (Live)' },
                  { value: 'draft', label: 'Draft (Pending Review)' },
                ],
                onChange: p.onImportStatusOverrideChange,
              }),
            })
          ),
          Button({
            label: startLabel,
            variant: 'primary',
            disabled: startDisabled,
            loading: p.queueing,
            onClick: p.onStartScopeImport,
          }),
          importScope.mode === 'date_range' && (importScope.date_from || importScope.date_to)
            ? Button({
                label: 'Preview Range in Table',
                variant: 'secondary',
                onClick: p.onPreviewScopeDates,
              })
            : null
        ),
        h(
          'p',
          { className: 'spia-field-help', style: { marginTop: '10px' } },
          importScope.mode === 'all'
            ? 'Queues every sermon from this broadcaster in slow background batches (with transcripts as Gutenberg blocks). Safe for large libraries.'
            : importScope.mode === 'selection'
              ? 'Check any sermons in the table below (across multiple pages if needed), then start the background import.'
              : 'Leave dates empty to include all dates, or pick a start/end date. Timezone/UTC boundary padding ensures no sermons on edge dates are missed.'
        )
      ),

      // Query & Filter Bar for Listing Broadcaster Sermons
      h(
        'div',
        { className: 'spia-toolbar' },
        Field({
          label: 'Search Sermons',
          htmlFor: 'spia-search',
          control: TextInput({
            id: 'spia-search',
            value: filters.search || '',
            placeholder: 'Title, scripture, keyword...',
            onChange: (v) => p.onFilterChange('search', v),
            onKeydown: (e) => {
              if (e.key === 'Enter') {
                p.onSearch(1);
              }
            },
          }),
        }),
        Field({
          label: 'Filter From Date',
          htmlFor: 'spia-filter-date-from',
          control: TextInput({
            id: 'spia-filter-date-from',
            type: 'date',
            value: filters.date_from || '',
            onChange: (v) => p.onFilterChange('date_from', v),
          }),
        }),
        Field({
          label: 'Filter To Date',
          htmlFor: 'spia-filter-date-to',
          control: TextInput({
            id: 'spia-filter-date-to',
            type: 'date',
            value: filters.date_to || '',
            onChange: (v) => p.onFilterChange('date_to', v),
          }),
        }),
        Field({
          label: 'Speaker',
          htmlFor: 'spia-filter-speaker',
          control: SelectInput({
            id: 'spia-filter-speaker',
            value: filters.speaker || '',
            options: speakerOpts,
            onChange: (v) => {
              p.onFilterChange('speaker', v);
              p.onSearch(1);
            },
          }),
        }),
        Field({
          label: 'Series',
          htmlFor: 'spia-filter-series',
          control: SelectInput({
            id: 'spia-filter-series',
            value: filters.series || '',
            options: seriesOpts,
            onChange: (v) => {
              p.onFilterChange('series', v);
              p.onSearch(1);
            },
          }),
        }),
        Field({
          label: 'Bible Book',
          htmlFor: 'spia-filter-book',
          control: SelectInput({
            id: 'spia-filter-book',
            value: filters.book || '',
            options: bookOpts,
            onChange: (v) => {
              p.onFilterChange('book', v);
              p.onSearch(1);
            },
          }),
        }),
        Field({
          label: 'Sort By',
          htmlFor: 'spia-filter-sort',
          control: SelectInput({
            id: 'spia-filter-sort',
            value: filters.sort_by || 'newest',
            options: [
              { value: 'newest', label: 'Newest Preached' },
              { value: 'oldest', label: 'Oldest Preached' },
              { value: 'updated', label: 'Recently Updated' },
              { value: 'title', label: 'Title (A–Z)' },
              { value: 'speaker', label: 'Speaker' },
              { value: 'series', label: 'Series' },
              { value: 'plays', label: 'Most Played' },
            ],
            onChange: (v) => {
              p.onFilterChange('sort_by', v);
              p.onSearch(1);
            },
          }),
        })
      ),

      // Secondary Filter Bar
      h(
        'div',
        { className: 'spia-toolbar-secondary' },
        h(
          'div',
          { className: 'spia-checks-row' },
          h(
            'div',
            { style: { width: '150px' } },
            SelectInput({
              value: filters.event_type || '',
              options: eventOpts,
              onChange: (v) => {
                p.onFilterChange('event_type', v);
                p.onSearch(1);
              },
            })
          ),
          h(
            'div',
            { style: { width: '110px' } },
            SelectInput({
              value: filters.year || '',
              options: yearOpts,
              onChange: (v) => {
                p.onFilterChange('year', v);
                p.onSearch(1);
              },
            })
          ),
          h(
            'label',
            { className: 'spia-check-label' },
            h('input', {
              type: 'checkbox',
              checked: Boolean(filters.search_transcripts),
              onChange: (e) => p.onFilterChange('search_transcripts', e.target.checked),
            }),
            'Search inside transcripts'
          ),
          h(
            'label',
            { className: 'spia-check-label' },
            h('input', {
              type: 'checkbox',
              checked: Boolean(filters.require_audio),
              onChange: (e) => {
                p.onFilterChange('require_audio', e.target.checked);
                p.onSearch(1);
              },
            }),
            'Audio only'
          ),
          h(
            'label',
            { className: 'spia-check-label' },
            h('input', {
              type: 'checkbox',
              checked: Boolean(filters.require_video),
              onChange: (e) => {
                p.onFilterChange('require_video', e.target.checked);
                p.onSearch(1);
              },
            }),
            'Video only'
          ),
          h(
            'label',
            { className: 'spia-check-label' },
            h('input', {
              type: 'checkbox',
              checked: Boolean(filters.require_pdf),
              onChange: (e) => {
                p.onFilterChange('require_pdf', e.target.checked);
                p.onSearch(1);
              },
            }),
            'Has PDF'
          )
        ),
        h(
          'div',
          { style: { display: 'flex', gap: '8px' } },
          Button({
            label: 'Query Sermons',
            variant: 'primary',
            size: 'sm',
            loading: p.loading,
            onClick: () => p.onSearch(1),
          }),
          Button({
            label: 'Reset Filters',
            variant: 'ghost',
            size: 'sm',
            onClick: p.onResetFilters,
          }),
          selectedIds.size > 0
            ? Button({
                label: `Clear Checked (${selectedIds.size})`,
                variant: 'ghost',
                size: 'sm',
                onClick: p.onClearSelection,
              })
            : null
        )
      ),

      // Loading / Table / Empty
      p.loading && items.length === 0
        ? h(
            'div',
            { style: { textAlign: 'center', padding: '40px' } },
            Spinner({ size: 'lg' }),
            h('p', { style: { marginTop: '10px' } }, 'Querying broadcaster sermons from SermonAudio...')
          )
        : items.length === 0
          ? EmptyState({
              title: 'No sermons matched your query',
              description: 'Try adjusting your search keywords, date range, or filter selections.',
              action: Button({
                label: 'Reset Filters',
                variant: 'secondary',
                onClick: p.onResetFilters,
              }),
            })
          : h(
              'div',
              { className: 'spia-table-wrap' },
              h(
                'table',
                { className: 'spia-table' },
                h(
                  'thead',
                  null,
                  h(
                    'tr',
                    null,
                    h(
                      'th',
                      { style: { width: '36px' } },
                      h('input', {
                        type: 'checkbox',
                        checked: allOnPageSelected,
                        'aria-label': 'Select all sermons on page',
                        onChange: (e) => p.onToggleSelectAllPage(e.target.checked),
                      })
                    ),
                    h('th', null, 'Sermon'),
                    h('th', null, 'Speaker'),
                    h('th', null, 'Preached'),
                    h('th', null, 'Media & Transcript'),
                    h('th', null, 'WordPress Status'),
                    h('th', { style: { width: '175px' } }, 'Actions')
                  )
                ),
                h(
                  'tbody',
                  null,
                  items.map((item) => {
                    const st = item.import_status || {};
                    const isImporting = p.importingId === item.sermon_id;
                    const dur = duration(item.audio_duration_seconds || item.video_duration_seconds);

                    return h(
                      'tr',
                      { key: item.sermon_id },
                      h(
                        'td',
                        null,
                        h('input', {
                          type: 'checkbox',
                          checked: selectedIds.has(item.sermon_id),
                          'aria-label': `Select ${item.display_title || item.sermon_id}`,
                          onChange: (e) => p.onToggleSelectOne(item, e.target.checked),
                        })
                      ),
                      h(
                        'td',
                        null,
                        h('span', { className: 'spia-sermon-title' }, item.full_title || item.display_title || item.sermon_id),
                        h(
                          'div',
                          { className: 'spia-sermon-meta' },
                          item.bible_text ? h('span', null, item.bible_text) : null,
                          item.series_title ? h('span', null, `Series: ${item.series_title}`) : null,
                          item.event_type ? h('span', null, item.event_type) : null,
                          dur !== '—' ? h('span', null, dur) : null
                        )
                      ),
                      h('td', null, item.speaker_name || '—'),
                      h('td', { style: { whiteSpace: 'nowrap' } }, item.preach_date || '—'),
                      h(
                        'td',
                        null,
                        h(
                          'div',
                          { className: 'spia-media-badges' },
                          item.has_audio ? Badge({ label: 'Audio', tone: 'neutral' }) : null,
                          item.has_video ? Badge({ label: 'Video', tone: 'neutral' }) : null,
                          item.has_pdf ? Badge({ label: 'PDF', tone: 'neutral' }) : null,
                          item.has_transcript
                            ? Badge({ label: 'AI Transcript', tone: 'sage' })
                            : Badge({ label: 'No Transcript', tone: 'neutral' })
                        )
                      ),
                      h(
                        'td',
                        null,
                        st.imported
                          ? h(
                              'div',
                              { className: 'spia-media-badges' },
                              Badge({
                                label: st.post_status === 'draft' ? 'Imported (Draft)' : 'Imported (Published)',
                                tone: st.post_status === 'draft' ? 'warning' : 'success',
                              }),
                              st.has_transcript ? Badge({ label: 'Transcript Injected', tone: 'info' }) : null
                            )
                          : Badge({ label: 'Not Imported', tone: 'neutral' })
                      ),
                      h(
                        'td',
                        null,
                        h(
                          'div',
                          { className: 'spia-row-actions' },
                          Button({
                            label: st.imported ? 'Re-sync' : 'Import One',
                            variant: 'secondary',
                            size: 'sm',
                            disabled: !canImport || Boolean(p.importingId && !isImporting),
                            loading: isImporting,
                            onClick: () => p.onImportSingle(item.sermon_id),
                          }),
                          st.imported && st.edit_url
                            ? Button({
                                label: 'Edit',
                                variant: 'ghost',
                                size: 'sm',
                                href: st.edit_url,
                                target: '_blank',
                              })
                            : null
                        )
                      )
                    );
                  })
                )
              )
            ),

      // Pagination Footer
      items.length > 0
        ? h(
            'div',
            { className: 'spia-pagination' },
            h(
              'span',
              null,
              `Page ${catalog.page || 1} of ${catalog.total_pages || 1} · ${(catalog.total_count || items.length).toLocaleString()} total sermons`
            ),
            h(
              'div',
              { className: 'spia-pagination-controls' },
              h(
                'div',
                { style: { width: '115px' } },
                SelectInput({
                  value: String(filters.page_size || 20),
                  options: [
                    { value: '20', label: '20 / page' },
                    { value: '50', label: '50 / page' },
                    { value: '100', label: '100 / page' },
                  ],
                  onChange: (v) => {
                    p.onFilterChange('page_size', Number(v));
                    p.onSearch(1);
                  },
                })
              ),
              Button({
                label: 'Previous',
                variant: 'secondary',
                size: 'sm',
                disabled: p.loading || (catalog.page || 1) <= 1,
                onClick: () => p.onSearch(Math.max(1, (catalog.page || 1) - 1)),
              }),
              Button({
                label: 'Next',
                variant: 'secondary',
                size: 'sm',
                disabled: p.loading || (!catalog.has_next && (catalog.page || 1) >= (catalog.total_pages || 1)),
                onClick: () => p.onSearch((catalog.page || 1) + 1),
              })
            )
          )
        : null,

      // Future Sermons Cron Callout Strip
      h(
        'div',
        { className: 'spia-future-cron-strip' },
        h(
          'div',
          { style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '10px' } },
          Badge({
            label: schedule.enabled ? 'Future Sermons: Auto-Sync Active' : 'Future Sermons: Auto-Sync Off',
            tone: schedule.enabled ? 'success' : 'neutral',
          }),
          h(
            'span',
            null,
            schedule.enabled
              ? `Automatically checking SermonAudio ${schedule.times_per_day || 1} time(s)/day anchored at ${schedule.preferred_time || '06:00'} (Next run: ${schedule.next_run_formatted || 'Scheduled'}).`
              : 'Once your selected history or date range is queued above, set up Auto-Sync Cron to evaluate and import future sermons automatically.'
          )
        ),
        Button({
          label: schedule.enabled ? 'Manage Future Cron Schedule' : 'Schedule Future Sermons (Cron)',
          variant: schedule.enabled ? 'secondary' : 'primary',
          size: 'sm',
          onClick: p.onGoToSchedule,
        })
      )
    );
  }

  ui.organisms.SermonsBrowser = SermonsBrowser;
})(window);
