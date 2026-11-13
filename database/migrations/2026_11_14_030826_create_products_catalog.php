<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the hard-coded product list into a catalog managers can edit, and maps the free-text names already in
 * the data (videos.product, bookings.sample_products) onto it. The original text stays in videos.source_product.
 */
return new class extends Migration
{
    /** @var list<array{brand: string, name: string, aliases: list<string>, sort: int}> */
    private const CATALOG = [
        ['brand' => 'Forest Hair', 'name' => 'Dầu ủ', 'aliases' => ['Dầu ủ', 'Dầu Ủ'], 'sort' => 1],
        ['brand' => 'Forest Hair', 'name' => 'Xịt mọc tóc', 'aliases' => ['Xịt', 'Xịt Mọc Tóc'], 'sort' => 2],
        ['brand' => 'Forest Hair', 'name' => 'Cặp gội xả', 'aliases' => ['Cặp gội xả', 'Gội xả'], 'sort' => 3],
        ['brand' => 'Forest Hair', 'name' => 'Combo ủ + xịt', 'aliases' => ['Combo ủ xịt', 'Dầu Ủ + Xịt Mọc Tóc'], 'sort' => 4],
        ['brand' => 'Forest Hair', 'name' => 'Chưa rõ sản phẩm', 'aliases' => ['Forest Hair'], 'sort' => 99],
        ['brand' => 'Yoneya', 'name' => 'Cặp gội xả', 'aliases' => ['Gội xả Yoneya'], 'sort' => 1],
        ['brand' => 'Yoneya', 'name' => 'Chưa rõ sản phẩm', 'aliases' => ['Yoneya'], 'sort' => 99],
    ];

    public function up(): void
    {
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('brand')->index();
            $t->string('name');
            $t->string('sku')->nullable();
            $t->unsignedBigInteger('sample_cost')->nullable();
            $t->json('aliases')->nullable();
            $t->boolean('is_active')->default(true)->index();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['brand', 'name']);
        });
        foreach (self::CATALOG as $row) {
            DB::table('products')->insert([...$row, 'aliases' => json_encode($row['aliases'], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('videos', function (Blueprint $t) {
            $t->foreignId('product_id')->nullable()->after('booking_id')->constrained()->nullOnDelete();
            $t->renameColumn('product', 'source_product');
        });
        Schema::table('videos', function (Blueprint $t) {
            $t->string('source_product')->nullable()->change();
        });

        $resolve = $this->resolver();
        foreach (DB::table('videos')->select('source_product')->distinct()->pluck('source_product') as $raw) {
            if ($id = $resolve($raw)) {
                DB::table('videos')->where('source_product', $raw)->update(['product_id' => $id]);
            }
        }
        foreach (DB::table('bookings')->select('id', 'sample_products')->get() as $booking) {
            $names = json_decode($booking->sample_products ?: '[]', true) ?: [];
            $ids = array_values(array_unique(array_filter(array_map(fn ($n) => is_int($n) ? $n : $resolve((string) $n), $names))));
            DB::table('bookings')->where('id', $booking->id)->update(['sample_products' => json_encode($ids)]);
        }
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('product_id');
            $t->renameColumn('source_product', 'product');
        });
        Schema::dropIfExists('products');
    }

    /**
     * Same matching rule as Product::resolve(), kept here so the migration does not depend on app code.
     */
    private function resolver(): Closure
    {
        $norm = fn (string $s) => trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($s)));
        $map = [];
        $byName = [];
        foreach (DB::table('products')->get() as $p) {
            foreach (json_decode($p->aliases, true) ?: [] as $alias) {
                $map[$norm($alias)] = $p->id;
            }
            $map[$norm($p->brand.' '.$p->name)] ??= $p->id;
            $byName[$norm($p->name)][] = $p->id;
        }
        foreach ($byName as $name => $ids) {
            if (count($ids) === 1) {
                $map[$name] ??= $ids[0];
            }
        }

        return fn (?string $raw) => $map[$norm((string) $raw)] ?? null;
    }
};
