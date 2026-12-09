<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('external_key', 160)->nullable()->unique()->after('code');
            $table->index(['owner_id', 'cooperation_month', 'status'], 'bookings_owner_month_status_idx');
            $table->index(['owner_id', 'status'], 'bookings_owner_status_idx');
            $table->index(['creator_id', 'owner_id'], 'bookings_creator_owner_idx');
        });

        Schema::table('videos', function (Blueprint $table) {
            $table->index(['booking_id', 'published_at'], 'videos_booking_published_idx');
        });

        Schema::create('sample_sheet_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('spreadsheet_id', 120)->index();
            $table->string('label', 120);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('content_hash', 64)->nullable()->index();
            $table->string('status', 32)->index();
            $table->json('stats')->nullable();
            $table->json('warnings')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['spreadsheet_id', 'owner_id', 'status'], 'sample_sync_source_owner_status_idx');
        });

        $this->seedSampleCatalogProducts();
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_sheet_sync_runs');

        Schema::table('videos', function (Blueprint $table) {
            $table->dropIndex('videos_booking_published_idx');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_owner_month_status_idx');
            $table->dropIndex('bookings_owner_status_idx');
            $table->dropIndex('bookings_creator_owner_idx');
            $table->dropUnique(['external_key']);
            $table->dropColumn('external_key');
        });
    }

    private function seedSampleCatalogProducts(): void
    {
        $now = now();

        $this->mergeProductAliases(
            'Forest Hair',
            'Cặp gội xả',
            '1737318631265699030',
            ['Gội Xả Gừng Bưởi', '1737318631265699030']
        );

        $this->mergeProductAliases(
            'Forest Hair',
            'Dầu ủ',
            '1729633393767450838',
            ['Dầu Ủ Rosemary Mint', '1729633393767450838', '1729558491167557846']
        );

        $existingYoneya = DB::table('products')
            ->where('brand', 'Yoneya')
            ->where('name', 'Kem ủ tóc')
            ->first();

        $yoneyaAliases = ['Kem ủ tóc tặng dầu dưỡng', 'Kem ủ tóc', '1731561764370549700', '1731022016370019268'];

        if (! $existingYoneya) {
            DB::table('products')->insert([
                'brand' => 'Yoneya',
                'name' => 'Kem ủ tóc',
                'sku' => '1731561764370549700',
                'sample_cost' => null,
                'aliases' => json_encode($yoneyaAliases, JSON_UNESCAPED_UNICODE),
                'is_active' => true,
                'sort' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $this->mergeProductAliases('Yoneya', 'Kem ủ tóc', '1731561764370549700', $yoneyaAliases);
        }
    }

    /**
     * @param  list<string>  $extraAliases
     */
    private function mergeProductAliases(string $brand, string $name, string $sku, array $extraAliases): void
    {
        $product = DB::table('products')->where('brand', $brand)->where('name', $name)->first();
        if (! $product) {
            return;
        }

        $current = json_decode((string) ($product->aliases ?? '[]'), true) ?: [];
        $merged = array_values(array_unique([...$current, ...$extraAliases]));

        DB::table('products')->where('id', $product->id)->update([
            'sku' => $product->sku ?: $sku,
            'aliases' => json_encode($merged, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }
};
