<!doctype html><html><head><meta charset="utf-8"><style>
body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #222; }
h1 { font-size: 16px; margin: 0 0 8px; }
table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
th, td { border-bottom: 1px solid #ddd; padding: 4px 6px; text-align: left; }
td.n, th.n { text-align: right; }
th { background: #f3f3f3; }
</style></head><body>
<h1>DreamTour — finance {{ $summary[0][1] }}</h1>
<table>@foreach(array_slice($summary, 1) as [$label, $value])<tr><td>{{ $label }}</td><td class="n">{{ is_numeric($value) && str_contains($value, '.') ? money($value) : $value }}</td></tr>@endforeach</table>
<table><thead><tr>@foreach($header as $i => $h)<th class="{{ $i > 1 ? 'n' : '' }}">{{ $h }}</th>@endforeach</tr></thead>
<tbody>@foreach($table as $row)<tr>@foreach($row as $i => $cell)<td class="{{ $i > 1 ? 'n' : '' }}">{{ $i > 2 ? money($cell) : $cell }}</td>@endforeach</tr>@endforeach</tbody></table>
<p>Booked revenue is not cash; cash is not profit. Net profit = realized profit of trips that have left − overhead paid in the period.</p>
</body></html>
