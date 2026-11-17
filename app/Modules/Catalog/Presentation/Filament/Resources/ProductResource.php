<?php

namespace App\Modules\Catalog\Presentation\Filament\Resources;

use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Shared\Forms\MoneyInput;
use App\Shared\Money;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationLabel = 'Sản phẩm';

    protected static ?string $modelLabel = 'sản phẩm';

    protected static ?string $pluralModelLabel = 'Sản phẩm';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 0;

    protected static string|\UnitEnum|null $navigationGroup = 'Quản trị';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('brand')->label('Thương hiệu')->required()->maxLength(100)
                ->datalist(fn () => Product::distinct()->orderBy('brand')->pluck('brand')->all())->helperText('Chọn có sẵn hoặc gõ thương hiệu mới.'),
            TextInput::make('name')->label('Tên sản phẩm')->required()->maxLength(150)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get) => $rule->where('brand', $get('brand')))
                ->validationMessages(['unique' => 'Thương hiệu này đã có sản phẩm cùng tên.']),
            TextInput::make('sku')->label('Mã SKU')->maxLength(100),
            MoneyInput::make('sample_cost')->label('Giá vốn một bộ mẫu')->helperText('Để tính chi phí mẫu gửi KOC (không bắt buộc).'),
            TagsInput::make('aliases')->label('Tên cũ trong Sheet')->placeholder('Gõ rồi Enter')->columnSpanFull()
                ->helperText('Các cách nhân viên hay ghi tên sản phẩm này trong Google Sheets. Khi nhập file, các tên này tự gộp về sản phẩm này.'),
            Toggle::make('is_active')->label('Đang book')->default(true)->helperText('Tắt để ẩn khỏi các ô chọn. Video cũ vẫn giữ sản phẩm.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('brand')->label('Thương hiệu')->badge()->color('gray')->sortable(),
            TextColumn::make('name')->label('Sản phẩm')->weight('medium')->searchable()->description(fn (Product $r) => $r->sku),
            TextColumn::make('aliases')->label('Tên cũ trong Sheet')->badge()->color('info')->placeholder('—'),
            TextColumn::make('sample_cost')->label('Giá vốn mẫu')->formatStateUsing(fn ($state) => Money::format($state))->placeholder('—'),
            TextColumn::make('videos_count')->counts('videos')->label('Số video')->numeric()->sortable(),
            ToggleColumn::make('is_active')->label('Đang book')->disabled(fn () => auth()->user()->role !== 'manager'),
        ])->filters([
            SelectFilter::make('brand')->label('Thương hiệu')->options(fn () => Product::distinct()->orderBy('brand')->pluck('brand', 'brand')),
            TernaryFilter::make('is_active')->label('Trạng thái')->trueLabel('Đang book')->falseLabel('Đã ẩn'),
        ])->recordActions([EditAction::make()->label('Sửa')])
            ->defaultSort(fn (Builder $query) => $query->orderBy('brand')->orderBy('sort')->orderBy('name'))
            ->paginated(false)->striped();
    }

    public static function getPages(): array
    {
        return ['index' => ProductResource\Pages\ManageProducts::route('/')];
    }
}
