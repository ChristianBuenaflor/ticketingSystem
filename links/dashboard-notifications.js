(() => {
  const container = document.getElementById('dashboardNotifications');
  if (!container) return;

  const button = document.getElementById('dashboardNotificationsButton');
  const count = document.getElementById('dashboardNotificationCount');
  const list = document.getElementById('dashboardNotificationList');
  const toast = document.getElementById('dashboardActivityToast');
  const toastHeading = document.getElementById('dashboardActivityToastHeading');
  const toastMessage = document.getElementById('dashboardActivityToastMessage');
  const toastDismiss = document.getElementById('dashboardActivityToastDismiss');
  const endpoint = container.dataset.endpoint;
  const projectUrl = container.dataset.projectUrl;
  const storageKey = `ticketing-system-notification-read-${container.dataset.userId || 'current'}`;
  let cursor = null;
  let initialized = false;
  let activities = [];
  let knownIds = new Set();
  let unreadIds = new Set();
  const readIds = new Set();
  let requestInFlight = false;
  let pollingStopped = false;
  let toastTimer;

  try {
    const savedReadIds = JSON.parse(window.localStorage.getItem(storageKey) || '[]');
    if (Array.isArray(savedReadIds)) {
      savedReadIds.forEach((id) => readIds.add(String(id)));
    }
  } catch (error) {
    console.warn('Unable to load notification read state.', error);
  }

  const saveReadIds = () => {
    try {
      window.localStorage.setItem(storageKey, JSON.stringify([...readIds].slice(-500)));
    } catch (error) {
      console.warn('Unable to save notification read state.', error);
    }
  };

  const updateUnreadCount = () => {
    count.hidden = unreadIds.size === 0;
    count.textContent = unreadIds.size > 99 ? '99+' : String(unreadIds.size);
    button.setAttribute(
      'aria-label',
      unreadIds.size ? `Notifications, ${unreadIds.size} unread` : 'Notifications'
    );
  };

  const renderActivities = () => {
    list.replaceChildren();
    if (!activities.length) {
      const empty = document.createElement('p');
      empty.className = 'dashboard-notification-empty';
      empty.textContent = 'No recent activity.';
      list.append(empty);
      return;
    }

    activities.slice(0, 10).forEach((activity) => {
      const item = document.createElement('a');
      item.className = 'dashboard-notification-item';
      item.dataset.activityId = activity.id;
      item.href = `${projectUrl}${encodeURIComponent(activity.project_id)}${
        activity.task_id ? `&task=${encodeURIComponent(activity.task_id)}` : ''
      }`;

      const icon = document.createElement('i');
      icon.className = activity.type === 'share'
        ? 'ri-share-line'
        : activity.type === 'project-comment'
          ? 'ri-chat-3-line'
          : 'ri-task-line';
      icon.setAttribute('aria-hidden', 'true');

      const copy = document.createElement('span');
      copy.className = 'dashboard-notification-copy';
      const message = document.createElement('span');
      message.className = 'dashboard-notification-message';
      message.textContent = activity.message;
      const timestamp = document.createElement('time');
      timestamp.className = 'dashboard-notification-time';
      timestamp.textContent = activity.timestamp;
      copy.append(message, timestamp);
      item.append(icon, copy);
      list.append(item);
    });
  };

  const showToast = (newActivities) => {
    const newest = newActivities[0];
    toastHeading.textContent = newActivities.length > 1
      ? `${newActivities.length} new activities`
      : 'New activity';
    toastMessage.textContent = newest.message;
    toast.hidden = false;
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      toast.hidden = true;
    }, 5000);
  };

  const poll = async () => {
    if (pollingStopped || requestInFlight || document.visibilityState !== 'visible') return;
    requestInFlight = true;
    try {
      const url = new URL(endpoint, window.location.href);
      if (cursor) {
        url.searchParams.set('after_comment_id', cursor.comment_id);
        url.searchParams.set('after_project_comment_id', cursor.project_comment_id);
        url.searchParams.set('after_share_date', cursor.share_date);
      }

      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' },
      });
      if (response.status === 401) {
        pollingStopped = true;
        return;
      }
      if (!response.ok) throw new Error(`Notification request failed (${response.status}).`);

      const data = await response.json();
      cursor = data.cursor;
      const incoming = Array.isArray(data.activities) ? data.activities : [];
      if (!initialized) {
        initialized = true;
        activities = incoming;
        knownIds = new Set(incoming.map((activity) => activity.id));
        unreadIds = new Set(incoming.filter((activity) => !readIds.has(activity.id)).map((activity) => activity.id));
        updateUnreadCount();
        renderActivities();
        return;
      }

      const newActivities = incoming.filter((activity) => !knownIds.has(activity.id));
      newActivities.forEach((activity) => {
        knownIds.add(activity.id);
        if (
          activity.action === 'status-moved'
          && activity.is_current_user === false
        ) {
          document.dispatchEvent(new CustomEvent('dashboard:task-status-updated', { detail: activity }));
        }
      });
      if (newActivities.length) {
        activities = [...newActivities, ...activities].slice(0, 10);
        const unreadActivities = newActivities.filter((activity) => !readIds.has(activity.id));
        unreadActivities.forEach((activity) => unreadIds.add(activity.id));
        if (unreadActivities.length) {
          updateUnreadCount();
          showToast(unreadActivities);
        }
        renderActivities();
      }
    } catch (error) {
      console.warn('Unable to refresh dashboard notifications.', error);
    } finally {
      requestInFlight = false;
    }
  };

  button.addEventListener('click', () => {
    knownIds.forEach((id) => readIds.add(id));
    unreadIds.clear();
    saveReadIds();
    updateUnreadCount();
  });
  list.addEventListener('click', (event) => {
    const item = event.target?.closest?.('a.dashboard-notification-item');
    if (!item || !item.dataset.activityId) return;
    readIds.add(item.dataset.activityId);
    unreadIds.delete(item.dataset.activityId);
    saveReadIds();
    updateUnreadCount();
  });
  toastDismiss.addEventListener('click', () => {
    window.clearTimeout(toastTimer);
    toast.hidden = true;
  });
  updateUnreadCount();
  poll();
  window.setInterval(poll, 3000);
})();
