(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h } = ui.foundation.dom;
  const { timestamp } = ui.foundation.format;

  function statusTone(status) {
    switch (status) {
      case 'completed':
        return 'success';
      case 'running':
      case 'pending':
        return 'info';
      case 'paused':
        return 'warning';
      case 'failed':
      case 'cancelled':
        return 'danger';
      default:
        return 'neutral';
    }
  }

  function jobTypeLabel(job) {
    if (job.job_type === 'auto_sync') return 'Auto-Sync Cron';
    if (job.job_type === 'date_range') {
      if (job.date_from || job.date_to) {
        return `Date Range (${job.date_from || '...'} to ${job.date_to || '...'})`;
      }
      return 'Full Broadcaster Archive';
    }
    return 'Selected Sermons';
  }

  function JobsMonitor(props) {
    const p = props || {};
    const jobs = Array.isArray(p.jobs) ? p.jobs : [];
    const { Button, Badge } = ui.atoms;
    const { EmptyState } = ui.molecules;
    const canImport = Boolean(ui.config && ui.config.can && ui.config.can.import_sermons);

    return h(
      'section',
      { className: 'spia-card' },
      h(
        'div',
        { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '12px', marginBottom: '16px' } },
        h(
          'div',
          null,
          h('h2', { className: 'spia-card-title' }, 'Background Import Jobs'),
          h(
            'p',
            { className: 'spia-card-subtitle', style: { marginBottom: 0 } },
            'Large sermon migrations run gently in background batches. You can leave this page and return anytime to check progress.'
          )
        ),
        Button({
          label: 'Refresh Jobs',
          variant: 'secondary',
          size: 'sm',
          loading: p.loading,
          onClick: p.onRefresh,
        })
      ),

      jobs.length === 0
        ? EmptyState({
            title: 'No background import jobs yet',
            description:
              'Queue a sermon selection or date-range migration from the Sermons tab, or enable Auto-Sync scheduling.',
          })
        : h(
            'div',
            { className: 'spia-jobs-list' },
            jobs.map((job) => {
              const isActive = job.status === 'pending' || job.status === 'running';
              const isPaused = job.status === 'paused';
              const isExpanded = p.expandedJobId === job.id;

              return h(
                'article',
                { key: job.id, className: 'spia-job-card' },
                h(
                  'div',
                  { className: 'spia-job-head' },
                  h(
                    'div',
                    { className: 'spia-job-title' },
                    `Job #${job.id} — ${jobTypeLabel(job)}`,
                    Badge({ label: job.status.toUpperCase(), tone: statusTone(job.status) }),
                    Badge({
                      label: job.post_status === 'draft' ? 'Target: Draft' : 'Target: Published',
                      tone: 'neutral',
                    })
                  ),
                  h(
                    'div',
                    { className: 'spia-row-actions' },
                    isActive && canImport
                      ? Button({
                          label: 'Process Batch Now',
                          variant: 'secondary',
                          size: 'sm',
                          onClick: () => p.onTickJob(job.id),
                        })
                      : null,
                    isActive && canImport
                      ? Button({
                          label: 'Pause',
                          variant: 'ghost',
                          size: 'sm',
                          onClick: () => p.onPauseJob(job.id),
                        })
                      : null,
                    isPaused && canImport
                      ? Button({
                          label: 'Resume',
                          variant: 'primary',
                          size: 'sm',
                          onClick: () => p.onResumeJob(job.id),
                        })
                      : null,
                    (isActive || isPaused) && canImport
                      ? Button({
                          label: 'Cancel',
                          variant: 'danger',
                          size: 'sm',
                          onClick: () => p.onCancelJob(job.id),
                        })
                      : null,
                    Button({
                      label: isExpanded ? 'Hide Items' : 'View Log',
                      variant: 'ghost',
                      size: 'sm',
                      onClick: () => p.onToggleDetails(job.id),
                    })
                  )
                ),
                h(
                  'div',
                  { className: 'spia-progress-track', role: 'progressbar', 'aria-valuenow': job.progress_percent, 'aria-valuemin': 0, 'aria-valuemax': 100 },
                  h('div', {
                    className: 'spia-progress-fill',
                    style: { width: `${job.progress_percent || 0}%` },
                  })
                ),
                h(
                  'div',
                  { className: 'spia-job-stats' },
                  h('span', null, h('strong', null, `${job.progress_percent || 0}%`), ` (${job.processed_items} / ${job.total_items})`),
                  h('span', null, `Imported: ${job.imported_count}`),
                  h('span', null, `Updated: ${job.updated_count}`),
                  h('span', null, `Skipped: ${job.skipped_count}`),
                  h('span', null, `Failed: ${job.failed_count}`),
                  h('span', null, `Started: ${timestamp(job.created_at)}`),
                  job.current_sermon_title
                    ? h('span', null, `Processing: "${job.current_sermon_title}"`)
                    : null
                ),
                job.last_error
                  ? h(
                      'p',
                      { style: { color: 'var(--spia-danger)', fontSize: '12.5px', marginTop: '8px', marginBottom: 0 } },
                      `Last error: ${job.last_error}`
                    )
                  : null,
                isExpanded && Array.isArray(p.expandedItems)
                  ? h(
                      'div',
                      { className: 'spia-job-items' },
                      p.expandedItems.length === 0
                        ? h('p', { className: 'spia-field-help' }, 'No queued item logs yet.')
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
                                  h('th', null, 'Sermon ID'),
                                  h('th', null, 'Title'),
                                  h('th', null, 'Preach Date'),
                                  h('th', null, 'Result'),
                                  h('th', null, 'WP Post')
                                )
                              ),
                              h(
                                'tbody',
                                null,
                                p.expandedItems.map((it) =>
                                  h(
                                    'tr',
                                    { key: it.id },
                                    h('td', null, it.sermon_id),
                                    h('td', null, it.sermon_title || '—', it.error_message ? h('div', { style: { color: 'var(--spia-danger)', fontSize: '12px' } }, it.error_message) : null),
                                    h('td', null, it.preach_date || '—'),
                                    h('td', null, Badge({ label: it.status, tone: it.status === 'failed' ? 'danger' : it.status === 'pending' ? 'neutral' : 'success' })),
                                    h(
                                      'td',
                                      null,
                                      it.wp_post_id > 0
                                        ? h('a', { href: `${ui.config.admin_url}post.php?post=${it.wp_post_id}&action=edit`, target: '_blank' }, `#${it.wp_post_id}`)
                                        : '—'
                                    )
                                  )
                                )
                              )
                            )
                          )
                    )
                  : null
              );
            })
          )
    );
  }

  ui.organisms.JobsMonitor = JobsMonitor;
})(window);
