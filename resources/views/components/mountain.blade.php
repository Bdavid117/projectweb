@props(['view'])

{{-- La montaña del recorrido. La cima y el campamento base siempre se ven; el tramo de en medio queda bajo niebla y se despeja de abajo
     hacia arriba según el avance real. El servidor dibuja el estado FINAL (sin JavaScript, con «reducir movimiento» y al imprimir es
     lo que se ve); `Alpine.data('mountain')` lo recorre animado, periodo por periodo, y termina en el mismo punto. La geometría sale de
     App\Support\Mountain. Lo que mueve JavaScript (figura, niebla, tramo recorrido) va en nodos aparte de lo que anima CSS (piernas,
     bandera, deriva): una animación CSS con `transform` reemplaza al atributo `transform` del nodo. Los colores son tokens, nunca hex. --}}
@php
    $id = 'mtn'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $known = $view['percent'] !== null;
    $config = [
        'base' => \App\Support\Mountain::BASE_Y,
        'top' => \App\Support\Mountain::SUMMIT_Y,
        'lead' => \App\Support\Mountain::FOG_LEAD,
        'summit' => $view['summit'],
        'summitNote' => $view['summit'] ? $view['note'] : '',
        'sky' => \App\Support\Mountain::SKY_BANDS,
        'sun' => \App\Support\Mountain::SUN,
        'stops' => array_map(fn (array $stop) => ['p' => $stop['p'], 'label' => $stop['label'], 'change' => $stop['change'], 'pace' => $stop['pace'], 'note' => $stop['note']], $view['stops']),
    ];
