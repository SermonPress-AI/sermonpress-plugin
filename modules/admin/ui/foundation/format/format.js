(function (window) {
  'use strict';

  const ui = window.spiaAdminUI;

  function formatDuration(seconds) {
    const total = Number(seconds) || 0;
    if (total <= 0) return '—';
    const hrs = Math.floor(total / 3600);
    const mins = Math.floor((total % 3600) / 60);
    const secs = total % 60;
    if (hrs > 0) {
      return `${hrs}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${mins}:${String(secs).padStart(2, '0')}`;
  }

  function formatTimestamp(ts) {
    const num = Number(ts) || 0;
    if (num <= 0) return '—';
    try {
      return new Date(num * 1000).toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
    } catch (_e) {
      return String(num);
    }
  }

  function formatDate(dateStr) {
    if (!dateStr) return '—';
    return dateStr;
  }

  ui.foundation.format = {
    duration: formatDuration,
    timestamp: formatTimestamp,
    date: formatDate,
  };
})(window);
