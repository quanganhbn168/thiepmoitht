<?php

namespace App\Filament\Resources\GatheringResource\RelationManagers;

use App\Filament\Resources\GatheringResource;
use App\Models\GatheringGuest;
use App\Models\GatheringGuestGroup;
use App\Support\GatheringGuestExport;
use App\Support\VietnamesePhoneNumber;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            TextInput::make('phone')
                ->label('Số điện thoại')
                ->tel()
                ->maxLength(30),
            TextInput::make('organization')
                ->label('Đơn vị / Công ty')
                ->maxLength(255),
            $this->groupSelect(),
            TextInput::make('guest_count')
                ->label('Số người tham dự')
                ->numeric()
                ->minValue(1)
                ->maxValue(20)
                ->default(1),
            Textarea::make('review_note')
                ->label('Ghi chú cần xem lại')
                ->helperText('Chỉ người quản lý thấy, khách không thấy. Xem xong thì xoá trống.')
                ->rows(2)
                ->maxLength(500)
                ->columnSpanFull(),
            Section::make('Tuỳ chọn thêm')
                ->collapsed()
                ->compact()
                ->schema([
                    TextInput::make('greeting')
                        ->label('Cách gọi khác tên')
                        ->helperText('Điền thì thiệp và lời mời dùng cách gọi này thay cho tên khách.'),
                    TextInput::make('code')
                        ->label('Mã link')
                        ->placeholder('Để trống: hệ thống tự tạo')
                        ->helperText('Đổi mã thì link và QR đã gửi khách sẽ không mở được nữa.')
                        ->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->unique(
                            table: GatheringGuest::class,
                            column: 'code',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('gathering_id', $this->getOwnerRecord()->getKey()),
                        )
                        ->validationMessages(['unique' => 'Mã link này đã có khách khác dùng. Đổi mã khác, ví dụ thêm số ở cuối.'])
                        ->maxLength(255),
                    Textarea::make('note')
                        ->label('Lời nhắn / lời chúc')
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    /**
     * Ô chọn nhóm, có nút tạo nhóm mới ngay tại chỗ. Chỉ nhận nhóm của thiệp đang mở.
     */
    private function groupSelect(): Select
    {
        return Select::make('guest_group_id')
            ->label('Nhóm khách')
            ->placeholder('Chưa phân nhóm')
            ->options(fn (): array => $this->getOwnerRecord()->guestGroups()->orderBy('name')->pluck('name', 'id')->all())
            ->rule(fn (): Exists => Rule::exists('gathering_guest_groups', 'id')->where('gathering_id', $this->getOwnerRecord()->getKey()))
            ->createOptionForm([
                TextInput::make('name')->label('Tên nhóm mới')->required()->maxLength(100),
            ])
            ->createOptionUsing(fn (array $data): int => $this->getOwnerRecord()->guestGroups()
                ->firstOrCreate(['name' => Str::squish($data['name'])])->getKey());
    }

    /**
     * @return array<int|string, string>
     */
    private function groupFilterOptions(): array
    {
        return $this->getOwnerRecord()->guestGroups()->withCount('guests')->orderBy('name')->get()
            ->mapWithKeys(fn (GatheringGuestGroup $group): array => [$group->id => $group->name.' ('.$group->guests_count.')'])
            ->all() + ['none' => 'Chưa phân nhóm'];
    }

    /**
     * Lưu cửa sổ "Quản lý nhóm": đổi tên, thêm nhóm, xoá những nhóm đã hiện ra mà bị gỡ khỏi danh sách.
     *
     * @param  array{groups?: array<array{id?: int|string|null, name: string}>, shown_ids?: array<int>}  $data
     */
    private function saveGroups(array $data): void
    {
        $rows = collect($data['groups'] ?? []);
        $removed = array_diff($data['shown_ids'] ?? [], $rows->pluck('id')->filter()->all());

        DB::transaction(function () use ($rows, $removed): void {
            $this->getOwnerRecord()->guestGroups()->whereKey($removed)->delete();

            foreach ($rows as $row) {
                $name = ['name' => Str::squish($row['name'])];

                filled($row['id'] ?? null)
                    ? $this->getOwnerRecord()->guestGroups()->whereKey($row['id'])->update($name)
                    : $this->getOwnerRecord()->guestGroups()->create($name);
            }
        });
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

    /**
     * Lọc theo việc cần làm, kèm số lượng, thay cho dãy ô thống kê và bộ lọc phải bấm mở.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        // Số đếm lấy lúc vẽ (closure), không lấy trước khi chạy thao tác, để copy xong là số đổi ngay.
        $count = fn (string $key): \Closure => fn (): int => $this->getOwnerRecord()->guestStats()[$key];

        return [
            'all' => Tab::make('Tất cả')->badge($count('total'))->badgeColor('gray'),
            'unsent' => Tab::make('Chưa gửi')->badge($count('unsent'))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->awaitingInvitation()),
            'sent' => Tab::make('Đã gửi')->badge($count('sent'))->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('invited_at')),
            'attending' => Tab::make('Sẽ đến')->badge($count('attending'))->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rsvp_status', 'attending')),
            'declined' => Tab::make('Báo vắng')->badge($count('declined'))->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rsvp_status', 'declined')),
            'review' => Tab::make('Cần xem lại')->badge($count('review'))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('review_note')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('group'))
            // Trang khách mời của khách hàng đã có tiêu đề riêng.
            ->heading(Filament::getCurrentPanel()?->getId() === 'customer' ? null : static::$title)
            ->searchPlaceholder('Tìm tên, công ty, số điện thoại')
            ->emptyStateHeading('Không có khách nào ở đây')
            ->emptyStateDescription('Đổi mục lọc phía trên, hoặc bấm “Thêm khách”.')
            // Xếp theo dòng thay vì nhiều cột: trên điện thoại không phải kéo ngang.
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('name')
                            ->searchable(['name', 'review_note', 'organization', 'phone'])
                            ->weight('bold')
                            ->wrap(),
                        TextColumn::make('details')
                            ->state(fn (GatheringGuest $record): string => implode(' · ', array_filter([
                                $record->group?->name, $record->organization, $record->phone,
                            ])))
                            ->size('sm')
                            ->color('gray')
                            ->wrap(),
                        TextColumn::make('review_note')
                            ->size('xs')
                            ->color('warning')
                            ->icon('heroicon-m-exclamation-triangle')
                            ->wrap(),
                        TextColumn::make('wish')
                            ->state(fn (GatheringGuest $record): ?string => $record->rsvp_status !== 'pending' && filled($record->note) ? '“'.$record->note.'”' : null)
                            ->size('sm')
                            ->wrap(),
                    ])->space(1),
                    TextColumn::make('invited_state')
                        ->badge()
                        ->state(fn (GatheringGuest $record): string => match (true) {
                            $record->rsvp_status === 'attending' => 'Sẽ đến · '.$record->guest_count.' người',
                            $record->rsvp_status === 'declined' => 'Báo vắng',
                            $record->invited_at !== null => 'Đã gửi',
                            default => 'Chưa gửi',
                        })
                        ->color(fn (GatheringGuest $record): string => match (true) {
                            $record->rsvp_status === 'attending' => 'success',
                            $record->rsvp_status === 'declined' => 'danger',
                            $record->invited_at !== null => 'info',
                            default => 'gray',
                        })
                        ->tooltip(fn (GatheringGuest $record): ?string => $record->invited_at ? 'Gửi lúc '.$record->invited_at->format('H:i d/m/Y') : null)
                        ->grow(false),
                ]),
            ])
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->filtersTriggerAction(fn (Action $action): Action => $action->button()->label('Lọc nhóm')->color('gray')
                // Filament luôn gắn số bộ lọc, kể cả số 0; trang khách ẩn số đó khi chưa lọc.
                ->extraAttributes(fn (): array => blank($this->getTableFilterState('group')['value'] ?? null) ? ['data-no-filter' => true] : []))
            ->filters([
                SelectFilter::make('group')
                    ->label('Nhóm khách')
                    ->placeholder('Tất cả')
                    ->options($this->groupFilterOptions(...))
                    // Filament chốt danh sách trước khi chạy thao tác; tính lại lúc vẽ để nhóm vừa tạo hiện ra ngay.
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field->options($this->groupFilterOptions(...)))
                    ->query(fn (Builder $query, array $data): Builder => match (true) {
                        blank($data['value'] ?? null) => $query,
                        $data['value'] === 'none' => $query->whereNull('guest_group_id'),
                        default => $query->where('guest_group_id', $data['value']),
                    }),
            ])
            ->headerActions([
                Action::make('quick_add')
                    ->label('Thêm khách')
                    ->icon('heroicon-o-plus')
                    ->after(fn () => $this->dispatch('guests-updated'))
                    ->modalHeading('Thêm khách mời')
                    ->modalDescription('Mỗi người một dòng. Mỗi khách tự có một link thiệp riêng.')
                    ->modalSubmitActionLabel('Thêm vào danh sách')
                    ->form([
                        Textarea::make('guest_names')
                            ->label('Danh sách khách mời')
                            ->placeholder("Nguyễn Văn An\nTrần Thị Bình\nLê Minh Cường")
                            ->rows(10)
                            ->required()
                            ->helperText('Có thể paste trực tiếp từ Excel hoặc Zalo. Dòng trống sẽ được bỏ qua.'),
                        $this->groupSelect(),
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
                                'guest_group_id' => $data['guest_group_id'] ?? null,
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

                ActionGroup::make([
                    CreateAction::make()
                        ->label('Thêm một khách')
                        ->modalHeading('Thêm một khách')
                        ->icon('heroicon-o-user-plus')
                        ->after(fn () => $this->dispatch('guests-updated')),

                    Action::make('manage_groups')
                        ->label('Quản lý nhóm')
                        ->icon('heroicon-o-rectangle-stack')
                        ->color('gray')
                        ->modalHeading('Nhóm khách')
                        ->modalDescription('Xoá nhóm không xoá khách: khách trong nhóm đó chuyển thành chưa phân nhóm.')
                        ->modalSubmitActionLabel('Lưu nhóm')
                        ->modalWidth('lg')
                        ->fillForm(function (): array {
                            $groups = $this->getOwnerRecord()->guestGroups()->withCount('guests')->orderBy('name')->get();

                            return [
                                'groups' => $groups->map->only(['id', 'name', 'guests_count'])->all(),
                                'shown_ids' => $groups->modelKeys(),
                            ];
                        })
                        ->form([
                            Hidden::make('shown_ids'),
                            Repeater::make('groups')
                                ->hiddenLabel()
                                ->schema([
                                    Hidden::make('id'),
                                    Hidden::make('guests_count'),
                                    TextInput::make('name')
                                        ->label('Tên nhóm')
                                        ->suffix(fn (Get $get): string => (int) $get('guests_count').' khách')
                                        ->required()
                                        ->maxLength(100)
                                        ->distinct(),
                                ])
                                ->defaultItems(0)
                                ->reorderable(false)
                                ->addActionLabel('Thêm nhóm'),
                        ])
                        ->action(function (array $data): void {
                            $this->saveGroups($data);
                            Notification::make()->title('Đã lưu nhóm khách')->success()->send();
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
                ])
                    ->label('Việc khác')
                    ->icon('heroicon-m-chevron-down')
                    ->iconPosition(IconPosition::After)
                    ->color('gray')
                    ->button(),
            ])
            ->actions([
                Action::make('copy_invitation')
                    ->label('Copy lời mời')
                    ->icon('heroicon-o-clipboard-document')
                    ->button()
                    ->size('sm')
                    // Khách đã gửi hoặc đã phản hồi thì nút nhạt đi, nhìn là biết còn ai chưa làm.
                    ->color(fn (GatheringGuest $record): string => $record->invited_at || $record->rsvp_status !== 'pending' ? 'gray' : 'primary')
                    ->tooltip('Chép lời mời kèm link riêng để dán vào Zalo, và đánh dấu khách này đã gửi')
                    ->alpineClickHandler(fn (GatheringGuest $record): string => 'window.navigator.clipboard.writeText('
                        .Js::from($this->getOwnerRecord()->invitationMessage($record))
                        .').then(() => { new FilamentNotification().title('.Js::from('Đã chép lời mời '.$record->name)
                        .').success().send(); $wire.markInvited('.(int) $record->getKey().') })'),
                Action::make('zalo')
                    ->label('Zalo')
                    ->icon('heroicon-o-chat-bubble-oval-left-ellipsis')
                    ->button()
                    ->size('sm')
                    ->color('gray')
                    ->tooltip('Mở Zalo của số này để dán lời mời')
                    ->url(fn (GatheringGuest $record): string => 'https://zalo.me/'.VietnamesePhoneNumber::normalize($record->phone))
                    ->openUrlInNewTab()
                    ->visible(fn (GatheringGuest $record): bool => VietnamesePhoneNumber::isValid($record->phone)),
                ActionGroup::make([
                    EditAction::make()->label('Sửa thông tin')->modalHeading('Sửa thông tin khách')
                        ->after(fn () => $this->dispatch('guests-updated')),
                    Action::make('open_invitation')
                        ->label('Xem thiệp của khách này')
                        ->icon('heroicon-o-eye')
                        ->color('gray')
                        ->url(fn (GatheringGuest $record): string => $this->getOwnerRecord()->publicUrl($record))
                        ->openUrlInNewTab(),
                    Action::make('toggle_invited')
                        ->label(fn (GatheringGuest $record): string => $record->invited_at ? 'Bỏ đánh dấu đã gửi' : 'Đánh dấu đã gửi')
                        ->icon(fn (GatheringGuest $record): string => $record->invited_at ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                        ->color('gray')
                        ->action(function (GatheringGuest $record): void {
                            $record->update(['invited_at' => $record->invited_at ? null : now()]);
                            $this->dispatch('guests-updated');
                        }),
                    Action::make('mark_reviewed')
                        ->label('Đã xem lại xong')
                        ->icon('heroicon-o-shield-check')
                        ->color('gray')
                        ->visible(fn (GatheringGuest $record): bool => filled($record->review_note))
                        ->action(function (GatheringGuest $record): void {
                            $record->update(['review_note' => null]);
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
                    DeleteAction::make()->label('Xoá khách')->after(fn () => $this->dispatch('guests-updated')),
                ])->tooltip('Việc khác'),
            ])
            ->bulkActions([
                BulkAction::make('assign_group')
                    ->label('Chuyển nhóm')
                    ->icon('heroicon-o-rectangle-stack')
                    ->modalWidth('md')
                    ->modalSubmitActionLabel('Chuyển')
                    ->form([$this->groupSelect()->helperText('Để trống là bỏ khách khỏi nhóm.')])
                    ->action(function (Collection $records, array $data): void {
                        $this->getOwnerRecord()->guests()->whereKey($records->modelKeys())
                            ->update(['guest_group_id' => $data['guest_group_id'] ?? null]);
                        Notification::make()->title('Đã chuyển nhóm '.$records->count().' khách')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            // Không xếp theo created_at: khách nhập cùng lúc trùng giờ, sang trang sẽ lặp hoặc sót người.
            ->defaultSort('id', 'desc');
    }
}
