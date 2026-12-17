@if ($paginator->hasPages())
  <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between gap-3">
    <div class="flex flex-1 justify-between sm:hidden">
      @if ($paginator->onFirstPage())
        <span class="inline-flex items-center min-h-[40px] px-4 text-[13px] font-medium text-ink-3 bg-surface-sunken rounded-full">Sebelumnya</span>
      @else
        <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex items-center min-h-[40px] px-4 text-[13px] font-medium text-ink bg-surface border border-line rounded-full hover:bg-primary-soft hover:text-primary">Sebelumnya</a>
      @endif

      @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex items-center min-h-[40px] px-4 text-[13px] font-medium text-ink bg-surface border border-line rounded-full hover:bg-primary-soft hover:text-primary">Berikutnya</a>
      @else
        <span class="inline-flex items-center min-h-[40px] px-4 text-[13px] font-medium text-ink-3 bg-surface-sunken rounded-full">Berikutnya</span>
      @endif
    </div>

    <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
      <p class="text-[13px] text-ink-2">
        Menampilkan <span class="font-semibold text-ink money">{{ $paginator->firstItem() }}</span> sampai <span class="font-semibold text-ink money">{{ $paginator->lastItem() }}</span> dari <span class="font-semibold text-ink money">{{ $paginator->total() }}</span> data
      </p>

      <div class="inline-flex items-center gap-1.5">
        @if ($paginator->onFirstPage())
          <span class="inline-flex items-center min-h-[38px] px-3.5 text-[13px] text-ink-3 bg-surface-sunken rounded-full">Sebelumnya</span>
        @else
          <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center min-h-[38px] px-3.5 text-[13px] font-medium text-ink bg-surface border border-line rounded-full hover:bg-primary-soft hover:text-primary">Sebelumnya</a>
        @endif

        @foreach ($elements as $element)
          @if (is_string($element))
            <span class="px-2 text-[13px] text-ink-3">{{ $element }}</span>
          @endif

          @if (is_array($element))
            @foreach ($element as $page => $url)
              @if ($page == $paginator->currentPage())
                <span aria-current="page" class="inline-flex items-center justify-center min-w-[38px] min-h-[38px] px-3 text-[13px] font-semibold text-white bg-primary rounded-full money">{{ $page }}</span>
              @else
                <a href="{{ $url }}" class="inline-flex items-center justify-center min-w-[38px] min-h-[38px] px-3 text-[13px] font-medium text-ink bg-surface border border-line rounded-full hover:bg-primary-soft hover:text-primary money">{{ $page }}</a>
              @endif
            @endforeach
          @endif
        @endforeach

        @if ($paginator->hasMorePages())
          <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center min-h-[38px] px-3.5 text-[13px] font-medium text-ink bg-surface border border-line rounded-full hover:bg-primary-soft hover:text-primary">Berikutnya</a>
        @else
          <span class="inline-flex items-center min-h-[38px] px-3.5 text-[13px] text-ink-3 bg-surface-sunken rounded-full">Berikutnya</span>
        @endif
      </div>
    </div>
  </nav>
@endif
