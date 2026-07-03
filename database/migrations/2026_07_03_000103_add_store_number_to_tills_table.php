<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M-Pesa Buy Goods structure: a customer-facing TILL number (what the payer
 * enters / STK PartyB) sits under a merchant STORE number, which sits under
 * the org's head-office shortcode.
 *
 * till_number was seeded with store numbers in places; store_number now holds
 * the merchant/store explicitly, so C2B confirmations (whose BusinessShortCode
 * is the store) can be matched against either column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tills', function (Blueprint $table) {
            $table->string('store_number', 20)->nullable()->after('till_number')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tills', function (Blueprint $table) {
            $table->dropIndex(['store_number']);
            $table->dropColumn('store_number');
        });
    }
};
