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
        Schema::create('solution_services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 60)->index();
            $table->string('fulfillment_mode', 40)->index(); // workshop, onsite, point_to_point, creative, digital_instant
            $table->string('pricing_mode', 30)->default('fixed'); // fixed, quote
            $table->decimal('base_price', 15, 2)->default(0);
            $table->string('payment_flow', 40)->default('pay_after_acc'); // pay_upfront, pay_after_acc, pay_after_work
            $table->boolean('allow_cod')->default(false);
            $table->boolean('allow_pickup_delivery')->default(true);
            $table->boolean('allow_dropoff')->default(true);
            $table->boolean('require_evidence_upload')->default(false);
            $table->unsignedTinyInteger('max_evidence_files')->default(5);
            $table->text('description')->nullable();
            $table->string('thumbnail_icon', 50)->default('sparkles');
            $table->json('custom_fields')->nullable();
            $table->string('digital_file_path')->nullable();
            $table->string('digital_access_url')->nullable();
            $table->text('digital_notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('solution_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 50)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('solution_services')->nullOnDelete();
            $table->string('service_name');
            $table->string('fulfillment_mode', 40);
            $table->string('logistics_choice', 40)->default('digital'); // dropoff, pickup_delivery, onsite, point_to_point, digital
            $table->string('pricing_mode', 30)->default('fixed');
            $table->string('payment_flow', 40)->default('pay_after_acc');
            $table->string('status', 40)->default('pending_review')->index(); // pending_review, revision_needed, approved, in_progress, ready, completed, cancelled
            $table->string('payment_status', 40)->default('unpaid')->index(); // unpaid, pending_verification, cod_pending, paid
            $table->string('payment_method', 40)->nullable(); // midtrans, manual_bank, manual_qris, cod
            $table->string('payment_proof_path')->nullable();
            $table->string('midtrans_order_id', 80)->nullable()->index();
            $table->string('midtrans_snap_token')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('keuangan_transaction_id')->nullable()->index();

            // Customer details, dynamic answers & initial evidence
            $table->string('customer_phone', 40)->nullable();
            $table->text('customer_notes')->nullable();
            $table->json('form_answers')->nullable();
            $table->json('evidence_files')->nullable();

            // OpenStreetMap coordinates & OSRM distance
            $table->decimal('pickup_lat', 10, 7)->nullable();
            $table->decimal('pickup_lng', 10, 7)->nullable();
            $table->text('pickup_address')->nullable();
            $table->decimal('dropoff_lat', 10, 7)->nullable();
            $table->decimal('dropoff_lng', 10, 7)->nullable();
            $table->text('dropoff_address')->nullable();
            $table->decimal('distance_km', 8, 2)->default(0);

            // Pricing breakdown
            $table->decimal('base_price', 15, 2)->default(0);
            $table->decimal('addons_amount', 15, 2)->default(0);
            $table->decimal('admin_adjustment_amount', 15, 2)->default(0);
            $table->decimal('shipping_fee', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);

            // Admin review, follow-up & deliverables
            $table->text('admin_notes')->nullable();
            $table->string('follow_up_plan')->nullable();
            $table->json('deliverable_files')->nullable();
            $table->string('deliverable_url')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('solution_order_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('solution_orders')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_role', 20)->default('customer'); // customer, admin, system
            $table->text('message')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_type', 20)->nullable(); // image, file
            $table->boolean('is_read')->default(false)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solution_order_messages');
        Schema::dropIfExists('solution_orders');
        Schema::dropIfExists('solution_services');
    }
};
