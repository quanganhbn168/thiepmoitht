<?php

namespace App\Filament\Resources\GatheringResource\Pages;

use App\Filament\Resources\GatheringResource;
use App\Models\Gathering;
use App\Models\User;
use App\Support\CustomDomainVerifier;
use App\Support\InvitationQr;
use App\Support\VietnamesePhoneNumber;
use Closure;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EditGathering extends EditRecord
{
    protected static string $resource = GatheringResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('invitation_qr')
                ->label('Mã QR thiệp')
                ->icon('heroicon-o-qr-code')
                ->color('gray')
                ->modalHeading('Mã QR link thiệp chung')
                ->modalWidth('md')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Đóng')
                ->modalContent(function () {
                    /** @var Gathering $record */
                    $record = $this->getRecord();
                    $url = GatheringResource::invitationUrl($record);

                    return view('filament.components.invitation-qr', [
                        'svg' => InvitationQr::inlineSvg($url),
                        'url' => $url,
                        'isPublic' => $record->status === 'published' && $record->is_active,
                    ]);
                })
                ->extraModalFooterActions([
                    Actions\Action::make('download_qr_png')
                        ->label('Tải PNG')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->action(fn (): StreamedResponse => $this->downloadQr('png')),
                    Actions\Action::make('download_qr_svg')
                        ->label('Tải SVG (in ấn)')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('gray')
                        ->action(fn (): StreamedResponse => $this->downloadQr('svg')),
                ]),
            Actions\Action::make('verify_custom_domain')
                ->label('Kiểm tra tên miền')
                ->icon('heroicon-o-globe-alt')
                ->color('gray')
                // Tên miền riêng do admin quản lý; trang của khách hàng kế thừa trang này nên phải ẩn.
                ->visible(fn (): bool => ! (auth()->user()?->isCustomer() ?? false)
                    && $this->getRecord()->customDomain()->exists())
                ->action(function (): void {
                    /** @var Gathering $record */
                    $record = $this->getRecord();
                    $domain = $record->customDomain()->firstOrFail();
                    $ok = app(CustomDomainVerifier::class)->verify($domain);
                    $record->unsetRelation('customDomain');

                    Notification::make()
                        ->title($ok ? 'Tên miền '.$domain->host.' đã trỏ đúng' : 'Tên miền '.$domain->host.' chưa trỏ đúng')
                        ->body($domain->last_check_message)
                        ->status($ok ? 'success' : 'danger')
                        ->persistent()
                        ->send();
                }),
            Actions\Action::make('issue_customer_account')
                ->label('Cấp tài khoản khách')
                ->icon('heroicon-o-user-plus')
                ->color('success')
                ->modalHeading('Cấp tài khoản cho khách xem thiệp này')
                ->modalDescription('Tạo tài khoản mới và gắn thiệp này cho khách. Khách chỉ thấy thiệp của mình.')
                ->modalSubmitActionLabel('Tạo tài khoản')
                // Thiệp đã có chủ thì đổi ở ô "Khách hàng sở hữu", không ghi đè ở đây.
                ->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'
                    && $this->getRecord()->user_id === null)
                ->form([
                    TextInput::make('name')->label('Tên khách hàng')->required()->maxLength(255),
                    TextInput::make('email')
                        ->label('Email đăng nhập')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->dehydrateStateUsing(fn (?string $state): string => Str::lower(trim((string) $state)))
                        ->unique(User::class, 'email'),
                    TextInput::make('phone')
                        ->label('Số điện thoại (không bắt buộc)')
                        ->helperText('Có số thì khách đăng nhập được bằng số điện thoại.')
                        ->tel()
                        ->maxLength(20)
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (blank($value)) {
                                return;
                            }

                            if (! VietnamesePhoneNumber::isValid($value)) {
                                $fail('Số điện thoại cần là số di động Việt Nam hợp lệ.');
                            } elseif (User::query()->where('phone', VietnamesePhoneNumber::normalize($value))->exists()) {
                                $fail('Số điện thoại này đã được dùng cho tài khoản khác.');
                            }
                        }),
                    TextInput::make('password')
                        ->label('Mật khẩu')
                        ->helperText('Tạo sẵn ngẫu nhiên, có thể sửa.')
                        ->default(fn (): string => Str::password(10, symbols: false))
                        ->required()
                        ->minLength(8)
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var Gathering $record */
                    $record = $this->getRecord();

                    DB::transaction(function () use ($data, $record): void {
                        $user = User::query()->create([
                            'name' => $data['name'],
                            'email' => $data['email'],
                            'phone' => filled($data['phone'] ?? null) ? VietnamesePhoneNumber::normalize($data['phone']) : null,
                            'password' => $data['password'],
                        ]);
                        Role::findOrCreate(User::ROLE_CUSTOMER);
                        $user->assignRole(User::ROLE_CUSTOMER);
                        $record->update(['user_id' => $user->id]);
                    });

                    // Form đang mở còn giữ chủ thiệp cũ (trống): không nạp lại thì lần Lưu sau sẽ gỡ khách ra.
                    $this->refreshFormData(['user_id']);

                    Notification::make()
                        ->title('Đã tạo tài khoản. Copy gửi khách (mật khẩu chỉ hiện lần này):')
                        ->body(new HtmlString(implode('<br>', array_map(e(...), [
                            'Trang quản lý: '.Filament::getPanel('customer')->getLoginUrl(),
                            'Đăng nhập: '.$data['email'],
                            'Mật khẩu: '.$data['password'],
                        ]))))
                        ->success()
                        ->persistent()
                        ->send();
                }),
            Actions\DeleteAction::make(),
        ];
    }

    protected function downloadQr(string $format): StreamedResponse
    {
        /** @var Gathering $record */
        $record = $this->getRecord();

        return GatheringResource::downloadQr(
            GatheringResource::invitationUrl($record),
            'qr-'.$record->slug,
            $format,
        );
    }
}
