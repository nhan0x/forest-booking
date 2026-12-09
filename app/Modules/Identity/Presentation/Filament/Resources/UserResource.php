<?php

namespace App\Modules\Identity\Presentation\Filament\Resources;

use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static ?string $navigationLabel = 'Tài khoản';

    protected static ?string $modelLabel = 'tài khoản';

    protected static ?string $pluralModelLabel = 'Tài khoản';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    protected static string|\UnitEnum|null $navigationGroup = 'Quản trị';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Họ tên')->required()->maxLength(255),
            TextInput::make('zalo_name')->label('Tên Zalo')->maxLength(255)->placeholder('Nếu khác họ tên'),
            TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true)->maxLength(255),
            Select::make('role')->label('Quyền')->options(['manager' => 'Quản lý', 'staff' => 'Nhân viên', 'finance' => 'Kế toán'])->default('staff')->required()->in(['manager', 'staff', 'finance']),
            Toggle::make('is_active')->label('Hoạt động')->default(true),
            TextInput::make('password')->label('Mật khẩu')->password()->revealable()->minLength(12)->maxLength(255)->required(fn (string $operation): bool => $operation === 'create')->dehydrated(fn (?string $state): bool => filled($state))->placeholder('Tối thiểu 12 ký tự'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Họ tên')->weight('medium')->searchable(),
            TextColumn::make('zalo_name')->label('Zalo')->placeholder('—')->searchable(),
            TextColumn::make('email')->label('Email')->searchable(),
            TextColumn::make('role')->label('Quyền')->formatStateUsing(fn (string $state): string => ['manager' => 'Quản lý', 'staff' => 'Nhân viên', 'finance' => 'Kế toán'][$state] ?? $state)->badge(),
            IconColumn::make('is_active')->label('Hoạt động')->boolean(),
        ])->recordActions([EditAction::make()->label('Sửa')->iconButton()->tooltip('Sửa')->slideOver()])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => UserResource\Pages\ManageUsers::route('/')];
    }
}
