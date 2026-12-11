<?php

namespace App\Filament\Resources\GatheringResource\Pages;

use App\Filament\Resources\GatheringResource;
use App\Models\Gathering;
use App\Support\CustomDomainVerifier;
use App\Support\InvitationQr;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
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
