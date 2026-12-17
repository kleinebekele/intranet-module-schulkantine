<x-app-layout>
    @php
        $money = fn ($v) => number_format((float) $v, 2, ',', '.').' €';
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <x-module-icon name="restaurant" class="text-2xl text-indigo-600" />
                <h1 class="text-xl font-semibold text-gray-800">Essen bestellen</h1>
            </div>
            @if ($season)
                <div class="flex flex-wrap items-stretch gap-3">
                {{-- Wer „Als Person handeln" darf, ändert auch die eigenen Bestellungen ohne Frist (Balken + Audit wie dort). --}}
                @if (! \Intranet\Modules\Schulkantine\Http\Middleware\AlsPerson::person() && \Intranet\Modules\Schulkantine\Http\Middleware\AlsPerson::darf(auth()->user()))
                    <form method="POST" action="{{ route('module.schulkantine.eaters.als', auth()->user()) }}" class="flex">
                        @csrf
                        <button type="submit" title="Auch nach Ablauf der Frist bestellen und abbestellen – gilt, bis du es beendest"
                                class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-1.5 text-sm font-semibold text-gray-700 hover:border-red-200 hover:bg-red-50 hover:text-red-700">
                            <x-module-icon name="edit" class="text-base" /> Ohne Frist ändern
                        </button>
                    </form>
                @endif
                {{-- Allergien pflegt die Verwaltung: Kachel mit dem Hinweis aus den Saison-Einstellungen. --}}
                @if (! $season->daten_selbst && trim((string) $season->allergie_hinweis) !== '')
                    <div x-data="{ offen: false }">
                        <button type="button" @click="offen = true"
                                class="flex h-full items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-1.5 text-left hover:bg-amber-100">
                            <span class="text-xl">⚠️</span>
                            <span class="text-sm font-semibold text-amber-800">Fragen zu Allergenen?</span>
                        </button>
                        <div x-show="offen" x-cloak @keydown.escape.window="offen = false"
                             class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="offen = false">
                            <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl">
                                <h2 class="text-lg font-semibold text-gray-800">Fragen zu Allergenen?</h2>
                                <p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $season->allergie_hinweis }}</p>
                                <div class="mt-5 text-right">
                                    <button type="button" @click="offen = false"
                                            class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Schließen</button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
                {{-- Ganze Kachel führt zur Abrechnung und öffnet dort die Einzelposten dieses Monats. --}}
                <a href="{{ route('module.schulkantine.abrechnung.index', ['monat' => $monthStart->format('Y-m')]) }}"
                   title="Abrechnung {{ $monthStart->isoFormat('MMMM YYYY') }} mit allen Einzelposten öffnen"
                   class="block rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-1.5 text-right transition hover:border-indigo-300 hover:bg-indigo-100">
                    <div class="text-[11px] uppercase tracking-wide text-indigo-400">Kosten im {{ $monthStart->isoFormat('MMMM YYYY') }}</div>
                    <div class="text-lg font-bold text-indigo-700" id="month-total">{{ $money($monthTotal) }}</div>
                </a>
                </div>
            @endif
        </div>
    </x-slot>

    @include('schulkantine::orders._woche', [
        'routen' => [
            'woche' => 'module.schulkantine.orders.index',
            'bestellen' => 'module.schulkantine.orders.store',
            'abo' => 'module.schulkantine.orders.subscription',
        ],
        'ichId' => auth()->id(),
    ])
</x-app-layout>
