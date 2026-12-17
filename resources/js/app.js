import '@fontsource-variable/plus-jakarta-sans';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import { registerPosApp } from './pos/cart';
import { registerSyncPage } from './pos/sync';

window.Chart = Chart;

window.formatRupiah = function formatRupiah(amount) {
  const num = Number(amount || 0);
  const abs = Math.round(Math.abs(num));
  const formatted = abs.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return (num < 0 ? '-Rp' : 'Rp') + formatted;
};

window.formatDots = function formatDots(amount) {
  const digits = String(amount ?? '').replace(/[^0-9]/g, '');
  if (!digits) return '';
  const num = parseInt(digits, 10);
  if (Number.isNaN(num)) return '';
  return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
};

window.parseDots = function parseDots(str) {
  const digits = String(str ?? '').replace(/[^0-9]/g, '');
  return digits ? parseInt(digits, 10) : 0;
};

window.createManggisAreaChart = function createManggisAreaChart(canvas, { labels, values, label, isCurrency = true }) {
  const ctx = canvas.getContext('2d');
  if (!ctx) return null;

  const height = canvas.parentElement?.clientHeight || 260;

  const patternCanvas = document.createElement('canvas');
  patternCanvas.width = 10;
  patternCanvas.height = 10;
  const pctx = patternCanvas.getContext('2d');
  if (pctx) {
    pctx.strokeStyle = 'rgba(109, 42, 116, 0.14)';
    pctx.lineWidth = 1;
    pctx.beginPath();
    pctx.moveTo(0, 10);
    pctx.lineTo(10, 0);
    pctx.stroke();
  }
  const hatchPattern = ctx.createPattern(patternCanvas, 'repeat');

  const gradient = ctx.createLinearGradient(0, 0, 0, height);
  gradient.addColorStop(0, 'rgba(109, 42, 116, 0.18)');
  gradient.addColorStop(1, 'rgba(109, 42, 116, 0.00)');

  const lastIndex = Math.max(0, values.length - 1);
  const pointRadius = values.map((_, idx) => (idx === lastIndex ? 6 : 0));
  const pointHoverRadius = values.map(() => 6);

  return new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [
        {
          label,
          data: values,
          borderColor: '#6D2A74',
          borderWidth: 2,
          cubicInterpolationMode: 'monotone',
          tension: 0.35,
          fill: true,
          backgroundColor: gradient,
          pointRadius,
          pointHoverRadius,
          pointBackgroundColor: '#6D2A74',
          pointBorderColor: '#FFFFFF',
          pointBorderWidth: 2.5,
        },
        {
          label: `${label} (arsir)`,
          data: values,
          borderColor: 'transparent',
          borderWidth: 0,
          cubicInterpolationMode: 'monotone',
          tension: 0.35,
          fill: true,
          backgroundColor: hatchPattern || 'transparent',
          pointRadius: 0,
          pointHoverRadius: 0,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false,
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          filter: (item) => item.datasetIndex === 0,
          backgroundColor: '#231B27',
          titleColor: '#F6F4F7',
          bodyColor: '#FFFFFF',
          padding: 12,
          cornerRadius: 12,
          displayColors: false,
          callbacks: {
            label: (context) => {
              const v = context.parsed.y ?? 0;
              return isCurrency ? window.formatRupiah(v) : `${window.formatDots(v)} ${label.toLowerCase()}`;
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: {
            color: '#756B7C',
            font: { size: 12, weight: '500' },
          },
        },
        y: {
          beginAtZero: true,
          border: { display: false },
          grid: {
            color: '#E7E2EA',
            tickLength: 0,
          },
          ticks: {
            color: '#756B7C',
            font: { size: 12 },
            padding: 8,
            callback: (val) => (isCurrency ? window.formatRupiah(val) : window.formatDots(val)),
          },
        },
      },
    },
  });
};

