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
        Schema::table('solution_services', function (Blueprint $table) {
            $table->json('workflow_steps')->nullable()->after('custom_fields');
        });

        Schema::table('solution_orders', function (Blueprint $table) {
            $table->json('workflow_steps')->nullable()->after('fulfillment_mode');
            $table->unsignedTinyInteger('current_step_index')->default(0)->after('workflow_steps');
            $table->timestamp('payment_requested_at')->nullable()->after('form_submitted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('solution_orders', function (Blueprint $table) {
            $table->dropColumn(['workflow_steps', 'current_step_index', 'payment_requested_at']);
        });

        Schema::table('solution_services', function (Blueprint $table) {
            $table->dropColumn('workflow_steps');
        });
    }
};
