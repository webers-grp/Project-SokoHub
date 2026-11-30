/**
 * SokoHub Progressive Web App Controller
 * - Service Worker Lifecycle & Updates
 * - Android & Desktop Install Prompt (beforeinstallprompt)
 * - iOS Safari "Add to Home Screen" Instructions
 * - Web Push Notification (VAPID) Management
 */

(function() {
    'use strict';

    let deferredInstallPrompt = null;
    const DISMISS_KEY = 'sokohub_pwa_install_dismissed';
    const DISMISS_EXPIRY_MS = 7 * 24 * 60 * 60 * 1000; // 7 days

    // Detect standalone display mode (already installed)
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches ||
                         window.navigator.standalone === true;

    // Detect iOS devices
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);

    /**
     * 1. Register Service Worker
     */
    function initServiceWorker() {
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                // Determine base path to root sw.js
                const swUrl = (window.SokoHubConfig && window.SokoHubConfig.baseUrl ? window.SokoHubConfig.baseUrl : '') + '/sw.js';
                navigator.serviceWorker.register(swUrl, { scope: './' })
                    .then(function(registration) {
                        // Check for service worker updates
                        registration.onupdatefound = function() {
                            const installingWorker = registration.installing;
                            if (installingWorker) {
                                installingWorker.onstatechange = function() {
                                    if (installingWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                        showUpdateToast();
                                    }
                                };
                            }
                        };
                    })
                    .catch(function(err) {
                        console.warn('[SokoHub PWA] Service worker registration notice:', err);
                    });
            });
        }
    }

    /**
     * Show lightweight toast when a new version of the app is available
     */
    function showUpdateToast() {
        const toast = document.createElement('div');
        toast.className = 'pwa-update-toast';
        toast.innerHTML = `
            <div class="pwa-toast-inner">
                <span>A new version of SokoHub is ready.</span>
                <button type="button" class="btn btn-sm btn-primary" id="pwaReloadBtn">Refresh</button>
            </div>
        `;
        document.body.appendChild(toast);
        document.getElementById('pwaReloadBtn')?.addEventListener('click', function() {
            window.location.reload();
        });
    }

    /**
     * 2. Install Prompt (Android & Desktop)
     */
    window.addEventListener('beforeinstallprompt', function(event) {
        event.preventDefault();
        deferredInstallPrompt = event;

        // Reveal any manual install buttons on the page (e.g. in navigation drawer or footer)
        document.querySelectorAll('[data-pwa-install]').forEach(function(el) {
            el.style.display = 'inline-flex';
        });

        // Show automated prompt banner if not recently dismissed
        const dismissedAt = localStorage.getItem(DISMISS_KEY);
        if (!dismissedAt || (Date.now() - parseInt(dismissedAt, 10)) > DISMISS_EXPIRY_MS) {
            // Delay appearance slightly so user engages with page first
            setTimeout(showInstallBanner, 3500);
        }
    });

    /**
     * Trigger native install prompt
     */
    function triggerInstallPrompt() {
        if (!deferredInstallPrompt) {
            return;
        }
        deferredInstallPrompt.prompt();
        deferredInstallPrompt.userChoice.then(function(choiceResult) {
            if (choiceResult.outcome === 'accepted') {
                hideInstallBanner();
            }
            deferredInstallPrompt = null;
        });
    }

    /**
     * Show custom non-intrusive install banner
     */
    function showInstallBanner() {
        if (isStandalone || document.getElementById('pwaInstallBanner')) {
            return;
        }

        const banner = document.createElement('div');
        banner.id = 'pwaInstallBanner';
        banner.className = 'pwa-install-banner';
        banner.innerHTML = `
            <div class="pwa-banner-card">
                <button type="button" class="pwa-close-btn" id="pwaDismissBtn" aria-label="Close">&times;</button>
                <div class="pwa-card-content">
                    <img src="${(window.SokoHubConfig && window.SokoHubConfig.baseUrl ? window.SokoHubConfig.baseUrl : '')}/assets/img/icons/icon-96x96.png" alt="SokoHub Logo" class="pwa-app-icon">
                    <div class="pwa-text-col">
                        <h4>Install SokoHub App</h4>
                        <p>Enjoy offline catalog access, instant delivery tracking, and faster checkout.</p>
                    </div>
                </div>
                <div class="pwa-card-actions">
                    <button type="button" class="btn btn-secondary btn-sm" id="pwaLaterBtn">Not Now</button>
                    <button type="button" class="btn btn-primary btn-sm" id="pwaInstallNowBtn">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:4px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Install App
                    </button>
                </div>
            </div>
        `;

        document.body.appendChild(banner);

        document.getElementById('pwaInstallNowBtn')?.addEventListener('click', function() {
            triggerInstallPrompt();
        });

        function dismissBanner() {
            localStorage.setItem(DISMISS_KEY, Date.now().toString());
            hideInstallBanner();
        }

        document.getElementById('pwaDismissBtn')?.addEventListener('click', dismissBanner);
        document.getElementById('pwaLaterBtn')?.addEventListener('click', dismissBanner);
    }

    function hideInstallBanner() {
        const b = document.getElementById('pwaInstallBanner');
        if (b) {
            b.classList.add('pwa-closing');
            setTimeout(function() { b.remove(); }, 300);
        }
    }

    // Connect clicks on any manual install buttons
    document.addEventListener('click', function(e) {
        const target = e.target.closest('[data-pwa-install]');
        if (target) {
            e.preventDefault();
            if (deferredInstallPrompt) {
                triggerInstallPrompt();
            } else if (isIos) {
                showIosInstallBanner();
            } else {
                alert('SokoHub is already installed or ready to install from your browser menu.');
            }
        }
    });

    window.addEventListener('appinstalled', function() {
        hideInstallBanner();
        deferredInstallPrompt = null;
        console.log('[SokoHub PWA] App was successfully installed.');
    });

    /**
     * 3. iOS Safari "Add to Home Screen" Instructions
     */
    function showIosInstallBanner() {
        if (isStandalone || document.getElementById('pwaIosBanner')) {
            return;
        }

        const banner = document.createElement('div');
        banner.id = 'pwaIosBanner';
        banner.className = 'pwa-ios-banner';
        banner.innerHTML = `
            <div class="pwa-ios-card">
                <button type="button" class="pwa-close-btn" id="pwaIosDismissBtn" aria-label="Close">&times;</button>
                <div class="pwa-ios-header">
                    <img src="${(window.SokoHubConfig && window.SokoHubConfig.baseUrl ? window.SokoHubConfig.baseUrl : '')}/assets/img/icons/icon-96x96.png" alt="SokoHub" class="pwa-app-icon">
                    <div>
                        <strong>Install SokoHub on iPhone</strong>
                        <p style="font-size:0.8rem;color:#94a3b8;margin:2px 0 0;">Add to Home Screen for the full app experience</p>
                    </div>
                </div>
                <div class="pwa-ios-steps">
                    <div class="pwa-ios-step">
                        <span class="step-num">1</span>
                        <span>Tap the <strong>Share</strong> button <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg> at the bottom of Safari.</span>
                    </div>
                    <div class="pwa-ios-step">
                        <span class="step-num">2</span>
                        <span>Scroll down and select <strong>Add to Home Screen</strong> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>.</span>
                    </div>
                    <div class="pwa-ios-step">
                        <span class="step-num">3</span>
                        <span>Tap <strong>Add</strong> in the top-right corner.</span>
                    </div>
                </div>
            </div>
        `;

        document.body.appendChild(banner);

        document.getElementById('pwaIosDismissBtn')?.addEventListener('click', function() {
            localStorage.setItem(DISMISS_KEY, Date.now().toString());
            banner.remove();
        });
    }

    // Check for iOS Safari first-time visitor banner after engagement
    if (isIos && isSafari && !isStandalone) {
        const dismissedAt = localStorage.getItem(DISMISS_KEY);
        if (!dismissedAt || (Date.now() - parseInt(dismissedAt, 10)) > DISMISS_EXPIRY_MS) {
            setTimeout(showIosInstallBanner, 6000);
        }
    }

    /**
     * 4. Web Push Notification Helper (VAPID)
     */
    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    window.SokoHubPush = {
        /**
         * Subscribe current user browser session to Web Push
         */
        subscribe: function() {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                return Promise.reject(new Error('Push notifications are not supported on this browser.'));
            }

            const apiEndpoint = (window.SokoHubConfig && window.SokoHubConfig.baseUrl ? window.SokoHubConfig.baseUrl : '') + '/pages/api/push_subscription.php';

            return fetch(apiEndpoint)
                .then(function(res) { return res.json(); })
                .then(function(config) {
                    if (!config.enabled) {
                        throw new Error('Push notifications are currently disabled.');
                    }
                    return navigator.serviceWorker.ready.then(function(registration) {
                        const applicationServerKey = urlBase64ToUint8Array(config.public_key);
                        return registration.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: applicationServerKey
                        });
                    });
                })
                .then(function(subscription) {
                    return fetch(apiEndpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            action: 'subscribe',
                            subscription: subscription.toJSON()
                        })
                    }).then(function(res) { return res.json(); });
                });
        },

        /**
         * Unsubscribe current user
         */
        unsubscribe: function() {
            const apiEndpoint = (window.SokoHubConfig && window.SokoHubConfig.baseUrl ? window.SokoHubConfig.baseUrl : '') + '/pages/api/push_subscription.php';
            return navigator.serviceWorker.ready
                .then(function(registration) {
                    return registration.pushManager.getSubscription();
                })
                .then(function(subscription) {
                    if (subscription) {
                        return subscription.unsubscribe();
                    }
                })
                .then(function() {
                    return fetch(apiEndpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'unsubscribe' })
                    });
                });
        },

        /**
         * Check if push is supported and permission status
         */
        getPermissionState: function() {
            if (!('Notification' in window)) {
                return 'unsupported';
            }
            return Notification.permission;
        }
    };

    /**
     * 5. Native App Wrapper (Capacitor WebView Integrations)
     */
    function initCapacitorBridge() {
        if (window.Capacitor && window.Capacitor.Plugins) {
            const plugins = window.Capacitor.Plugins;

            // Hide native splash screen once WebView completes initial render
            if (plugins.SplashScreen && typeof plugins.SplashScreen.hide === 'function') {
                plugins.SplashScreen.hide();
            }

            // Sync native status bar color with brand orange
            if (plugins.StatusBar && typeof plugins.StatusBar.setBackgroundColor === 'function') {
                plugins.StatusBar.setBackgroundColor({ color: '#FF6600' }).catch(function() {});
            }

            // Handle Android hardware back button inside native app shell
            if (plugins.App && typeof plugins.App.addListener === 'function') {
                plugins.App.addListener('backButton', function(state) {
                    if (state && state.canGoBack) {
                        window.history.back();
                    } else if (typeof plugins.App.exitApp === 'function') {
                        plugins.App.exitApp();
                    }
                });
            }
        }
    }

    // Initialize Service Worker & Native Bridges
    initServiceWorker();
    initCapacitorBridge();
})();
