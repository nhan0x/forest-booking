<?php

namespace App\Modules\Reporting\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    /** @var array<string, string> */
    public const ENTITY_LABELS = [
        'App\Modules\Booking\Infrastructure\Persistence\Booking' => 'Hợp tác',
        'App\Modules\Content\Infrastructure\Persistence\Video' => 'Video',
        'App\Modules\Payments\Infrastructure\Persistence\Payment' => 'Thanh toán',
        'App\Modules\Creators\Infrastructure\Persistence\Creator' => 'KOC',
        'App\Modules\Payments\Infrastructure\Persistence\PaymentRequest' => 'Đề xuất chi',
        'App\Modules\Catalog\Infrastructure\Persistence\Product' => 'Sản phẩm',
        'import' => 'Nhập dữ liệu',
        'review' => 'Đối chiếu Sheet',
    ];

    /** @var array<string, string> */
    public const EVENT_LABELS = ['created' => 'Tạo mới', 'updated' => 'Cập nhật', 'deleted' => 'Xoá', 'imported' => 'Nhập file', 'cleaned' => 'Dọn cảnh báo', 'reviewed' => 'Xác nhận đối chiếu'];

    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'fee' => 'Phí', 'fee_type' => 'Cách tính phí', 'promised_clips' => 'Số clip hẹn', 'owner_id' => 'Người phụ trách',
        'creator_id' => 'KOC', 'cooperation_month' => 'Tháng hợp tác', 'sample_products' => 'Mẫu gửi', 'sample_status' => 'Gửi mẫu',
        'sent_at' => 'Ngày gửi mẫu', 'status' => 'Trạng thái', 'notes' => 'Ghi chú', 'url' => 'Link', 'product' => 'Sản phẩm',
        'published_at' => 'Ngày đăng', 'ads_code' => 'Mã ads', 'clip_fee' => 'Phí clip', 'amount' => 'Số tiền', 'paid_at' => 'Ngày trả',
        'reference' => 'Mã giao dịch', 'name' => 'Tên', 'tiktok_id' => 'ID TikTok', 'contact' => 'Liên hệ', 'booking_id' => 'Đợt',
        'product_id' => 'Sản phẩm', 'source_product' => 'Sản phẩm (Sheet)', 'payee' => 'Nhận tiền', 'decision_note' => 'Lý do', 'kind' => 'Loại', 'air_deadline' => 'Hạn air', 'awaiting_demo' => 'Đang làm demo',
        'rating' => 'Đánh giá', 'brand' => 'Thương hiệu', 'sku' => 'SKU', 'sample_cost' => 'Giá vốn mẫu', 'aliases' => 'Tên cũ trong Sheet', 'is_active' => 'Đang book', 'rating_note' => 'Lý do đánh giá', 'source_payment' => 'Thanh toán (Sheet)',
        'removed_warning' => 'Số dòng bỏ cảnh báo lệch tháng', 'backup_file' => 'File sao lưu', 'booking_code' => 'Mã đợt', 'rows' => 'Số dòng nguồn', 'note' => 'Ghi chú', 'payment_due_at' => 'Hạn thanh toán',
        'proof_images' => 'Ảnh chuyển khoản',
    ];

    /** @var array<string, array<string, string>> */
    private const VALUE_LABELS = [
        'status' => ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'paid' => 'Đã chuyển', 'rejected' => 'Từ chối', 'active' => 'Đang hợp tác', 'cancelled' => 'Đã hủy'],
        'kind' => ['payment' => 'Chi', 'refund' => 'Hoàn tiền'],
        'fee_type' => ['batch' => 'Cả đợt', 'clip' => 'Mỗi clip', 'unknown' => 'Chưa rõ'],
        'sample_status' => ['pending' => 'Chưa gửi', 'sent' => 'Đã gửi', 'unknown' => 'Chưa rõ'],
        'rating' => ['trusted' => 'Tin cậy', 'normal' => 'Bình thường', 'blacklist' => 'Không book'],
        'awaiting_demo' => ['0' => 'Không', '1' => 'Có'],
    ];

    private const DATE_FIELDS = ['sent_at', 'paid_at', 'published_at', 'air_deadline', 'cooperation_month', 'payment_due_at'];

    private const MONEY_FIELDS = ['fee', 'clip_fee', 'amount', 'sample_cost'];

    private const HIDDEN_FIELDS = ['id', 'created_at', 'updated_at', 'video_key', 'code', 'created_by', 'recorded_by', 'requested_by', 'decided_by', 'decided_at', 'payment_request_id', 'stage', 'resolved_by', 'ads_code_added_at', 'video_id'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getEntityLabelAttribute(): string
    {
        return self::ENTITY_LABELS[$this->entity_type] ?? class_basename($this->entity_type);
    }

    public function getEventLabelAttribute(): string
    {
        return self::EVENT_LABELS[$this->event] ?? $this->event;
    }

    /**
     * Human-readable change lines such as "Phí: 200000 → 300000".
     *
     * @return list<string>
     */
    public function getChangeLinesAttribute(): array
    {
        $changes = $this->getAttribute('changes') ?? [];
        if ($this->event === 'updated') {
            $lines = [];
            foreach ($changes['after'] ?? [] as $field => $after) {
                if (in_array($field, self::HIDDEN_FIELDS, true)) {
                    continue;
                }
                $lines[] = $this->fieldLabel($field).': '.$this->display($changes['before'][$field] ?? null, $field).' → '.$this->display($after, $field);
            }

            return $lines;
        }
        $lines = [];
        foreach ($changes as $field => $value) {
            if (! in_array($field, self::HIDDEN_FIELDS, true) && $value !== null && $value !== '') {
                $lines[] = $this->fieldLabel($field).': '.$this->display($value, $field);
            }
        }

        return $lines;
    }

    private function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? $field;
    }

    private function display(mixed $value, string $field = ''): string
    {
        if ($value === null || $value === '') {
            return '(trống)';
        }
        if ($field === 'product_id' && is_numeric($value)) {
            return Product::find($value)?->label ?? '#'.$value;
        }
        if ($field === 'sample_products') {
            $ids = is_array($value) ? $value : (json_decode((string) $value, true) ?: []);

            return Product::whereIn('id', array_filter($ids, 'is_numeric'))->get()->map->label->implode(', ') ?: '(trống)';
        }
        if ($field === 'proof_images') {
            $images = is_array($value) ? $value : (json_decode((string) $value, true) ?: []);

            return count($images).' ảnh';
        }
        if (isset(self::VALUE_LABELS[$field][(string) $value])) {
            return self::VALUE_LABELS[$field][(string) $value];
        }
        if (in_array($field, self::DATE_FIELDS, true) && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return Carbon::parse($value)->format($field === 'cooperation_month' ? 'm/Y' : 'd/m/Y');
        }
        if (in_array($field, self::MONEY_FIELDS, true) && is_numeric($value)) {
            return number_format((int) $value, 0, ',', '.').'đ';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return mb_strimwidth((string) $value, 0, 120, '…');
    }
}
