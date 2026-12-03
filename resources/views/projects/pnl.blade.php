<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Project Direct P&amp;L — {{ $project->code }}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #0f172a; margin: 0; line-height: 1.45; }
  .header { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
  .title { font-size: 15pt; font-weight: 700; margin: 0; }
  .muted { color: #64748b; font-size: 8.5pt; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
  th { background: #0f172a; color: #fff; text-align: left; padding: 7px 8px; font-size: 8pt; text-transform: uppercase; }
  td { border-bottom: 1px solid #e2e8f0; padding: 6px 8px; font-size: 8.5pt; }
  th.r, td.r { text-align: right; }
  .summary-row td { font-weight: 700; background: #f1f5f9; border-top: 1.5px solid #94a3b8; }
  .profit-row td { font-weight: 700; font-size: 10pt; background: #0f172a; color: #fff; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 8pt; font-weight: 700; background: #e2e8f0; }
</style>
</head>
<body>
  <div class="header">
    <div class="title">PROJECT / JOB DIRECT PROFIT &amp; LOSS STATEMENT</div>
    <div class="muted">
      {{ $company?->name ?? 'Company' }} &nbsp;|&nbsp;
      Project: <strong>{{ $project->code }} — {{ $project->name }}</strong> &nbsp;|&nbsp;
      Customer: {{ $project->customer?->name ?? 'Internal / General' }} &nbsp;|&nbsp;
      Generated: {{ now()->format('d M Y H:i') }}
    </div>
  </div>

  <table>
    <tr>
      <td style="width:25%; background:#f8fafc; border:1px solid #cbd5e1;">
        <div class="muted">Contract / Quote Value</div>
        <div style="font-size:12pt; font-weight:700;">{{ $project->currency }} {{ number_format($pnl['contract_value'], 2) }}</div>
      </td>
      <td style="width:25%; background:#f8fafc; border:1px solid #cbd5e1;">
        <div class="muted">Invoiced Revenue</div>
        <div style="font-size:12pt; font-weight:700; color:#15803d;">{{ $project->currency }} {{ number_format($pnl['invoiced_revenue'], 2) }}</div>
      </td>
      <td style="width:25%; background:#f8fafc; border:1px solid #cbd5e1;">
        <div class="muted">Uninvoiced Balance</div>
        <div style="font-size:12pt; font-weight:700; color:#b45309;">{{ $project->currency }} {{ number_format($pnl['uninvoiced_revenue'], 2) }}</div>
      </td>
      <td style="width:25%; background:#f8fafc; border:1px solid #cbd5e1;">
        <div class="muted">Direct Gross Margin</div>
        <div style="font-size:12pt; font-weight:700;">{{ number_format($pnl['gross_margin_percent'], 1) }}%</div>
      </td>
    </tr>
  </table>

  <h3>1. Revenue (Linked Sales Invoices &amp; Credit Notes)</h3>
  <table>
    <thead>
      <tr>
        <th>Document #</th>
        <th>Type</th>
        <th>Customer</th>
        <th>Date</th>
        <th class="r">Amount ({{ $project->currency }})</th>
      </tr>
    </thead>
    <tbody>
      @forelse($pnl['linked_invoices'] as $inv)
      <tr>
        <td><strong>{{ $inv['number'] }}</strong></td>
        <td>{{ strtoupper(str_replace('_', ' ', $inv['kind'])) }}</td>
        <td>{{ $inv['party_name'] }}</td>
        <td>{{ $inv['date'] }}</td>
        <td class="r">{{ number_format($inv['total'], 2) }}</td>
      </tr>
      @empty
      <tr><td colspan="5" class="muted">No sales invoices linked yet (Uninvoiced job).</td></tr>
      @endforelse
      <tr class="summary-row">
        <td colspan="4">Total Invoiced Revenue (Net of Credit Notes)</td>
        <td class="r">{{ number_format($pnl['invoiced_revenue'], 2) }}</td>
      </tr>
    </tbody>
  </table>

  <h3>2. Direct Costs Only (Excludes Administrative Overheads)</h3>
  <table>
    <thead>
      <tr>
        <th>Cost Category</th>
        <th class="r">Amount ({{ $project->currency }})</th>
      </tr>
    </thead>
    <tbody>
      @forelse($pnl['direct_costs_by_category'] as $cat => $amt)
      <tr>
        <td>{{ ucwords(str_replace('_', ' ', $cat)) }}</td>
        <td class="r">{{ number_format($amt, 2) }}</td>
      </tr>
      @empty
      <tr><td colspan="2" class="muted">No direct costs recorded yet.</td></tr>
      @endforelse
      <tr class="summary-row">
        <td>Total Direct Costs</td>
        <td class="r">{{ number_format($pnl['total_direct_cost'], 2) }}</td>
      </tr>
      <tr class="profit-row">
        <td>DIRECT GROSS PROFIT (Invoiced Revenue &minus; Direct Costs)</td>
        <td class="r">{{ $project->currency }} {{ number_format($pnl['direct_gross_profit'], 2) }}</td>
      </tr>
      <tr class="summary-row">
        <td>Projected Direct Gross Profit (Full Contract Value &minus; Direct Costs)</td>
        <td class="r">{{ $project->currency }} {{ number_format($pnl['projected_gross_profit'], 2) }} ({{ number_format($pnl['gross_margin_percent'], 1) }}%)</td>
      </tr>
    </tbody>
  </table>
</body>
</html>
