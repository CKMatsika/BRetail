<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Asset &amp; Fleet Maintenance Report — {{ $asset->asset_tag }}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8.8pt; color: #0f172a; margin: 0; line-height: 1.4; }
  .head { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
  .title { font-size: 15pt; font-weight: 700; margin: 0; }
  .muted { color: #64748b; font-size: 8pt; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  th { background: #0f172a; color: #fff; text-align: left; padding: 6px 7px; font-size: 7.8pt; text-transform: uppercase; }
  td { border-bottom: 1px solid #e2e8f0; padding: 5px 7px; font-size: 8.2pt; vertical-align: top; }
  th.r, td.r { text-align: right; }
  .kpi td { background: #f8fafc; border: 1px solid #cbd5e1; width: 25%; padding: 8px; }
  .total-row td { font-weight: 700; background: #f1f5f9; }
</style>
</head>
<body>
  <div class="head">
    <div class="title">ASSET &amp; FLEET RUNNING COST &amp; MAINTENANCE REPORT</div>
    <div class="muted">
      {{ $company?->name ?? 'Company' }} &nbsp;|&nbsp;
      Asset: <strong>{{ $asset->asset_tag }} — {{ $asset->name }}</strong>
      @if($asset->registration_number) ({{ $asset->registration_number }})@endif &nbsp;|&nbsp;
      Current Odometer: <strong>{{ number_format((int)$asset->current_odometer) }} km</strong> &nbsp;|&nbsp;
      Driver: {{ $asset->driver_name ?: 'Unassigned' }}
    </div>
  </div>

  <table class="kpi">
    <tr>
      <td><div class="muted">Fuel ({{ number_format($totals['fuel_litres'], 1) }} L)</div><div style="font-size:11pt;font-weight:700;">{{ $asset->currency }} {{ number_format($totals['fuel_cost'], 2) }}</div></td>
      <td><div class="muted">Tyres Spend</div><div style="font-size:11pt;font-weight:700;">{{ $asset->currency }} {{ number_format($totals['tyres_cost'], 2) }}</div></td>
      <td><div class="muted">Service &amp; Repairs</div><div style="font-size:11pt;font-weight:700;">{{ $asset->currency }} {{ number_format($totals['service_cost'], 2) }}</div></td>
      <td><div class="muted">Total Running Cost</div><div style="font-size:11pt;font-weight:700;color:#0f172a;">{{ $asset->currency }} {{ number_format($totals['grand_total'], 2) }}</div></td>
    </tr>
  </table>

  <h3>1. Service, Repairs &amp; Spare Parts Used</h3>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Type</th>
        <th>Vendor / Garage</th>
        <th>Odometer</th>
        <th>Next Service</th>
        <th>Spare Parts &amp; Brands</th>
        <th class="r">Cost</th>
      </tr>
    </thead>
    <tbody>
      @forelse($maintenance_logs as $m)
      <tr>
        <td>{{ $m->service_date?->format('Y-m-d') }}</td>
        <td>{{ ucfirst(str_replace('_', ' ', $m->service_type)) }}</td>
        <td>{{ $m->vendor ?: '—' }}</td>
        <td>{{ $m->odometer_reading ?: '—' }}</td>
        <td>{{ $m->next_service_date?->format('Y-m-d') ?: '—' }} @if($m->next_service_odometer)({{ number_format($m->next_service_odometer) }} km)@endif</td>
        <td>
          @if(!empty($m->parts_used))
            @foreach($m->parts_used as $pt)
              <div>&bull; {{ $pt['part_name'] ?? 'Part' }}@if(!empty($pt['brand'])) <strong>({{ $pt['brand'] }})</strong>@endif @if(!empty($pt['quantity']))x{{ $pt['quantity'] }}@endif</div>
            @endforeach
          @else
            {{ $m->notes ?: '—' }}
          @endif
        </td>
        <td class="r">{{ number_format((float)$m->cost, 2) }}</td>
      </tr>
      @empty
      <tr><td colspan="7" class="muted">No service or repair logs in this period.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>2. Tyres Register &amp; Mileage Since Fitting</h3>
  <table>
    <thead>
      <tr>
        <th>Position</th>
        <th>Tyre # / Serial</th>
        <th>Brand &amp; Size</th>
        <th>Fitted Date</th>
        <th class="r">Fitted Odo</th>
        <th class="r">Km Done</th>
        <th>Status</th>
        <th class="r">Cost</th>
      </tr>
    </thead>
    <tbody>
      @forelse($tyres as $t)
      <tr>
        <td><strong>{{ $t['position'] }}</strong></td>
        <td>{{ $t['tyre_number'] }}</td>
        <td>{{ $t['brand'] }} {{ $t['size'] ?? '' }}</td>
        <td>{{ $t['fitted_date'] }}</td>
        <td class="r">{{ number_format((int)$t['fitted_odometer']) }}</td>
        <td class="r"><strong>{{ number_format((int)$t['km_done']) }} km</strong></td>
        <td>{{ strtoupper($t['status']) }}</td>
        <td class="r">{{ number_format((float)$t['cost'], 2) }}</td>
      </tr>
      @empty
      <tr><td colspan="8" class="muted">No tyres recorded for this asset.</td></tr>
      @endforelse
    </tbody>
  </table>

  <h3>3. Fuel Logs</h3>
  <table>
    <thead>
      <tr>
        <th>Date</th>
        <th>Station</th>
        <th>Driver</th>
        <th class="r">Odometer</th>
        <th class="r">Litres</th>
        <th class="r">Price/L</th>
        <th class="r">Total Cost</th>
      </tr>
    </thead>
    <tbody>
      @forelse($fuel_logs as $f)
      <tr>
        <td>{{ $f->fill_date?->format('Y-m-d') }}</td>
        <td>{{ $f->station ?: '—' }}</td>
        <td>{{ $f->driver_name ?: '—' }}</td>
        <td class="r">{{ $f->odometer ? number_format($f->odometer) : '—' }}</td>
        <td class="r">{{ number_format((float)$f->litres, 2) }}</td>
        <td class="r">{{ number_format((float)$f->price_per_litre, 2) }}</td>
        <td class="r">{{ number_format((float)$f->total_cost, 2) }}</td>
      </tr>
      @empty
      <tr><td colspan="7" class="muted">No fuel logs in this period.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
