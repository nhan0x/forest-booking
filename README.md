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

Mỗi người tự đổi mật khẩu ở trang Hồ sơ (bấm vào avatar góc phải).
| Kế toán | finance@forest.test | ForestDemo!2026 |

Dữ liệu giả lập nằm trong `database/seeders/data/mock-booking.json`. Không có dữ liệu cá nhân thật. Các link video mẫu dùng example.com. Có một clip ngày 03/12/2026 để kiểm tra trường hợp trả bù đợt tháng 11, đây là tình huống giả lập có chủ đích.

## Chức năng hiện có

- Hợp tác: tạo mã cố định, chọn KOC, người phụ trách, tháng, số clip, phí cả đợt/mỗi clip, mẫu gửi và ngày gửi tự lưu. Đợt mới bắt buộc nhập phí (0 = freecast) và chọn cách tính phí; đợt nhập từ Sheet còn thiếu phí vẫn sửa được các trường khác.
- Video: chọn đợt, ngày đăng thực tế, sản phẩm, mã ads; kiểm tra trùng theo ID video. Link rút gọn vt.tiktok.com được tự mở để lấy ID (chỉ gọi tới tên miền tiktok.com). Nút "Dán nhiều link" thêm nhiều video vào một đợt, bỏ qua link trùng và báo lại từng link lỗi.
- Đề xuất chi: nhân viên đề xuất (tự điền thông tin nhận tiền từ Sheet) → quản lý duyệt/từ chối có lý do → kế toán ghi "Đã chuyển" với mã giao dịch. Khoản đang chờ được trừ vào số có thể đề xuất nên không đề xuất trùng; số chuyển phải đúng số đã duyệt. Xuất Excel danh sách chuyển khoản đã duyệt.
- Thanh toán: sổ các khoản đã chuyển; ghi KOC hoàn tiền (trừ vào đã trả). Chi trực tiếp không qua đề xuất chỉ quản lý làm được.
- Doanh thu video: tải file .xlsx/.csv xuất từ Seller Center (cột link video + GMV + số món), chọn kỳ dữ liệu; khớp clip đã book theo ID video, giữ cả video ra đơn chưa có trong booking. Kỳ chồng nhau bị chặn để GMV không cộng hai lần.
- Sản phẩm (Quản trị): danh mục theo thương hiệu (Forest Hair, Yoneya…), quản lý thêm sản phẩm mới, ẩn sản phẩm ngừng book (không xóa), ghi SKU và giá vốn mẫu. "Tên cũ trong Sheet" giúp file nhập tự gộp các cách ghi khác nhau ("Dầu Ủ", "dầu ủ") về một sản phẩm; tên lạ được đưa vào Dòng cần xử lý. Tên gốc từ Sheet vẫn giữ ở videos.source_product.
- Chi phí & hiệu quả: phí, đã trả, còn nợ, GMV, số món, ROAS, phí/món theo KOC, nhân viên, tháng, thương hiệu hoặc sản phẩm (sản phẩm: phí chia đều theo clip, là ước tính). Xuất Excel.
- Tổng quan: lọc tháng và nhân viên; đếm KOC duy nhất, clip theo tháng đăng; đợt và dư nợ theo nhóm tháng hợp tác. Các khoản chưa rõ phí được tách khỏi tổng tiền.
- Bước tiến độ tự tính cho mỗi đợt: chưa gửi mẫu → đã gửi mẫu → demo → đang air → đủ clip, chờ thanh toán → hoàn tất (đợt nhập từ Sheet chưa rõ thì ghi "Chưa rõ"). Hạn air mặc định 7 ngày sau ngày gửi mẫu, sửa được; quá hạn tô đỏ.
- Việc cần làm hôm nay: quá hạn, sắp đến hạn, nhắc KOC sau 3 ngày, chưa đặt hạn, demo, chờ thanh toán, chưa rõ phí, xin mã ads. Tự biến mất khi dữ liệu được cập nhật.
- Chống trùng KOC: khi tạo/sửa đợt, nếu nhân viên khác đang book KOC đó trong ±2 tháng hoặc KOC bị gắn "Không book", phải tích xác nhận; xác nhận được ghi vào ghi chú đợt.
- Hồ sơ KOC: số đợt, số clip, mức phí, đã trả, nhân viên từng làm, tỷ lệ air đúng hạn, số đợt gửi mẫu > 30 ngày chưa có clip; quản lý gắn nhãn Tin cậy / Không book.
- Cảnh báo gửi mẫu đủ ba ngày chưa có video, thiếu mã ads, chưa rõ phí.
- Nhân viên chỉ thấy dữ liệu được giao; quản lý/kế toán thấy toàn đội. Chính sách quyền áp dụng tại máy chủ.
- Nhật ký thay đổi: quản lý/kế toán xem ai sửa gì, trước → sau, lọc theo đối tượng, người, ngày. Mỗi lần nhập file cũng được ghi lại.
- Dòng cần xử lý: mỗi dòng Sheet có vấn đề (phí chưa rõ, thiếu ngày, video trùng, Sheet sửa sau khi nhập…) nằm trong hàng chờ; nhân viên chỉ thấy dòng của mình và bấm "Đã xử lý" kèm ghi chú.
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

## Dừng dùng Google Sheet (từ tháng 12/2026)

