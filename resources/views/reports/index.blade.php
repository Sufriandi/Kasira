@extends('layouts.admin')

@section('title', 'Laporan')
@section('page_title', 'Laporan')

@section('content')
  @php
    $delta = function (float $curr, float $prev): array {
        $diff = $curr - $prev;
        $pct = $prev > 0 ? round(($diff / $prev) * 100) : ($curr > 0 ? 100 : 0);
        return [
            'amount' => rupiah(abs($diff)),
            'percent' => abs($pct) . '%',
            'positive' => $diff >= 0,
        ];
    };
    $dNet = $delta($currentSummary['net_revenue'], $prevSummary['net_revenue']);
    $dGross = $delta($currentSummary['gross_revenue'], $prevSummary['gross_revenue']);
    $dCogs = $delta($currentSummary['cogs'], $prevSummary['cogs']);
    $dProfit = $delta($currentSummary['gross_profit'], $prevSummary['gross_profit']);
  @endphp

  <div
    class="space-y-5"
    x-data="{
      showChart: true,
      metric: 'revenue',
      chart: null,
      labels: @js($chartLabels),
      series: {
        revenue: @js($chartRevenue),
        count: @js($chartCount),
        profit: @js($chartProfit),
      },
      totals: {
        revenue: @js((int) round($currentSummary['net_revenue'])),
        prevRevenue: @js((int) round($prevSummary['net_revenue'])),
        count: @js((int) $currentSummary['tx_count']),
        prevCount: @js((int) $prevSummary['tx_count']),
        profit: @js((int) round($currentSummary['gross_profit'])),
        prevProfit: @js((int) round($prevSummary['gross_profit'])),
      },
      init() {
        this.$nextTick(() => this.renderChart());
      },
      switchMetric(m) {
        this.metric = m;
        this.$nextTick(() => this.renderChart());
      },
      get activeTotal() {
        return this.metric === 'count' ? this.totals.count : (this.metric === 'profit' ? this.totals.profit : this.totals.revenue);
      },
      get activePrev() {
        return this.metric === 'count' ? this.totals.prevCount : (this.metric === 'profit' ? this.totals.prevProfit : this.totals.prevRevenue);
      },
      get activeGrowth() {
        return this.activeTotal - this.activePrev;
      },
      get activeGrowthPct() {
        if (this.activePrev <= 0) return this.activeTotal > 0 ? '+100%' : '0%';
        const p = Math.round((this.activeGrowth / this.activePrev) * 100);
        return (p >= 0 ? '+' : '') + p + '%';
      },
      renderChart() {
        if (!this.showChart) return;
        const canvas = this.$refs.canvas;
        if (!canvas || !window.createManggisAreaChart) return;
        if (this.chart) this.chart.destroy();
        const isCount = this.metric === 'count';
        const label = isCount ? 'Nota' : (this.metric === 'profit' ? 'Laba Kotor' : 'Penjualan Bersih');
        this.chart = window.createManggisAreaChart(canvas, {
          labels: this.labels,
          values: this.series[this.metric] || [],
          label,
          isCurrency: !isCount,
        });
      }
    }"
  >
    {{-- Baris filter periode kiri + saklar Tampilkan Grafik kanan (design.md §8.G) --}}
    <div class="bg-surface border border-line rounded-lg p-4 flex flex-wrap items-end justify-between gap-4">
      <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-end gap-3">
        <div>
          <label for="r-from" class="block text-[12px] font-medium text-ink-2 mb-1">Dari tanggal</label>
          <input id="r-from" name="date_from" type="date" value="{{ $dateFrom }}" class="manggis-input">
        </div>
        <div>
          <label for="r-to" class="block text-[12px] font-medium text-ink-2 mb-1">Sampai tanggal</label>
          <input id="r-to" name="date_to" type="date" value="{{ $dateTo }}" class="manggis-input">
        </div>
        <x-button type="submit" variant="primary">Terapkan</x-button>

        <div class="flex flex-wrap gap-1.5">
          <a href="{{ route('reports.index', ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]) }}" class="min-h-[40px] px-3.5 inline-flex items-center rounded-full bg-surface-sunken text-[13px] font-medium text-ink hover:bg-primary-soft hover:text-primary">Harian</a>
          <a href="{{ route('reports.index', ['date_from' => now()->subDays(6)->toDateString(), 'date_to' => now()->toDateString()]) }}" class="min-h-[40px] px-3.5 inline-flex items-center rounded-full bg-surface-sunken text-[13px] font-medium text-ink hover:bg-primary-soft hover:text-primary">Mingguan</a>
          <a href="{{ route('reports.index', ['date_from' => now()->startOfMonth()->toDateString(), 'date_to' => now()->toDateString()]) }}" class="min-h-[40px] px-3.5 inline-flex items-center rounded-full bg-surface-sunken text-[13px] font-medium text-ink hover:bg-primary-soft hover:text-primary">Bulanan</a>
        </div>
      </form>

      <label class="inline-flex items-center gap-2.5 min-h-[44px] px-3 rounded-full bg-surface-sunken text-[13.5px] font-medium text-ink select-none">
        <input
          type="checkbox"
          x-model="showChart"
          x-on:change="if (showChart) $nextTick(() => renderChart())"
          class="size-4 rounded border-line-strong text-primary focus:ring-primary"
        >
        <span>Tampilkan Grafik</span>
      </label>
    </div>

    {{-- Empat kartu metrik (design.md §7.13 & §8.G) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
      <x-metric-card
        title="Penjualan Bersih"
        :value="rupiah($currentSummary['net_revenue'])"
        :unit="$currentSummary['tx_count'] . ' nota'"
        icon="wallet"
        :deltaAmount="$dNet['amount']"
        :deltaPercent="$dNet['percent']"
        :positive="$dNet['positive']"
      />
      <x-metric-card
        title="Penjualan Kotor"
        :value="rupiah($currentSummary['gross_revenue'])"
        :unit="'Diskon ' . rupiah($currentSummary['total_discount'])"
        icon="receipt-text"
        :deltaAmount="$dGross['amount']"
        :deltaPercent="$dGross['percent']"
        :positive="$dGross['positive']"
      />
      <x-metric-card
        title="Harga Pokok (HPP)"
        :value="rupiah($currentSummary['cogs'])"
        icon="boxes"
        :deltaAmount="$dCogs['amount']"
        :deltaPercent="$dCogs['percent']"
        :positive="!$dCogs['positive']"
      />
      <x-metric-card
        title="Laba Kotor"
        :value="rupiah($currentSummary['gross_profit'])"
        icon="trending-up"
        :deltaAmount="$dProfit['amount']"
        :deltaPercent="$dProfit['percent']"
        :positive="$dProfit['positive']"
      />
    </div>

    {{-- Grafik Area Halus (2/3) + Produk Terlaris (1/3) --}}
    <div x-show="showChart" class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <section class="lg:col-span-2 bg-surface border border-line rounded-lg p-5 flex flex-col justify-between gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-[18px] font-semibold text-ink">Tren Penjualan</h2>
            <p class="text-[12.5px] text-ink-3">Kurva monotone dengan perbandingan periode sebelumnya</p>
          </div>
          <div class="inline-flex bg-surface-sunken rounded-full p-1">
            <button type="button" x-on:click="switchMetric('revenue')" class="min-h-[36px] px-3.5 rounded-full text-[13px] font-medium transition-colors" :class="metric === 'revenue' ? 'bg-surface text-primary border border-primary' : 'text-ink-2'">Omzet</button>
            <button type="button" x-on:click="switchMetric('count')" class="min-h-[36px] px-3.5 rounded-full text-[13px] font-medium transition-colors" :class="metric === 'count' ? 'bg-surface text-primary border border-primary' : 'text-ink-2'">Jumlah Nota</button>
            <button type="button" x-on:click="switchMetric('profit')" class="min-h-[36px] px-3.5 rounded-full text-[13px] font-medium transition-colors" :class="metric === 'profit' ? 'bg-surface text-primary border border-primary' : 'text-ink-2'">Laba Kotor</button>
          </div>
        </div>

        <div class="h-[260px] w-full">
          <canvas x-ref="canvas" aria-label="Grafik area tren penjualan"></canvas>
        </div>

        {{-- Tiga kotak ringkas di bawah grafik: Nilai, Pertumbuhan, Persentase (design.md §7.14) --}}
        <div class="grid grid-cols-1 xs:grid-cols-3 gap-3 pt-2 border-t border-line">
          <div class="p-3 rounded-md bg-canvas">
            <div class="text-[12px] text-ink-3">Nilai Periode Ini</div>
            <div class="mt-0.5 text-[16px] font-semibold text-ink money" x-text="metric === 'count' ? window.formatDots(activeTotal) + ' nota' : window.formatRupiah(activeTotal)"></div>
          </div>
          <div class="p-3 rounded-md bg-canvas">
            <div class="text-[12px] text-ink-3">Pertumbuhan</div>
            <div class="mt-0.5 text-[16px] font-semibold money" :class="activeGrowth >= 0 ? 'text-success' : 'text-danger'" x-text="(activeGrowth >= 0 ? '+' : '') + (metric === 'count' ? activeGrowth + ' nota' : window.formatRupiah(activeGrowth))"></div>
          </div>
          <div class="p-3 rounded-md bg-canvas">
            <div class="text-[12px] text-ink-3">Persentase</div>
            <div class="mt-0.5 text-[16px] font-semibold money" :class="activeGrowth >= 0 ? 'text-success' : 'text-danger'" x-text="activeGrowthPct"></div>
          </div>
        </div>
      </section>

      {{-- Produk Terlaris 1/3 (design.md §8.G) --}}
      <section class="bg-surface border border-line rounded-lg p-5 flex flex-col">
        <h2 class="text-[18px] font-semibold text-ink pb-3 border-b border-line">Produk Terlaris</h2>
        <div class="divide-y divide-line flex-1">
          @forelse($topProducts as $idx => $tp)
            <div class="py-3 flex items-center gap-3">
              <div class="size-12 rounded-md flex items-center justify-center font-semibold text-[14px] shrink-0 {{ category_chip_classes($idx) }}">
                {{ mb_strtoupper(mb_substr($tp->name, 0, 2)) }}
              </div>
              <div class="min-w-0 flex-1">
                <div class="text-[14px] font-medium text-ink truncate">{{ $tp->name }}</div>
                <div class="text-[12px] text-ink-3 money">{{ rupiah($tp->total_sales) }}</div>
              </div>
              <div class="text-right shrink-0">
                <div class="text-[14px] font-semibold text-primary money">{{ $tp->total_qty }} kali</div>
              </div>
            </div>
          @empty
            <p class="py-8 text-center text-[14px] text-ink-2">Belum ada penjualan pada rentang ini.</p>
          @endforelse
        </div>
      </section>
    </div>

    {{-- Tabel Semua Nota Periode --}}
    <x-data-table
      :columns="[
        ['label' => '#', 'align' => 'left'],
        ['label' => 'Waktu', 'align' => 'left'],
        ['label' => 'Kasir', 'align' => 'left'],
        ['label' => 'Metode', 'align' => 'center'],
        ['label' => 'Status Nota', 'align' => 'center'],
        ['label' => 'Subtotal', 'align' => 'right'],
        ['label' => 'Diskon', 'align' => 'right'],
        ['label' => 'Total', 'align' => 'right'],
      ]"
    >
      @forelse($transactions as $tx)
        @php $isVoid = $tx->status === 'VOID'; @endphp
        <tr class="h-[52px] hover:bg-primary-soft/50 {{ $isVoid ? 'text-ink-3' : 'text-ink' }}">
          <td class="px-4 font-mono text-[13px] font-medium">{{ $tx->invoice_code }}</td>
          <td class="px-3 text-[13px] text-ink-2 whitespace-nowrap money">{{ $tx->transacted_at->format('d/m/Y H.i') }}</td>
          <td class="px-3">{{ $tx->user?->name ?? '-' }}</td>
          <td class="px-3 text-center"><x-chip :status="$tx->payment_method" /></td>
          <td class="px-3 text-center"><x-chip :status="$tx->status" /></td>
          <td class="px-3 text-right money">{{ rupiah($tx->subtotal) }}</td>
          <td class="px-3 text-right money text-success">{{ $tx->discount_amount > 0 ? '-' . rupiah($tx->discount_amount) : 'Rp0' }}</td>
          <td class="px-4 text-right money font-semibold {{ $isVoid ? 'line-through' : '' }}">{{ rupiah($tx->total_amount) }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="8" class="py-8 px-4 text-center text-ink-2">Tidak ada transaksi pada rentang ini.</td>
        </tr>
      @endforelse

      <x-slot:mobile>
        @forelse($transactions as $tx)
          <div class="p-4 flex items-center justify-between gap-2">
            <div>
              <div class="font-mono text-[13px] font-semibold">{{ $tx->invoice_code }}</div>
              <div class="text-[12px] text-ink-3">{{ $tx->transacted_at->format('d/m/Y H.i') }} &middot; {{ $tx->user?->name }}</div>
            </div>
            <div class="text-right">
              <div class="money font-semibold {{ $tx->status === 'VOID' ? 'line-through text-ink-3' : 'text-ink' }}">{{ rupiah($tx->total_amount) }}</div>
              <x-chip :status="$tx->status" />
            </div>
          </div>
        @empty
          <div class="p-8 text-center text-ink-2">Tidak ada transaksi pada rentang ini.</div>
        @endforelse
      </x-slot:mobile>

      @if($transactions->hasPages())
        <x-slot:pagination>{{ $transactions->links() }}</x-slot:pagination>
      @endif
    </x-data-table>
  </div>
@endsection
