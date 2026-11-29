{{-- RF-24: la apreciación del jefe y la del asesor, independientes y cada una con su fecha. --}}
<dl class="flex flex-col border-t border-[var(--trz-linea)]">
    @foreach($appraisals as $appraisal)
        <div class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-3.5">
            <dt class="flex flex-wrap items-center justify-between gap-2 text-sm text-[var(--trz-texto-2)]">
                <span>{{ $appraisal['label'] }}</span>
                @if($appraisal['text'] !== null && $appraisal['date'])
                    <span>{{ $appraisal['date'] }}</span>
                @endif
            </dt>
            <dd class="text-base leading-relaxed text-[var(--trz-tinta)]">@if($appraisal['text'] === null)<x-status-badge text="Pendiente" tone="warning" />@else{{ $appraisal['text'] }}@endif</dd>
        </div>
    @endforeach
</dl>
