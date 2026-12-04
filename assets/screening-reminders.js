(function () {
  'use strict';

  const config = window.kinoReminders;
  const buttons = Array.from(document.querySelectorAll('[data-reminder]'));
  if (!config || !buttons.length) return;

  const labels = config.labels;
  const states = new Map();
  const busy = new Set();
  let registration;
  let subscription;
  let subscribing;
  let revision = 0;

  const appleMobile = /iPhone|iPad|iPod/.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = navigator.standalone || window.matchMedia('(display-mode: standalone)').matches;

  function status(button, message) {
    button.parentElement.querySelector('.screening-reminder__status').textContent = message;
  }

  if (appleMobile && !installed) {
    buttons.forEach(function (button) {
      button.hidden = false;
      button.addEventListener('click', function () { status(button, labels.install); });
    });
    return;
  }

  if (!window.isSecureContext || !navigator.serviceWorker || !window.PushManager || !window.Notification) return;

  async function request(action, screening) {
    const response = await fetch(config.api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action, screening, subscription })
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.code);
    return data;
  }

  function render(button) {
    const state = states.get(button.dataset.reminder);
    button.hidden = state === 'sent';
    button.disabled = busy.has(button.dataset.reminder);
    // The filled bell and status line show that a reminder is on, so the visible cancel label stays short.
    button.textContent = state === 'saved' ? labels.cancelShort : labels.add;
    button.classList.toggle('is-saved', state === 'saved');
    if (state === 'saved') button.setAttribute('aria-label', labels.cancel);
    else button.removeAttribute('aria-label');
    status(button, state === 'saved' || state === 'sent' ? labels[state] : '');
  }

  async function refresh() {
    const before = revision;
    const existing = await registration.pushManager.getSubscription();
    if (busy.size || before !== revision) return;
    subscription = existing;
    const data = subscription ? (await request('list')).reminders : {};
    if (busy.size || before !== revision) return;
    states.clear();
    Object.entries(data).forEach(function ([id, state]) { states.set(id, state); });
    buttons.forEach(render);
  }

  async function toggle(button) {
    const id = button.dataset.reminder;
    if (busy.has(id)) return;
    if (Notification.permission === 'denied' && states.get(id) !== 'saved') {
      status(button, labels.blocked);
      return;
    }
    const group = buttons.filter(function (candidate) { return candidate.dataset.reminder === id; });
    busy.add(id);
    revision++;
    group.forEach(render);
    let message;
    try {
      if (!subscription) {
        // Start the permission request in the click handler, before awaiting anything.
        if (!subscribing) {
          const bytes = atob(config.key.replace(/-/g, '+').replace(/_/g, '/'));
          subscribing = registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: Uint8Array.from(bytes, function (byte) { return byte.charCodeAt(0); })
          }).finally(function () { subscribing = null; });
        }
        subscription = await subscribing;
      }
      const { state } = await request(states.get(id) === 'saved' ? 'cancel' : 'save', id);
      states.set(id, state);
      message = labels[state];
    } catch (error) {
      const errors = { screening_too_soon: labels.tooLate, screening_missing: labels.missing };
      message = Notification.permission === 'granted' ? errors[error.message] || labels.error : labels.blocked;
    } finally {
      busy.delete(id);
      group.forEach(function (candidate) {
        render(candidate);
        status(candidate, message);
      });
    }
  }

  async function initialize() {
    registration = await navigator.serviceWorker.register(config.worker);
    if (!registration.active) {
      const worker = registration.installing || registration.waiting;
      if (!worker) return;
      await new Promise(function (resolve, reject) {
        function checkState() {
          if (worker.state === 'activated') resolve();
          if (worker.state === 'redundant') reject(new Error('Service worker activation failed'));
        }
        worker.addEventListener('statechange', checkState);
        checkState();
      });
    }
    buttons.forEach(function (button) {
      button.addEventListener('click', function () { toggle(button); });
    });
    window.addEventListener('focus', function () { refresh().catch(function () {}); });
    await refresh();
  }

  initialize().catch(function () {});
}());
