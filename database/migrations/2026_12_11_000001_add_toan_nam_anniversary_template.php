<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const VIEW_PATH = 'templates.gathering-toan-nam-15';

    public function up(): void
    {
        DB::table('templates')->updateOrInsert(
            ['view_path' => self::VIEW_PATH],
            [
                'name' => 'Kỷ niệm 15 năm - Toàn Nam',
                'type' => 'gathering',
                'required_tier' => 'standard',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('templates')->where('view_path', self::VIEW_PATH)->delete();
    }
};
