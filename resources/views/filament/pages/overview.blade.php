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
 @if($focused)
 <div class="forest-focus-bar" role="status"><span class="forest-avatar">{{ mb_substr($focused->name,0,1) }}</span><div><b>Tổng quan của {{ $focused->name }}</b><p>Mọi số liệu trên trang đang tính riêng cho nhân viên này.</p></div><button type="button" class="forest-text-link" wire:click="$set('owner', '')">← Xem cả đội</button></div>
 @endif
 @php($dayLabel = \Carbon\Carbon::parse($today['date'])->isToday() ? 'Hôm nay' : 'Ngày '.\Carbon\Carbon::parse($today['date'])->format('d/m/Y'))
 <section class="forest-card forest-team forest-today">
  <div class="forest-card-heading"><div><h2>{{ $dayLabel }}: mỗi nhân viên làm được gì</h2><p>KOC chốt mới và KOC đăng video tính trong ngày đã chọn · Tiền chờ thanh toán là tổng còn nợ của tất cả đợt đang chạy</p></div>
   <div class="forest-filters"><label>Ngày <input aria-label="Chọn ngày" type="date" wire:model.live="day" max="{{ today()->toDateString() }}"></label></div></div>
  <div class="forest-table-scroll"><table><thead><tr><th>Nhân viên</th><th>KOC chốt mới</th><th>KOC đã đăng video</th><th>Số clip đăng</th><th>Tiền chờ thanh toán</th></tr></thead><tbody>
   @foreach($today['rows'] as $row)
   <tr><td><button type="button" class="forest-person" wire:click="$set('owner', '{{ $row['id'] }}')" title="Xem tổng quan của {{ $row['name'] }}"><span class="forest-avatar">{{ mb_substr($row['name'],0,1) }}</span><b>{{ $row['name'] }}</b></button></td>
    <td><strong>{{ $row['booked'] }}</strong> KOC</td><td><strong>{{ $row['posted'] }}</strong> KOC</td><td><span class="forest-count-pill">{{ $row['clips'] }} clip</span></td>
    <td><b>{{ number_format($row['owed'],0,',','.') }}đ</b>@if($row['unknown_fee'])<span class="forest-muted"> · {{ $row['unknown_fee'] }} đợt chưa rõ phí</span>@endif</td></tr>
   @endforeach
   @if($today['rows']->isEmpty())<tr><td colspan="5">Chưa có nhân viên nào.</td></tr>@endif
   @if($today['rows']->count() > 1)
   <tr class="forest-total-row"><td><b>Cả đội</b></td><td><b>{{ $today['total']['booked'] }}</b> KOC</td><td><b>{{ $today['total']['posted'] }}</b> KOC</td><td><b>{{ $today['total']['clips'] }}</b> clip</td><td><b>{{ number_format($today['total']['owed'],0,',','.') }}đ</b></td></tr>
   @endif
  </tbody></table></div>
  <div class="forest-table-note">Bấm vào tên nhân viên để xem tổng quan riêng của người đó.</div>
 </section>
 @if($report['missingDates'])
 <div class="forest-attention-note" role="status">Có {{ $report['missingDates'] }} video chưa có ngày đăng đầy đủ trong dữ liệu của nhân viên đang chọn (tất cả tháng). Các video này chưa được tính vào sản lượng tháng. Cần bổ sung ngày trước khi chốt báo cáo.</div>
 @endif
 <div class="forest-stats">
  <article><div class="forest-stat-label">Đợt hợp tác <span>↗</span></div><strong>{{ $report['batchCount'] }}</strong><p>Theo tháng hợp tác {{ $report['dateLabel'] }}</p></article>
  <article><div class="forest-stat-label">Video đã đăng <span>▷</span></div><strong>{{ $report['clipCount'] }} <small>clip</small></strong><p>Theo ngày đăng thực tế, gồm clip bù</p></article>
  <article><div class="forest-stat-label">KOC đã đăng <span>♧</span></div><strong>{{ $report['kocCount'] }} <small>KOC</small></strong><p>Đếm duy nhất trong tháng báo cáo</p></article>
  <article class="forest-stat-accent"><div class="forest-stat-label">Còn phải thanh toán <span>₫</span></div><strong>{{ number_format($report['balance'],0,',','.') }}<small>đ</small></strong><p>Phí đã ghi nhận của các đợt {{ $report['dateLabel'] }}</p></article>
 </div>
 <div class="forest-middle">
  <section class="forest-card">
   <div class="forest-card-heading"><div><h2>Số video KOC đăng mỗi ngày</h2><p>Mỗi cột là một ngày trong tháng {{ $report['dateLabel'] }}, cột càng cao thì ngày đó càng nhiều clip. Rê chuột vào cột để xem số.</p></div><span class="forest-pill"><i></i> {{ $report['clipCount'] }} video trong tháng</span></div>
   @php($r = $report['rhythm'])
   <div class="forest-rhythm">
    <div><small>Ngày nhiều nhất</small><b>{{ $r['peakDay'] ? 'Ngày '.$r['peakDay'].' · '.$r['peak'].' clip' : '—' }}</b></div>
    <div><small>Trung bình</small><b>{{ number_format($r['average'],1,',','.') }} clip/ngày</b></div>
    <div><small>Ngày không có clip</small><b>{{ $r['emptyDays'] }}/{{ $r['daysCounted'] }} ngày</b></div>
   </div>
   <div class="forest-chart" role="img" aria-label="Biểu đồ số video đăng theo ngày">
    @php($peak=max(1,$report['daily']->max()??1))
    @for($day=1;$day<=$report['days'];$day++)
    @php($count=$report['daily']->get($day,0))
    <div class="forest-chart-col" title="Ngày {{ $day }}: {{ $count }} video"><div class="forest-bar-track"><div class="forest-bar {{ $count?'':'is-empty' }}" style="height:{{ $count?max(5,($count/$peak)*100):2 }}%">@if($count)<span>{{ $count }}</span>@endif</div></div><small>{{ $day===1||$day%5===0?$day:'' }}</small></div>
    @endfor
   </div>
   <div class="forest-chart-foot"><span>Tính theo ngày KOC đăng thật, kể cả clip của đợt tháng trước đăng bù trong tháng này.</span><span>Nhiều ngày trống liền nhau: nên nhắc KOC đăng đều hơn.</span></div>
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
   @foreach($report['members'] as $member)<tr><td>@if(auth()->user()->role !== 'staff')<button type="button" class="forest-person" wire:click="$set('owner', '{{ $member['id'] }}')" title="Xem tổng quan của {{ $member['name'] }}"><span class="forest-avatar">{{ mb_substr($member['name'],0,1) }}</span><b>{{ $member['name'] }}</b></button>@else<span class="forest-avatar">{{ mb_substr($member['name'],0,1) }}</span><b>{{ $member['name'] }}</b>@endif</td><td>{{ $member['cast'] }}</td><td>{{ $member['free'] }}</td><td>{{ $member['unknown'] }}</td><td>{{ $member['koc'] }}</td><td><span class="forest-count-pill">{{ $member['clips'] }} clip</span></td><td>{{ number_format($member['balance'],0,',','.') }}đ</td></tr>@endforeach
   @if($report['members']->isEmpty())<tr><td colspan="7">Không có dữ liệu trong bộ lọc này.</td></tr>@endif
  </tbody></table></div>
  <div class="forest-table-note">{{ $report['unknown'] }} đợt chưa đủ thông tin phí, chưa bao gồm trong số tiền còn phải trả. KOC toàn đội được loại trùng.</div>
 </section>
 <section class="forest-bottom"><span><span class="forest-dot"></span> Dữ liệu chung · Màn hình làm mới mỗi 15 giây</span><span>Cập nhật màn hình {{ now()->format('H:i:s') }} · Giờ Việt Nam</span></section>
</div>
</x-filament-panels::page>
