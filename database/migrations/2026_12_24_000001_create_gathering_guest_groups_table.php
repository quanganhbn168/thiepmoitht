<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gathering_guest_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gathering_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('gathering_guests', function (Blueprint $table) {
            // Xoá nhóm thì khách vẫn còn, chỉ thành chưa phân nhóm.
            $table->foreignId('guest_group_id')->nullable()->after('gathering_id')
                ->constrained('gathering_guest_groups')->nullOnDelete();
            $table->string('review_note', 500)->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('gathering_guests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_group_id');
            $table->dropColumn('review_note');
        });

        Schema::dropIfExists('gathering_guest_groups');
    }
};
