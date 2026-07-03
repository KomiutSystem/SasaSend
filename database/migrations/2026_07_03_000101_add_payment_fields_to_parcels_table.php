<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parcel delivery payments.
 *
 * A parcel carries a delivery_fee (INTEGER MINOR UNITS — KES ×100, matching
 * declared_value/Invoice money handling) and a payment lifecycle:
 *
 *   payment_status : unpaid -> pending -> paid   (pending = STK prompt out)
 *   payment_method : stk | till | cash           (how it was settled)
 *   payment_ref    : M-Pesa receipt / staff-entered transaction code
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_fee')->default(0)->after('declared_value');
            $table->string('payment_status')->default('unpaid')->after('delivery_fee');
            $table->string('payment_method')->nullable()->after('payment_status');
            $table->string('payment_ref')->nullable()->after('payment_method');
            $table->timestamp('paid_at')->nullable()->after('payment_ref');

            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('parcels', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropColumn(['delivery_fee', 'payment_status', 'payment_method', 'payment_ref', 'paid_at']);
        });
    }
};
