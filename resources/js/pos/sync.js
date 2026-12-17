export function registerSyncPage(Alpine) {
  Alpine.data('syncPage', (config) => ({
    get syncing() {
      return this.$store.offlineQueue.syncing;
    },
    get progressText() {
      return this.$store.offlineQueue.syncProgressText;
    },
    get lastResults() {
      return this.$store.offlineQueue.lastResults;
    },
    get queueItems() {
      return this.$store.offlineQueue.items;
    },
    async syncAll() {
      await this.$store.offlineQueue.syncAll(config.syncUrl);
    },
    removeFailedItem(code) {
      this.$store.confirm.ask({
        title: 'Hapus dari Antrean Perangkat',
        message: `Hapus transaksi ${code} dari antrean perangkat ini? Pastikan transaksi tidak perlu dikirim ulang ke server.`,
        confirmText: 'Hapus Antrean',
        cancelText: 'Batal',
        variant: 'danger',
        onConfirm: () => {
          this.$store.offlineQueue.removeOne(code);
          this.$store.toast.show('Item antrean dihapus.', 'info');
        },
      });
    },
  }));
}
