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
        Schema::table('solution_orders', function (Blueprint $table) {
            $table->timestamp('form_requested_at')->nullable()->after('completed_at');
            $table->timestamp('form_submitted_at')->nullable()->after('form_requested_at');
            $table->timestamp('chat_closed_at')->nullable()->index()->after('form_submitted_at');
        });

        Schema::table('solution_order_messages', function (Blueprint $table) {
            $table->string('message_type', 30)->default('text')->index()->after('sender_role');
            $table->json('metadata')->nullable()->after('attachment_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('solution_order_messages', function (Blueprint $table) {
            $table->dropColumn(['message_type', 'metadata']);
        });

        Schema::table('solution_orders', function (Blueprint $table) {
            $table->dropColumn(['form_requested_at', 'form_submitted_at', 'chat_closed_at']);
        });
    }
};
