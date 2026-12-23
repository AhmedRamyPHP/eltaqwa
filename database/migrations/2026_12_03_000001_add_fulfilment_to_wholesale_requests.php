<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wholesale_requests', function (Blueprint $table) {
            $table->decimal('final_total', 12, 2)->nullable()->after('total'); // السعر المتفق عليه
            $table->timestamp('delivered_at')->nullable()->after('status')->index();
        });

        Schema::create('wholesale_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wholesale_request_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // الحالة القديمة "won" بقت "agreed"
        DB::table('wholesale_requests')->where('status', 'won')->update(['status' => 'agreed']);
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_status_histories');

        Schema::table('wholesale_requests', function (Blueprint $table) {
            $table->dropColumn(['final_total', 'delivered_at']);
        });
    }
};
