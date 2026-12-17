export function registerPosApp(Alpine) {
  const CATEGORY_PALETTES = [
    'bg-cat-food-bg text-cat-food',
    'bg-cat-drink-bg text-cat-drink',
    'bg-cat-staple-bg text-cat-staple',
    'bg-cat-other-bg text-cat-other',
  ];

  function generateUuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
      const r = (Math.random() * 16) | 0;
      const v = c === 'x' ? r : (r & 0x3) | 0x8;
      return v.toString(16);
    });
  }

  Alpine.data('posTerminal', (initialConfig) => ({
    products: [],
    categories: initialConfig.categories || [],
    hasActiveShift: Boolean(initialConfig.hasActiveShift),
    isOwner: Boolean(initialConfig.isOwner),
    taxRate: Number(initialConfig.taxRate || 0),
    cashierName: initialConfig.cashierName || 'Kasir',
    shiftId: initialConfig.shiftId || null,
    deviceCode: initialConfig.deviceCode || 'DEV-01',
    selectedCategory: 'all',
    search: '',
    sheetOpen: false,
    heldDrawerOpen: false,
    heldSearch: '',
    cart: [],
    heldCarts: [],
    lastAddedKey: null,
    customerName: '',
    editingCustomer: false,

    // Discount modal (Owner only)
    discountModalOpen: false,
    discountAmount: 0,
    discountDisplay: '0',
    discountReason: '',
    discountError: '',

    // Payment modal
    payModalOpen: false,
    paymentMethod: 'TUNAI',
    paidRaw: 0,
    paidDisplay: '0',
    dpRaw: 0,
    dpDisplay: '0',
    dpMethod: 'TUNAI',
    dueDate: '',
    qrisReferenceNo: '',
    pendingClientUuid: null,
    submitting: false,
    paymentError: '',

    // Price-changed dialog (AC-02 / FR-04.5)
    priceChangedModalOpen: false,
    priceChanges: [],

    // Receipt modal
    receiptModalOpen: false,
    receipt: null,
    previewInvoice: 'Nota baru',

    init() {
      const serverProducts = initialConfig.products || [];
      if (this.$store.connection.isOnline) {
        this.products = serverProducts;
        this.saveCatalogCache(serverProducts);
      } else {
        const cached = this.loadCatalogCache();
        this.products = cached.length ? cached : serverProducts;
      }
      this.applyOfflineQueueStockDeduction();
      this.loadPersistedCart();
      this.loadHeldCarts();

      window.addEventListener('kasira:synced', async () => {
        if (!initialConfig.productsUrl || this.$store.connection.isOffline) return;
        try {
          const res = await fetch(initialConfig.productsUrl, { headers: { Accept: 'application/json' } });
          const data = await res.json();
          if (Array.isArray(data.products)) {
            this.products = data.products;
            this.saveCatalogCache(data.products);
            this.applyOfflineQueueStockDeduction();
          }
        } catch {
          // Abaikan
        }
      });
    },

    categoryChipClass(categoryId) {
      const idx = this.categories.findIndex((c) => String(c.id) === String(categoryId));
      const safe = idx >= 0 ? idx : Math.abs(Number(categoryId || 0));
      return CATEGORY_PALETTES[safe % CATEGORY_PALETTES.length];
    },

    lineKey(productId, unitId = null) {
      return `${productId}:${unitId || 'base'}`;
    },

    saveCatalogCache(list) {
      try {
        localStorage.setItem('kasira_products_cache', JSON.stringify(list));
      } catch {
        // Abaikan jika penyimpanan penuh
      }
    },

    loadCatalogCache() {
      try {
        const raw = localStorage.getItem('kasira_products_cache');
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
      } catch {
        return [];
      }
    },

    persistCart() {
      this.pendingClientUuid = null;
      try {
        localStorage.setItem('kasira_active_cart', JSON.stringify({
          cart: this.cart,
          customerName: this.customerName,
          discountAmount: this.isOwner ? this.discountAmount : 0,
          discountReason: this.isOwner ? this.discountReason : '',
          paymentMethod: this.paymentMethod,
        }));
      } catch {
        // Abaikan
      }
    },

    loadPersistedCart() {
      try {
        const raw = localStorage.getItem('kasira_active_cart');
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed.cart)) {
          this.cart = parsed.cart.map((c) => ({
            ...c,
            product_unit_id: c.product_unit_id || null,
            conversion: Number(c.conversion || 1),
            key: c.key || this.lineKey(c.product_id, c.product_unit_id),
          }));
          this.customerName = parsed.customerName || '';
          this.discountAmount = this.isOwner ? Number(parsed.discountAmount || 0) : 0;
          this.discountReason = this.isOwner ? (parsed.discountReason || '') : '';
          this.discountDisplay = this.discountAmount > 0 ? window.formatDots(this.discountAmount) : '0';
          if (['TUNAI', 'QRIS', 'KASBON'].includes(parsed.paymentMethod)) {
            this.paymentMethod = parsed.paymentMethod;
          }
        }
      } catch {
        // Abaikan
      }
    },

    loadHeldCarts() {
      try {
        const raw = localStorage.getItem('kasira_held_carts');
        const parsed = raw ? JSON.parse(raw) : [];
        this.heldCarts = Array.isArray(parsed) ? parsed : [];
      } catch {
        this.heldCarts = [];
      }
    },

    saveHeldCarts() {
      try {
        localStorage.setItem('kasira_held_carts', JSON.stringify(this.heldCarts));
      } catch {
        // Abaikan
      }
    },

    holdCurrentCart() {
      if (this.cart.length === 0) {
        this.$store.toast.show('Belum ada barang di nota untuk ditahan.', 'warning');
        return;
      }
      const now = new Date();
      const pad = (n) => String(n).padStart(2, '0');
      this.heldCarts.unshift({
        id: 'HLD-' + Date.now(),
        customerName: this.customerName.trim() || 'Pelanggan umum',
        time: `${pad(now.getHours())}.${pad(now.getMinutes())}`,
        items: JSON.parse(JSON.stringify(this.cart)),
        discountAmount: this.isOwner ? this.discountAmount : 0,
        discountReason: this.isOwner ? this.discountReason : '',
        totalItems: this.totalItemsCount,
        totalAmount: this.totalAmount,
      });
      this.saveHeldCarts();
      this.cart = [];
      this.customerName = '';
      this.discountAmount = 0;
      this.discountReason = '';
      this.discountDisplay = '0';
      this.discountError = '';
      this.persistCart();
      this.$store.toast.show('Nota ditahan.', 'info');
    },

    resumeHeldCart(id) {
      const idx = this.heldCarts.findIndex((h) => h.id === id);
      if (idx === -1) return;
      const applyResume = () => {
        const currentIdx = this.heldCarts.findIndex((h) => h.id === id);
        if (currentIdx === -1) return;
        const held = this.heldCarts[currentIdx];
        this.cart = (held.items || []).map((c) => ({
          ...c,
          product_unit_id: c.product_unit_id || null,
          conversion: Number(c.conversion || 1),
          key: c.key || this.lineKey(c.product_id, c.product_unit_id),
        }));
        this.customerName = held.customerName === 'Pelanggan umum' ? '' : (held.customerName || '');
        this.discountAmount = this.isOwner ? Number(held.discountAmount || 0) : 0;
        this.discountReason = this.isOwner ? (held.discountReason || '') : '';
        this.discountDisplay = this.discountAmount > 0 ? window.formatDots(this.discountAmount) : '0';
        this.heldCarts.splice(currentIdx, 1);
        this.saveHeldCarts();
        this.persistCart();
        this.heldDrawerOpen = false;
        this.$store.toast.show('Nota dilanjutkan.', 'success');
      };

      if (this.cart.length > 0) {
        this.$store.confirm.ask({
          title: 'Ganti Nota Aktif',
          message: 'Nota yang sedang terbuka masih berisi barang. Ganti dengan nota yang ditahan?',
          confirmText: 'Ya, Lanjutkan',
          cancelText: 'Batal',
          variant: 'warning',
          onConfirm: applyResume,
        });
        return;
      }

      applyResume();
    },

    get filteredHeldCarts() {
      const q = this.heldSearch.trim().toLowerCase();
      if (!q) return this.heldCarts;
      return this.heldCarts.filter((h) =>
        (h.customerName || '').toLowerCase().includes(q) ||
        (h.items || []).some((i) => i.name.toLowerCase().includes(q))
      );
    },

    applyOfflineQueueStockDeduction() {
      const queued = this.$store.offlineQueue.items || [];
      if (!queued.length) return;
      const deducted = {};
      queued.forEach((tx) => {
        (tx.items || []).forEach((line) => {
          const base = Number(line.base_qty || (Number(line.qty || 0) * Number(line.conversion || 1)));
          deducted[line.product_id] = (deducted[line.product_id] || 0) + base;
        });
      });
      this.products = this.products.map((p) => ({
        ...p,
        stock: Math.max(0, Number(p.stock) - (deducted[p.id] || 0)),
      }));
    },

    get filteredProducts() {
      const q = this.search.trim().toLowerCase();
      return this.products.filter((p) => {
        const catOk = this.selectedCategory === 'all' || String(p.category_id) === String(this.selectedCategory);
        if (!catOk) return false;
        if (!q) return true;
        const unitBarcodeMatch = (p.units || []).some((u) => (u.barcode || '').toLowerCase().includes(q));
        return p.name.toLowerCase().includes(q)
          || p.sku.toLowerCase().includes(q)
          || (p.barcode || '').toLowerCase().includes(q)
          || unitBarcodeMatch;
      });
    },

    productById(productId) {
      return this.products.find((p) => p.id === productId) || null;
    },

    usedBaseQtyForProduct(productId, excludeKey = null) {
      return this.cart
        .filter((c) => c.product_id === productId && c.key !== excludeKey)
        .reduce((sum, c) => sum + Number(c.qty || 0) * Number(c.conversion || 1), 0);
    },

    cartQty(productId) {
      return this.cart
        .filter((c) => c.product_id === productId)
        .reduce((sum, c) => sum + Number(c.qty || 0), 0);
    },

    get subtotal() {
      return this.cart.reduce((sum, item) => sum + item.sell_price * item.qty, 0);
    },

    get taxAmount() {
      if (this.taxRate <= 0) return 0;
      const taxable = Math.max(0, this.subtotal - Number(this.discountAmount || 0));
      return Math.round(taxable * (this.taxRate / 100));
    },

    get totalAmount() {
      return Math.max(0, this.subtotal - Number(this.discountAmount || 0) + this.taxAmount);
    },

    get totalItemsCount() {
      return this.cart.reduce((sum, item) => sum + item.qty, 0);
    },

    addProduct(product, unitObj = null) {
      if (!this.hasActiveShift) {
        this.$dispatch('open-modal', 'open-shift-modal');
        return;
      }
      if (!product || product.stock <= 0) return;

      const unitId = unitObj ? unitObj.id : null;
      const unitName = unitObj ? unitObj.name : product.unit;
      const conversion = unitObj ? Number(unitObj.conversion || 1) : 1;
      const unitPrice = unitObj ? Number(unitObj.sell_price) : Number(product.sell_price);
      const key = this.lineKey(product.id, unitId);

      const usedBase = this.usedBaseQtyForProduct(product.id);
      if (usedBase + conversion > product.stock) {
        this.$store.toast.show(`Stok ${product.name} tinggal ${product.stock} ${product.unit}.`, 'warning');
        return;
      }

      const existing = this.cart.find((c) => c.key === key);
      if (existing) {
        existing.qty += 1;
      } else {
        this.cart.push({
          key,
          product_id: product.id,
          product_unit_id: unitId,
          category_id: product.category_id,
          sku: product.sku,
          name: product.name,
          initials: product.initials,
          image_url: product.image_url,
          sell_price: unitPrice,
          stock: product.stock,
          unit: unitName,
          base_unit: product.unit,
          conversion,
          qty: 1,
        });
      }

      this.lastAddedKey = key;
      setTimeout(() => {
        if (this.lastAddedKey === key) this.lastAddedKey = null;
      }, 450);
      this.validateDiscount();
      this.persistCart();
    },

    changeLineUnit(lineKey, newUnitIdRaw) {
      const idx = this.cart.findIndex((c) => c.key === lineKey);
      if (idx === -1) return;
      const line = this.cart[idx];
      const prod = this.productById(line.product_id);
      if (!prod) return;

      const newUnitId = newUnitIdRaw ? Number(newUnitIdRaw) : null;
      const unitObj = newUnitId ? (prod.units || []).find((u) => u.id === newUnitId) : null;
      const newConversion = unitObj ? Number(unitObj.conversion) : 1;
      const newPrice = unitObj ? Number(unitObj.sell_price) : Number(prod.sell_price);
      const newUnitName = unitObj ? unitObj.name : prod.unit;
      const newKey = this.lineKey(prod.id, newUnitId);

      const otherBase = this.usedBaseQtyForProduct(prod.id, lineKey);
      if (otherBase + line.qty * newConversion > prod.stock) {
        this.$store.toast.show(`Stok ${prod.name} tidak mencukupi untuk satuan ${newUnitName} (tersedia ${prod.stock} ${prod.unit}).`, 'warning');
        return;
      }

      const duplicate = this.cart.find((c) => c.key === newKey && c.key !== lineKey);
      if (duplicate) {
        duplicate.qty += line.qty;
        this.cart.splice(idx, 1);
      } else {
        line.key = newKey;
        line.product_unit_id = newUnitId;
        line.unit = newUnitName;
        line.conversion = newConversion;
        line.sell_price = newPrice;
      }

      this.validateDiscount();
      this.persistCart();
    },

    onSearchEnter() {
      const q = this.search.trim().toLowerCase();
      if (!q) return;

      // 1. Cek barcode satuan kemasan lebih dulu
      for (const p of this.products) {
        const matchedUnit = (p.units || []).find((u) => u.barcode && u.barcode.toLowerCase() === q);
        if (matchedUnit) {
          this.addProduct(p, matchedUnit);
          this.search = '';
          this.$nextTick(() => this.$refs.searchInput?.focus());
          return;
        }
      }

      // 2. Cek SKU atau barcode satuan dasar
      const exact = this.products.find(
        (p) => p.sku.toLowerCase() === q || (p.barcode && p.barcode.toLowerCase() === q)
      );
      const target = exact || (this.filteredProducts.length > 0 ? this.filteredProducts[0] : null);
      if (!target) return;
      if (target.stock <= 0) {
        this.$store.toast.show(`Stok ${target.name} habis.`, 'danger');
        return;
      }
      this.addProduct(target);
      this.search = '';
      this.$nextTick(() => this.$refs.searchInput?.focus());
    },

    incrementQty(lineKey) {
      const item = this.cart.find((c) => c.key === lineKey);
      if (!item) return;
      const prod = this.productById(item.product_id);
      const maxStock = prod ? prod.stock : item.stock;
      const usedBase = this.usedBaseQtyForProduct(item.product_id);
      if (usedBase + Number(item.conversion || 1) > maxStock) {
        this.$store.toast.show(`Stok ${item.name} tinggal ${maxStock} ${prod ? prod.unit : item.unit}.`, 'warning');
        return;
      }
      item.qty += 1;
      this.validateDiscount();
      this.persistCart();
    },

    decrementQty(lineKey) {
      const idx = this.cart.findIndex((c) => c.key === lineKey);
      if (idx === -1) return;
      if (this.cart[idx].qty <= 1) {
        this.cart.splice(idx, 1);
      } else {
        this.cart[idx].qty -= 1;
      }
      this.validateDiscount();
      this.persistCart();
    },

    openDiscountModal() {
      if (!this.isOwner) return;
      if (this.cart.length === 0) return;
      this.discountDisplay = this.discountAmount > 0 ? window.formatDots(this.discountAmount) : '0';
      this.discountError = '';
      this.discountModalOpen = true;
    },

    onDiscountInput(e) {
      const val = window.parseDots(e.target.value);
      this.discountAmount = val;
      this.discountDisplay = val > 0 ? window.formatDots(val) : '0';
      this.validateDiscount();
      this.persistCart();
    },

    validateDiscount() {
      if (this.discountAmount < 0) {
        this.discountError = 'Diskon tidak boleh negatif.';
        return false;
      }
      if (this.discountAmount > this.subtotal) {
        this.discountError = 'Diskon tidak boleh melebihi subtotal.';
        return false;
      }
      this.discountError = '';
      return true;
    },

    applyDiscount() {
      if (!this.validateDiscount()) return;
      this.discountModalOpen = false;
      this.persistCart();
      if (this.discountAmount > 0) {
        this.$store.toast.show('Diskon diterapkan.', 'success');
      }
    },

    clearDiscount() {
      this.discountAmount = 0;
      this.discountReason = '';
      this.discountDisplay = '0';
      this.discountError = '';
      this.discountModalOpen = false;
      this.persistCart();
    },

    openPayModal(preferredMethod = null) {
      if (!this.hasActiveShift) {
        this.$dispatch('open-modal', 'open-shift-modal');
        return;
      }
      if (this.cart.length === 0) return;
      if (!this.validateDiscount()) return;

      this.paymentError = '';
      if (preferredMethod && ['TUNAI', 'QRIS', 'KASBON'].includes(preferredMethod)) {
        this.paymentMethod = preferredMethod;
      }
      if (this.$store.connection.isOffline && this.paymentMethod !== 'TUNAI') {
        this.paymentMethod = 'TUNAI';
      }
      this.paidRaw = this.totalAmount;
      this.paidDisplay = window.formatDots(this.totalAmount) || '0';
      this.dpRaw = 0;
      this.dpDisplay = '0';
      this.dpMethod = 'TUNAI';
      this.dueDate = '';
      this.qrisReferenceNo = '';
      if (!this.pendingClientUuid) {
        this.pendingClientUuid = generateUuid();
      }
      this.payModalOpen = true;
    },

    onPaidInput(e) {
      this.paidRaw = window.parseDots(e.target.value);
      this.paidDisplay = this.paidRaw > 0 ? window.formatDots(this.paidRaw) : '0';
    },

    onDpInput(e) {
      this.dpRaw = window.parseDots(e.target.value);
      this.dpDisplay = this.dpRaw > 0 ? window.formatDots(this.dpRaw) : '0';
    },

    get paidNumeric() {
      return this.paymentMethod === 'KASBON' ? this.dpRaw : this.paidRaw;
    },

    get changeOrDebt() {
      if (this.paymentMethod === 'TUNAI') {
        return this.paidRaw - this.totalAmount;
      }
      if (this.paymentMethod === 'KASBON') {
        return Math.max(0, this.totalAmount - this.dpRaw);
      }
      return 0;
    },

    keypadPress(key) {
      if (this.paymentMethod === 'QRIS') return;
      const isKasbon = this.paymentMethod === 'KASBON';
      const curStr = String(isKasbon ? this.dpRaw : this.paidRaw);
      let nextStr = curStr;

      if (key === 'clear') {
        nextStr = '0';
      } else if (key === 'back') {
        nextStr = curStr.length > 1 ? curStr.slice(0, -1) : '0';
      } else {
        nextStr = curStr === '0' ? key : curStr + key;
      }

      const nextVal = parseInt(nextStr.slice(0, 10), 10) || 0;
      if (isKasbon) {
        this.dpRaw = nextVal;
        this.dpDisplay = nextVal > 0 ? window.formatDots(nextVal) : '0';
      } else {
        this.paidRaw = nextVal;
        this.paidDisplay = nextVal > 0 ? window.formatDots(nextVal) : '0';
      }
    },

    setExactCash() {
      this.paidRaw = this.totalAmount;
      this.paidDisplay = this.totalAmount > 0 ? window.formatDots(this.totalAmount) : '0';
    },

    setQuickCash(amount) {
      this.paidRaw = amount;
      this.paidDisplay = window.formatDots(amount);
    },

    acceptUpdatedPrices() {
      this.cart = this.cart.map((line) => {
        const prod = this.productById(line.product_id);
        if (!prod) return line;
        if (line.product_unit_id) {
          const u = (prod.units || []).find((x) => x.id === line.product_unit_id);
          if (u) {
            return { ...line, sell_price: Number(u.sell_price), stock: prod.stock };
          }
        }
        return { ...line, sell_price: Number(prod.sell_price), stock: prod.stock };
      });
      this.priceChangedModalOpen = false;
      this.priceChanges = [];
      this.paidRaw = this.totalAmount;
      this.paidDisplay = window.formatDots(this.totalAmount) || '0';
      this.pendingClientUuid = generateUuid();
      this.persistCart();
      this.$store.toast.show('Harga keranjang diperbarui. Periksa ulang total belanja.', 'info');
    },

    async submitCheckout() {
      this.paymentError = '';
      if (!this.hasActiveShift) {
        this.paymentError = 'Shift kasir belum dibuka.';
        return;
      }
      if (this.cart.length === 0) {
        this.paymentError = 'Keranjang tidak boleh kosong.';
        return;
      }
      if (!this.validateDiscount()) {
        this.paymentError = this.discountError;
        return;
      }

      if (this.paymentMethod === 'TUNAI' && this.paidRaw < this.totalAmount) {
        this.paymentError = `Jumlah dibayar kurang ${window.formatRupiah(this.totalAmount - this.paidRaw)}.`;
        return;
      }

      if (this.paymentMethod === 'KASBON') {
        if (!this.customerName.trim()) {
          this.paymentError = 'Nama pelanggan wajib diisi untuk kasbon.';
          return;
        }
        if (this.dpRaw >= this.totalAmount) {
          this.paymentError = 'DP kasbon harus lebih kecil dari total tagihan.';
          return;
        }
      }

      if (this.$store.connection.isOffline) {
        if (this.paymentMethod !== 'TUNAI') {
          this.paymentError = 'Saat offline hanya pembayaran Tunai yang tersedia.';
          return;
        }
        this.processOfflineCheckout();
        return;
      }

      if (!this.pendingClientUuid) {
        this.pendingClientUuid = generateUuid();
      }

      this.submitting = true;
      const payload = {
        client_uuid: this.pendingClientUuid,
        items: this.cart.map((c) => ({
          product_id: c.product_id,
          product_unit_id: c.product_unit_id || null,
          qty: c.qty,
          expected_unit_price: c.sell_price,
        })),
        discount_amount: this.isOwner ? this.discountAmount : 0,
        discount_reason: this.isOwner && this.discountAmount > 0 ? (this.discountReason.trim() || 'Diskon Owner') : null,
        payment_method: this.paymentMethod,
        paid_amount: this.paymentMethod === 'QRIS' ? this.totalAmount : this.paidNumeric,
        customer_name: this.customerName.trim() || null,
        qris_reference_no: (this.paymentMethod === 'QRIS' || (this.paymentMethod === 'KASBON' && this.dpMethod === 'QRIS'))
          ? (this.qrisReferenceNo.trim() || null)
          : null,
        dp_method: this.paymentMethod === 'KASBON' ? this.dpMethod : null,
        due_date: this.paymentMethod === 'KASBON' && this.dueDate ? this.dueDate : null,
      };

      try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const res = await fetch(initialConfig.checkoutUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || '',
          },
          body: JSON.stringify(payload),
        });

        const data = await res.json().catch(() => ({}));

        // Deteksi perubahan harga di server (AC-02 / FR-04.5)
        if (res.status === 409 && data.code === 'PRICE_CHANGED') {
          if (Array.isArray(data.products)) {
            this.products = data.products;
            this.saveCatalogCache(data.products);
            this.applyOfflineQueueStockDeduction();
          }
          this.priceChanges = data.changes || [];
          this.priceChangedModalOpen = true;
          return;
        }

        if (!res.ok) {
          this.paymentError = data.message || 'Transaksi gagal diproses.';
          return;
        }

        if (Array.isArray(data.products)) {
          this.products = data.products;
          this.saveCatalogCache(data.products);
          this.applyOfflineQueueStockDeduction();
        }

        this.finishCheckoutSuccess(data.receipt, 'Transaksi selesai.');
      } catch {
        this.paymentError = 'Tidak dapat terhubung ke server.';
        this.$store.toast.show('Tidak dapat terhubung ke server.', 'danger', {
          label: 'Beralih ke mode offline',
          handler: () => this.$store.connection.setManualOffline(true),
        });
      } finally {
        this.submitting = false;
      }
    },

    processOfflineCheckout() {
      const now = new Date();
      const pad = (n) => String(n).padStart(2, '0');
      const stamp = `${now.getFullYear()}${pad(now.getMonth() + 1)}${pad(now.getDate())}${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}`;
      const rand = Math.random().toString(16).slice(2, 6).toUpperCase();
      const cleanDev = String(this.deviceCode || 'DEV01').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
      const invoiceCode = `OFF-${cleanDev}-${stamp}-${rand}`;
      const clientUuid = generateUuid();
      const transactedAtIso = now.toISOString();
      const displayTime = `${pad(now.getDate())}/${pad(now.getMonth() + 1)}/${now.getFullYear()} ${pad(now.getHours())}.${pad(now.getMinutes())}`;

      const paid = this.paidRaw;
      const change = Math.max(0, paid - this.totalAmount);

      const receiptItems = this.cart.map((c) => ({
        product_id: c.product_id,
        product_unit_id: c.product_unit_id || null,
        name: c.name,
        unit_name: c.unit,
        conversion: Number(c.conversion || 1),
        qty: c.qty,
        base_qty: c.qty * Number(c.conversion || 1),
        unit_price: c.sell_price,
        subtotal: c.sell_price * c.qty,
      }));

      const qtyMap = {};
      this.cart.forEach((c) => {
        qtyMap[c.product_id] = (qtyMap[c.product_id] || 0) + (c.qty * Number(c.conversion || 1));
      });
      this.products = this.products.map((p) => ({
        ...p,
        stock: Math.max(0, p.stock - (qtyMap[p.id] || 0)),
      }));

      const queuePayload = {
        client_uuid: clientUuid,
        invoice_code: invoiceCode,
        shift_id: this.shiftId,
        transacted_at: transactedAtIso,
        display_time: displayTime,
        customer_name: this.customerName.trim() || null,
        payment_method: 'TUNAI',
        payment_status: 'LUNAS',
        subtotal: this.subtotal,
        discount_amount: this.isOwner ? this.discountAmount : 0,
        tax_amount: this.taxAmount,
        total_amount: this.totalAmount,
        paid_amount: paid,
        change_amount: change,
        items: receiptItems,
      };

      try {
        this.$store.offlineQueue.enqueue(queuePayload);
      } catch {
        this.paymentError = 'Nota belum tersimpan karena penyimpanan lokal penuh. Jangan serahkan barang.';
        return;
      }

      const localReceipt = {
        invoice_code: invoiceCode,
        transacted_at: displayTime,
        cashier_name: this.cashierName,
        customer_name: queuePayload.customer_name,
        payment_method: 'TUNAI',
        payment_status: 'LUNAS',
        mode_label: 'OFFLINE',
        subtotal: this.subtotal,
        discount_amount: this.isOwner ? this.discountAmount : 0,
        tax_amount: this.taxAmount,
        total_amount: this.totalAmount,
        paid_amount: paid,
        change_amount: change,
        items: receiptItems,
      };

      this.finishCheckoutSuccess(localReceipt, 'Transaksi disimpan di antrean offline.');
    },

    finishCheckoutSuccess(receiptData, toastMsg) {
      this.payModalOpen = false;
      this.sheetOpen = false;
      this.receipt = receiptData;
      this.receiptModalOpen = true;
      this.cart = [];
      this.customerName = '';
      this.discountAmount = 0;
      this.discountReason = '';
      this.discountDisplay = '0';
      this.discountError = '';
      this.qrisReferenceNo = '';
      this.dueDate = '';
      this.pendingClientUuid = null;
      this.persistCart();
      this.$store.toast.show(toastMsg, 'success');
    },

    printReceipt() {
      window.print();
    },

    startNewTransaction() {
      this.receiptModalOpen = false;
      this.receipt = null;
      this.$nextTick(() => this.$refs.searchInput?.focus());
    },
  }));
}
