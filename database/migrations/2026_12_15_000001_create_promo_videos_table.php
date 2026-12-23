<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_videos', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('description', 300)->nullable();
            $table->text('url');                                   // رابط الفيديو الأصلي (مفيش ملفات بتتخزن)
            $table->string('provider', 20);                        // youtube | facebook | instagram | tiktok | file
            $table->string('badge', 30)->nullable();               // مثلًا: خصم 30%
            $table->string('cta_label', 30)->nullable();           // نص الزرار
            $table->string('cta_url', 500)->nullable();            // لينك الزرار (افتراضي /products)
            $table->string('thumbnail_url', 1000)->nullable();     // صورة غلاف اختيارية (رابط)
            $table->timestamp('ends_at')->nullable();              // انتهاء العرض
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_videos');
    }
};
