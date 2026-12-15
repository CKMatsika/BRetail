<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxCapitalAllowance extends TenantRecord
{
    protected $casts = [
        'date_brought_into_use' => 'date:Y-m-d',
        'acquisition_cost' => 'decimal:2',
        'tax_cost_base' => 'decimal:2',
        'sia_elected' => 'boolean',
        'annual_rate_percent' => 'decimal:2',
        'first_tax_year' => 'integer',
        'prior_claimed_allowance' => 'decimal:2',
        'disposed_on' => 'date:Y-m-d',
        'disposal_proceeds' => 'decimal:2',
        'recoupment_amount' => 'decimal:2',
    ];

    public function fixedAsset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }
}
