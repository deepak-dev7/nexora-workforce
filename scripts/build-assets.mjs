import { copyFile, mkdir, readFile, writeFile } from 'node:fs/promises';
await mkdir('public/assets', { recursive: true });
await copyFile('node_modules/chart.js/dist/chart.umd.js', 'public/assets/chart.js');
await copyFile('node_modules/chart.js/LICENSE.md', 'public/assets/chart.LICENSE.md');
await copyFile('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2', 'public/assets/inter.woff2');
await copyFile('node_modules/@fontsource-variable/inter/LICENSE', 'public/assets/inter.LICENSE');
await copyFile('node_modules/lucide/LICENSE', 'public/assets/lucide.LICENSE');
const icons = [
  'activity', 'archive', 'arrow-left', 'arrow-right', 'arrow-up-right', 'banknote', 'bell',
  'briefcase-business', 'building-2', 'calculator', 'calendar-check', 'calendar-clock', 'calendar-days',
  'calendar-heart', 'chart-no-axes-combined', 'chart-pie', 'check', 'check-check', 'chevron-down',
  'chevron-left', 'chevron-right', 'chevrons-up-down', 'circle-alert', 'circle-check', 'clipboard-list',
  'clock-3', 'contact-round', 'copy', 'credit-card', 'database-backup', 'download', 'file-text',
  'fingerprint', 'folder-open', 'history', 'inbox', 'info', 'layers-3', 'list', 'list-checks',
  'list-filter', 'lock-keyhole', 'log-in', 'log-out', 'minus', 'moon', 'panel-left', 'panel-left-close',
  'pencil', 'plus', 'printer', 'receipt-text', 'scroll-text', 'search', 'send', 'settings', 'shield-user',
  'sun', 'trash-2', 'undo-2', 'upload', 'user-round', 'user-round-check', 'user-round-plus',
  'user-round-x', 'users', 'users-round', 'wallet', 'x', 'layout-dashboard',
];
const symbols = await Promise.all(icons.map(async (name) => {
  const svg = await readFile('node_modules/lucide/icons/' + name + '.svg', 'utf8');
  const shapes = svg.slice(svg.indexOf('>', svg.indexOf('<svg')) + 1, svg.lastIndexOf('</svg>'));
  return '<symbol id="' + name + '" viewBox="0 0 24 24">' + shapes + '</symbol>';
}));
await writeFile('public/assets/icons.svg', '<svg xmlns="http://www.w3.org/2000/svg">' + symbols.join('') + '</svg>');
