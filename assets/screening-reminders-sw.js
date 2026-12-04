'use strict';

self.addEventListener('push', function (event) {
  if (!event.data) return;
  const reminder = event.data.json();
  event.waitUntil(self.registration.showNotification(reminder.title, {
    body: reminder.body,
    icon: reminder.icon,
    tag: reminder.tag,
    data: { url: reminder.url }
  }));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  const fallback = new URL(self.registration.scope);
  const target = new URL(event.notification.data.url, fallback);
  const url = target.origin === fallback.origin ? target.href : fallback.href;
  event.waitUntil((async function () {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const existing = windows.find(function (client) { return client.url === url; });
    return existing ? existing.focus() : self.clients.openWindow(url);
  }()));
});
