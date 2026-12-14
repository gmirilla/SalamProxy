@if ($failed)
    <p>Could not read the policies from Odoo. Try again, or ask IT.</p>
@elseif (! $policies)
    <p>No approved policies found in Odoo. Refresh the list if this is unexpected.</p>
@else
    @php
        // Odoo stores translated names as JSON.
        $label = fn ($v) => is_string($v) && str_starts_with($v, '{') ? (json_decode($v, true)['en_US'] ?? $v) : $v;
    @endphp
    <div style="overflow-x:auto">
        <table style="width:100%;font-size:.85rem;border-collapse:collapse">
            <thead>
                <tr style="text-align:left">
                    @foreach (['Policy no.', 'Class', 'Product', 'From', 'To', 'Premium', 'Vehicles'] as $heading)
                        <th style="padding:.35rem .5rem">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($policies as $p)
                    <tr style="border-top:1px solid rgba(128,128,128,.25)">
                        <td style="padding:.35rem .5rem;white-space:nowrap">{{ $p->policy_no }}</td>
                        <td style="padding:.35rem .5rem">{{ $label($p->class) }}</td>
                        <td style="padding:.35rem .5rem">{{ $label($p->product) }}</td>
                        <td style="padding:.35rem .5rem;white-space:nowrap">{{ substr((string) $p->date_from, 0, 10) }}</td>
                        <td style="padding:.35rem .5rem;white-space:nowrap">{{ substr((string) $p->date_to, 0, 10) }}</td>
                        <td style="padding:.35rem .5rem;white-space:nowrap;text-align:right">{{ $label($p->currency) }} {{ number_format((float) $p->premium, 2) }}</td>
                        <td style="padding:.35rem .5rem;text-align:right">{{ $p->vehicles ?: '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (count($policies) >= \App\Services\Naicom\CustomerPolicies::LIMIT)
        <p>Showing the first {{ \App\Services\Naicom\CustomerPolicies::LIMIT }} policies.</p>
    @endif
@endif
