self.addEventListener('push', event => {
  let data = { title: 'PBB Manager', body: '', url: '/dashboard' }
  try { data = { ...data, ...event.data.json() } } catch (e) { if (event.data) data.body = event.data.text() }
  event.waitUntil(self.registration.showNotification(data.title, {
    body: data.body, icon: '/favicon.ico', data: { url: data.url || '/dashboard' },
  }))
})
self.addEventListener('notificationclick', event => {
  event.notification.close()
  const url = event.notification.data?.url || '/dashboard'
  event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(list => {
    for (const c of list) { if ('focus' in c) { c.navigate(url); return c.focus() } }
    return clients.openWindow(url)
  }))
})