document.addEventListener('alpine:init', () => {
  Alpine.store('toast', {
    items: [],
    show(message, type = 'success', action = null) {
      const normalized = type === 'ok' ? 'success' : (type === 'bahaya' ? 'danger' : (type === 'peringatan' ? 'warning' : type));
      const id = Date.now() + Math.random();
      const item = { id, message, type: normalized, action };
      this.items.push(item);
      if (normalized !== 'danger') {
        setTimeout(() => this.dismiss(id), 4000);
      }
    },
    dismiss(id) {
      this.items = this.items.filter((t) => t.id !== id);
    },
  });

  Alpine.store('confirm', {
    open: false,
    title: 'Konfirmasi',
    message: '',
    confirmText: 'Lanjutkan',
    cancelText: 'Batal',
    variant: 'primary',
    onConfirm: null,
    ask({ title = 'Konfirmasi', message = '', confirmText = 'Lanjutkan', cancelText = 'Batal', variant = 'primary', onConfirm = null }) {
      this.title = title;
      this.message = message;
      this.confirmText = confirmText;
      this.cancelText = cancelText;
      this.variant = variant;
      this.onConfirm = onConfirm;
      this.open = true;
    },
    accept() {
      const cb = this.onConfirm;
      this.open = false;
      this.onConfirm = null;
      if (typeof cb === 'function') cb();
    },
    cancel() {
      this.open = false;
      this.onConfirm = null;
    },
  });

  Alpine.store('drawer', {
    open: false,
    toggle() {
      this.open = !this.open;
    },
    close() {
      this.open = false;
    },
  });

  Alpine.store('connection', {
    browserOnline: typeof navigator !== 'undefined' ? navigator.onLine : true,
    manualOffline: localStorage.getItem('kasira_manual_offline') === '1',
    init() {
      window.addEventListener('online', () => {
        this.browserOnline = true;
      });
      window.addEventListener('offline', () => {
        this.browserOnline = false;
      });
    },
    get isOnline() {
      return this.browserOnline && !this.manualOffline;
    },
    get isOffline() {
      return !this.isOnline;
    },
    toggleManualOffline() {
      this.manualOffline = !this.manualOffline;
      localStorage.setItem('kasira_manual_offline', this.manualOffline ? '1' : '0');
      Alpine.store('toast').show(
        this.manualOffline
          ? 'Mode offline aktif. Transaksi disimpan di perangkat ini.'
          : (this.browserOnline ? 'Kembali ke mode online.' : 'Jaringan perangkat masih terputus.'),
        this.isOnline ? 'success' : 'warning'
      );
    },
    setManualOffline(val) {
      this.manualOffline = Boolean(val);
      localStorage.setItem('kasira_manual_offline', this.manualOffline ? '1' : '0');
    },
  });

  Alpine.store('offlineQueue', {
    key: 'pos_offline_queue',
    syncing: false,
    syncProgressText: '',
    lastResults: [],
    items: [],
    init() {
      this.reload();
      window.addEventListener('storage', (e) => {
        if (e.key === this.key) {
          this.reload();
        }
      });
    },
    reload() {
      try {
        const raw = localStorage.getItem(this.key);
        const parsed = raw ? JSON.parse(raw) : [];
        this.items = Array.isArray(parsed) ? parsed : [];
      } catch {
        this.items = [];
      }
    },
    save() {
      localStorage.setItem(this.key, JSON.stringify(this.items));
    },
    get count() {
      return this.items.length;
    },
    enqueue(tx) {
      this.items.push(tx);
      this.save();
    },
    removeByInvoices(invoiceCodes) {
      const removeSet = new Set(invoiceCodes);
      this.items = this.items.filter((item) => !removeSet.has(item.invoice_code));
      this.save();
    },
    markError(invoiceCode, reason) {
      this.items = this.items.map((item) =>
        item.invoice_code === invoiceCode ? { ...item, sync_error: reason } : item
      );
      this.save();
    },
    removeOne(invoiceCode) {
      this.items = this.items.filter((item) => item.invoice_code !== invoiceCode);
      this.save();
    },
    async syncAll(syncUrl = '/pos/sync-offline') {
      if (Alpine.store('connection').isOffline) {
        Alpine.store('toast').show('Tidak dapat sinkron saat mode offline.', 'warning');
        return [];
      }
      const snapshot = [...this.items];
      if (!snapshot.length) {
        Alpine.store('toast').show('Tidak ada antrean offline untuk disinkronkan.', 'info');
        return [];
      }
      if (this.syncing) return [];

      this.syncing = true;
      this.lastResults = [];
      let syncedCount = 0;
      let skippedCount = 0;
      let failedCount = 0;
      const removeInvoices = [];

      try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        for (let i = 0; i < snapshot.length; i++) {
          const tx = snapshot[i];
          this.syncProgressText = `Mengirim ${i + 1} dari ${snapshot.length}...`;

          const res = await fetch(syncUrl, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': token || '',
            },
            body: JSON.stringify({ transactions: [tx] }),
          });

          const data = await res.json().catch(() => ({}));
          const row = (data.results && data.results[0]) ? data.results[0] : {
            invoice_code: tx.invoice_code,
            status: 'failed',
            reason: data.message || 'Gagal menghubungi server.',
          };

          this.lastResults.push(row);
          if (row.status === 'synced') {
            syncedCount++;
            removeInvoices.push(row.invoice_code);
          } else if (row.status === 'skipped') {
            skippedCount++;
            removeInvoices.push(row.invoice_code);
          } else {
            failedCount++;
            this.markError(row.invoice_code, row.reason);
          }
        }

        if (removeInvoices.length) {
          this.removeByInvoices(removeInvoices);
        }

        const parts = [`${syncedCount} transaksi tersinkron`];
        if (skippedCount > 0) parts.push(`${skippedCount} sudah ada`);
        if (failedCount > 0) parts.push(`${failedCount} gagal`);
        Alpine.store('toast').show(parts.join(', ') + '.', failedCount > 0 ? 'warning' : 'success');

        window.dispatchEvent(new CustomEvent('kasira:synced'));
        return this.lastResults;
      } catch {
        Alpine.store('toast').show('Tidak dapat terhubung ke server.', 'danger', {
          label: 'Beralih ke mode offline',
          handler: () => Alpine.store('connection').setManualOffline(true),
        });
        return [];
      } finally {
        this.syncing = false;
        this.syncProgressText = '';
      }
    },
  });

  Alpine.store('connection').init();
  Alpine.store('offlineQueue').init();
  registerPosApp(Alpine);
  registerSyncPage(Alpine);
});

window.Alpine = Alpine;
Alpine.start();
