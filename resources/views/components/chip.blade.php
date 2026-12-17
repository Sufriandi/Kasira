@props(['status' => null, 'variant' => null, 'label' => null, 'categoryIndex' => null])
@php
$statusMap = [
    'LUNAS' => ['text' => 'Lunas', 'class' => 'bg-success-bg text-success'],
    'BELUM_LUNAS' => ['text' => 'Belum Lunas', 'class' => 'bg-danger-bg text-danger'],
    'COMPLETED' => ['text' => 'Selesai', 'class' => 'bg-success-bg text-success'],
    'VOID' => ['text' => 'Void', 'class' => 'bg-danger-bg text-danger'],
    'QRIS_PENDING' => ['text' => 'QRIS Pending', 'class' => 'bg-warning-bg text-warning'],
    'ONLINE' => ['text' => 'Online', 'class' => 'bg-success-bg text-success'],
    'OFFLINE' => ['text' => 'Offline', 'class' => 'bg-warning-bg text-warning'],
    'OFFLINE_SYNC' => ['text' => 'Offline', 'class' => 'bg-info-bg text-info'],
    'FLAGGED' => ['text' => 'Perlu Ditinjau', 'class' => 'bg-warning-bg text-warning'],
    'OPEN' => ['text' => 'Shift Buka', 'class' => 'bg-success-bg text-success'],
    'CLOSED' => ['text' => 'Shift Tutup', 'class' => 'bg-surface-sunken text-ink-2'],
    'IN' => ['text' => 'Masuk', 'class' => 'bg-info-bg text-info'],
    'OPENING' => ['text' => 'Stok Awal', 'class' => 'bg-info-bg text-info'],
    'OUT' => ['text' => 'Keluar', 'class' => 'bg-warning-bg text-warning'],
    'ADJUSTMENT' => ['text' => 'Opname', 'class' => 'bg-surface-sunken text-ink-2'],
    'VOID_IN' => ['text' => 'Void Masuk', 'class' => 'bg-info-bg text-info'],
    'TUNAI' => ['text' => 'Tunai', 'class' => 'bg-surface-sunken text-ink-2'],
    'QRIS' => ['text' => 'QRIS', 'class' => 'bg-info-bg text-info'],
    'KASBON' => ['text' => 'Kasbon', 'class' => 'bg-warning-bg text-warning'],
    'SAFE_STOCK' => ['text' => 'Aman', 'class' => 'bg-success-bg text-success'],
    'LOW_STOCK' => ['text' => 'Menipis', 'class' => 'bg-warning-bg text-warning'],
    'OUT_OF_STOCK' => ['text' => 'Habis', 'class' => 'bg-danger-bg text-danger'],
    'NEGATIVE_STOCK' => ['text' => 'Negatif', 'class' => 'bg-danger-bg text-danger'],
    'owner' => ['text' => 'Owner', 'class' => 'bg-primary-soft text-primary'],
    'cashier' => ['text' => 'Kasir', 'class' => 'bg-surface-sunken text-ink-2'],
    'HELD' => ['text' => 'Ditahan', 'class' => 'bg-info-bg text-info'],
    'OVERDUE' => ['text' => 'Lewat tempo', 'class' => 'bg-danger-bg text-danger'],
];
$variantMap = [
    'success' => 'bg-success-bg text-success',
    'danger' => 'bg-danger-bg text-danger',
    'warning' => 'bg-warning-bg text-warning',
    'info' => 'bg-info-bg text-info',
    'primary' => 'bg-primary-soft text-primary',
    'neutral' => 'bg-surface-sunken text-ink-2',
];

if ($categoryIndex !== null) {
    $chipClass = category_chip_classes($categoryIndex);
    $displayText = $label ?? $slot;
} elseif ($variant !== null) {
    $chipClass = $variantMap[$variant] ?? $variantMap['neutral'];
    $displayText = $label ?? $slot;
} else {
    $entry = $statusMap[$status] ?? ['text' => $label ?? (string) $status, 'class' => 'bg-surface-sunken text-ink-2'];
    $chipClass = $entry['class'];
    $displayText = $label ?? $entry['text'];
}
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center justify-center min-h-[24px] px-3 rounded-sm text-[12px] leading-4 font-medium whitespace-nowrap ' . $chipClass]) }}>
  {{ $displayText }}
</span>
