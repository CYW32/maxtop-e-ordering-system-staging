<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The ultimate catch-all: Force any rogue statuses (like 'delivered' or 'in_transit') to 'completed'
        DB::table('orders')
            ->whereNotIn('status', [
                'draft', 
                'pending', 
                'approved', 
                'completed', 
                'cancelled', 
                'cancellation_requested'
            ])
            ->update(['status' => 'completed']);

        // Now it is safe to alter the column
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'completed', 'cancelled', 'cancellation_requested') DEFAULT 'draft'");
    }

    public function down(): void
    {
        // Revert back to the old ENUM options if you ever need to rollback
        DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('draft', 'pending', 'approved', 'in_transit', 'completed', 'cancelled') DEFAULT 'draft'");
    }
};