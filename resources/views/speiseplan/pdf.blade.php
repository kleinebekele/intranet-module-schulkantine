<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>Speiseplan KW {{ $montag->isoWeek() }}/{{ $montag->isoWeekYear() }}</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { margin: 0; color: #1f2937; font-size: 11px; }
        h1 { margin: 0 0 2px; font-size: 20px; color: #111827; }
        .sub { font-size: 12px; color: #6b7280; border-bottom: 2px solid #b3261e; padding-bottom: 8px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        tr.tag { page-break-inside: avoid; }
        tr.tag > td { border-bottom: 1px solid #d1d5db; padding: 9px 6px; vertical-align: top; }
        td.datum { width: 20%; font-weight: bold; }
        .datum span { display: block; font-weight: normal; color: #6b7280; }
        .angebot { margin-bottom: 6px; }
        .titel { font-size: 9px; text-transform: uppercase; color: #6b7280; }
        .gericht { font-size: 12px; }
        .codes { font-size: 8px; color: #6b7280; }
        .leer { color: #6b7280; font-style: italic; }
        .legende { margin-top: 14px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>Speiseplan der Mensa</h1>
    <div class="sub">KW {{ $montag->isoWeek() }} · {{ $montag->format('d.m.') }} – {{ $montag->copy()->addDays(4)->format('d.m.Y') }}</div>

    <table>
        @foreach ($tage as $tag)
            <tr class="tag">
                <td class="datum">{{ $tag['datum']->locale('de')->isoFormat('dddd') }}<span>{{ $tag['datum']->format('d.m.Y') }}</span></td>
                <td>
                    @if ($tag['hinweis'])
                        <span class="leer">{{ $tag['hinweis'] }}</span>
                    @elseif ($tag['angebote'] === [])
                        <span class="leer">–</span>
                    @endif
                    @foreach ($tag['angebote'] as $angebot)
                        <div class="angebot">
                            <div class="titel">{{ $angebot['titel'] }}</div>
                            @foreach ($angebot['gerichte'] as $gericht)
                                @php
                                    $codes = $gericht->allergens->pluck('code')->concat($gericht->additives->pluck('code'))->filter()->implode(', ');
                                    $art = \Intranet\Modules\Schulkantine\Models\Dish::FLEISCHARTEN[$gericht->fleischartWirksam()][0] ?? null;
                                @endphp
                                <div class="gericht">{{ $gericht->name }}
                                    <span class="codes">{{ collect([$art, $codes !== '' ? '('.$codes.')' : null])->filter()->implode(' ') }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </td>
            </tr>
        @endforeach
    </table>

    <div class="legende">
        @if ($allergene !== '')
            <div>Allergene: {{ $allergene }}</div>
        @endif
        @if ($zusatzstoffe !== '')
            <div>Zusatzstoffe: {{ $zusatzstoffe }}</div>
        @endif
        <div>Änderungen vorbehalten. Stand: {{ now()->format('d.m.Y H:i') }} Uhr</div>
    </div>
</body>
</html>
