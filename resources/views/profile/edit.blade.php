<x-app-layout>
    <x-slot:header>
        <h1 class="text-lg font-semibold text-gray-900">Tài khoản của tôi</h1>
    </x-slot:header>

    <div class="max-w-4xl mx-auto space-y-8 p-4 lg:p-6">

        <!-- Account Overview -->
        <div class="bg-white shadow-sm rounded-xl overflow-hidden">
            <div class="bg-gradient-to-r from-pink-500 to-purple-600 px-6 py-8 text-white">
                <div class="flex items-center gap-6">
                    <div class="w-20 h-20 bg-white/20 rounded-full flex items-center justify-center text-3xl font-bold">
                        {{ mb_substr($user->name, 0, 1) }}
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold">{{ $user->name }}</h2>
                        <p class="text-pink-100">{{ $user->email }}</p>
                    </div>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="grid grid-cols-3 divide-x divide-gray-100">
                <div class="p-6 text-center">
                    <div class="text-2xl font-bold text-gray-900">{{ $user->weddings()->count() }}</div>
                    <div class="text-sm text-gray-500">Thiệp cưới</div>
                </div>
                <div class="p-6 text-center">
                    <div class="text-2xl font-bold text-gray-900">{{ $user->gatherings()->count() }}</div>
                    <div class="text-sm text-gray-500">Thiệp Hội ngộ</div>
                </div>
                <div class="p-6 text-center">
                    <div class="text-2xl font-bold text-gray-900">{{ $user->created_at->format('d/m/Y') }}</div>
                    <div class="text-sm text-gray-500">Tham gia</div>
                </div>
            </div>
        </div>

        <!-- Profile Information -->
        <div class="bg-white shadow-sm rounded-xl p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-6">👤 Thông tin cá nhân</h3>
            @include('profile.partials.update-profile-information-form')
        </div>

        <!-- Update Password -->
        <div class="bg-white shadow-sm rounded-xl p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-6">🔐 Đổi mật khẩu</h3>
            @include('profile.partials.update-password-form')
        </div>

        <!-- Danger Zone -->
        <div class="bg-white shadow-sm rounded-xl p-6 border-2 border-red-100">
            <h3 class="text-lg font-semibold text-red-600 mb-6">⚠️ Vùng nguy hiểm</h3>
            @include('profile.partials.delete-user-form')
        </div>
    </div>
</x-app-layout>
