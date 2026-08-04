<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->text('delivery_address_snapshot')->nullable()->after('status');
            $table->string('pic_name_snapshot')->nullable()->after('delivery_address_snapshot');
            $table->string('pic_contact_snapshot')->nullable()->after('pic_name_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_address_snapshot', 'pic_name_snapshot', 'pic_contact_snapshot']);
        });
    }
};