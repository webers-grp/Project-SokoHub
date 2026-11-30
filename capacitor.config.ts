import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'ke.co.sokohub.app',
  appName: 'SokoHub',
  webDir: 'www',
  bundledWebRuntime: false,
  server: {
    // In Android emulator: 10.0.2.2 maps to host localhost:8088
    // In production: replace with https://sokohub.co.ke
    url: process.env.CAPACITOR_SERVER_URL || 'http://10.0.2.2:8088',
    cleartext: true,
    allowNavigation: [
      'sokohub.co.ke',
      '*.sokohub.co.ke',
      '10.0.2.2',
      '127.0.0.1',
      'localhost'
    ]
  },
  android: {
    allowMixedContent: true,
    captureInput: true,
    webContentsDebuggingEnabled: true
  },
  ios: {
    contentInset: 'always',
    scrollEnabled: true
  },
  plugins: {
    SplashScreen: {
      launchShowDuration: 1800,
      launchAutoHide: true,
      backgroundColor: '#FF6600',
      androidSplashResourceName: 'splash',
      androidScaleType: 'CENTER_CROP',
      showSpinner: false
    },
    StatusBar: {
      style: 'DARK',
      backgroundColor: '#FF6600',
      overlaysWebView: false
    }
  }
};

export default config;
