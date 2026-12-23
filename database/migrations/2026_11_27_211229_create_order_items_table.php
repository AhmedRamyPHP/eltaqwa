<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');          // نسخة من الاسم وقت الشراء
            $table->unsignedInteger('quantity');
            $table->decimal('price', 10, 2);         // سعر القطعة وقت الشراء
            $table->text('customization')->nullable(); // تفاصيل التخصيص (نص الطباعة/اللون...)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};