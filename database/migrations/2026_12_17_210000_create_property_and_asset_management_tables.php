<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('re_properties')) {
            Schema::create('re_properties', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('property_code', 32);
                $table->string('name', 160);
                $table->string('property_type', 40)->default('commercial'); // commercial, residential, industrial, mixed_use, development
                $table->string('address', 255)->nullable();
                $table->string('landlord_name', 160)->nullable();
                $table->string('landlord_bank_details', 255)->nullable();
                $table->decimal('commission_percent', 6, 2)->default(10.00);
                $table->decimal('total_gla_sqm', 12, 2)->default(0);
                $table->decimal('market_valuation_usd', 16, 2)->default(0);
                $table->string('municipal_account', 80)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_units')) {
            Schema::create('re_units', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->string('unit_code', 40);
                $table->string('unit_type', 40)->default('shop_office'); // shop_office, apartment, cluster_house, warehouse, stand
                $table->decimal('area_sqm', 10, 2)->default(0);
                $table->decimal('monthly_rent_usd', 14, 2)->default(0);
                $table->decimal('monthly_levy_usd', 14, 2)->default(0);
                $table->string('zesa_meter', 60)->nullable();
                $table->string('occupancy_status', 24)->default('vacant'); // vacant, occupied, maintenance, sold
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_leases')) {
            Schema::create('re_leases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->unsignedBigInteger('unit_id')->index();
                $table->string('lease_number', 40);
                $table->string('tenant_name', 160);
                $table->string('tenant_phone', 40)->index();
                $table->string('tenant_email', 160)->nullable();
                $table->string('portal_pin_hash', 255)->nullable();
                $table->string('portal_token', 80)->nullable()->index();
                $table->date('start_date');
                $table->date('end_date');
                $table->decimal('monthly_rent_usd', 14, 2);
                $table->decimal('monthly_levy_usd', 14, 2)->default(0);
                $table->decimal('deposit_held_usd', 14, 2)->default(0);
                $table->decimal('escalation_percent', 6, 2)->default(5.00);
                $table->string('status', 24)->default('active'); // active, expiring_soon, terminated
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_rent_invoices')) {
            Schema::create('re_rent_invoices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('lease_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->string('invoice_number', 40);
                $table->string('billing_month', 16); // YYYY-MM
                $table->date('due_date');
                $table->decimal('rent_amount_usd', 14, 2);
                $table->decimal('levy_amount_usd', 14, 2)->default(0);
                $table->decimal('total_usd', 14, 2);
                $table->decimal('paid_usd', 14, 2)->default(0);
                $table->string('payment_ref', 100)->nullable();
                $table->string('status', 24)->default('unpaid'); // unpaid, partial, paid
                $table->string('journal_number', 40)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_landlord_disbursements')) {
            Schema::create('re_landlord_disbursements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->string('statement_number', 40);
                $table->string('period_month', 16);
                $table->decimal('gross_rent_collected_usd', 14, 2)->default(0);
                $table->decimal('agency_commission_usd', 14, 2)->default(0);
                $table->decimal('commission_vat_usd', 14, 2)->default(0);
                $table->decimal('maintenance_deductions_usd', 14, 2)->default(0);
                $table->decimal('net_landlord_payout_usd', 14, 2)->default(0);
                $table->string('status', 24)->default('approved'); // draft, approved, paid
                $table->string('journal_number', 40)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_maintenance_tickets')) {
            Schema::create('re_maintenance_tickets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->unsignedBigInteger('lease_id')->nullable()->index();
                $table->string('ticket_number', 40);
                $table->string('reported_by', 120);
                $table->string('category', 40)->default('plumbing'); // plumbing, electrical, structural, security, general
                $table->string('description', 500);
                $table->string('charge_to', 24)->default('landlord'); // landlord, tenant, agency
                $table->decimal('cost_usd', 14, 2)->default(0);
                $table->string('status', 24)->default('open'); // open, in_progress, resolved
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_stand_sales')) {
            Schema::create('re_stand_sales', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('property_id')->index();
                $table->string('sale_number', 40);
                $table->string('stand_or_unit_ref', 60);
                $table->decimal('area_sqm', 10, 2)->default(0);
                $table->string('buyer_name', 160);
                $table->string('buyer_phone', 40)->nullable();
                $table->decimal('sale_price_usd', 16, 2);
                $table->decimal('deposit_paid_usd', 16, 2)->default(0);
                $table->decimal('instalments_paid_usd', 16, 2)->default(0);
                $table->integer('tenure_months')->default(24);
                $table->string('title_stage', 32)->default('agreement_of_sale'); // agreement_of_sale, servicing, cession_ready, title_deed_issued
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('am_mandates')) {
            Schema::create('am_mandates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('mandate_code', 32);
                $table->string('client_or_fund_name', 160);
                $table->string('mandate_type', 40)->default('pension_fund'); // pension_fund, unit_trust, institutional, private_wealth, reit
                $table->string('currency', 8)->default('USD');
                $table->string('custodian_bank', 120)->nullable();
                $table->decimal('units_in_issue', 18, 4)->default(100000);
                $table->decimal('management_fee_pct', 6, 3)->default(1.500);
                $table->decimal('performance_fee_pct', 6, 3)->default(10.000);
                $table->decimal('prescribed_asset_min_pct', 6, 2)->default(20.00);
                $table->decimal('cash_balance_usd', 16, 2)->default(0);
                $table->string('status', 24)->default('active');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('am_holdings')) {
            Schema::create('am_holdings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('mandate_id')->index();
                $table->string('asset_class', 40); // zse_equity, vfex_equity, money_market, prescribed_asset, corporate_bond, direct_property
                $table->string('instrument_name', 160);
                $table->string('ticker_or_isin', 40)->nullable();
                $table->decimal('quantity', 18, 4)->default(1);
                $table->decimal('cost_basis_usd', 16, 2)->default(0);
                $table->decimal('market_value_usd', 16, 2)->default(0);
                $table->boolean('is_prescribed_asset')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('am_fee_billings')) {
            Schema::create('am_fee_billings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('mandate_id')->index();
                $table->string('billing_number', 40);
                $table->string('period_label', 24);
                $table->decimal('aum_basis_usd', 16, 2)->default(0);
                $table->decimal('management_fee_usd', 14, 2)->default(0);
                $table->decimal('performance_fee_usd', 14, 2)->default(0);
                $table->decimal('total_fee_usd', 14, 2)->default(0);
                $table->string('journal_number', 40)->nullable();
                $table->string('status', 24)->default('posted');
                $table->timestamps();
            });
        }

        // Seed module rows for existing tenants (disabled by default to keep non-real-estate / non-AM orgs uncluttered)
        if (Schema::hasTable('tenants') && Schema::hasTable('tenant_modules')) {
            $tenantIds = DB::table('tenants')->pluck('id');
            foreach ($tenantIds as $tid) {
                foreach (['real_estate_property', 'asset_management'] as $key) {
                    if (! DB::table('tenant_modules')->where('tenant_id', $tid)->where('key', $key)->exists()) {
                        DB::table('tenant_modules')->insert([
                            'tenant_id' => $tid,
                            'key' => $key,
                            'enabled' => false,
                            'settings' => json_encode([]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('am_fee_billings');
        Schema::dropIfExists('am_holdings');
        Schema::dropIfExists('am_mandates');
        Schema::dropIfExists('re_stand_sales');
        Schema::dropIfExists('re_maintenance_tickets');
        Schema::dropIfExists('re_landlord_disbursements');
        Schema::dropIfExists('re_rent_invoices');
        Schema::dropIfExists('re_leases');
        Schema::dropIfExists('re_units');
        Schema::dropIfExists('re_properties');
    }
};
