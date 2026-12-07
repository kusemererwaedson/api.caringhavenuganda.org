<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->decimal('amount', 12, 2)->nullable()->after('package');
            $t->string('currency', 3)->default('UGX')->after('amount');
            $t->string('payment_status', 20)->default('not_required')->after('currency');
            $t->string('tracking_id', 100)->nullable()->unique()->after('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->dropUnique(['tracking_id']);
            $t->dropColumn(['amount', 'currency', 'payment_status', 'tracking_id']);
        });
    }
};
