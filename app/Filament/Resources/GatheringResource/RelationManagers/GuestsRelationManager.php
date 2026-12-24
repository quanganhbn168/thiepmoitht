<?php

namespace App\Filament\Resources\GatheringResource\RelationManagers;

use App\Filament\Resources\GatheringResource;
use App\Models\GatheringGuest;
use App\Support\GatheringGuestExport;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class GuestsRelationManager extends RelationManager
{
    protected static string $relationship = 'guests';

    protected static ?string $title = 'Khách mời & link cá nhân';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')
                ->label('Tên khách mời')
                ->required()
                ->maxLength(255),
            TextInput::make('code')
                ->label('Mã link')
                ->placeholder('Để trống: hệ thống tự tạo')
                ->helperText('Tự tạo từ tên kèm 6 ký tự ngẫu nhiên để người lạ không đoán được. Đổi mã thì link và QR đã gửi khách sẽ không mở được nữa.')
                ->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->unique(
                    table: GatheringGuest::class,
                    column: 'code',
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('gathering_id', $this->getOwnerRecord()->getKey()),
                )
                ->validationMessages(['unique' => 'Mã link này đã có khách khác dùng. Đổi mã khác, ví dụ thêm số ở cuối.'])
                ->maxLength(255),
            TextInput::make('greeting')
                ->label('Lời xưng hô riêng')
                ->placeholder('VD: Anh Tuấn thân mến,'),
            TextInput::make('phone')
                ->label('Số điện thoại')
                ->tel()
                ->maxLength(30),
            TextInput::make('organization')
                ->label('Đơn vị / Công ty')
                ->maxLength(255),
            TextInput::make('guest_count')
                ->label('Số người tham dự')
                ->numeric()
                ->minValue(1)
                ->maxValue(20)
                ->default(1),
            Textarea::make('note')
                ->label('Lời nhắn riêng')
                ->placeholder('VD: Cả nhóm mong chờ màn karaoke của ông đấy!')
                ->rows(3)
                ->columnSpanFull(),
        ])->columns(2);
    }

    /**
     * Trình duyệt gọi sau khi chép lời mời thành công. Chỉ tìm trong khách của thiệp đang mở,
     * và giữ thời điểm gửi đầu tiên khi copy lại.
     */
    public function markInvited(int $guestId): void
    {
        $this->getOwnerRecord()->guests()->whereKey($guestId)->whereNull('invited_at')->update(['invited_at' => now()]);
        $this->dispatch('guests-updated');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Khách mời')->searchable()->weight('bold'),
                TextColumn::make('code')->label('Mã link')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invited_state')
                    ->label('Gửi thiệp')
                    ->badge()
                    ->state(fn (GatheringGuest $record): string => match (true) {
                        $record->invited_at !== null => 'Đã gửi',
                        $record->rsvp_status !== 'pending' => 'Tự xác nhận',
                        default => 'Chưa gửi',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Đã gửi' => 'success', 'Tự xác nhận' => 'info', default => 'warning',
                    })
                    ->tooltip(fn (GatheringGuest $record): ?string => $record->invited_at?->format('H:i d/m/Y')),
                TextColumn::make('rsvp_status')->label('Phản hồi')->badge()->color(fn (string $state): string => match ($state) {
                    'attending' => 'success', 'declined' => 'danger', default => 'gray',
                })->formatStateUsing(fn (string $state): string => match ($state) {
                    'attending' => 'Có mặt', 'declined' => 'Vắng mặt', default => 'Chưa phản hồi',
                }),
                TextColumn::make('organization')->label('Đơn vị')->searchable()->toggleable(),
                TextColumn::make('guest_count')->label('Số người')->toggleable(),
                TextColumn::make('phone')->label('SĐT')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('note')->label('Lời nhắn / lời chúc')->limit(60)->tooltip(fn (GatheringGuest $record): ?string => $record->note)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('responded_at')->label('Phản hồi lúc')->dateTime('H:i d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invitation_url')
                    ->label('Link mời riêng')
                    ->state(fn (GatheringGuest $record): string => $this->getOwnerRecord()->publicUrl($record))
                    ->copyable()
                    ->copyMessage('Đã chép link mời riêng')
                    ->url(fn (GatheringGuest $record): string => $this->getOwnerRecord()->publicUrl($record))
                    ->openUrlInNewTab(),
            ])
            ->filters([
                SelectFilter::make('invited')
                    ->label('Gửi thiệp')
                    ->placeholder('Tất cả')
                    ->options(['sent' => 'Đã gửi', 'unsent' => 'Chưa gửi'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'sent' => $query->whereNotNull('invited_at'),
                        'unsent' => $query->awaitingInvitation(),
                        default => $query,
                    }),
            ])
            ->headerActions([
                Action::make('quick_add')
                    ->label('Nhập danh sách nhanh')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->color('success')
                    ->modalHeading('Nhập danh sách khách mời')
                    ->modalDescription('Mỗi người một dòng. Hệ thống tự tạo mã và link mời riêng cho từng người.')
                    ->modalSubmitActionLabel('Tạo danh sách khách mời')
                    ->form([
                        Textarea::make('guest_names')
                            ->label('Danh sách khách mời')
                            ->placeholder("Nguyễn Văn An\nTrần Thị Bình\nLê Minh Cường")
                            ->rows(18)
                            ->required()
                            ->helperText('Có thể paste trực tiếp từ Excel hoặc Zalo. Dòng trống sẽ được bỏ qua.'),
                        Checkbox::make('allow_duplicates')
                            ->label('Vẫn thêm tên trùng')
                            ->helperText('Bình thường tên đã có sẽ được bỏ qua. Tích ô này khi có hai người trùng tên thật.'),
                    ])
                    ->action(function (array $data): void {
                        $names = collect(preg_split('/\R/u', (string) $data['guest_names']))
                            ->map(function (string $line): string {
                                $name = trim($line);

                                return trim((string) preg_replace('/^(?:[-*•]|\d+[.)])\s*/u', '', $name));
                            })
                            ->filter()
                            ->values();

                        if ($names->isEmpty()) {
                            Notification::make()
                                ->title('Chưa có tên khách mời hợp lệ')
                                ->warning()
                                ->send();

                            return;
                        }

                        $skipped = collect();

                        if (! ($data['allow_duplicates'] ?? false)) {
                            // So tên không phân biệt hoa thường và khoảng trắng thừa; dấu tiếng Việt thì có phân biệt.
                            $key = fn (string $name): string => Str::lower(Str::squish($name));
                            $seen = $this->getOwnerRecord()->guests()->pluck('name')
                                ->mapWithKeys(fn (string $name): array => [$key($name) => true])
                                ->all();

                            [$names, $skipped] = $names->partition(function (string $name) use ($key, &$seen): bool {
                                $isNew = ! isset($seen[$key($name)]);
                                $seen[$key($name)] = true;

                                return $isNew;
                            });
                        }

                        $this->getOwnerRecord()->guests()->createMany(
                            $names->map(fn (string $name): array => [
                                'name' => $name,
                                'rsvp_status' => 'pending',
                            ])->values()->all()
                        );

                        $title = $names->isEmpty()
                            ? 'Không thêm khách nào: tất cả đều đã có'
                            : 'Đã tạo '.$names->count().' khách mời';

                        if ($skipped->isEmpty()) {
                            Notification::make()
                                ->title($title)
                                ->body('Mỗi người đã có một link mời riêng để copy và gửi.')
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title($title)
                            ->body(e('Bỏ qua '.$skipped->count().' tên trùng: '.$skipped->take(10)->implode(', ')
                                .($skipped->count() > 10 ? '…' : '')
                                .'. Nếu là hai người khác nhau, nhập lại và tích “Vẫn thêm tên trùng”.'))
                            ->warning()
                            ->persistent()
                            ->send();
                    }),

                Action::make('export_guests')
                    ->label('Xuất Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->tooltip('Tải danh sách khách mời kèm link mời riêng và phản hồi')
                    ->action(fn (): StreamedResponse => GatheringGuestExport::download($this->getOwnerRecord())),

                Action::make('google_sheets')
                    ->label('Google Sheets')
                    ->icon('heroicon-o-table-cells')
                    ->color('gray')
                    ->modalHeading('Đưa danh sách sang Google Sheets')
                    ->modalWidth('md')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng')
                    ->modalContent(fn () => view('filament.components.google-sheets-export', [
                        'table' => GatheringGuestExport::clipboardTable($this->getOwnerRecord()),
                        'count' => $this->getOwnerRecord()->guests()->count(),
                    ])),

                CreateAction::make()->label('Thêm từng khách'),
            ])
            ->actions([
                Action::make('copy_invitation')
                    ->label('Copy lời mời')
                    ->icon('heroicon-o-clipboard-document')
                    ->color('success')
                    ->tooltip('Chép lời mời kèm link riêng để dán vào Zalo, và đánh dấu khách này đã gửi')
                    ->alpineClickHandler(fn (GatheringGuest $record): string => 'window.navigator.clipboard.writeText('
                        .Js::from($this->getOwnerRecord()->invitationMessage($record))
                        .').then(() => { new FilamentNotification().title('.Js::from('Đã chép lời mời '.$record->name)
                        .').success().send(); $wire.markInvited('.(int) $record->getKey().') })'),
                ActionGroup::make([
                    Action::make('toggle_invited')
                        ->label(fn (GatheringGuest $record): string => $record->invited_at ? 'Bỏ đánh dấu đã gửi' : 'Đánh dấu đã gửi')
                        ->icon(fn (GatheringGuest $record): string => $record->invited_at ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                        ->color('gray')
                        ->action(function (GatheringGuest $record): void {
                            $record->update(['invited_at' => $record->invited_at ? null : now()]);
                            $this->dispatch('guests-updated');
                        }),
                    Action::make('download_guest_qr')
                        ->label('Tải QR riêng')
                        ->icon('heroicon-o-qr-code')
                        ->color('gray')
                        ->tooltip('Tải mã QR mở đúng link mời riêng của khách này')
                        ->action(fn (GatheringGuest $record): StreamedResponse => GatheringResource::downloadQr(
                            $this->getOwnerRecord()->publicUrl($record),
                            'qr-'.$this->getOwnerRecord()->slug.'-'.$record->code,
                            'png',
                        )),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ], position: ActionsPosition::BeforeColumns)
            ->defaultSort('created_at', 'desc');
    }
}