Công ty dùng web từ tháng 12/2026. `php artisan booking:purge-sheet-data` (chạy thử) / `--force` (xoá thật, sao lưu trước) xoá mọi đợt, video, dòng nguồn và nhật ký nhập từ Sheet. Giữ danh bạ KOC, sản phẩm, tài khoản và đợt tạo trên web. Lệnh tự dừng nếu đã có khoản chi/đề xuất chi gắn với đợt từ Sheet. "Nhập từ Sheet" và "Dòng cần xử lý" đã ẩn khỏi menu (vẫn mở được bằng đường dẫn nếu cần).

## Nhập lại từ Google Sheets

Quản lý dùng trang **Hợp tác KOC → Nhập từ Sheet**: tải file .xlsx (Tệp → Tải xuống → Microsoft Excel), xem kết quả kiểm tra, bấm "Nhập vào web". File bị xoá sau khi nhập hoặc huỷ, file bỏ dở tự xoá sau 1 giờ. Tên trong Sheet tự khớp với tên tài khoản nhân viên (thêm tên gọi khác trong `SyncBookingSheet::OWNER_ALIASES`). Máy chủ cần `scripts/deploy/php-forest.ini` để nhận file trên 2 MB.

Mục **Dòng cần xử lý** gom vấn đề theo đợt: tiền chưa rõ, số clip cam kết chưa rõ, video chưa khớp. Bấm "Xác nhận đã đối chiếu" một lần cho cả đợt. Chỉ đợt đủ clip cam kết và đã ghi trả đúng bằng phí mới rời danh sách mặc định (chọn Phạm vi "Tất cả" để tra cứu). Dòng chưa ghép được vào đợt nằm ở nút "Dòng chưa ghép đợt".

Ngày đăng khác tháng của tab là bình thường (hợp tác tháng 8, đăng tháng 9), không còn bị cảnh báo. Lệnh `php artisan booking:drop-month-warning [--dry-run]` bỏ riêng lý do này khỏi các dòng đã nhập trước đó, chạy lặp lại an toàn và sao lưu lý do cũ (`--restore=<file>` để trả lại).

Dòng lệnh tương đương (--owners không bắt buộc):

```sh
./php-local artisan booking:import-xlsx "đường/dẫn/file.xlsx" --year=2026 --dry-run
```

Bỏ `--dry-run` để lưu. Có thể chạy lặp lại khi nhân viên còn dùng Sheet song song: dòng không đổi bị bỏ qua, dòng mới được thêm, dòng đã sửa giữ nguyên dữ liệu trên web nhưng quay về "Dòng cần xử lý" kèm chênh lệch từng ô; link air mới điền được thêm thành video. Mặc định đọc tab của Thảo, Minh Ngân, Khánh Như, Gia Nhung và các tab "BOOKING KOC T12–T3" (người phụ trách lấy theo từng dòng, T12 tính năm 2025). --owners ánh xạ tên trong Sheet sang ID tài khoản, VD {"Thảo":2,"Ngân":3,"Minh Ngân":3,"Minh Ngân Khoa":3,"Khánh Như":4,"Gia Nhung":5,"Hoa":6,"Ngọc":7}. Dòng có cột phụ trách khác tên tab được đưa vào Dòng cần xử lý. File đã ẩn dữ liệu ("[Đã ẩn]", "ADS-MAU-…") sẽ bị từ chối.

Sau khi nhập, chạy `./php-local artisan videos:resolve-short-links` để đổi link rút gọn thành ID video và đưa clip trùng vào hàng chờ.

## Quy trình cập nhật (CI/CD)

| Nhánh | Địa chỉ | Dữ liệu |
|---|---|---|
| `staging` | https://staging.forestbooking.name.vn (có mật khẩu chặn người ngoài) | Bản sao dữ liệu thật, chép lại khi cần bằng `scripts/deploy/copy-production-to-staging.sh` (chạy bằng root trên VPS) |
| `main` | https://forestbooking.name.vn | Dữ liệu thật |

1. Làm tính năng trên máy, đẩy lên nhánh `staging`. GitHub Actions chạy Pint + PHPUnit; đạt thì tự cập nhật staging.
2. Kiểm tra trên staging. Đồng ý thì gộp `staging` vào `main` (pull request hoặc merge). GitHub chạy kiểm tra lại rồi tự cập nhật web thật.
3. Bước nào không đạt thì dừng, web không bị cập nhật. Muốn quay lại bản trước: revert commit trên `main` và đẩy lên.

Khóa deploy của GitHub (secret `DEPLOY_SSH_KEY`) chỉ chạy được `/usr/local/bin/forest-deploy staging|production` trên VPS. Thay đổi cơ sở dữ liệu lớn: sao lưu trước bằng `scripts/deploy/backup.sh`.

## Kiểm tra

```sh
./php-local vendor/bin/phpunit
./php-local vendor/bin/pint --dirty --format agent
```

Tests dùng SQLite in-memory, không thay dữ liệu demo MariaDB. Migration và seed đã chạy trực tiếp trên MariaDB. Có kiểm tra phân quyền, các màn hình, thao tác modal Filament, clip bù, phí cả đợt/mỗi clip, ngày gửi, link trùng và thanh toán từng phần/vượt dư nợ.

## Bước tiếp theo

Nhập Sheets thật qua vùng staging và bảng mapping sau khi duyệt giao diện. Chưa kết nối Seller Center; chưa public internet. Khi triển khai thật cần cấu hình hosting, HTTPS, tài khoản riêng, backup và giám sát. Không chạy seeder demo trên dữ liệu thật. Việc phân bổ phí cả đợt theo tháng đăng chưa được chốt nên chưa tự chia phí theo clip.
