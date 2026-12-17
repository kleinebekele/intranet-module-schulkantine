<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <x-module-icon name="users" class="text-2xl text-indigo-600" />
                <h1 class="text-xl font-semibold text-gray-800">Teilnehmer</h1>
            </div>
            <div class="flex items-center gap-2">
                {{-- Infos werden zusätzlich stündlich automatisch eingelesen; der Button ist für „jetzt sofort". --}}
                @darfRoute('module.schulkantine.eaters.info-import')
                <form method="POST" action="{{ route('module.schulkantine.eaters.info-import') }}">
                    @csrf
                    <button type="submit"
                            title="Liest die CSV-Dateien aus storage/app/kantinen-import ein (läuft sonst stündlich automatisch)."
                            class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-sm font-medium
                                   {{ $wartendeImporte > 0
                                        ? 'border-indigo-300 bg-indigo-50 text-indigo-700 hover:bg-indigo-100'
                                        : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
                        <x-module-icon name="download" class="text-base" />
                        Infos importieren
                        @if ($wartendeImporte > 0)
                            <span class="rounded-full bg-indigo-600 px-1.5 text-xs font-semibold text-white">{{ $wartendeImporte }}</span>
                        @endif
                    </button>
                </form>
                @enddarfRoute

                @if (Route::has('module.userimport.index'))
                    <a href="{{ route('module.userimport.index') }}"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        <x-module-icon name="download" class="text-base" />
                        Benutzer importieren
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="w-full">
        @if (session('error'))
            <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                {{ session('error') }}
            </div>
        @endif

        <div class="mb-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
            Teilnehmer sind Benutzer des Intranets. Die <strong>Gruppe ergibt sich aus der Rolle</strong>
            (Priorität OGS → Schüler → Sonstige) – sie wird über den Benutzer/Import gesteuert, nicht hier.
            Hier pflegst du nur die <strong>Verträglichkeiten</strong>. Die <strong>Info</strong> (z. B. „Klasse 5")
            kommt aus der CSV im Ordner <code class="rounded bg-gray-100 px-1">storage/app/kantinen-import</code>
            und ist hier reine Anzeige.
        </div>

        {{-- Filterleiste: sucht ab 3 Zeichen nach kurzer Tipppause von selbst (wie bei den Gerichten). --}}
        <form method="GET" action="{{ route('module.schulkantine.eaters.index') }}"
              class="mb-4 flex flex-wrap items-end gap-3"
              x-data="{
                  timer: null,
                  {{-- Geleertes Feld schickt auch ab – das ist das Zurücksetzen. --}}
                  suchen(form, wert) {
                      clearTimeout(this.timer);
                      if (wert.trim().length > 0 && wert.trim().length < 3) return;
                      this.timer = setTimeout(() => form.requestSubmit(), 400);
                  },
              }">
            <div class="min-w-[12rem] flex-1">
                <label for="search" class="block text-xs font-medium text-gray-500">Suche (Name, E-Mail oder Info – sucht ab 3 Zeichen von selbst)</label>
                <input id="search" name="search" type="text" value="{{ $search }}"
                       placeholder="z. B. Müller oder Klasse 5"
                       @input="suchen($el.form, $el.value)"
                       x-init="if ($el.value) { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length); }"
                       class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            @if ($search !== '')
                <a href="{{ route('module.schulkantine.eaters.index') }}" class="px-2 py-2 text-sm text-gray-500 hover:text-gray-700">Zurücksetzen</a>
            @endif
        </form>

        <div class="mb-2 text-xs text-gray-400">
            {{ $users->count() }} Teilnehmer
            @if ($search !== '')
                <span class="text-gray-300">·</span> gefiltert
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6">
            @if ($users->isEmpty())
                <p class="text-sm text-gray-500">
                    @if ($search !== '')
                        Keine Teilnehmer gefunden. Passe die Suche an.
                    @else
                        Noch keine Benutzer vorhanden. Lege sie über den Benutzer-Import an.
                    @endif
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs font-medium uppercase tracking-wide text-gray-400">
                                <th class="px-3 py-2">Name</th>
                                <th class="px-3 py-2">E-Mail</th>
                                <th class="px-3 py-2">Gruppe (aus Rolle)</th>
                                <th class="px-3 py-2">Info</th>
                                <th class="px-3 py-2">Vertrag</th>
                                <th class="px-3 py-2">Verträglichkeiten</th>
                                <th class="px-3 py-2 text-center">Chip</th>
                                <th class="px-3 py-2 text-right">Aktion</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($users as $user)
                                @php $group = \Intranet\Modules\Schulkantine\Models\CustomerGroup::forUser($user, $groups); @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 py-2 font-medium text-gray-800">{{ $user->name }}</td>
                                    <td class="px-3 py-2 text-gray-500">{{ $user->email }}</td>
                                    <td class="px-3 py-2">
                                        @if ($group)
                                            <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">{{ $group->name }}</span>
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if ($user->kantineInfo)
                                            <span class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">{{ $user->kantineInfo->info }}</span>
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @php
                                            $arten = \Intranet\Modules\Schulkantine\Support\LinearPreise::ARTEN;
                                            $linearVertraege = $user->roles->pluck('role_id')
                                                ->filter(fn ($r) => str_starts_with($r, 'kantine_vertrag_'))
                                                ->map(fn ($r) => (int) substr($r, 16));
                                            $testArt = blank($user->externe_id) ? ($testVertraege[$user->id] ?? null) : null;
                                        @endphp
                                        @foreach ($linearVertraege as $art)
                                            <span class="inline-flex whitespace-nowrap rounded-full bg-sky-50 px-2 py-0.5 text-xs font-medium text-sky-700" title="Vertrag aus Linear">{{ $art }} · {{ $arten[$art] ?? '' }}</span>
                                        @endforeach
                                        @if ($testArt !== null)
                                            <span class="inline-flex whitespace-nowrap rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700" title="Simulierter Testvertrag">{{ $testArt }} · {{ $arten[$testArt] ?? '' }} (Test)</span>
                                        @endif
                                        @if ($linearVertraege->isEmpty() && $testArt === null)
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if ($user->kantineAllergens->isNotEmpty())
                                            <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">{{ $user->kantineAllergens->count() }} Allergene</span>
                                        @endif
                                        @if ($user->kantineDiets->isNotEmpty())
                                            <span class="inline-flex rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">{{ $user->kantineDiets->count() }} Diäten</span>
                                        @endif
                                        @if ($user->kantineAllergens->isEmpty() && $user->kantineDiets->isEmpty())
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        @php
                                            $userChips = $chips->get($user->id) ?: collect();
                                            $isOgs = $group && $group->ordering_mode === \Intranet\Modules\Schulkantine\Models\CustomerGroup::MODE_JA_NEIN;
                                            $chipTip = $userChips->map(fn ($c) => ($c->isSchool()
                                                    ? 'Schul-Chip'
                                                    : 'eigener Chip').' · '.$c->uid)->implode("\n");
                                        @endphp
                                        @if ($isOgs)
                                            <span class="cursor-help text-gray-300" title="OGS-Kind – kein Chip nötig (Ausgabe über die Sammelliste)">–</span>
                                        @elseif ($userChips->isNotEmpty())
                                            <span class="cursor-help font-semibold text-green-600" title="{{ $chipTip }}">✓@if ($userChips->count() > 1)<span class="ml-0.5 text-xs font-normal text-gray-400">×{{ $userChips->count() }}</span>@endif</span>
                                        @else
                                            <span class="cursor-help font-semibold text-red-400" title="Kein Chip registriert">✗</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right">
                                        @darfRoute('module.schulkantine.eaters.als')
                                        @php
                                            $echt = \Intranet\Modules\Schulkantine\Support\Access::verwalter(auth()->user());
                                            $ichSelbst = $user->is($echt);
                                        @endphp
                                        @if (\Intranet\Modules\Schulkantine\Http\Middleware\AlsPerson::zielErlaubt($echt, $user))
                                        <form method="POST" action="{{ route('module.schulkantine.eaters.als', $user) }}" class="inline"
                                              data-bestaetigen="{{ $ichSelbst
                                                  ? 'Für dich selbst ohne Frist bestellen und abbestellen? Das gilt, bis du es beendest.'
                                                  : 'Als '.$user->name.' handeln? Bis du es beendest, gilt alles, was du in der Mensa einstellst, für diese Person.' }}"
                                              data-titel="{{ $ichSelbst ? 'Ohne Frist ändern' : 'Als Person handeln' }}"
                                              data-knopf="{{ $ichSelbst ? 'Starten' : 'Als Person handeln' }}">
                                            @csrf
                                            <button type="submit" title="{{ $ichSelbst ? 'Für mich selbst ohne Frist bestellen und abbestellen' : 'Als '.$user->name.' handeln' }}"
                                                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-md border border-gray-200 px-2 py-1 text-xs font-medium text-gray-600 hover:border-red-200 hover:bg-red-50 hover:text-red-700">
                                                <x-module-icon name="user" class="text-sm" /> {{ $ichSelbst ? 'Ohne Frist ändern' : 'Als Person handeln' }}
                                            </button>
                                        </form>
                                        @endif
                                        @enddarfRoute
                                        @darfRoute('module.schulkantine.eaters.edit')
                                        <a href="{{ route('module.schulkantine.eaters.edit', $search !== '' ? ['user' => $user, 'search' => $search] : $user) }}" title="Teilnehmer bearbeiten"
                                           class="inline-flex items-center rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700">
                                            <x-module-icon name="edit" class="text-base" />
                                        </a>
                                        @enddarfRoute
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
