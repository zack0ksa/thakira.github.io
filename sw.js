self.addEventListener('install', (e) => {
  self.skipWaiting();
});

self.addEventListener('fetch', (e) => {
  // يترك الطلبات تمر مباشرة للسيرفر عشان الجلسات وقاعدة البيانات تشتغل طبيعي
  e.respondWith(fetch(e.request));
});