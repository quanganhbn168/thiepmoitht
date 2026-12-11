<?php

namespace Tests\e2e;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Chỉ dùng cho E2E (CSDL SQLite tạm): tạo tài khoản super admin để kiểm trang quản trị.
 */
class AdminUserSeeder extends Seeder
{
    public const PASSWORD = 'e2e-password';

    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => User::SUPER_ADMIN_EMAIL],
            [
                'name' => 'E2E Admin',
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
            ],
        );
    }
}
