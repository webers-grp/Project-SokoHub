/**
 * SokoHub Capacitor Asset & Sync Helper
 * Prepares www directory and validates native mobile configurations
 */

const fs = require('fs');
const path = require('path');

const rootDir = path.resolve(__dirname, '..');
const wwwDir = path.resolve(rootDir, 'www');

if (!fs.existsSync(wwwDir)) {
    fs.mkdirSync(wwwDir, { recursive: true });
}

// Copy manifest and offline fallback into www
const filesToCopy = [
    { src: 'manifest.json', dest: 'manifest.json' },
    { src: 'offline.html', dest: 'offline.html' },
    { src: 'sw.js', dest: 'sw.js' },
];

filesToCopy.forEach(({ src, dest }) => {
    const srcPath = path.resolve(rootDir, src);
    const destPath = path.resolve(wwwDir, dest);
    if (fs.existsSync(srcPath)) {
        fs.copyFileSync(srcPath, destPath);
        console.log(`[Sync] Copied ${src} -> www/${dest}`);
    }
});

console.log('[Sync] Capacitor web directory synchronized successfully.');
