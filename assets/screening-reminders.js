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

  const bellIcon = '<svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.75a4.75 4.75 0 0 0-4.75 4.75v2.9L3.75 13.5h12.5l-1.5-3.1V7.5A4.75 4.75 0 0 0 10 2.75zM8.25 15.75a1.75 1.75 0 0 0 3.5 0"/></svg>';
  const shareIcon = '<svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 12.5V2.75M6.75 6 10 2.75 13.25 6M6.5 9H5.25a1 1 0 0 0-1 1v6.25a1 1 0 0 0 1 1h9.5a1 1 0 0 0 1-1V10a1 1 0 0 0-1-1H13.5"/></svg>';
  let dialog;

  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  // Explain the next step before the browser's own prompt, or how to install on iOS.
  function guide(kind, button, onContinue) {
    if (!dialog) {
      dialog = element('dialog', 'reminder-guide');
      dialog.setAttribute('aria-labelledby', 'reminder-guide-title');
      dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
      document.body.append(dialog);
    }
    const icon = element('span', 'reminder-guide__icon');
    icon.innerHTML = bellIcon;
    const title = element('h2', 'reminder-guide__title', labels[kind + 'Title']);
    title.id = 'reminder-guide-title';
    const actions = element('div', 'reminder-guide__actions');
    const content = [icon, title, element('p', 'reminder-guide__text', labels[kind + 'Text'])];
    if (kind === 'install') {
      const steps = element('ol', 'reminder-guide__steps');
      labels.installSteps.forEach(function (text, index) {
        const step = element('li', '', text);
        if (index === 0) step.insertAdjacentHTML('beforeend', ' <span class="reminder-guide__share">' + shareIcon + '</span>');
        steps.append(step);
      });
      content.push(steps);
      const calendar = element('a', 'btn btn--outline', labels.calendar);
      calendar.href = button.parentElement.querySelector('.screening-reminder__calendar').href;
      calendar.addEventListener('click', function () { dialog.close(); });
      const close = element('button', 'btn btn--primary', labels.close);
      close.type = 'button';
      close.addEventListener('click', function () { dialog.close(); });
      actions.append(calendar, close);
    } else {
      const dismiss = element('button', 'btn btn--outline', labels.dismiss);
      dismiss.type = 'button';
      dismiss.addEventListener('click', function () { dialog.close(); });
      const next = element('button', 'btn btn--primary', labels.continue);
      next.type = 'button';
      // The browser only shows its permission prompt from a click, so continue inside this handler.
      next.addEventListener('click', function () { dialog.close(); onContinue(); });
      actions.append(dismiss, next);
    }
    content.push(actions);
    dialog.replaceChildren.apply(dialog, content);
    dialog.showModal();
    actions.lastChild.focus();
  }

  if (appleMobile && !installed) {
    buttons.forEach(function (button) {
      button.hidden = false;
      button.addEventListener('click', function () { guide('install', button); });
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
      button.addEventListener('click', function () {
        if (!subscription && Notification.permission === 'default') {
          guide('permission', button, function () { toggle(button); });
        } else {
          toggle(button);
        }
      });
    });
    window.addEventListener('focus', function () { refresh().catch(function () {}); });
    await refresh();
  }

  initialize().catch(function () {});
}());
