<?php

namespace App\Modules\Creators\Presentation\Filament\Resources;

use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CreatorResource extends Resource
{
    protected static ?string $model = Creator::class;

    protected static ?string $navigationLabel = 'Danh bạ KOC';

    protected static ?string $modelLabel = 'danh bạ koc';

    protected static ?string $pluralModelLabel = 'Danh bạ KOC';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên KOC')->required()->maxLength(255),
            TextInput::make('tiktok_id')->label('ID TikTok')->required()->maxLength(255)->regex('/^[a-zA-Z0-9._]+$/')->unique(ignoreRecord: true)->helperText('Không nhập @ hoặc đường dẫn.'),
            Textarea::make('contact')->label('SĐT và địa chỉ')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Tên KOC')->searchable(),
            TextColumn::make('tiktok_id')->label('ID TikTok')->searchable()->copyable(),
            TextColumn::make('contact')->label('Liên hệ')->limit(65)->wrap(),
            TextColumn::make('bookings_count')->counts('bookings')->label('Số đợt'),
        ])->recordActions([EditAction::make()->label('Sửa')])->defaultSort('id', 'desc')->striped();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(auth()->user()->role === 'staff', fn ($q) => $q->where(fn ($q) => $q->where('created_by', auth()->id())->orWhereHas('bookings', fn ($b) => $b->where('owner_id', auth()->id()))));
    }

    public static function getPages(): array
    {
        return ['index' => CreatorResource\Pages\ManageCreators::route('/')];
    }
}
