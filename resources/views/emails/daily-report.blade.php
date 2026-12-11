@php
    use Illuminate\Support\Carbon;
    $d = fn ($v) => $v ? Carbon::parse($v)->format('j M Y') : '—';
    $ds = fn ($v) => $v ? Carbon::parse($v)->format('j M') : '—';
    $money = fn ($v, $c) => $c.' '.number_format((float) $v, ((float) $v == floor((float) $v)) ? 0 : 2);
    $kpaLabel = ['not_assessed' => 'Not assessed', 'assessed' => 'Assessed, unpaid', 'partially_paid' => 'Partly paid', 'paid' => 'Paid'][$r['kpa_status']] ?? $r['kpa_status'];
    $chargeStyle = ['running' => 'color:#b91c1c;font-weight:600', 'due_soon' => 'color:#b45309;font-weight:600', 'free' => 'color:#374151', 'none' => 'color:#9ca3af'];
    $th = 'text-align:left;padding:8px 10px;font-size:11px;letter-spacing:.04em;text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb;white-space:nowrap';
    $td = 'padding:8px 10px;font-size:13px;color:#111827;border-bottom:1px solid #f3f4f6;vertical-align:top';
    $h2 = 'margin:28px 0 8px;font-size:15px;color:#111827';
    $app = config('app.name');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Status update: BL {{ $r['bl']['number'] }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:760px;background:#ffffff;border-radius:12px;overflow:hidden;">
    <tr><td style="background:#0f766e;padding:20px 24px;color:#ffffff;">
        <div style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;opacity:.85;">{{ $app }} · Daily status update</div>
        <div style="font-size:22px;font-weight:700;margin-top:4px;">BL {{ $r['bl']['number'] }}</div>
        <div style="font-size:14px;margin-top:4px;opacity:.9;">{{ $r['bl']['client'] }} · {{ $d($r['report_date']) }}</div>
    </td></tr>
    <tr><td style="padding:8px 24px 28px;">

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:16px;font-size:13px;color:#374151;">
            <tr>
                <td style="padding:4px 0;width:50%;"><strong>Status:</strong> {{ $r['bl']['status'] }}</td>
                <td style="padding:4px 0;"><strong>Route:</strong> {{ $r['bl']['route'] }}</td>
            </tr>
            <tr>
                <td style="padding:4px 0;"><strong>Vessel:</strong> {{ $r['bl']['vessel'] ?? '—' }}</td>
                <td style="padding:4px 0;"><strong>Shipping line:</strong> {{ $r['bl']['shipping_line'] ?? '—' }}</td>
            </tr>
            @if ($r['bl']['goods'])
            <tr><td colspan="2" style="padding:4px 0;"><strong>Goods:</strong> {{ $r['bl']['goods'] }}</td></tr>
            @endif
        </table>

        {{-- what changed --}}
        <h2 style="{{ $h2 }}">{{ $r['first_report'] ? 'Latest updates' : 'Changes since the last report' }}</h2>
        @if (count($r['changes']))
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                @foreach ($r['changes'] as $c)
                <tr>
                    <td style="{{ $td }};width:90px;color:#6b7280;white-space:nowrap;">{{ Carbon::parse($c['at'])->format('j M H:i') }}</td>
                    <td style="{{ $td }}">
                        @if ($c['container'])<span style="font-family:monospace;font-weight:600;">{{ $c['container'] }}</span> · @endif{{ $c['text'] }}
                        @if (! empty($c['remarks']))<div style="color:#6b7280;font-size:12px;margin-top:2px;">{{ $c['remarks'] }}</div>@endif
                    </td>
                </tr>
                @endforeach
            </table>
        @else
            <p style="margin:0;font-size:13px;color:#6b7280;">No changes since {{ $d($r['since']) }}.</p>
        @endif

        {{-- 1, 2, 6, 7 at a glance --}}
        <h2 style="{{ $h2 }}">Summary</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;">
            <tr>
                <td style="{{ $td }};width:50%;"><span style="color:#6b7280;">Expected arrival (ETA)</span><br><strong>{{ $d($r['eta']) }}</strong></td>
                <td style="{{ $td }}"><span style="color:#6b7280;">Actual arrival (ATA)</span><br><strong>{{ $d($r['ata']) }}</strong></td>
            </tr>
            <tr>
                <td style="{{ $td }}"><span style="color:#6b7280;">Released by all authorities</span><br><strong>{{ $r['released_at'] ? $d($r['released_at']) : 'Not yet' }}</strong></td>
                <td style="{{ $td }}"><span style="color:#6b7280;">KPA charges</span><br><strong>{{ $kpaLabel }}</strong>
                    @foreach ($r['kpa_totals'] as $t)<br><span style="font-size:12px;color:#6b7280;">{{ $money($t['paid'], $t['currency']) }} of {{ $money($t['assessed'], $t['currency']) }} paid</span>@endforeach
                </td>
            </tr>
        </table>

        @if (count($r['releases']))
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;">
                <tr><th style="{{ $th }}">Authority</th><th style="{{ $th }}">Released</th><th style="{{ $th }}">Reference</th></tr>
                @foreach ($r['releases'] as $rel)
                <tr>
                    <td style="{{ $td }}">{{ $rel['authority'] }}</td>
                    <td style="{{ $td }};{{ $rel['released_at'] ? 'color:#047857;' : 'color:#b45309;' }}">{{ $rel['released_at'] ? $d($rel['released_at']) : 'Waiting' }}</td>
                    <td style="{{ $td }};color:#6b7280;">{{ $rel['reference'] ?? '' }}</td>
                </tr>
                @endforeach
            </table>
        @endif

        {{-- 8 --}}
        <h2 style="{{ $h2 }}">Ready for loading</h2>
        @if (count($r['ready_to_load']))
            <p style="margin:0 0 6px;font-size:12px;color:#6b7280;">In arrival order at the ICD / CFS.</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr><th style="{{ $th }}">#</th><th style="{{ $th }}">Container</th><th style="{{ $th }}">Arrived</th><th style="{{ $th }}"></th></tr>
                @foreach ($r['ready_to_load'] as $q)
                <tr>
                    <td style="{{ $td }};width:28px;">{{ $q['position'] }}</td>
                    <td style="{{ $td }};font-family:monospace;font-weight:600;">{{ $q['number'] }}</td>
                    <td style="{{ $td }}">{{ $d($q['arrived_on']) }}</td>
                    <td style="{{ $td }};color:#0369a1;">{{ $q['marked_ready'] ? 'Marked ready' : 'Cleared' }}</td>
                </tr>
                @endforeach
            </table>
        @else
            <p style="margin:0;font-size:13px;color:#6b7280;">No containers are cleared for loading yet.</p>
        @endif

        {{-- 3, 4, 5 --}}
        <h2 style="{{ $h2 }}">Containers ({{ count($r['containers']) }})</h2>
        @if (count($r['containers']))
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    <th style="{{ $th }}">Container</th><th style="{{ $th }}">Status</th><th style="{{ $th }}">Discharged</th>
                    <th style="{{ $th }}">At ICD/CFS</th><th style="{{ $th }}">Remarshalling from</th><th style="{{ $th }}">Storage from</th>
                </tr>
                @foreach ($r['containers'] as $c)
                <tr>
                    <td style="{{ $td }}"><span style="font-family:monospace;font-weight:600;">{{ $c['number'] }}</span><br><span style="font-size:12px;color:#6b7280;">{{ $c['size'] }}</span></td>
                    <td style="{{ $td }}">{{ $c['status'] }}<br><span style="font-size:12px;color:#6b7280;">{{ $c['location'] }}</span>
                        @if (($c['transport']['state'] ?? null) === 'assigned')
                            <br>Truck assigned to {{ $c['transport']['destination'] }}
                        @endif
                        @if ($c['transport']['eta_at'] ?? null)
                            <br>ETA {{ \Illuminate\Support\Carbon::parse($c['transport']['eta_at'])->format('j M, H:i') }}
                        @endif
                    </td>
                    <td style="{{ $td }};white-space:nowrap;">{{ $ds($c['discharged_at']) }}</td>
                    <td style="{{ $td }};white-space:nowrap;">{{ $ds($c['arrived_at']) }}</td>
                    <td style="{{ $td }};white-space:nowrap;{{ $chargeStyle[$c['remarshalling_state']] }}">{{ $ds($c['remarshalling_from']) }}@if ($c['remarshalling_state'] === 'running') · running @elseif ($c['remarshalling_state'] === 'due_soon') · soon @endif</td>
                    <td style="{{ $td }};white-space:nowrap;{{ $chargeStyle[$c['storage_state']] }}">{{ $ds($c['storage_from']) }}@if ($c['storage_state'] === 'running') · running @elseif ($c['storage_state'] === 'due_soon') · soon @endif</td>
                </tr>
                @endforeach
            </table>
        @else
            <p style="margin:0;font-size:13px;color:#6b7280;">No containers recorded yet.</p>
        @endif

        @if (count($r['issues']))
            <h2 style="{{ $h2 }}">Open issues</h2>
            @foreach ($r['issues'] as $i)
                <p style="margin:0 0 8px;font-size:13px;color:#111827;"><strong style="{{ $i['kind'] === 'hold' ? 'color:#b91c1c;' : '' }}">{{ $i['kind'] === 'hold' ? 'Hold' : 'Issue' }}:</strong> {{ $i['title'] }} <span style="color:#6b7280;">(since {{ $d($i['raised_at']) }})</span>
                    @if ($i['details'])<br><span style="color:#6b7280;">{{ $i['details'] }}</span>@endif</p>
            @endforeach
        @endif

        @if (count($r['missing_documents']) || count($r['requested_documents']))
            <h2 style="{{ $h2 }}">Documents</h2>
            @if (count($r['requested_documents']))
                <p style="margin:0 0 6px;font-size:13px;color:#b45309;"><strong>Please upload:</strong> {{ implode(', ', $r['requested_documents']) }}</p>
            @endif
            @if (count($r['missing_documents']))
                <p style="margin:0;font-size:13px;color:#374151;"><strong>Still missing:</strong> {{ implode(', ', $r['missing_documents']) }}</p>
            @endif
        @endif

        <p style="margin:32px 0 0;font-size:12px;color:#9ca3af;">Generated {{ Carbon::parse($r['generated_at'])->format('j M Y, H:i') }} by {{ $app }}. Sign in to see full details and documents.</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
