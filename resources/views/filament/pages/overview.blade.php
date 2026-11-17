<x-filament-panels::page>
@php
 $money = fn ($v) => number_format((int) $v, 0, ',', '.').'đ';
 $monthLabel = $d['month']->format('m/Y');
 $report = $d['report'];
 $delta = function (array $k) {
     $diff = $k['now'] - $k['before'];
     if ($diff === 0) { return ['text' => 'Bằng tháng trước', 'tone' => 'flat']; }
     return ['text' => ($diff > 0 ? '▲ ' : '▼ ').abs($diff).' so với tháng trước ('.$k['before'].')', 'tone' => $diff > 0 ? 'up' : 'down'];
 };
 $actionsTotal = collect($d['actions'])->whereIn('tone', ['danger', 'warning'])->sum('count');
 $pipelineTotal = max(1, collect($d['pipeline'])->sum('count'));
 $dayLabel = \Carbon\Carbon::parse($d['today']['date'])->isToday() ? 'Hôm nay' : 'Ngày '.\Carbon\Carbon::parse($d['today']['date'])->format('d/m/Y');
@endphp
<div class="forest-dashboard forest-home" wire:poll.60s>

 {{-- 1. Header and filters --}}
 <div class="forest-home-head">
  <div>
   <h1>Chào {{ auth()->user()->name }}</h1>
   <p>{{ ucfirst(\Carbon\Carbon::today()->locale('vi')->translatedFormat('l, d/m/Y')) }} · @if($actionsTotal)có <b>{{ $actionsTotal }}</b> việc cần chú ý @else không có việc gấp @endif</p>
  </div>
  <div class="forest-filters">
   <label>Tháng <input aria-label="Tháng" type="month" wire:model.live="month"></label>
   <label>Nhân viên <select aria-label="Nhân viên" wire:model.live="owner"><option value="">Cả đội</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
  </div>
 </div>
 @if($focused)
 <div class="forest-focus-bar" role="status"><span class="forest-avatar">{{ mb_substr($focused->name,0,1) }}</span><div><b>Đang xem riêng {{ $focused->name }}</b><p>Mọi số liệu trên trang chỉ tính các đợt của nhân viên này.</p></div><button type="button" class="forest-text-link" wire:click="$set('owner', '')">← Xem cả đội</button></div>
 @endif

 {{-- 2. What needs a decision now --}}
 <section aria-labelledby="h-actions">
  <h2 id="h-actions" class="forest-section-title">Cần xử lý</h2>
  <div class="forest-actions">
   @foreach($d['actions'] as $a)
   <a href="{{ $a['url'] }}" class="forest-action is-{{ $a['count'] ? $a['tone'] : 'clear' }}" data-action="{{ $a['key'] }}">
    <span class="forest-action-count">{{ $a['count'] }}</span>
    <span class="forest-action-text"><b>{{ $a['title'] }}</b><small>@if($a['amount']){{ $money($a['amount']) }} · @endif{{ $a['hint'] }}</small></span>
    <span class="forest-action-go">›</span>
   </a>
   @endforeach
  </div>
 </section>

 {{-- 3. The month in numbers --}}
 @if(\App\Modules\Reporting\Presentation\Filament\Pages\Overview::canCompareLayouts())
 <div class="forest-variant-switch" role="group" aria-label="So sánh giao diện"><span>Bản thử: chọn kiểu hiển thị</span>
  <button type="button" wire:click="$set('variant', 'a')" class="{{ $variant === 'a' ? 'is-on' : '' }}">Kiểu A · thẻ số</button>
  <button type="button" wire:click="$set('variant', 'b')" class="{{ $variant === 'b' ? 'is-on' : '' }}">Kiểu B · bảng so sánh</button>
 </div>
 @endif
 @if($variant === 'b')
 @php($c = $d['compare'])
 @php($range = fn ($p) => $p['from']->format('j/n').' – '.$p['to']->format('j/n'))
 <section aria-labelledby="h-month" class="forest-month-b">
  <h2 id="h-month" class="forest-section-title">Tháng {{ $monthLabel }} so với cùng kỳ tháng trước</h2>
  <div class="forest-month-grid">
   <div class="forest-card forest-team forest-compare">
    <div class="forest-card-heading"><div><h2>Từ {{ $range($c['now']) }} so với {{ $range($c['before']) }}</h2><p>So cùng số ngày, để đầu tháng không bị so với cả tháng trước.</p></div></div>
    <div class="forest-table-scroll"><table><thead><tr><th>Chỉ số</th><th class="num">{{ $range($c['now']) }}</th><th class="num">{{ $range($c['before']) }}</th><th>Thay đổi</th></tr></thead><tbody>
     @foreach($c['rows'] as $row)
     @php($diff = $row['now'] - $row['before'])
     <tr><td><b>{{ $row['label'] }}</b><br><small class="forest-muted">{{ $row['hint'] }}</small></td>
      <td class="num"><strong class="forest-big">{{ number_format($row['now'],0,',','.') }}</strong></td>
      <td class="num forest-muted">{{ number_format($row['before'],0,',','.') }}</td>
      <td>@if($diff > 0)<span class="forest-delta is-up">Tăng {{ number_format($diff,0,',','.') }}</span>@elseif($diff < 0)<span class="forest-delta is-down">Giảm {{ number_format(abs($diff),0,',','.') }}</span>@else<span class="forest-delta is-flat">Không đổi</span>@endif</td></tr>
     @endforeach
    </tbody></table></div>
   </div>
   <div class="forest-card forest-money-b">
    <div class="forest-card-heading"><div><h2>Tiền booking tháng {{ $monthLabel }}</h2><p>Các đợt có tháng hợp tác {{ $monthLabel }}</p></div></div>
    <dl>
     <div><dt>Tổng phí đã chốt</dt><dd>{{ $money($d['money']['cost']) }}</dd></div>
     <div><dt>Đã trả KOC</dt><dd>{{ $money($d['money']['paid']) }}</dd></div>
     <div class="is-main"><dt>Còn phải trả</dt><dd>{{ $money($d['money']['balance']) }}</dd></div>
     @if($d['money']['unknown'])<div><dt>Chưa rõ phí (chưa cộng)</dt><dd>{{ $d['money']['unknown'] }} đợt</dd></div>@endif
     @if($d['money']['gmv'])<div><dt>GMV · ROAS</dt><dd>{{ $money($d['money']['gmv']) }} · {{ $d['money']['roas'] !== null ? number_format($d['money']['roas'],2,',','.') : '—' }}</dd></div>@endif
    </dl>
   </div>
  </div>
 </section>
 @else
 <section aria-labelledby="h-month">
  <h2 id="h-month" class="forest-section-title">Tháng {{ $monthLabel }}</h2>
  <div class="forest-kpis">
   @foreach([['bookings', 'Đợt hợp tác mới', 'đợt', 'Theo tháng hợp tác'], ['clips', 'Video KOC đã đăng', 'clip', 'Theo ngày đăng thật, gồm clip bù'], ['koc', 'KOC đã đăng video', 'KOC', 'Mỗi KOC đếm một lần']] as [$key, $label, $unit, $note])
   @php($dl = $delta($d['kpis'][$key]))
   <article class="forest-kpi"><span class="forest-kpi-label">{{ $label }}</span><strong>{{ number_format($d['kpis'][$key]['now'],0,',','.') }} <small>{{ $unit }}</small></strong><span class="forest-delta is-{{ $dl['tone'] }}">{{ $dl['text'] }}</span><p>{{ $note }}</p></article>
   @endforeach
   <article class="forest-kpi forest-kpi-money">
    <span class="forest-kpi-label">Tiền booking tháng này</span>
    <strong>{{ $money($d['money']['balance']) }}</strong>
    <span class="forest-delta is-flat">còn phải trả KOC</span>
    <dl><div><dt>Tổng phí</dt><dd>{{ $money($d['money']['cost']) }}</dd></div><div><dt>Đã trả</dt><dd>{{ $money($d['money']['paid']) }}</dd></div>@if($d['money']['unknown'])<div><dt>Chưa rõ phí</dt><dd>{{ $d['money']['unknown'] }} đợt</dd></div>@endif</dl>
   </article>
  </div>
  @if($d['money']['gmv'])
  <div class="forest-gmv-strip"><span>GMV từ clip đã book: <b>{{ $money($d['money']['gmv']) }}</b></span><span>ROAS (GMV ÷ phí): <b>{{ $d['money']['roas'] !== null ? number_format($d['money']['roas'],2,',','.') : '—' }}</b></span><a class="forest-text-link" href="{{ \App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage::getUrl() }}">Xem chi phí & hiệu quả ›</a></div>
  @endif
 </section>

 @endif

 {{-- 4. Today per staff + where bookings stand --}}
 <div class="forest-middle">
  <section class="forest-card forest-team">
   <div class="forest-card-heading"><div><h2>{{ $dayLabel }} theo nhân viên</h2><p>KOC chốt mới và KOC đăng video trong ngày · tiền còn nợ của mọi đợt đang chạy</p></div>
    <div class="forest-filters"><label>Ngày <input aria-label="Chọn ngày" type="date" wire:model.live="day" max="{{ today()->toDateString() }}"></label></div></div>
   <div class="forest-table-scroll"><table><thead><tr><th>Nhân viên</th><th>Chốt mới</th><th>Đã đăng</th><th>Clip</th><th>Còn nợ KOC</th></tr></thead><tbody>
    @forelse($d['today']['rows'] as $row)
    <tr><td><button type="button" class="forest-person" wire:click="$set('owner', '{{ $row['id'] }}')" title="Xem riêng {{ $row['name'] }}"><span class="forest-avatar">{{ mb_substr($row['name'],0,1) }}</span><b>{{ $row['name'] }}</b></button></td>
     <td><b class="{{ $row['booked'] ? 'forest-good' : 'forest-muted' }}">{{ $row['booked'] }}</b> KOC</td><td><b class="{{ $row['posted'] ? 'forest-good' : 'forest-muted' }}">{{ $row['posted'] }}</b> KOC</td><td>{{ $row['clips'] }}</td>
     <td>{{ $money($row['owed']) }}@if($row['unknown_fee'])<small class="forest-muted"> · {{ $row['unknown_fee'] }} chưa rõ phí</small>@endif</td></tr>
    @empty
    <tr><td colspan="5">Chưa có nhân viên nào.</td></tr>
    @endforelse
    @if($d['today']['rows']->count() > 1)
    <tr class="forest-total-row"><td><b>Cả đội</b></td><td><b>{{ $d['today']['total']['booked'] }}</b> KOC</td><td><b>{{ $d['today']['total']['posted'] }}</b> KOC</td><td><b>{{ $d['today']['total']['clips'] }}</b></td><td><b>{{ $money($d['today']['total']['owed']) }}</b></td></tr>
    @endif
   </tbody></table></div>
  </section>

  <section class="forest-card">
   <div class="forest-card-heading"><div><h2>Các đợt tháng {{ $monthLabel }} đang ở đâu</h2><p>{{ collect($d['pipeline'])->sum('count') }} đợt, chia theo bước</p></div></div>
   @if($d['pipeline'] === [])
   <div class="forest-task-empty">Tháng này chưa có đợt nào.</div>
   @else
   <div class="forest-pipeline-bar" role="img" aria-label="Tỉ lệ đợt theo bước">
    @foreach($d['pipeline'] as $p)<span class="is-{{ $p['color'] }}" style="width:{{ max(2, $p['count'] / $pipelineTotal * 100) }}%" title="{{ $p['label'] }}: {{ $p['count'] }}"></span>@endforeach
   </div>
   <ul class="forest-pipeline-list">
    @foreach($d['pipeline'] as $p)<li><i class="is-{{ $p['color'] }}"></i><span>{{ $p['label'] }}</span><b>{{ $p['count'] }}</b></li>@endforeach
   </ul>
   @endif
   <a class="forest-text-link forest-card-foot" href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl() }}">Mở danh sách hợp tác ›</a>
  </section>
 </div>

 {{-- 5. Posting rhythm + top KOC --}}
 <div class="forest-middle">
  <section class="forest-card">
   @php($r = $report['rhythm'])
   <div class="forest-card-heading"><div><h2>Video KOC đăng mỗi ngày</h2><p>Mỗi cột là một ngày của tháng {{ $monthLabel }}. Cột càng cao, ngày đó càng nhiều clip. Rê chuột để xem số.</p></div><span class="forest-pill"><i></i> {{ $report['clipCount'] }} clip</span></div>
   <div class="forest-rhythm">
    <div><small>Ngày nhiều nhất</small><b>{{ $r['peakDay'] ? 'Ngày '.$r['peakDay'].' · '.$r['peak'].' clip' : '—' }}</b></div>
    <div><small>Trung bình</small><b>{{ number_format($r['average'],1,',','.') }} clip/ngày</b></div>
    <div><small>Ngày không có clip</small><b>{{ $r['emptyDays'] }}/{{ $r['daysCounted'] }} ngày</b></div>
   </div>
   <div class="forest-chart" role="img" aria-label="Biểu đồ số video đăng theo ngày">
    @php($peak = max(1, $report['daily']->max() ?? 1))
    @for($day = 1; $day <= $report['days']; $day++)
    @php($count = $report['daily']->get($day, 0))
    <div class="forest-chart-col" title="Ngày {{ $day }}: {{ $count }} clip"><div class="forest-bar-track"><div class="forest-bar {{ $count ? '' : 'is-empty' }}" style="height:{{ $count ? max(5, ($count / $peak) * 100) : 2 }}%">@if($count)<span>{{ $count }}</span>@endif</div></div><small>{{ $day === 1 || $day % 5 === 0 ? $day : '' }}</small></div>
    @endfor
   </div>
   <div class="forest-chart-foot"><span>Clip của đợt tháng trước đăng bù trong tháng này vẫn tính theo ngày đăng thật.</span></div>
  </section>

  <section class="forest-card forest-team">
   <div class="forest-card-heading"><div><h2>KOC đăng nhiều nhất tháng</h2><p>Top 5 theo số clip đã đăng</p></div></div>
   <div class="forest-table-scroll"><table><thead><tr><th>#</th><th>KOC</th><th>Phụ trách</th><th>Clip</th></tr></thead><tbody>
    @forelse($d['topKoc'] as $i => $k)
    <tr><td class="forest-muted">{{ $i + 1 }}</td><td><b>{{ $k['name'] }}</b><br><small class="forest-muted">{{ '@'.$k['handle'] }}</small></td><td>{{ $k['owner'] }}</td><td><span class="forest-count-pill">{{ $k['clips'] }} clip</span></td></tr>
    @empty
    <tr><td colspan="4">Tháng này chưa có video nào.</td></tr>
    @endforelse
   </tbody></table></div>
  </section>
 </div>

 {{-- 6. Staff over the month --}}
 <section class="forest-card forest-team">
  <div class="forest-card-heading"><div><h2>Hiệu quả từng nhân viên · tháng {{ $monthLabel }}</h2><p>Bấm tên để xem riêng người đó. Đợt tính theo tháng hợp tác, clip theo ngày đăng.</p></div><a class="forest-text-link" href="{{ \App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage::getUrl() }}">Chi phí & hiệu quả chi tiết ›</a></div>
  <div class="forest-table-scroll"><table><thead><tr><th>Nhân viên</th><th>Đợt mới</th><th>Có phí / Freecast / Chưa rõ</th><th>KOC đã đăng</th><th>Clip</th><th>Tổng phí</th><th>Còn phải trả</th>@if($d['money']['gmv'])<th>GMV</th><th>ROAS</th>@endif</tr></thead><tbody>
   @forelse($d['staff'] as $m)
   <tr><td><button type="button" class="forest-person" wire:click="$set('owner', '{{ $m['id'] }}')" title="Xem riêng {{ $m['name'] }}"><span class="forest-avatar">{{ mb_substr($m['name'],0,1) }}</span><b>{{ $m['name'] }}</b></button></td>
    <td><b>{{ $m['cast'] + $m['free'] + $m['unknown'] }}</b></td><td>{{ $m['cast'] }} / {{ $m['free'] }} / <span class="{{ $m['unknown'] ? 'forest-warn' : '' }}">{{ $m['unknown'] }}</span></td>
    <td>{{ $m['koc'] }}</td><td><span class="forest-count-pill">{{ $m['clips'] }} clip</span></td><td>{{ $money($m['cost']) }}</td><td><b>{{ $money($m['balance']) }}</b></td>
    @if($d['money']['gmv'])<td>{{ $money($m['gmv']) }}</td><td>{{ $m['roas'] !== null ? number_format($m['roas'],2,',','.') : '—' }}</td>@endif</tr>
   @empty
   <tr><td colspan="9">Không có dữ liệu trong bộ lọc này.</td></tr>
   @endforelse
  </tbody></table></div>
  @if($report['missingDates'])
  <div class="forest-table-note">Có {{ $report['missingDates'] }} video chưa có ngày đăng, chưa được tính vào số clip. Bổ sung ngày ở mục Video.</div>
  @endif
 </section>

 <div class="forest-bottom"><span><span class="forest-dot"></span> Tự làm mới mỗi phút</span><span>Cập nhật lúc {{ now()->format('H:i') }}</span></div>
</div>
</x-filament-panels::page>
