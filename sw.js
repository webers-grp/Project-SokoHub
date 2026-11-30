/**
 * SokoHub Progressive Web App Service Worker
 * Version: 1.0.0
 * 
 * Strict Multi-Tier Caching Architecture:
 * 1. Cache-First for versioned static assets (CSS, JS, Fonts, Images, Icons)
 * 2. Network-First with Cache Fallback for dynamic content and catalog pages
 * 3. STRICT NETWORK-ONLY EXCLUSION for:
 *    - All POST/PUT/DELETE state changes
 *    - M-Pesa STK push, polling, payment callbacks, and checkout submission
 *    - Authentication (login, register, reset password, 2FA)
 *    - Entire Developer Console (/devconsole/)
 * 4. Offline Fallback Shell for when connection is lost
 * 5. Web Push Notification Receiver (VAPID)
 */

const STATIC_CACHE = 'sokohub-static-v1';
const DYNAMIC_CACHE = 'sokohub-dynamic-v1';
const CURRENT_CACHES = [STATIC_CACHE, DYNAMIC_CACHE];

// Assets to pre-cache on service worker install
const PRECACHE_ASSETS = [
    './offline.html',
    './manifest.json',
    './assets/css/style.css',
    './assets/js/lucide.min.js',
    './assets/js/app.js',
    './assets/img/sokohub-logo.jpg',
    './assets/img/favicon.svg',
    './assets/img/icons/icon-192x192.png',
    './assets/img/icons/icon-512x512.png',
    './assets/img/icons/apple-touch-icon.png'
];

// Patterns that MUST NEVER be served from cache or stored in cache
const STRICT_NETWORK_PATTERNS = [
    /\/checkout\.php/i,
    /\/pages\/buyer\/checkout\.php/i,
    /\/pages\/api\/mpesa_/i,
    /\/pages\/api\/payment_/i,
    /\/pages\/api\/kyc_/i,
    /\/pages\/auth\/login\.php/i,
    /\/pages\/auth\/register/i,
    /\/pages\/auth\/logout\.php/i,
    /\/pages\/auth\/forgot_password\.php/i,
    /\/pages\/auth\/reset_password\.php/i,
    /\/devconsole\//i,
    /\/simulator\.php/i,
    /stk_push/i,
    /callback/i,
    /payout/i
];

/**
 * Check if a given URL should never be cached
 */
function isStrictNetworkOnly(url) {
    const pathname = url.pathname + url.search;
    return STRICT_NETWORK_PATTERNS.some(function(pattern) {
        return pattern.test(pathname);
    });
}

/**
 * Check if a request is for static cache-first assets
 */
function isStaticAsset(url) {
    return /\.(css|js|woff2?|ttf|eot|svg|png|jpg|jpeg|gif|webp|ico|webmanifest)(\?.*)?$/i.test(url.pathname);
}

// 1. Service Worker Installation
self.addEventListener('install', function(event) {
    event.waitUntil(
        caches.open(STATIC_CACHE).then(function(cache) {
            return cache.addAll(PRECACHE_ASSETS);
        }).then(function() {
            return self.skipWaiting();
        })
    );
});

// 2. Service Worker Activation & Cache Cleanup
self.addEventListener('activate', function(event) {
    event.waitUntil(
        caches.keys().then(function(cacheNames) {
            return Promise.all(
                cacheNames.map(function(cacheName) {
                    if (!CURRENT_CACHES.includes(cacheName)) {
                        return caches.delete(cacheName);
                    }
                })
            );
        }).then(function() {
            return self.clients.claim();
        })
    );
});

