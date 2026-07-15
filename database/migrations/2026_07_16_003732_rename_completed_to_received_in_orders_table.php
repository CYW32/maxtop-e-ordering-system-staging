<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Temporarily allow both statuses so we don't truncate existing data
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'completed', 'received', 'cancelled', 'cancellation_requested') DEFAULT 'draft'");

        // 2. Convert all existing 'completed' orders to 'received'
        DB::table('orders')->where('status', 'completed')->update(['status' => 'received']);

        // 3. Lock in the final schema without 'completed'
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'received', 'cancelled', 'cancellation_requested') DEFAULT 'draft'");
    }

    public function down(): void
    {
        // Revert process if you ever need to rollback
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'completed', 'received', 'cancelled', 'cancellation_requested') DEFAULT 'draft'");
        DB::table('orders')->where('status', 'received')->update(['status' => 'completed']);
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'completed', 'cancelled', 'cancellation_requested') DEFAULT 'draft'");
    }
};