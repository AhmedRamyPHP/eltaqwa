<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wholesale_requests', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->nullable();
            $table->string('customer_name');
            $table->string('phone', 20);
            $table->string('city')->nullable();
            $table->boolean('needs_printing')->default(false);
            $table->text('notes')->nullable();
            $table->json('items');
            $table->unsignedInteger('total_quantity');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('status', 20)->default('new')->index(); // new | contacted | won | lost
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_requests');
    }
};