// 3. Fetch Event Dispatcher
self.addEventListener('fetch', function(event) {
    const request = event.request;
    const url = new URL(request.url);

    // Only process HTTP/HTTPS requests
    if (!url.protocol.startsWith('http')) {
        return;
    }

    // A. All Non-GET requests (POST, PUT, DELETE) MUST go straight to network
    if (request.method !== 'GET') {
        event.respondWith(
            fetch(request).catch(function() {
                // If offline during a POST (e.g. checkout or payment attempt), return clear offline JSON
                if (request.headers.get('Accept') && request.headers.get('Accept').includes('application/json')) {
                    return new Response(JSON.stringify({
                        ok: false,
                        offline: true,
                        error: 'You are currently offline. Financial transactions and data submission require an active connection.'
                    }), {
                        status: 503,
                        headers: { 'Content-Type': 'application/json' }
                    });
                }
                return caches.match('./offline.html');
            })
        );
        return;
    }

    // B. Strict Network-Only Endpoints (Payments, M-Pesa, Checkout, Auth, DevConsole)
    if (isStrictNetworkOnly(url)) {
        event.respondWith(
            fetch(request, { cache: 'no-store' }).catch(function() {
                if (request.headers.get('Accept') && request.headers.get('Accept').includes('application/json')) {
                    return new Response(JSON.stringify({
                        ok: false,
                        offline: true,
                        error: 'Network unavailable. Secure payment verification and account management require an active internet connection.'
                    }), {
                        status: 503,
                        headers: { 'Content-Type': 'application/json' }
                    });
                }
                return caches.match('./offline.html');
            })
        );
        return;
    }

    // C. Static Assets: Cache-First Strategy
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.match(request).then(function(cachedResponse) {
                if (cachedResponse) {
                    // Update cache in background for stale-while-revalidate benefit
                    fetch(request).then(function(networkResponse) {
                        if (networkResponse && networkResponse.status === 200) {
                            caches.open(STATIC_CACHE).then(function(cache) {
                                cache.put(request, networkResponse);
                            });
                        }
                    }).catch(function() { /* Ignore background fetch failures */ });

                    return cachedResponse;
                }

                // Not in cache: fetch from network and cache
                return fetch(request).then(function(networkResponse) {
                    if (networkResponse && networkResponse.status === 200) {
                        const responseClone = networkResponse.clone();
                        caches.open(STATIC_CACHE).then(function(cache) {
                            cache.put(request, responseClone);
                        });
                    }
                    return networkResponse;
                });
            })
        );
        return;
    }

    // D. Dynamic HTML Pages: Network-First Strategy with Cache Fallback
    event.respondWith(
        fetch(request).then(function(networkResponse) {
            // Only cache successful standard GET responses
            if (networkResponse && networkResponse.status === 200 && networkResponse.type === 'basic') {
                const responseClone = networkResponse.clone();
                caches.open(DYNAMIC_CACHE).then(function(cache) {
                    cache.put(request, responseClone);
                });
            }
            return networkResponse;
        }).catch(function() {
            // Network failed: attempt to retrieve from dynamic or static cache
            return caches.match(request).then(function(cachedResponse) {
                if (cachedResponse) {
                    return cachedResponse;
                }
                // If navigation request and no cache, return the offline fallback shell
                if (request.mode === 'navigate' || (request.headers.get('Accept') && request.headers.get('Accept').includes('text/html'))) {
                    return caches.match('./offline.html');
                }
                return new Response('Network error occurred and no cached content is available.', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain' }
                });
            });
        })
    );
});

// 4. Web Push Notification Handler
self.addEventListener('push', function(event) {
    let payload = {
        title: 'SokoHub Marketplace',
        body: 'You have a new update from SokoHub.',
        icon: './assets/img/icons/icon-192x192.png',
        badge: './assets/img/icons/icon-72x72.png',
        data: { url: './index.php' }
    };

    if (event.data) {
        try {
            const json = event.data.json();
            payload.title = json.title || payload.title;
            payload.body = json.body || payload.body;
            payload.icon = json.icon || payload.icon;
            payload.badge = json.badge || payload.badge;
            payload.data = json.data || payload.data;
        } catch (e) {
            payload.body = event.data.text();
        }
    }

    const options = {
        body: payload.body,
        icon: payload.icon,
        badge: payload.badge,
        data: payload.data,
        vibrate: [100, 50, 100],
        actions: [
            { action: 'open', title: 'View Details' },
            { action: 'close', title: 'Dismiss' }
        ]
    };

    event.waitUntil(
        self.registration.showNotification(payload.title, options)
    );
});

// 5. Notification Click Handler
self.addEventListener('notificationclick', function(event) {
    event.notification.close();

    if (event.action === 'close') {
        return;
    }

    const targetUrl = (event.notification.data && event.notification.data.url)
        ? event.notification.data.url
        : './index.php';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(clientList) {
            for (let i = 0; i < clientList.length; i++) {
                const client = clientList[i];
                if ('focus' in client && client.url.includes(targetUrl)) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
