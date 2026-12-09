(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;

  function SchedulePanel(props) {
    const p = props || {};
    const draft = p.draft || {};
    const saved = p.schedule || {};
    const dep = p.dependency || {};
    const settings = p.settings || {};

    const { Button, Badge, TextInput, SelectInput, Toggle } = ui.atoms;
    const { Field } = ui.molecules;
    const canManage = Boolean(ui.config && ui.config.can && ui.config.can.manage_schedule);

    const frequencyOptions = [
      { value: '1', label: '1 time per day (every 24 hours)' },
      { value: '2', label: '2 times per day (every 12 hours)' },
      { value: '3', label: '3 times per day (every 8 hours)' },
      { value: '4', label: '4 times per day (every 6 hours)' },
      { value: '6', label: '6 times per day (every 4 hours)' },
      { value: '8', label: '8 times per day (every 3 hours)' },
      { value: '12', label: '12 times per day (every 2 hours)' },
      { value: '24', label: '24 times per day (every hour)' },
    ];

    return h(
      'div',
      { className: 'spia-schedule-grid' },
      // Left card: Schedule Configuration
      h(
        'section',
        { className: 'spia-card' },
        h('h2', { className: 'spia-card-title' }, 'Automated Sync Schedule (WP-Cron)'),
        h(
          'p',
          { className: 'spia-card-subtitle' },
          'Automatically evaluate your connected SermonAudio broadcaster and import new sermons and transcripts on your schedule.'
        ),
        h(
          'div',
          { className: 'spia-form-stack' },
          Toggle({
            checked: Boolean(draft.enabled),
            disabled: !canManage,
            label: 'Enable automated SermonAudio background sync',
            onChange: (val) => p.onChange('enabled', val),
          }),
          Field({
            label: 'Checks Per Day',
            htmlFor: 'spia-sched-freq',
            control: SelectInput({
              id: 'spia-sched-freq',
              value: String(draft.times_per_day || 2),
              disabled: !canManage,
              options: frequencyOptions,
              onChange: (val) => p.onChange('times_per_day', Number(val)),
            }),
            help: 'How many times per day WordPress evaluates SermonAudio for new or updated sermons.',
          }),
          Field({
            label: `Preferred Run Time (${saved.site_timezone || ui.config.site_timezone || 'Site Timezone'})`,
            htmlFor: 'spia-sched-time',
            control: TextInput({
              id: 'spia-sched-time',
              type: 'time',
              value: draft.preferred_time || '06:00',
              disabled: !canManage,
              onChange: (val) => p.onChange('preferred_time', val),
            }),
            help: 'Anchor hour/minute in your WordPress site timezone. Subsequent daily runs are evenly spaced from this time.',
          }),
          Field({
            label: 'Evaluation Lookback Window',
            htmlFor: 'spia-sched-lookback',
            control: SelectInput({
              id: 'spia-sched-lookback',
              value: String(draft.lookback_days ?? 14),
              disabled: !canManage,
              options: [
                { value: '7', label: 'Last 7 days' },
                { value: '14', label: 'Last 14 days (Recommended)' },
                { value: '30', label: 'Last 30 days' },
                { value: '90', label: 'Last 90 days' },
                { value: '0', label: 'Full Broadcaster Catalog (All dates)' },
              ],
              onChange: (val) => p.onChange('lookback_days', Number(val)),
            }),
            help: 'Limits how far back each scheduled check scans so recurring evaluations remain fast and lightweight.',
          }),
          Field({
            label: 'Imported Sermon Publication Status',
            htmlFor: 'spia-sched-status',
            control: SelectInput({
              id: 'spia-sched-status',
              value: draft.post_status || 'publish',
              disabled: !canManage,
              options: [
                { value: 'publish', label: 'Published (Live immediately)' },
                { value: 'draft', label: 'Draft (Pending editorial review)' },
              ],
              onChange: (val) => p.onChange('post_status', val),
            }),
          }),
          Field({
            label: 'Existing Sermons Handling',
            htmlFor: 'spia-sched-existing',
            control: SelectInput({
              id: 'spia-sched-existing',
              value: draft.existing_behavior || 'inject_missing_transcript',
              disabled: !canManage,
              options: [
                {
                  value: 'inject_missing_transcript',
                  label: 'Skip unless transcript is missing (Recommended)',
                },
                {
                  value: 'skip',
                  label: 'Skip already-imported sermons completely',
                },
                {
                  value: 'overwrite',
                  label: 'Overwrite and refresh all matched sermons',
                },
              ],
              onChange: (val) => p.onChange('existing_behavior', val),
            }),
          }),
          Toggle({
            checked: Boolean(draft.include_transcripts),
            disabled: !canManage,
            label: 'Import SermonAudio transcripts into Gutenberg blocks',
            onChange: (val) => p.onChange('include_transcripts', val),
          })
        ),
        h(
          'div',
          { className: 'spia-settings-actions' },
          Button({
            label: 'Save Schedule',
            variant: 'primary',
            loading: p.saving,
            disabled: !canManage || p.running,
            onClick: p.onSave,
          }),
          Button({
            label: 'Run Sync Evaluation Now',
            variant: 'secondary',
            loading: p.running,
            disabled: !canManage || p.saving || !dep.church_content_active || !settings.connected,
            onClick: p.onRunNow,
          })
        )
      ),

      // Right card: Live Schedule Telemetry
      h(
        'section',
        { className: 'spia-card' },
        h('h2', { className: 'spia-card-title' }, 'Schedule Health & Recent Activity'),
        h(
          'p',
          { className: 'spia-card-subtitle' },
          'Inspect next planned WP-Cron execution and the outcome of the latest automated check.'
        ),
        h(
          'div',
          { className: 'spia-status-list' },
          h(
            'div',
            { className: 'spia-status-row' },
            h('span', null, 'Cron Status'),
            Badge({
              label: saved.enabled ? 'Active' : 'Paused',
              tone: saved.enabled ? 'success' : 'neutral',
            })
          ),
          h(
            'div',
            { className: 'spia-status-row' },
            h('span', null, 'Site Timezone & Clock'),
            h('strong', null, saved.current_site_time || ui.config.site_timezone || 'UTC')
          ),
          h(
            'div',
            { className: 'spia-status-row' },
            h('span', null, 'Next Scheduled Run'),
            h('strong', null, saved.next_run_formatted || (saved.enabled ? 'Pending WP-Cron' : 'Not scheduled'))
          ),
          h(
            'div',
            { className: 'spia-status-row' },
            h('span', null, 'Last Evaluation'),
            h('strong', null, saved.last_run_formatted || 'Never run')
          ),
          h(
            'div',
            { className: 'spia-status-row' },
            h('span', null, 'Last Result'),
            Badge({
              label: (saved.last_run_status || 'idle').toUpperCase(),
              tone:
                saved.last_run_status === 'queued'
                  ? 'success'
                  : saved.last_run_status === 'error'
                    ? 'danger'
                    : saved.last_run_status === 'skipped'
                      ? 'warning'
                      : 'neutral',
            })
          )
        ),
        saved.last_run_message
          ? h(
              'p',
              { className: 'spia-field-help', style: { marginBottom: '12px' } },
              `Summary: ${saved.last_run_message}`
            )
          : null,
        saved.last_run_job_id > 0
          ? Button({
              label: `View Background Job #${saved.last_run_job_id}`,
              variant: 'secondary',
              size: 'sm',
              onClick: () => p.onOpenJob(saved.last_run_job_id),
            })
          : null
      )
    );
  }

  ui.organisms.SchedulePanel = SchedulePanel;
})(window);
