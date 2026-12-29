<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('discounted_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('aging_0_30', 15, 2)->default(0);
            $table->decimal('aging_31_60', 15, 2)->default(0);
            $table->decimal('aging_61_90', 15, 2)->default(0);
            $table->decimal('aging_90_plus', 15, 2)->default(0);
        });

        Schema::table('manufacturers', function (Blueprint $table) {
            $table->decimal('aging_0_30', 15, 2)->default(0);
            $table->decimal('aging_31_60', 15, 2)->default(0);
            $table->decimal('aging_61_90', 15, 2)->default(0);
            $table->decimal('aging_90_plus', 15, 2)->default(0);
        });

        Schema::create('daily_variant_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->constrained()->nullOnDelete();
            $table->date('business_date');
            $table->integer('opening_qty')->default(0);
            $table->unsignedInteger('purchased_qty')->default(0);
            $table->unsignedInteger('sold_qty')->default(0);
            $table->unsignedInteger('returned_in_qty')->default(0);
            $table->unsignedInteger('returned_out_qty')->default(0);
            $table->integer('closing_qty')->default(0);
            $table->timestamps();
            $table->unique(['store_id', 'product_variant_id', 'business_date'], 'daily_variant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_variant_summaries');
        Schema::table('manufacturers', function (Blueprint $table) {
            $table->dropColumn(['aging_0_30', 'aging_31_60', 'aging_61_90', 'aging_90_plus']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['aging_0_30', 'aging_31_60', 'aging_61_90', 'aging_90_plus']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discounted_by');
        });
    }
};
