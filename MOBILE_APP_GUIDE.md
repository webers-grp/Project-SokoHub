# SokoHub Mobile App Deployment & Testing Guide
**Kirinyaga County Digital Marketplace — Progressive Web App (PWA) & Native Mobile Wrapper**

This document details the mobile architecture, testing procedures, and app store deployment steps for **SokoHub Marketplace** on Android, iOS, and Desktop.

---

## 1. Architecture Overview

SokoHub provides a dual-delivery model without rewriting backend logic or modifying payment flows:
1. **Progressive Web App (PWA):** Zero-install, high-speed web app with standalone windowing, offline asset caching, home screen install banners, and VAPID Web Push notifications.
2. **Capacitor Native Wrapper:** Packages the same live marketplace into native Google Play (`.aab` / `.apk`) and Apple App Store (`.ipa`) binaries using standard WebViews, hardware acceleration, and native device bridges.

---

## 2. Stage 1: Progressive Web App (PWA)

### Manifest & Icons
- **Manifest:** Located at [`manifest.json`](manifest.json) and [`manifest.webmanifest`](manifest.webmanifest).
  - App Name: `SokoHub Marketplace`
  - Short Name: `SokoHub`
  - Display: `standalone` (removes browser URL bar and navigation buttons for native feel).
  - Theme Color: `#FF6600` (Kilimall orange design system).
  - Background Color: `#FFFFFF` (light) / `#0F172A` (dark mode).
- **Icons:** 16 high-resolution icons in [`assets/img/icons/`](assets/img/icons/) including:
  - Standard sizes: `72x72`, `96x96`, `128x128`, `144x144`, `152x152`, `192x192`, `384x384`, `512x512`.
  - Android Maskable icons: `icon-maskable-192x192.png`, `icon-maskable-512x512.png` (with safe-zone margins).
  - Apple Touch Icons: `apple-touch-icon.png`, `apple-touch-icon-180x180.png`.

### Service Worker (`sw.js`) & Caching Rules
The service worker enforces a defensive multi-tier caching architecture:
1. **Cache-First for Static Assets:** CSS, JavaScript, fonts, logos, and icons are cached under `sokohub-static-v1`.
2. **Network-First for Dynamic Pages:** Product catalog, home page, and info pages query network first and cache successful responses under `sokohub-dynamic-v1`.
3. **Strict Network-Only Exclusions (NEVER CACHED):**
   - M-Pesa STK push, polling, payment callbacks, and reconciliation.
   - Checkout submission (`pages/buyer/checkout.php`).
   - Authentication (login, registration, password resets).
   - Entire Developer Console (`/devconsole/*`).
4. **Offline Fallback Shell:** If connectivity drops, [`offline.html`](offline.html) is served with clear notices explaining that secure transactions require an active network.

### Install Prompts
- **Android / Desktop Chrome / Edge:** Captures `beforeinstallprompt` and renders a non-intrusive banner ([`assets/js/pwa.js`](assets/js/pwa.js)) after initial engagement.
- **iOS Safari:** Detects iOS Safari in browser mode and presents step-by-step instructions (Share button → "Add to Home Screen").

### Web Push Notifications (VAPID)
- Standard ECDSA P-256 key pair configured in [`.env`](.env):
  - `PUSH_ENABLED=true`
  - `VAPID_PUBLIC_KEY`
  - `VAPID_PRIVATE_KEY`
  - `VAPID_SUBJECT`
- Subscriptions are securely stored per user in both [`storage/push_subscriptions/`](storage/push_subscriptions/) (protected by `.htaccess`) and database `system_settings` without requiring schema changes.
- Dispatched automatically through [`includes/push.php`](includes/push.php) whenever [`Notifications::notifyUser()`](includes/notifications.php) is called.

---

## 3. Stage 2: Capacitor Native Wrapper (Android & iOS)

### Configuration
- **Capacitor Config:** [`capacitor.config.json`](capacitor.config.json) & [`capacitor.config.ts`](capacitor.config.ts)
  - `appId`: `ke.co.sokohub.app`
  - `appName`: `SokoHub`
  - `webDir`: `www`
  - `server.url`: Configured for live domain or local emulator (`http://10.0.2.2:8088`).

### Android Project Structure
Located in [`android/`](android/):
- [`AndroidManifest.xml`](android/app/src/main/AndroidManifest.xml): Configured with internet, network state, and notification permissions. Deep links enabled for `https://sokohub.co.ke` and `sokohub://`.
- [`MainActivity.java`](android/app/src/main/java/ke/co/sokohub/app/MainActivity.java): Bridge activity extending Capacitor.
- Resources & Colors: SokoHub orange brand styling in [`colors.xml`](android/app/src/main/res/values/colors.xml) and [`styles.xml`](android/app/src/main/res/values/styles.xml).

### Building the Android APK / App Bundle
To build the native Android binary:
1. Ensure Node.js and Android Studio are installed.
2. In the project root, install Capacitor dependencies:
   ```bash
   npm install
   ```
3. Sync web assets:
   ```bash
   npm run build
   npx cap sync android
   ```
4. Open the project in Android Studio:
   ```bash
   npx cap open android
   ```
5. In Android Studio:
   - Select **Build** > **Build Bundle(s) / APK(s)** > **Build APK(s)** for local device testing.
   - Select **Build** > **Generate Signed Bundle / APK** > **Android App Bundle** (`.aab`) for Google Play Store upload.

### Building the iOS App (Xcode / macOS)
1. Install iOS dependencies:
   ```bash
   npx cap sync ios
   ```
2. Open in Xcode:
   ```bash
   npx cap open ios
   ```
3. In Xcode:
   - Set your Apple Developer Team under **Signing & Capabilities**.
   - Select **Product** > **Archive** for TestFlight or App Store distribution.

---

## 4. Verification & Testing Instructions

### Running Automated Test Suites
Execute all test suites from the project root:
```bash
# 1. PWA & Web Push Verification Suite (51 tests)
C:\xampp\php\php.exe tests/test_pwa.php

# 2. OWASP ASVS Defensive Security Suite (25 tests)
C:\xampp\php\php.exe tests/test_asvs_audit.php

# 3. Main Functional & Payment Suite (67 tests)
C:\xampp\php\php.exe tests/run_tests.php

# 4. Developer Console Suite (61 tests)
C:\xampp\php\php.exe tests/test_devconsole.php

# 5. Google Maps & Delivery Tracking Suite (21 tests)
C:\xampp\php\php.exe tests/test_maps.php

# 6. Security Audit Suite (19 tests)
C:\xampp\php\php.exe tests/test_security_audit.php
```

### Manual Device Testing Checklist
1. **Android Chrome:**
   - Open `http://<your-ip>:8088/` or `https://sokohub.co.ke`.
   - Verify prompt: Tap "Install App" on the banner or browser menu.
   - Confirm SokoHub icon appears on the Android home screen.
   - Launch app from home screen: Confirm standalone mode (no browser address bar).
2. **iOS Safari:**
   - Open in Safari.
   - Verify banner: Tap Share button → "Add to Home Screen".
   - Confirm icon and splash color `#FF6600`.
   - Launch app: Verify safe-area insets adjust cleanly around the home indicator and notch.
3. **Offline Testing:**
   - Toggle device into Airplane Mode.
   - Navigate to any previously cached catalog page: Page loads from service worker cache.
   - Attempt to navigate to payment or checkout: Offline fallback screen renders explaining that live connectivity is required for financial security.
