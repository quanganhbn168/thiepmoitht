<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gathering_guests', function (Blueprint $table) {
            $table->timestamp('invited_at')->nullable()->after('rsvp_status');
        });
    }

    public function down(): void
    {
        Schema::table('gathering_guests', function (Blueprint $table) {
            $table->dropColumn('invited_at');
        });
    }
};
