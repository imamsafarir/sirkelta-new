<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('keuangan_monthly_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('wallet_id')->nullable()->constrained('keuangan_wallets')->nullOnDelete();
            $table->string('name', 120);
            $table->string('category', 80)->default('Tagihan & Utilitas');
            $table->decimal('amount', 15, 2)->default(0);
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->string('notes', 300)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('keuangan_transactions', function (Blueprint $table) {
            $table->foreignId('monthly_bill_id')
                ->nullable()
                ->after('target_wallet_id')
                ->constrained('keuangan_monthly_bills')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('keuangan_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monthly_bill_id');
        });

        Schema::dropIfExists('keuangan_monthly_bills');
    }
};
