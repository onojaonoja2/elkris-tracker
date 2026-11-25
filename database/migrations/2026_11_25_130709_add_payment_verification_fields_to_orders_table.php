<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('requires_payment_verification')->default(false)->after('payment_proof_uploaded_at');
            $table->timestamp('payment_verified_at')->nullable()->after('requires_payment_verification');
            $table->foreignId('payment_verified_by')->nullable()->after('payment_verified_at')->constrained('users')->nullOnDelete();
            $table->text('payment_rejection_reason')->nullable()->after('payment_verified_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['payment_verified_by']);
            $table->dropColumn([
                'requires_payment_verification',
                'payment_verified_at',
                'payment_verified_by',
                'payment_rejection_reason',
            ]);
        });
    }
};
