<?php

namespace App\Services\Suite;

use App\Models\AccountingPeriod;
use App\Models\AmFeeBilling;
use App\Models\AmHolding;
use App\Models\AmMandate;
use App\Models\ChartAccount;
use App\Models\JournalBatch;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Ai\MistralClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssetManagementService
{
    public function __construct(private readonly MistralClient $ai) {}

    public function dashboard(User $u): array
    {
        $tid = $u->tenant_id;
        $mandates = AmMandate::where('tenant_id', $tid)->with('holdings')->orderByDesc('id')->get();
        $holdings = AmHolding::where('tenant_id', $tid)->orderByDesc('market_value_usd')->get();
        $billings = AmFeeBilling::where('tenant_id', $tid)->orderByDesc('id')->limit(80)->get();

        $formattedMandates = $mandates->map(function (AmMandate $m) {
            $holdingsVal = (float) $m->holdings->sum('market_value_usd');
            $costVal = (float) $m->holdings->sum('cost_basis_usd');
            $nav = round($holdingsVal + (float) $m->cash_balance_usd, 2);
            $unitPrice = (float) $m->units_in_issue > 0 ? round($nav / (float) $m->units_in_issue, 4) : 1.0;
            $prescribedVal = (float) $m->holdings->where('is_prescribed_asset', true)->sum('market_value_usd');
            $prescribedPct = $nav > 0 ? round(($prescribedVal / $nav) * 100, 1) : 0.0;
            $ipecCompliant = $prescribedPct >= (float) $m->prescribed_asset_min_pct;

            return [
                ...$m->toArray(),
                'holdings_value_usd' => round($holdingsVal, 2),
                'nav_usd' => $nav,
                'unit_price_usd' => $unitPrice,
                'unrealized_gain_usd' => round($holdingsVal - $costVal, 2),
                'prescribed_asset_pct' => $prescribedPct,
                'ipec_compliant' => $ipecCompliant,
            ];
        })->values();

        $totalAum = round((float) $formattedMandates->sum('nav_usd'), 2);
        $totalGain = round((float) $formattedMandates->sum('unrealized_gain_usd'), 2);
        $nonCompliant = $formattedMandates->where('ipec_compliant', false)->count();
        $totalFees = round((float) $billings->sum('total_fee_usd'), 2);

        return [
            'summary' => [
                'total_aum_usd' => $totalAum,
                'mandates_count' => $formattedMandates->count(),
                'unrealized_gain_usd' => $totalGain,
                'ipec_non_compliant' => $nonCompliant,
                'fee_revenue_usd' => $totalFees,
            ],
            'mandates' => $formattedMandates,
            'holdings' => $holdings->values(),
            'billings' => $billings->values(),
            'permissions' => [
                'can_manage' => $u->canDo('asset_mgmt.manage'),
            ],
        ];
    }

    public function saveMandate(User $u, array $data): AmMandate
    {
        $code = 'FND-'.str_pad((string) (AmMandate::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);

        return AmMandate::create([
            'tenant_id' => $u->tenant_id,
            'mandate_code' => $code,
            'client_or_fund_name' => $data['client_or_fund_name'],
            'mandate_type' => $data['mandate_type'] ?? 'pension_fund',
            'currency' => $data['currency'] ?? 'USD',
            'custodian_bank' => $data['custodian_bank'] ?? null,
            'units_in_issue' => (float) ($data['units_in_issue'] ?? 100000),
            'management_fee_pct' => (float) ($data['management_fee_pct'] ?? 1.5),
            'performance_fee_pct' => (float) ($data['performance_fee_pct'] ?? 10.0),
            'prescribed_asset_min_pct' => (float) ($data['prescribed_asset_min_pct'] ?? 20.0),
            'cash_balance_usd' => (float) ($data['cash_balance_usd'] ?? 0),
            'status' => 'active',
        ]);
    }

    public function saveHolding(User $u, array $data): AmHolding
    {
        $m = AmMandate::where('tenant_id', $u->tenant_id)->findOrFail((int) $data['mandate_id']);
        $assetClass = $data['asset_class'] ?? 'zse_equity';

        return AmHolding::create([
            'tenant_id' => $u->tenant_id,
            'mandate_id' => $m->id,
            'asset_class' => $assetClass,
            'instrument_name' => $data['instrument_name'],
            'ticker_or_isin' => $data['ticker_or_isin'] ?? null,
            'quantity' => (float) ($data['quantity'] ?? 1),
            'cost_basis_usd' => (float) ($data['cost_basis_usd'] ?? 0),
            'market_value_usd' => (float) ($data['market_value_usd'] ?? 0),
            'is_prescribed_asset' => (bool) ($data['is_prescribed_asset'] ?? ($assetClass === 'prescribed_asset')),
        ]);
    }

    public function billMandateFee(User $u, int $mandateId, string $periodLabel, float $performanceFeeUsd = 0): AmFeeBilling
    {
        $m = AmMandate::where('tenant_id', $u->tenant_id)->with('holdings')->findOrFail($mandateId);
        $aum = round((float) $m->holdings->sum('market_value_usd') + (float) $m->cash_balance_usd, 2);
        // Quarterly management fee = AUM * (annual_fee_pct / 100) / 4
        $mgmtFee = round($aum * ((float) $m->management_fee_pct / 100) / 4, 2);
        $totalFee = round($mgmtFee + $performanceFeeUsd, 2);

        $code = 'AMF-'.date('Y').'-'.str_pad((string) (AmFeeBilling::where('tenant_id', $u->tenant_id)->count() + 1), 3, '0', STR_PAD_LEFT);
        $journalNo = $this->postFeeGl($u, $code, "AUM Management Fee ({$m->client_or_fund_name} · {$periodLabel})", $totalFee);

        return AmFeeBilling::create([
            'tenant_id' => $u->tenant_id,
            'mandate_id' => $m->id,
            'billing_number' => $code,
            'period_label' => $periodLabel,
            'aum_basis_usd' => $aum,
            'management_fee_usd' => $mgmtFee,
            'performance_fee_usd' => round($performanceFeeUsd, 2),
            'total_fee_usd' => $totalFee,
            'journal_number' => $journalNo,
            'status' => 'posted',
        ]);
    }

    public function aiPortfolioCommentary(User $u): array
    {
        $dash = $this->dashboard($u);
        $payload = [
            'summary' => $dash['summary'],
            'mandates' => collect($dash['mandates'])->map(fn ($m) => [
                'name' => $m['client_or_fund_name'],
                'nav_usd' => $m['nav_usd'],
                'prescribed_pct' => $m['prescribed_asset_pct'],
                'min_required_pct' => $m['prescribed_asset_min_pct'],
                'ipec_compliant' => $m['ipec_compliant'],
            ])->all(),
        ];

        if ($this->ai->isConfigured()) {
            $res = $this->ai->chatJson(
                'Write a concise SECZ/IPEC Zimbabwe Asset Management Quarterly Investment Commentary as JSON with keys: headline (string), market_view (string), ipec_compliance_note (string), recommendations (array of 3 strings). Data: '.json_encode($payload),
                'You are a Chief Investment Officer (CFA) managing ZSE, VFEX, Money Market, and Prescribed Asset portfolios in Zimbabwe.'
            );
            if (is_array($res) && ! empty($res['market_view'])) {
                return ['source' => 'mistral_ai', ...$res];
            }
        }

        return [
            'source' => 'deterministic_cio_engine',
            'headline' => 'Portfolio AUM at $'.number_format($dash['summary']['total_aum_usd'], 2).' Across '.$dash['summary']['mandates_count'].' Mandate(s)',
            'market_view' => 'Total Assets Under Management stand at $'.number_format($dash['summary']['total_aum_usd'], 2).' with net unrealized gains of $'.number_format($dash['summary']['unrealized_gain_usd'], 2).'.',
            'ipec_compliance_note' => $dash['summary']['ipec_non_compliant'] > 0
                ? $dash['summary']['ipec_non_compliant'].' mandate(s) are currently below their IPEC Prescribed Asset minimum threshold and require rebalancing into approved Treasury/Infrastructure bonds.'
                : 'All active mandates meet their IPEC Prescribed Asset minimum allocation thresholds.',
            'recommendations' => [
                'Rebalance USD/VFEX and Money Market allocations to maintain optimal liquidity for quarterly fee and pension payouts.',
                'Top up Prescribed Asset holdings on any mandate below the 20% IPEC statutory threshold.',
                'Issue Quarterly Client Valuation Statements and verify custodian reconciliations before sign-off.',
            ],
        ];
    }

    private function postFeeGl(User $u, string $ref, string $desc, float $amount): ?string
    {
        if ($amount <= 0) {
            return null;
        }
        $periodId = (int) AccountingPeriod::where('tenant_id', $u->tenant_id)->where('locked', false)->orderByDesc('id')->value('id');
        if ($periodId <= 0) {
            return null;
        }
        $accounts = ChartAccount::where('tenant_id', $u->tenant_id)->get();
        $drAcc = $accounts->firstWhere('type', 'asset');
        $crAcc = $accounts->firstWhere('type', 'income');
        if (! $drAcc || ! $crAcc) {
            return null;
        }

        $branchId = (int) DB::table('branches')->where('tenant_id', $u->tenant_id)->value('id');
        $seq = (int) (JournalBatch::where('tenant_id', $u->tenant_id)->max('sequence') ?? 0) + 1;
        $srcId = 'am-fee-'.Str::uuid();

        $batch = JournalBatch::create([
            'tenant_id' => $u->tenant_id,
            'branch_id' => $branchId,
            'period_id' => $periodId,
            'actor_id' => $u->id,
            'sequence' => $seq,
            'book' => 'live',
            'currency' => 'USD',
            'number' => 'AM-'.date('Y').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'date' => now()->toDateString(),
            'status' => 'posted',
            'source_type' => 'asset_mgmt_fee',
            'source_id' => $srcId,
            'payload_hash' => hash('sha256', $srcId),
            'reference' => $ref,
            'description' => $desc,
            'cashflow' => 'none',
            'created_at' => now(),
            'posted_at' => now(),
        ]);

        JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $batch->id, 'account_id' => $drAcc->id, 'debit' => $amount, 'credit' => 0]);
        JournalLine::create(['tenant_id' => $u->tenant_id, 'batch_id' => $batch->id, 'account_id' => $crAcc->id, 'debit' => 0, 'credit' => $amount]);

        return $batch->number;
    }
}
