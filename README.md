# Forest Booking

Bản demo nội bộ bằng PHP 8.5, Laravel 13, Filament 5 và MariaDB. Code chia module theo nghiệp vụ, theo hướng modular monolith và DDD thực dụng.

## Xem demo trên máy này

Mở `http://127.0.0.1:8000/admin`. Nếu server đã tắt, chạy `python3 scripts/dev.py` hoặc mở `Start Forest Booking.command`.

| Vai trò | Email | Mật khẩu demo |
|---|---|---|
| Quản lý | admin@forest.test | ForestDemo!2026 |
| Nhân viên | thao@forest.test | ForestDemo!2026 |
| Nhân viên | ngan@forest.test | ForestDemo!2026 |
| Nhân viên | nhu@forest.test | ForestDemo!2026 |
| Kế toán | finance@forest.test | ForestDemo!2026 |

Dữ liệu giả lập nằm trong `database/seeders/data/mock-booking.json`. Không có dữ liệu cá nhân thật. Các link video mẫu dùng example.com. Có một clip ngày 03/12/2026 để kiểm tra trường hợp trả bù đợt tháng 11, đây là tình huống giả lập có chủ đích.

## Chức năng hiện có

- Hợp tác: tạo mã cố định, chọn KOC, người phụ trách, tháng, số clip, phí cả đợt/mỗi clip, mẫu gửi và ngày gửi tự lưu.
- Video: chọn đợt, ngày đăng thực tế, sản phẩm, mã ads; kiểm tra trùng ID video đầy đủ. Link rút gọn cần mở và lấy URL TikTok đầy đủ trước khi nhập.
- Thanh toán: ghi từng khoản thực trả, ngày và mã giao dịch; tính dư nợ, chặn nhập vượt. Chỉ quản lý/kế toán được ghi nhận; chưa có nghiệp vụ điều chỉnh/hoàn tiền.
- Tổng quan: lọc tháng và nhân viên; đếm KOC duy nhất, clip theo tháng đăng; đợt và dư nợ theo nhóm tháng hợp tác. Các khoản chưa rõ phí được tách khỏi tổng tiền.
- Cảnh báo gửi mẫu đủ ba ngày chưa có video, thiếu mã ads, chưa rõ phí.
- Nhân viên chỉ thấy dữ liệu được giao; quản lý/kế toán thấy toàn đội. Chính sách quyền áp dụng tại máy chủ.
- Lịch sử thay đổi booking, video, KOC và thanh toán được ghi trong audit_logs; chưa có màn hình duyệt nhật ký.
- Dashboard và bảng lấy lại dữ liệu mỗi 15 giây. Chưa dùng WebSocket.

## Module

`app/Modules/{Identity,Creators,Booking,Content,Payments,Reporting}` là ranh giới nghiệp vụ dự kiến; tài khoản hiện dùng model User và policies trong các module. Domain chứa quy tắc tính tiền độc lập; Application chứa các use case ghi dữ liệu và truy vấn báo cáo; Infrastructure/Persistence chứa Eloquent; Presentation/Filament chứa giao diện. Chưa thêm tầng Repository cho các thao tác CRUD đơn giản.

## Cài trên môi trường khác

Cần PHP >= 8.3 cùng extensions theo composer.lock, Composer và MariaDB. Bản thử nghiệm thực tế đang dùng MariaDB 13.0.2 tại cổng 3307, tách khỏi MySQL có sẵn trên máy.

```sh
composer install
cp .env.example .env
# Tạo database/user MariaDB và cấu hình DB_* trong .env
php artisan key:generate
php artisan migrate
php artisan filament:assets
# Chỉ nạp dữ liệu giả khi APP_ENV=local hoặc testing:
php artisan db:seed
php artisan serve --host=127.0.0.1 --port=8000
```

Không cần Node để chạy giao diện này: dùng assets Filament đã biên dịch và public/css/forest.css. Trên máy hiện tại, `./php-local` thay cho `php` để dùng thư viện FreeType tương thích macOS; cấu hình local nằm trong .runtime và work, không dùng cho production.

## Kiểm tra

```sh
./php-local vendor/bin/phpunit
./php-local vendor/bin/pint --dirty --format agent
```

Tests dùng SQLite in-memory, không thay dữ liệu demo MariaDB. Migration và seed đã chạy trực tiếp trên MariaDB. Có kiểm tra phân quyền, các màn hình, thao tác modal Filament, clip bù, phí cả đợt/mỗi clip, ngày gửi, link trùng và thanh toán từng phần/vượt dư nợ.

## Bước tiếp theo

Nhập Sheets thật qua vùng staging và bảng mapping sau khi duyệt giao diện. Chưa kết nối Seller Center; chưa public internet. Khi triển khai thật cần cấu hình hosting, HTTPS, tài khoản riêng, backup và giám sát. Không chạy seeder demo trên dữ liệu thật. Việc phân bổ phí cả đợt theo tháng đăng chưa được chốt nên chưa tự chia phí theo clip.
