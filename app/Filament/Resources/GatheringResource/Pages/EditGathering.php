<?php

namespace App\Filament\Resources\GatheringResource\Pages;

use App\Filament\Resources\GatheringResource;
use App\Models\Gathering;
use App\Support\InvitationQr;
use Filament\Actions;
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
