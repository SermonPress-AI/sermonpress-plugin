(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;
  const { h, clear } = ui.foundation.dom;
  const api = ui.foundation.api;

  const state = {
    activeTab: 'sermons',
    notice: null,
    settings: {},
    settingsDraft: {},
    dependency: {},
    savingSettings: false,
    testingConnection: false,

    filters: {
      page: 1,
      page_size: 20,
      search: '',
      search_transcripts: false,
      date_from: '',
      date_to: '',
      speaker: '',
      series: '',
      book: '',
      event_type: '',
      year: '',
      require_audio: false,
      require_video: false,
      require_pdf: false,
      sort_by: 'newest',
    },
    filterOptions: {},
    catalog: { items: [], total_count: 0, page: 1, page_size: 20, total_pages: 1, has_next: false },
    loadingCatalog: false,
    importingId: '',
    queueing: false,
    selectedMap: new Map(),
    importScope: { mode: 'date_range', date_from: '', date_to: '' },
    importStatusOverride: '',

    jobs: [],
    loadingJobs: false,
    expandedJobId: null,
    expandedItems: null,

    schedule: {},
    scheduleDraft: {},
    savingSchedule: false,
    runningSchedule: false,
  };

  let pollTimer = null;

  function setNotice(tone, message) {
    state.notice = { tone, message };
    render();
  }

  function hasActiveJobs() {
    return state.jobs.some((j) => j.status === 'pending' || j.status === 'running');
  }

  function syncPolling() {
    if (pollTimer) {
      clearTimeout(pollTimer);
      pollTimer = null;
    }
    if (!hasActiveJobs()) {
      return;
    }
    pollTimer = setTimeout(async () => {
      try {
        const running = state.jobs.find((j) => j.status === 'pending' || j.status === 'running');
        if (running && ui.config && ui.config.can && ui.config.can.import_sermons) {
          await api.post(`/importer/jobs/${running.id}/tick`);
        }
        const hadActive = hasActiveJobs();
        await loadJobs(true);
        if (hadActive && !hasActiveJobs() && state.activeTab === 'sermons' && state.settings.connected) {
          await loadCatalog(state.filters.page);
        }
        if (state.expandedJobId) {
          await loadJobDetails(state.expandedJobId);
        }
      } catch (_e) {
        // Silent retry on next poll
      } finally {
        syncPolling();
      }
    }, 2000);
  }

  async function loadSettings() {
    const res = await api.get('/settings');
    state.settings = res.settings || {};
    state.dependency = res.dependency || {};
    state.settingsDraft = Object.assign({}, state.settings, { api_key: '' });
    if (!state.importStatusOverride) {
      state.importStatusOverride = state.settings.default_post_status || 'publish';
    }
  }

  async function loadSchedule() {
    const res = await api.get('/scheduler');
    state.schedule = res.schedule || {};
    state.scheduleDraft = Object.assign({}, state.schedule);
  }

  async function loadJobs(quiet) {
    if (!quiet) {
      state.loadingJobs = true;
      render();
    }
    try {
      const res = await api.get('/importer/jobs');
      state.jobs = res.jobs || [];
    } finally {
      state.loadingJobs = false;
      render();
      syncPolling();
    }
  }

  async function loadJobDetails(jobId) {
    const res = await api.get(`/importer/jobs/${jobId}`, { limit: 100 });
    state.expandedJobId = jobId;
    state.expandedItems = res.items || [];
    render();
  }

  function isBroadcasterConfigured() {
    return Boolean(
      state.settings &&
      (state.settings.connected || (state.settings.api_key_configured && state.settings.broadcaster_id))
    );
  }

  async function loadFilterOptions() {
    if (!isBroadcasterConfigured()) return;
    try {
      state.filterOptions = await api.get('/importer/filters');
    } catch (_e) {
      state.filterOptions = {};
    }
  }

  async function loadCatalog(page) {
    if (!isBroadcasterConfigured()) return;
    state.filters.page = page || 1;
    state.loadingCatalog = true;
    render();

    try {
      const query = {
        page: state.filters.page,
        page_size: state.filters.page_size,
        search: state.filters.search,
        search_transcripts: state.filters.search_transcripts ? 'true' : '',
        date_from: state.filters.date_from,
        date_to: state.filters.date_to,
        speaker: state.filters.speaker,
        series: state.filters.series,
        book: state.filters.book,
        event_type: state.filters.event_type,
        year: state.filters.year,
        require_audio: state.filters.require_audio ? 'true' : '',
        require_video: state.filters.require_video ? 'true' : '',
        require_pdf: state.filters.require_pdf ? 'true' : '',
        sort_by: state.filters.sort_by,
      };
      state.catalog = await api.get('/importer/sermons', query);
    } catch (err) {
      setNotice('error', err.message);
    } finally {
      state.loadingCatalog = false;
      render();
    }
  }

  async function bootstrap() {
    try {
      await Promise.all([loadSettings(), loadSchedule(), loadJobs(true)]);
      if (!isBroadcasterConfigured()) {
        state.activeTab = 'settings';
      } else {
        await loadFilterOptions();
        await loadCatalog(1);
      }
    } catch (err) {
      setNotice('error', err.message);
    }
    render();
  }

  const actions = {
    async saveSettings() {
      state.savingSettings = true;
      render();
      try {
        const res = await api.post('/settings', state.settingsDraft);
        state.settings = res.settings || {};
        state.dependency = res.dependency || {};
        state.settingsDraft = Object.assign({}, state.settings, { api_key: '' });
        state.importStatusOverride = state.settings.default_post_status || 'publish';
        setNotice(res.verification_warning ? 'warning' : 'success', res.message || 'Settings saved.');
        if (isBroadcasterConfigured()) {
          await loadFilterOptions();
          await loadCatalog(1);
        }
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.savingSettings = false;
        render();
      }
    },

    async clearApiKey() {
      state.savingSettings = true;
      render();
      try {
        const res = await api.post('/settings', { clear_api_key: true });
        state.settings = res.settings || {};
        state.settingsDraft = Object.assign({}, state.settings, { api_key: '' });
        setNotice('info', 'Stored API key cleared.');
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.savingSettings = false;
        render();
      }
    },

    async testConnection() {
      state.testingConnection = true;
      render();
      try {
        const res = await api.post('/settings/test-connection', {
          broadcaster_input: state.settingsDraft.broadcaster_input,
          api_key: state.settingsDraft.api_key,
          persist: true,
        });
        state.settings = res.settings || {};
        state.dependency = res.dependency || {};
        state.settingsDraft = Object.assign({}, state.settings, { api_key: '' });
        setNotice('success', res.message || 'Connected to SermonAudio.');
        await loadFilterOptions();
        await loadCatalog(1);
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.testingConnection = false;
        render();
      }
    },

    async importSingle(sermonId) {
      state.importingId = sermonId;
      render();
      try {
        const res = await api.post('/importer/import', {
          sermon_id: sermonId,
          post_status: state.importStatusOverride || state.settings.default_post_status || 'publish',
        });
        setNotice('success', res.message || 'Sermon imported.');
        await loadCatalog(state.filters.page);
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.importingId = '';
        render();
      }
    },

    async startScopeImport() {
      const mode = state.importScope.mode;
      const postStatus = state.importStatusOverride || state.settings.default_post_status || 'publish';

      if (mode === 'selection') {
        if (state.selectedMap.size === 0) {
          setNotice('warning', 'Please check at least one sermon in the catalog table first.');
          return;
        }
        state.queueing = true;
        render();
        try {
          const sermons = Array.from(state.selectedMap.values());
          const res = await api.post('/importer/jobs/selection', {
            sermons,
            process_now: false,
            post_status: postStatus,
          });
          state.selectedMap.clear();
          setNotice('success', res.message || 'Selected sermons queued in background.');
          await loadJobs(true);
        } catch (err) {
          setNotice('error', err.message);
        } finally {
          state.queueing = false;
          render();
        }
        return;
      }

      const dateFrom = mode === 'date_range' ? (state.importScope.date_from || '') : '';
      const dateTo = mode === 'date_range' ? (state.importScope.date_to || '') : '';

      state.queueing = true;
      render();
      try {
        const res = await api.post('/importer/jobs/date-range', {
          date_from: dateFrom,
          date_to: dateTo,
          post_status: postStatus,
        });
        setNotice('success', res.message || 'Background import job started.');
        await loadJobs(true);
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.queueing = false;
        render();
      }
    },

    async tickJob(jobId) {
      try {
        await api.post(`/importer/jobs/${jobId}/tick`);
        await loadJobs(true);
        if (state.expandedJobId === jobId) {
          await loadJobDetails(jobId);
        }
      } catch (err) {
        setNotice('error', err.message);
      }
    },

    async pauseJob(jobId) {
      try {
        const res = await api.post(`/importer/jobs/${jobId}/pause`);
        setNotice('info', res.message);
        await loadJobs(true);
      } catch (err) {
        setNotice('error', err.message);
      }
    },

    async resumeJob(jobId) {
      try {
        const res = await api.post(`/importer/jobs/${jobId}/resume`);
        setNotice('success', res.message);
        await loadJobs(true);
      } catch (err) {
        setNotice('error', err.message);
      }
    },

    async cancelJob(jobId) {
      try {
        const res = await api.post(`/importer/jobs/${jobId}/cancel`);
        setNotice('warning', res.message);
        await loadJobs(true);
      } catch (err) {
        setNotice('error', err.message);
      }
    },

    async saveSchedule() {
      state.savingSchedule = true;
      render();
      try {
        const res = await api.post('/scheduler', state.scheduleDraft);
        state.schedule = res.schedule || {};
        state.scheduleDraft = Object.assign({}, state.schedule);
        setNotice('success', res.message || 'Auto-sync schedule saved.');
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.savingSchedule = false;
        render();
      }
    },

    async runScheduleNow() {
      state.runningSchedule = true;
      render();
      try {
        const res = await api.post('/scheduler/run-now');
        state.schedule = res.schedule || {};
        state.scheduleDraft = Object.assign({}, state.schedule);
        setNotice('success', res.message || 'Sync evaluation queued.');
        await loadJobs(true);
      } catch (err) {
        setNotice('error', err.message);
      } finally {
        state.runningSchedule = false;
        render();
      }
    },
  };

  function render() {
    const root = document.getElementById('spia-admin-root');
    if (!root) return;

    const activeJobsCount = state.jobs.filter((j) => j.status === 'pending' || j.status === 'running').length;
    const activeJob = state.jobs.find((j) => j.status === 'pending' || j.status === 'running') || null;

    let tabContent = null;
    if (state.activeTab === 'sermons') {
      tabContent = ui.organisms.SermonsBrowser({
        settings: state.settings,
        dependency: state.dependency,
        schedule: state.schedule,
        activeJob,
        filters: state.filters,
        filterOptions: state.filterOptions,
        catalog: state.catalog,
        loading: state.loadingCatalog,
        importingId: state.importingId,
        queueing: state.queueing,
        selectedIds: new Set(state.selectedMap.keys()),
        importScope: state.importScope,
        importStatusOverride: state.importStatusOverride,
        onGoToSettings: () => {
          state.activeTab = 'settings';
          render();
        },
        onGoToJobs: () => {
          state.activeTab = 'jobs';
          loadJobs(false);
        },
        onGoToSchedule: () => {
          state.activeTab = 'schedule';
          render();
        },
        onScopeChange: (k, v) => {
          state.importScope[k] = v;
          if (k === 'mode') {
            render();
          }
        },
        onPreviewScopeDates: () => {
          state.filters.date_from = state.importScope.date_from || '';
          state.filters.date_to = state.importScope.date_to || '';
          loadCatalog(1);
        },
        onImportStatusOverrideChange: (v) => {
          state.importStatusOverride = v;
          render();
        },
        onFilterChange: (k, v) => {
          state.filters[k] = v;
        },
        onSearch: (page) => loadCatalog(page),
        onResetFilters: () => {
          state.filters = Object.assign({}, state.filters, {
            page: 1,
            search: '',
            search_transcripts: false,
            date_from: '',
            date_to: '',
            speaker: '',
            series: '',
            book: '',
            event_type: '',
            year: '',
            require_audio: false,
            require_video: false,
            require_pdf: false,
            sort_by: 'newest',
          });
          loadCatalog(1);
        },
        onToggleSelectOne: (item, checked) => {
          if (checked) {
            state.selectedMap.set(item.sermon_id, {
              sermon_id: item.sermon_id,
              title: item.full_title || item.display_title || '',
              preach_date: item.preach_date || '',
            });
          } else {
            state.selectedMap.delete(item.sermon_id);
          }
          render();
        },
        onToggleSelectAllPage: (checked) => {
          (state.catalog.items || []).forEach((item) => {
            if (checked) {
              state.selectedMap.set(item.sermon_id, {
                sermon_id: item.sermon_id,
                title: item.full_title || item.display_title || '',
                preach_date: item.preach_date || '',
              });
            } else {
              state.selectedMap.delete(item.sermon_id);
            }
          });
          render();
        },
        onClearSelection: () => {
          state.selectedMap.clear();
          render();
        },
        onImportSingle: actions.importSingle,
        onStartScopeImport: actions.startScopeImport,
      });
    } else if (state.activeTab === 'jobs') {
      tabContent = ui.organisms.JobsMonitor({
        jobs: state.jobs,
        loading: state.loadingJobs,
        expandedJobId: state.expandedJobId,
        expandedItems: state.expandedItems,
        onRefresh: () => loadJobs(false),
        onTickJob: actions.tickJob,
        onPauseJob: actions.pauseJob,
        onResumeJob: actions.resumeJob,
        onCancelJob: actions.cancelJob,
        onToggleDetails: (jobId) => {
          if (state.expandedJobId === jobId) {
            state.expandedJobId = null;
            state.expandedItems = null;
            render();
          } else {
            loadJobDetails(jobId);
          }
        },
      });
    } else if (state.activeTab === 'schedule') {
      tabContent = ui.organisms.SchedulePanel({
        schedule: state.schedule,
        draft: state.scheduleDraft,
        dependency: state.dependency,
        settings: state.settings,
        saving: state.savingSchedule,
        running: state.runningSchedule,
        onChange: (k, v) => {
          state.scheduleDraft[k] = v;
        },
        onSave: actions.saveSchedule,
        onRunNow: actions.runScheduleNow,
        onOpenJob: (jobId) => {
          state.activeTab = 'jobs';
          loadJobs(true).then(() => loadJobDetails(jobId));
        },
      });
    } else {
      tabContent = ui.organisms.SettingsPanel({
        settings: state.settings,
        draft: state.settingsDraft,
        saving: state.savingSettings,
        testing: state.testingConnection,
        onChange: (k, v) => {
          state.settingsDraft[k] = v;
        },
        onSave: actions.saveSettings,
        onTestConnection: actions.testConnection,
        onClearApiKey: actions.clearApiKey,
      });
    }

    const shell = ui.templates.PageShell({
      header: ui.organisms.PageHeader({
        settings: state.settings,
        dependency: state.dependency,
      }),
      notice: state.notice
        ? ui.molecules.Notice({
            tone: state.notice.tone,
            message: state.notice.message,
            onDismiss: () => {
              state.notice = null;
              render();
            },
          })
        : null,
      gate: ui.organisms.DependencyGate({
        dependency: state.dependency,
        onRefresh: async () => {
          await loadSettings();
          render();
        },
      }),
      tabs: ui.molecules.TabNav({
        activeTab: state.activeTab,
        tabs: [
          { id: 'sermons', label: 'Browse & Import Sermons', count: 0 },
          { id: 'jobs', label: 'Background Jobs', count: activeJobsCount },
          { id: 'schedule', label: 'Auto-Sync Cron', count: 0 },
          { id: 'settings', label: 'Connection & Settings', count: 0 },
        ],
        onSelect: (tabId) => {
          state.activeTab = tabId;
          if (tabId === 'jobs') {
            loadJobs(false);
          } else if (tabId === 'sermons' && isBroadcasterConfigured() && (!state.catalog.items || state.catalog.items.length === 0)) {
            loadFilterOptions().then(() => loadCatalog(1));
          } else {
            render();
          }
        },
      }),
      content: tabContent,
    });

    clear(root);
    root.appendChild(shell);
  }

  document.addEventListener('DOMContentLoaded', bootstrap);
})(window);
