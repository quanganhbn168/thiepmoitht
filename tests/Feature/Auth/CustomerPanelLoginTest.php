<?php

namespace Tests\Feature\Auth;

use App\Filament\Customer\Auth\Login;
use App\Filament\Customer\Pages\CustomerDashboard;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerPanelLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->create([
            'email' => 'khach@example.com',
            'phone' => '0987654321',
            'role' => User::ROLE_CUSTOMER,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
    }

    public function test_customer_can_log_in_with_email_or_phone(): void
    {
        foreach (['khach@example.com', '0987 654 321'] as $login) {
            Livewire::test(Login::class)
                ->fillForm(['login' => $login, 'password' => 'password'])
                ->call('authenticate')
                ->assertHasNoFormErrors();

            $this->assertAuthenticatedAs($this->customer);
            $this->get(CustomerDashboard::getUrl(panel: 'customer'))->assertOk();
            auth()->logout();
        }
    }

    public function test_wrong_password_shows_an_error_on_the_login_field(): void
    {
        Livewire::test(Login::class)
            ->fillForm(['login' => 'khach@example.com', 'password' => 'sai-mat-khau'])
            ->call('authenticate')
            ->assertHasFormErrors(['login'])
            ->assertSee(__('filament-panels::pages/auth/login.messages.failed'));

        $this->assertGuest();
    }
}
