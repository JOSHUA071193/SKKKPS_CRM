@php
    $ariaLabel = 'Sebaran segmen lead, '.$periodLabel.', total '.$total.' lead: '
        .collect($segments)->map(fn ($s) => "Segmen {$s['code']} {$s['name']} {$s['count']} lead ({$s['shareLabel']})")->implode('; ');
@endphp

<x-filament-widgets::widget class="seg-widget">
    <x-filament::section
        heading="Segmen minat acara"
        :description="'Dasar undangan Open House & KK Fair · '.$periodLabel.' · '.number_format($total, 0, ',', '.').' lead'"
    >
        <div class="seg">
            @if ($total > 0)
                <div class="seg-bar" role="img" aria-label="{{ $ariaLabel }}">
                    @foreach ($segments as $s)
                        @continue($s['count'] === 0)
                        <div
                            class="seg-block seg-{{ strtolower($s['code']) }}"
                            style="flex-grow: {{ $s['count'] }}"
                            aria-hidden="true"
                        >
                            @if ($s['showLabelInBar'])
                                <span class="seg-block-label">{{ $s['shareLabel'] }}</span>
                            @endif
                            <span class="seg-tip">
                                <strong>{{ $s['code'] }} · {{ $s['name'] }}</strong>
                                {{ number_format($s['count'], 0, ',', '.') }} lead · {{ $s['shareLabel'] }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="seg-bar seg-bar--empty" aria-hidden="true"></div>
                <p class="seg-empty">Belum ada lead pada periode dan filter ini.</p>
            @endif

            <ul class="seg-legend">
                @foreach ($segments as $s)
                    <li>
                        <a class="seg-item" href="{{ $s['url'] }}"
                           title="Lihat daftar lead segmen {{ $s['code'] }}">
                        <span class="seg-swatch seg-{{ strtolower($s['code']) }}" aria-hidden="true"></span>
                        <div class="seg-item-body">
                            <div class="seg-item-name">
                                <span class="seg-code">{{ $s['code'] }}</span>
                                {{ $s['name'] }}
                            </div>
                            @if ($s['hint'])
                                <div class="seg-item-hint">{{ $s['hint'] }}</div>
                            @endif
                        </div>
                        <div class="seg-item-figure">
                            <span class="seg-count">{{ number_format($s['count'], 0, ',', '.') }}</span>
                            <span class="seg-unit">lead</span>
                            {{-- Persen tercetak di batang; hanya ditulis di sini bila bloknya terlalu sempit. --}}
                            @if ($total > 0 && ! $s['showLabelInBar'])
                                <span class="seg-unit">· {{ $s['shareLabel'] }}</span>
                            @endif
                            <span class="seg-more" aria-hidden="true">Lihat daftar →</span>
                        </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
