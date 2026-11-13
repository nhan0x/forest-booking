<x-filament-panels::page>
<div class="forest-dashboard" wire:poll.15s>
 <div class="forest-toolbar">
  <div class="forest-demo"><span class="forest-dot"></span> {{ config('app.name') }}</div>
  <div class="forest-filters">
   <label>Tháng báo cáo <input aria-label="Tháng báo cáo" type="month" wire:model.live="month"></label>
   @if(auth()->user()->role!=='staff')
   <label>Phụ trách <select aria-label="Lọc nhân viên" wire:model.live="owner"><option value="">Toàn bộ nhân viên</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
   @endif
  </div>
 </div>
 @if($report['missingDates'])
 <div class="forest-attention-note" role="status">Có {{ $report['missingDates'] }} video chưa có ngày đăng đầy đủ trong dữ liệu của nhân viên đang chọn (tất cả tháng). Các video này chưa được tính vào sản lượng tháng. Cần bổ sung ngày trước khi chốt báo cáo.</div>
 @endif
 <div class="forest-stats">
  <article><div class="forest-stat-label">Đợt hợp tác <span>↗</span></div><strong>{{ $report['batchCount'] }}</strong><p>Theo tháng hợp tác {{ $report['dateLabel'] }}</p></article>
  <article><div class="forest-stat-label">Video đã đăng <span>▷</span></div><strong>{{ $report['clipCount'] }} <small>clip</small></strong><p>Theo ngày đăng thực tế, gồm clip bù</p></article>
  <article><div class="forest-stat-label">KOC đã đăng <span>♧</span></div><strong>{{ $report['kocCount'] }} <small>KOC</small></strong><p>Đếm duy nhất trong tháng báo cáo</p></article>
  <article class="forest-stat-accent"><div class="forest-stat-label">Còn phải thanh toán <span>₫</span></div><strong>{{ number_format($report['balance'],0,',','.') }} <small>đ</small></strong><p>Phí đã ghi nhận của các đợt {{ $report['dateLabel'] }}</p></article>
 </div>
 <div class="forest-middle">
  <section class="forest-card">
   <div class="forest-card-heading"><div><h2>Nhịp đăng video</h2><p>Số clip theo ngày · {{ $report['dateLabel'] }}</p></div><span class="forest-pill"><i></i> {{ $report['clipCount'] }} video trong tháng</span></div>
   <div class="forest-chart" role="img" aria-label="Biểu đồ số video đăng theo ngày">
    @php($peak=max(1,$report['daily']->max()??1))
    @for($day=1;$day<=$report['days'];$day++)
    @php($count=$report['daily']->get($day,0))
    <div class="forest-chart-col" title="Ngày {{ $day }}: {{ $count }} video"><div class="forest-bar-track"><div class="forest-bar {{ $count?'':'is-empty' }}" style="height:{{ $count?max(5,($count/$peak)*100):2 }}%">@if($count)<span>{{ $count }}</span>@endif</div></div><small>{{ $day===1||$day%5===0?$day:'' }}</small></div>
    @endfor
   </div>
   <div class="forest-chart-foot"><span>Ngày đăng thực tế</span><span>Clip bù không cộng ngược về tháng cũ</span></div>
  </section>
  <section class="forest-card forest-attention">
   <div class="forest-card-heading"><div><h2>Cần xử lý</h2><p>Những việc cần theo dõi tiếp</p></div><span class="forest-number">{{ $report['reminders']->count()+$report['missingAds']+$report['unknown'] }}</span></div>
   <a href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl() }}" class="forest-task"><span class="forest-task-icon amber">◷</span><div><b>Nhắc KOC trả video</b><p>Đã gửi mẫu ≥ 3 ngày, chưa có clip</p></div><strong>{{ $report['reminders']->count() }}</strong><span>›</span></a>
   <a href="{{ \App\Modules\Content\Presentation\Filament\Resources\VideoResource::getUrl() }}" class="forest-task"><span class="forest-task-icon blue">⌘</span><div><b>Bổ sung mã ads</b><p>Video đăng trong tháng còn thiếu mã</p></div><strong>{{ $report['missingAds'] }}</strong><span>›</span></a>
   <a href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl() }}" class="forest-task"><span class="forest-task-icon gray">₫</span><div><b>Xác nhận phí</b><p>Chưa đủ thông tin để tính công nợ</p></div><strong>{{ $report['unknown'] }}</strong><span>›</span></a>
   <div class="forest-attention-note">Phí để trống được giữ là “chưa rõ”, không tính thành freecast.</div>
  </section>
 </div>
 <section class="forest-card forest-team">
  <div class="forest-card-heading"><div><h2>{{ auth()->user()->role==='staff'?'Kết quả của bạn':'Hiệu quả theo nhân viên' }}</h2><p>Đợt theo tháng hợp tác · KOC và video theo tháng đăng</p></div><a class="forest-text-link" href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl() }}">Xem danh sách hợp tác ↗</a></div>
  <div class="forest-table-scroll"><table><thead><tr><th>Nhân viên</th><th>Đợt có cast</th><th>Freecast</th><th>Chưa rõ phí</th><th>KOC đã đăng</th><th>Video đã đăng</th><th>Còn phải trả</th></tr></thead><tbody>
   @foreach($report['members'] as $member)<tr><td><span class="forest-avatar">{{ mb_substr($member['name'],0,1) }}</span><b>{{ $member['name'] }}</b></td><td>{{ $member['cast'] }}</td><td>{{ $member['free'] }}</td><td>{{ $member['unknown'] }}</td><td>{{ $member['koc'] }}</td><td><span class="forest-count-pill">{{ $member['clips'] }} clip</span></td><td>{{ number_format($member['balance'],0,',','.') }} đ</td></tr>@endforeach
   @if($report['members']->isEmpty())<tr><td colspan="7">Không có dữ liệu trong bộ lọc này.</td></tr>@endif
  </tbody></table></div>
  <div class="forest-table-note">{{ $report['unknown'] }} đợt chưa đủ thông tin phí, chưa bao gồm trong số tiền còn phải trả. KOC toàn đội được loại trùng.</div>
 </section>
 <section class="forest-bottom"><span><span class="forest-dot"></span> Dữ liệu chung · Màn hình làm mới mỗi 15 giây</span><span>Cập nhật màn hình {{ now()->format('H:i:s') }} · Giờ Việt Nam</span></section>
</div>
</x-filament-panels::page>
