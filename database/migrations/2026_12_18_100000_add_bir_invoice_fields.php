<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a BIR invoice must show (EOPT Act, RR 7-2024): the seller's registered
 * name, TIN and address, VAT status, a serial number, and the buyer's details
 * when the buyer asks for a business invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('registered_name', 150)->nullable();
            $table->string('tin', 20)->nullable();
            $table->string('business_address', 255)->nullable();
            $table->boolean('vat_registered')->default(false);
            $table->string('invoice_permit', 200)->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            // One online invoice covers the whole group paid in one checkout.
            $table->unsignedInteger('invoice_seq')->nullable()->index();
            $table->string('buyer_tin', 20)->nullable();
            $table->string('buyer_address', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['invoice_seq']);
            $table->dropColumn(['invoice_seq', 'buyer_tin', 'buyer_address']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['registered_name', 'tin', 'business_address', 'vat_registered', 'invoice_permit']);
        });
    }
};