@endphp
<figure {{ $attributes->merge(['class' => 'mtn flex min-w-0 flex-col gap-3']) }} x-data="mountain(@js($config))" data-intro data-sky="{{ $view['sky'] }}">
    <p class="sr-only">{{ $view['summary'] }}</p>

    <div class="overflow-hidden rounded-[var(--radius-xl)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)]" aria-hidden="true">
        <svg viewBox="{{ \App\Support\Mountain::viewBox() }}" class="block h-auto w-full" focusable="false">
            <defs>
                <clipPath id="{{ $id }}-niebla">
                    <path d="{{ \App\Support\Mountain::fogCeilingPath() }}" />
                </clipPath>
                {{-- Luz cálida junto a las nubes (el horizonte) y resplandor del sol --}}
                <linearGradient id="{{ $id }}-calido" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                    <stop offset="0.14" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                    <stop offset="0.34" class="[stop-color:var(--trz-hito)]" stop-opacity="0.75" />
                    <stop offset="0.6" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                    <stop offset="1" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                </linearGradient>
                <radialGradient id="{{ $id }}-sol">
                    <stop offset="0" class="[stop-color:var(--trz-hito)]" stop-opacity="0.55" />
                    <stop offset="1" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                </radialGradient>
                @if($view['summit'])
                    <radialGradient id="{{ $id }}-aureola">
                        <stop offset="0" class="[stop-color:var(--trz-hito)]" stop-opacity="0.5" />
                        <stop offset="1" class="[stop-color:var(--trz-hito)]" stop-opacity="0" />
                    </radialGradient>
                @endif
            </defs>

            {{-- El cielo cambia con el avance (franjas alba, mañana, día y oro: `data-sky` en la figura, ver App\Support\Mountain::sky) y el sol sube
                 con la figura (`data-mtn-sun`: lo coloca el servidor y lo mueve el script). A propósito no hay noche ni ocaso: se llega a la cima a
                 plena luz. Va detrás de la montaña y de la niebla, así que al principio el sol asoma entre las nubes. --}}
            <rect x="0" y="{{ -\App\Support\Mountain::SKY }}" width="{{ \App\Support\Mountain::WIDTH }}" height="{{ \App\Support\Mountain::HEIGHT + \App\Support\Mountain::SKY }}" class="[fill:var(--trz-hilo-fondo)]" fill-opacity="0.45" />
            <rect x="0" y="{{ -\App\Support\Mountain::SKY }}" width="{{ \App\Support\Mountain::WIDTH }}" height="{{ \App\Support\Mountain::HEIGHT + \App\Support\Mountain::SKY }}" fill="url(#{{ $id }}-calido)" class="mtn-sky-warm" />
            <g data-mtn-sun class="mtn-live" transform="translate({{ $view['sun']['x'] }} {{ $view['sun']['y'] }})">
                <circle r="48" fill="url(#{{ $id }}-sol)" />
                <circle r="14" class="[fill:var(--trz-hito)]" />
            </g>

            {{-- Cordillera lejana --}}
            <path d="M0 352 V262 L38 236 L78 268 L120 224 L170 262 L214 300 L262 352 Z" class="[fill:var(--trz-linea)]" fill-opacity="0.55" />
            <path d="M292 352 L352 304 L408 244 L452 280 L502 230 L560 272 V352 Z" class="[fill:var(--trz-linea)]" fill-opacity="0.55" />

            {{-- La montaña: cara iluminada, cara en sombra y aristas --}}
            <path d="{{ \App\Support\Mountain::ridgePath() }}" class="[fill:var(--trz-hilo-fondo)]" />
            <path d="M312 62 L304 104 L330 150 L312 206 L352 262 L338 320 L346 352 H560 V290 L520 262 L470 222 L428 186 L392 150 L366 118 L344 96 L326 76 Z" class="[fill:var(--trz-hilo)]" fill-opacity="0.2" />
            <path d="M296 84 L266 138 L282 176 L246 236 M214 190 L196 240 L160 280" class="[stroke:var(--trz-borde-control)]" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" stroke-opacity="0.45" />

            {{-- Pie de monte --}}
            <path d="M0 400 V356 C60 348 124 351 190 353 C262 355 322 347 402 351 C470 355 522 349 560 351 V400 Z" class="[fill:var(--trz-linea)]" />

            {{-- Campamento base --}}
            <path d="M136 353 L150 331 L164 353 Z" class="[fill:var(--trz-superficie)] [stroke:var(--trz-tinta)]" stroke-width="2.2" stroke-linejoin="round" />
            <path d="M150 331 V353" class="[stroke:var(--trz-tinta)]" stroke-width="1.6" fill="none" />

            {{-- Aureola de la cima: solo cuando se llegó (la figura de frente la enciende con data-pose="cheer"). Va detrás de la bandera y de la figura. --}}
            @if($view['summit'])
                <circle class="mtn-halo" cx="{{ $view['point']['x'] }}" cy="{{ $view['point']['y'] - 34 }}" r="62" fill="url(#{{ $id }}-aureola)" />
            @endif

            {{-- Bandera de la cima: la meta del plan, siempre visible. Va clavada en la ladera, junto al final del sendero, para no tapar a quien llega. --}}
            <path d="M326 76 V42" class="[stroke:var(--trz-tinta)]" stroke-width="2.4" stroke-linecap="round" fill="none" />
            <path d="M326 42 L352 50 L326 58 Z" class="mtn-flag [fill:var(--trz-hito)] [stroke:var(--trz-tinta)]" stroke-width="1.6" stroke-linejoin="round" />

            {{-- Sendero: punteado por delante, azul donde ya se caminó. pathLength=100 hace que la fracción recorrida sea un porcentaje. --}}
            <path d="{{ $view['trail'] }}" data-mtn-trail pathLength="100" fill="none" class="[stroke:var(--trz-borde-control)]" stroke-width="2.6" stroke-dasharray="0.4 2.4" stroke-linecap="round" stroke-linejoin="round" />
            @if($known)
                <path d="{{ $view['trail'] }}" data-mtn-traveled pathLength="100" fill="none" class="mtn-live [stroke:var(--trz-hilo)]" stroke-width="4.2" stroke-linecap="butt" stroke-linejoin="round" stroke-dasharray="{{ round($view['fraction'] * 100, 2) }} 100" />

                {{-- Una parada por periodo con avance; un periodo sin avance no suma otra: se queda donde estaba --}}
                @foreach($view['stops'] as $i => $stop)
                    @if($stop['change'] !== 0 && $stop['p'] > 0)
                        <circle data-mtn-stop="{{ $i }}" class="mtn-live [fill:var(--trz-superficie)] [stroke:var(--trz-hilo)]" cx="{{ $stop['x'] }}" cy="{{ $stop['y'] }}" r="4.4" stroke-width="2.4" />
                    @endif
                @endforeach
            @endif

            {{-- Niebla: tapa lo que aún no se ha recorrido, salvo la cima. Su borde de abajo sube con el avance. --}}
            <g clip-path="url(#{{ $id }}-niebla)">
                <g data-mtn-fog class="mtn-live" transform="translate(0 {{ $view['fogY'] }})">
                    <g class="mtn-drift mtn-drift-b">
                        <path d="{{ \App\Support\Mountain::fogPath(1) }}" transform="translate(0 9)" class="[fill:var(--trz-hilo-fondo)]" fill-opacity="0.92" />
                    </g>
                    <g class="mtn-drift">
                        <path d="{{ \App\Support\Mountain::fogPath(0) }}" class="[fill:var(--trz-papel)] [stroke:var(--trz-linea)]" stroke-width="1.5" stroke-linejoin="round" />
                    </g>
                </g>
            </g>

            {{-- Campamentos: la práctica y el trabajo de grado, instalados a la altura que llevaba el estudiante cuando los empezó (la posición sale
                 de App\Support\Mountain::placeCamps). Van encima de la niebla (si no, esta les tapa el banderín al quedar a la altura de la figura) y el script los destapa cuando la figura llega a su altura; sin script, con «reducir movimiento» o impresa se ven todos. Un banderín con la
                 forma de su corriente (rombo ámbar = experiencias, círculo azul = académico); el que sigue en curso lleva un resplandor, el concluido no.
                 No hay texto dentro del dibujo (no se lee a 360 px): lo dice la leyenda de abajo. --}}
            @foreach($view['camps'] as $camp)
                @php
                    $practice = $camp['key'] === 'practica';
                    $current = $camp['state'] === 'current';
                    $glow = $practice ? '[fill:var(--trz-hito)]' : '[fill:var(--trz-hilo)]';
                    $tent = $current ? '[fill:var(--trz-superficie)] [stroke:var(--trz-tinta)]' : '[fill:var(--trz-hilo-fondo)] [stroke:var(--trz-tinta)]';
                @endphp
                <g data-mtn-camp="{{ $camp['key'] }}" data-state="{{ $camp['state'] }}" data-y="{{ $camp['y'] }}" class="mtn-live" transform="translate({{ $camp['x'] }} {{ $camp['y'] }})">
                    @if($current)
                        <circle class="mtn-camp-glow {{ $glow }}" cx="4" cy="-20" r="17" fill-opacity="0.34" />
                    @endif
                    <path d="M0 -16 V-31" class="[stroke:var(--trz-tinta)]" stroke-width="1.8" stroke-linecap="round" fill="none" />
                    @if($practice)
                        <path d="M0 -25.5 L5 -30 L10 -25.5 L5 -21 Z" class="[fill:var(--trz-hito)] [stroke:var(--trz-tinta)]" stroke-width="1.4" stroke-linejoin="round" />
                    @else
                        <circle cx="5" cy="-25.5" r="4.6" class="[fill:var(--trz-hilo)] [stroke:var(--trz-tinta)]" stroke-width="1.4" />
                    @endif
                    <path d="M-11 0 L0 -16 L11 0 Z" class="{{ $tent }}" stroke-width="2" stroke-linejoin="round" />
                    <path d="M-3.4 0 L0 -7.5 L3.4 0 Z" class="[fill:var(--trz-tinta)]" />
                </g>
            @endforeach

            {{-- Logros: un banderín por logro, a la altura en que se ganó (App\Support\Achievements, colocados por Mountain::placeFlags). La marca de
                 su corriente remata el asta: círculo azul = académico, rombo ámbar = experiencias. Como los campamentos, van encima de la niebla y
                 el script los destapa al llegar a su altura. El texto está en la lista de abajo y en el resumen para quien no ve el dibujo. --}}
            @foreach($view['flags'] as $flag)
                <g data-mtn-flag="{{ $flag['key'] }}" data-y="{{ $flag['y'] }}" class="mtn-live" transform="translate({{ $flag['x'] }} {{ $flag['y'] }})">
                    <path d="M0 0 V-15" class="[stroke:var(--trz-tinta)]" stroke-width="1.7" stroke-linecap="round" fill="none" />
                    <circle cx="0" cy="0" r="2.2" class="[fill:var(--trz-tinta)]" />
                    @if($flag['stream'] === 'experiencia')
                        <path d="M0 -26 L5.8 -20.5 L0 -15 L-5.8 -20.5 Z" class="[fill:var(--trz-hito)] [stroke:var(--trz-tinta)]" stroke-width="1.4" stroke-linejoin="round" />
                    @else
                        <circle cx="0" cy="-20.5" r="5.2" class="[fill:var(--trz-hilo)] [stroke:var(--trz-tinta)]" stroke-width="1.4" />
                    @endif
                </g>
            @endforeach

            {{-- Destello al llegar de un gran salto: el script lo coloca en la parada y reinicia su animación. --}}
            @if($known)
                <g data-mtn-burst transform="translate({{ $view['point']['x'] }} {{ $view['point']['y'] }})">
                    <circle class="mtn-burst [stroke:var(--trz-hito)]" cx="0" cy="-6" r="14" fill="none" stroke-width="3" />
                    <circle class="mtn-burst mtn-burst-b [stroke:var(--trz-hilo)]" cx="0" cy="-6" r="14" fill="none" stroke-width="2" />
                </g>
            @endif

            {{-- Quien sube: va encima de la niebla para verse siempre. Mira hacia donde camina. El script le pone data-pace (a pulso, paso
                 firme, buen ritmo, gran salto, descanso, retroceso) y el CSS cambia su postura y su cadencia según ese ritmo. En la cima
                 (avance 100 %) el servidor lo pinta de frente, alegre, con el gorro de graduación y el diploma en alto (data-pose="cheer"):
                 es el estado final; el script lo celebra al llegar y lo deja exactamente así. --}}
            @if($known)
                <g data-mtn-climber class="mtn-live" @if($view['summit']) data-pose="cheer" @endif transform="translate({{ $view['point']['x'] }} {{ $view['point']['y'] }})">
                    <g data-mtn-flip transform="scale(1 1)">
                        <g class="mtn-figure" transform="scale(1.5)">
                            <g class="mtn-speed [stroke:var(--trz-borde-control)]" fill="none" stroke-width="1.6" stroke-linecap="round">
                                <path d="M-13 -9 H-27" />
                                <path d="M-13 -17 H-31" />
                                <path d="M-13 -25 H-25" />
                            </g>
                            <g class="mtn-lean">
                                <path class="mtn-leg mtn-leg-b [stroke:var(--trz-texto-2)]" d="M0 -13 V0" fill="none" stroke-width="3.2" stroke-linecap="round" />
                                <path class="mtn-leg mtn-leg-a [stroke:var(--trz-tinta)]" d="M0 -13 V0" fill="none" stroke-width="3.2" stroke-linecap="round" />
                                <rect x="-8" y="-27" width="7.5" height="13" rx="2.6" class="[fill:var(--trz-hilo)]" />
                                <path d="M0.5 -13 L1.8 -25" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="4.2" stroke-linecap="round" />
                                <circle cx="2.4" cy="-30.5" r="4.7" class="[fill:var(--trz-tinta)]" />
                                <circle class="mtn-puff [fill:var(--trz-borde-control)]" cx="8.5" cy="-31" r="1.9" />
                                <circle class="mtn-puff mtn-puff-b [fill:var(--trz-borde-control)]" cx="8.5" cy="-31" r="1.5" />
                                <path d="M2.4 -22 L7.4 -17.4" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="2.6" stroke-linecap="round" />
                                <path d="M7.4 -17.4 L11.6 0" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="1.7" stroke-linecap="round" />
                            </g>
                            @if($view['summit'])
                                {{-- De frente y de fiesta: los brazos arriba, el diploma en una mano y el gorro en la otra. En 360 px la cara no se lee,
                                     así que la alegría está en la silueta; los ojos y la sonrisa son para pantallas grandes. --}}
                                <g class="mtn-cheerfig">
                                    <path d="M-1 -13 L-5.5 0" fill="none" class="[stroke:var(--trz-texto-2)]" stroke-width="3.2" stroke-linecap="round" />
                                    <path d="M1 -13 L5.5 0" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="3.2" stroke-linecap="round" />
                                    <rect x="-5.5" y="-28" width="11" height="13" rx="3" class="[fill:var(--trz-hilo)]" />
                                    <path d="M0 -13 V-25" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="4.2" stroke-linecap="round" />
                                    <path d="M0 -23.5 L-8 -34" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="2.6" stroke-linecap="round" />
                                    <path d="M0 -23.5 L8 -34" fill="none" class="[stroke:var(--trz-tinta)]" stroke-width="2.6" stroke-linecap="round" />
                                    <circle cx="-8" cy="-34" r="2" class="[fill:var(--trz-tinta)]" />
                                    <circle cx="8" cy="-34" r="2" class="[fill:var(--trz-tinta)]" />
                                    <circle cx="0" cy="-30.5" r="4.7" class="[fill:var(--trz-tinta)]" />
                                    <circle cx="-1.7" cy="-31.5" r="0.75" class="[fill:var(--trz-superficie)]" />
                                    <circle cx="1.7" cy="-31.5" r="0.75" class="[fill:var(--trz-superficie)]" />
                                    <path d="M-2.4 -29.3 Q0 -26.5 2.4 -29.3" fill="none" class="[stroke:var(--trz-superficie)]" stroke-width="1.2" stroke-linecap="round" />
                                    {{-- Diploma enrollado, con su cinta --}}
                                    <g transform="translate(-9.5 -37.5) rotate(-32)">
                                        <rect x="-5.5" y="-2.3" width="11" height="4.6" class="[fill:var(--trz-superficie)] [stroke:var(--trz-tinta)]" stroke-width="1.1" />
                                        <circle cx="-5.5" cy="0" r="2.5" class="[fill:var(--trz-superficie)] [stroke:var(--trz-tinta)]" stroke-width="1.1" />
                                        <circle cx="5.5" cy="0" r="2.5" class="[fill:var(--trz-superficie)] [stroke:var(--trz-tinta)]" stroke-width="1.1" />
                                        <rect x="-1.2" y="-2.9" width="2.4" height="5.8" rx="0.8" class="[fill:var(--trz-brote)]" />
                                    </g>
                                    {{-- Birrete: tablero, base y borla. Su nodo se anima solo con CSS (se lanza al aire), por eso no lleva atributo transform. --}}
                                    <g class="mtn-cap">
                                        <path d="M3.8 -37.3 V-34.2 Q8 -32.1 12.2 -34.2 V-37.3 Z" class="[fill:var(--trz-tinta)]" />
                                        <path d="M-1 -38 L8 -41.8 L17 -38 L8 -34.3 Z" class="[fill:var(--trz-tinta)] [stroke:var(--trz-superficie)]" stroke-width="0.9" stroke-linejoin="round" />
                                        <path d="M8 -38 L15 -36.7 V-32.6" fill="none" class="[stroke:var(--trz-hito)]" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" />
                                        <circle cx="15" cy="-32" r="1.3" class="[fill:var(--trz-hito)]" />
                                    </g>
                                </g>
                            @endif
                        </g>
                    </g>
                </g>

                {{-- Confeti de la cima, con las tres corrientes: círculo azul, rombo ámbar y cuadrado violeta (sin rojo: es la alerta). Va fuera del
                     escalador y solo se ve mientras el script celebra; con «reducir movimiento» y al imprimir no aparece. --}}
                @if($view['summit'])
                    <g class="mtn-confetti" transform="translate({{ $view['point']['x'] }} {{ $view['point']['y'] - 52 }})">
                        @foreach(['c', 'd', 's', 'c', 'd', 's', 'c', 'd', 's', 'c', 'd', 's', 'c', 'd'] as $shape)
                            @if($shape === 'c')
                                <circle class="mtn-cf [fill:var(--trz-hilo)]" r="2.6" />
                            @elseif($shape === 'd')
                                <path class="mtn-cf [fill:var(--trz-hito)]" d="M0 -3.8 L3.4 0 L0 3.8 L-3.4 0 Z" />
                            @else
                                <rect class="mtn-cf [fill:var(--trz-brote)]" x="-2.3" y="-2.3" width="4.6" height="4.6" rx="0.6" />
                            @endif
                        @endforeach
                    </g>
                @endif
            @endif
        </svg>
    </div>

    <figcaption class="flex items-end justify-between gap-4" aria-hidden="true">
        @if($known)
            <p class="flex flex-wrap items-baseline gap-x-2.5 gap-y-1">
                <span class="font-display text-[34px] font-semibold leading-none text-[var(--trz-tinta)] sm:text-[44px]"><span data-mtn-pct>{{ $view['percent'] }}</span> %</span>
                <span class="text-sm text-[var(--trz-texto-2)]">del plan · <span data-mtn-term>{{ $view['term'] }}</span></span>
            </p>
            <p class="min-h-10 text-balance text-right text-sm text-[var(--trz-texto-2)] sm:min-h-5" data-mtn-note>{{ $view['note'] }}</p>
        @else
            <p class="text-[17px] font-semibold text-[var(--trz-tinta)]">Sin registros académicos todavía</p>
            <p class="text-right text-sm text-[var(--trz-texto-2)]">La cima ya está a la vista.</p>
        @endif
    </figcaption>

    @if($view['flags'])
        {{-- Logros del camino: lo mismo que dicen los banderines, con palabras (el resumen para lectores de pantalla ya los nombra). --}}
        <div class="flex flex-col gap-1.5" aria-hidden="true">
            <p class="text-sm font-semibold text-[var(--trz-tinta)]">Logros en el camino</p>
            <ul class="flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-[var(--trz-texto-2)]">
                @foreach($view['flags'] as $flag)
                    <li class="inline-flex items-center gap-2"><x-stream-mark :kind="$flag['stream']" />{{ $flag['label'] }}@if($flag['period']) · {{ $flag['period'] }}@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($view['camps'])
        {{-- Leyenda de los campamentos (el dibujo no lleva texto). La marca repite la forma del banderín. --}}
        <ul class="flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-[var(--trz-texto-2)]" aria-hidden="true">
            @foreach($view['camps'] as $camp)
                <li class="inline-flex items-center gap-2"><x-stream-mark :kind="$camp['key'] === 'practica' ? 'experiencia' : 'academico'" />{{ $camp['label'] }} · {{ $camp['status'] }}</li>
            @endforeach
        </ul>
    @endif
</figure>
