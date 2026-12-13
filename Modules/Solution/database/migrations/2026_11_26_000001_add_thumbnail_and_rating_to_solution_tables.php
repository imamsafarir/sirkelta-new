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
            $table->string('thumbnail_image')->nullable()->after('thumbnail_icon');
        });

        Schema::table('solution_orders', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable()->index()->after('completed_at');
            $table->text('review_comment')->nullable()->after('rating');
            $table->timestamp('rated_at')->nullable()->after('review_comment');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('solution_orders', function (Blueprint $table) {
            $table->dropColumn(['rating', 'review_comment', 'rated_at']);
        });

        Schema::table('solution_services', function (Blueprint $table) {
            $table->dropColumn('thumbnail_image');
        });
    }
};
