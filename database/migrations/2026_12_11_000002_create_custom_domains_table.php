<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_domains', function (Blueprint $table) {
            $table->id();
            $table->string('host')->unique();
            $table->morphs('domainable');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->timestamps();

            // Mỗi thiệp chỉ gắn một tên miền riêng.
            $table->unique(['domainable_type', 'domainable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_domains');
    }
};
