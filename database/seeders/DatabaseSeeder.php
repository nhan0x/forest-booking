<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use App\Modules\Payments\Infrastructure\Persistence\Payment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing', 'staging')) {
            throw new \RuntimeException('Mock seeder only runs locally or in tests.');
        }
        Product::forget();
        $data = json_decode(file_get_contents(database_path('seeders/data/mock-booking.json')), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data) {
            foreach ($data['users'] as $row) {
                User::firstOrCreate(['email' => $row['email']], [...$row, 'password' => Hash::make('ForestDemo!2026')]);
            }
            foreach ($data['bookings'] as $row) {
                $creator = Creator::firstOrCreate(['tiktok_id' => $row['creator']['tiktok_id']], [...$row['creator'], 'created_by' => User::where('email', $row['owner_email'])->firstOrFail()->id]);
                $owner = User::where('email', $row['owner_email'])->firstOrFail();
                unset($row['creator'],$row['owner_email']);
                $row['sample_products'] = array_values(array_filter(array_map(fn ($name) => Product::resolve($name), $row['sample_products'])));
                Booking::firstOrCreate(['code' => $row['code']], [...$row, 'creator_id' => $creator->id, 'owner_id' => $owner->id]);
            }
            foreach ($data['videos'] as $row) {
                $booking = Booking::where('code', $row['booking_code'])->firstOrFail();
                unset($row['booking_code']);
                $row['product_id'] = Product::resolve($row['product']);
                $row['source_product'] = $row['product'];
                unset($row['product']);
                Video::firstOrCreate(['video_key' => $row['video_key']], [...$row, 'booking_id' => $booking->id]);
            }
            foreach ($data['payments'] as $row) {
                $booking = Booking::where('code', $row['booking_code'])->firstOrFail();
                unset($row['booking_code']);
                Payment::firstOrCreate(['reference' => $row['reference']], [...$row, 'booking_id' => $booking->id, 'recorded_by' => User::where('role', 'finance')->firstOrFail()->id]);
            }
        });
    }
}
