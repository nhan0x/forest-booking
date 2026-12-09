<x-filament-panels::page>
@php
 $money = fn ($v) => number_format((int) $v, 0, ',', '.').'đ';
 $monthLabel = $d['month']->format('m/Y');
 $report = $d['report'];
 $delta = function (array $k) {
     $diff = $k['now'] - $k['before'];
     if ($diff === 0) { return ['text' => '0', 'tone' => 'flat']; }
     return ['text' => ($diff > 0 ? '+' : '−').abs($diff), 'tone' => $diff > 0 ? 'up' : 'down'];
 };
 $actionsTotal = collect($d['actions'])->whereIn('tone', ['danger', 'warning'])->sum('count');
 $pipelineTotal = max(1, collect($d['pipeline'])->sum('count'));
 $dayLabel = \Carbon\Carbon::parse($d['today']['date'])->isToday() ? 'Hôm nay' : \Carbon\Carbon::parse($d['today']['date'])->format('d/m/Y');
@endphp
<div class="f-page" wire:poll.60s>

 {{-- Header + Filters --}}
 <div class="f-head">
  <div class="f-head-title">
   <h1>Chào {{ auth()->user()->name }}</h1>
   <span class="f-head-meta">{{ \Carbon\Carbon::today()->format('d/m/Y') }}@if($actionsTotal) · <b>{{ $actionsTotal }}</b> cần xử lý @endif</span>
  </div>
  <div class="f-controls">
   <input class="f-input" aria-label="Tháng" type="month" wire:model.live="month">
   <select class="f-input" aria-label="Nhân viên" wire:model.live="owner">
    <option value="">Cả đội</option>
    @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
   </select>
  </div>
 </div>

 <div class="f-loading" wire:loading.flex wire:target="owner,month,day"><i></i> Đang tải…</div>

 @if($focused)
 <div class="f-focus" role="status">
  <div class="f-focus-left">
   <span class="f-avatar" style="background:rgba(255,255,255,.18);color:#fff">{{ mb_substr($focused->name, 0, 1) }}</span>
   <b>{{ $focused->name }}</b>
   <span>· Đang lọc riêng</span>
  </div>
  <button type="button" class="f-focus-back" wire:click="$set('owner', '')" x-on:click="window.scrollTo({top: 0, behavior: 'smooth'})">← Quay lại xem cả đội</button>
 </div>
 @endif

 {{-- Alerts Strip --}}
 <div class="f-alerts">
  @foreach($d['actions'] as $a)
  <a href="{{ $a['url'] }}" class="f-alert is-{{ $a['count'] ? $a['tone'] : 'clear' }}" data-action="{{ $a['key'] }}" title="{{ $a['hint'] }}">
   <div class="f-alert-top">
    <span class="f-alert-count">{{ $a['count'] }}</span>
    <span class="f-alert-dot"></span>
   </div>
   <span class="f-alert-label">{{ $a['title'] }}</span>
   @if($a['amount'])<span class="f-alert-sub">{{ $money($a['amount']) }}</span>@endif
  </a>
  @endforeach
 </div>

 {{-- Month KPIs --}}
 <div class="f-kpis">
  @foreach([['bookings', 'Đợt mới', 'đợt'], ['clips', 'Video đã đăng', 'clip'], ['koc', 'KOC đã đăng', 'KOC']] as [$key, $label, $unit])
  @php($dl = $delta($d['kpis'][$key]))
  <article class="f-kpi" title="Tháng trước: {{ $d['kpis'][$key]['before'] }}">
   <div class="f-kpi-top">
    <span class="f-kpi-label">{{ $label }}</span>
    <span class="f-delta is-{{ $dl['tone'] }}">{{ $dl['text'] }}</span>
   </div>
   <div class="f-kpi-val">{{ number_format($d['kpis'][$key]['now'], 0, ',', '.') }} <small>{{ $unit }}</small></div>
   <div class="f-kpi-meta"><span>Tháng {{ $monthLabel }}</span></div>
  </article>
  @endforeach
  <article class="f-kpi is-accent">
   <div class="f-kpi-top">
    <span class="f-kpi-label">Còn phải trả KOC</span>
    @if($d['money']['unknown'])<span class="f-delta is-flat">{{ $d['money']['unknown'] }} chưa rõ phí</span>@endif
   </div>
   <div class="f-kpi-val">{{ $money($d['money']['balance']) }}</div>
   <div class="f-kpi-meta">
    <span>Phí <b>{{ $money($d['money']['cost']) }}</b></span>
    <span>Đã trả <b>{{ $money($d['money']['paid']) }}</b></span>
   </div>
  </article>
 </div>

 @if($d['money']['gmv'])
 <div class="f-strip">
  <div class="f-strip-items">
   <span>GMV <b>{{ $money($d['money']['gmv']) }}</b></span>
   <span>ROAS <b>{{ $d['money']['roas'] !== null ? number_format($d['money']['roas'], 2, ',', '.') : '—' }}</b></span>
  </div>
  <a class="f-link" href="{{ \App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage::getUrl() }}">Chi phí & hiệu quả ›</a>
 </div>
 @endif

 {{-- Today + Pipeline --}}
 <div class="f-grid-2">
  <section class="f-card">
   <div class="f-card-head">
    <h2>{{ $dayLabel }}</h2>
    <input class="f-input" aria-label="Chọn ngày" type="date" wire:model.live="day" max="{{ today()->toDateString() }}">
   </div>
   <div class="f-table-wrap">
    <table class="f-table">
     <thead><tr><th>Nhân viên</th><th class="is-num">Chốt</th><th class="is-num">Đã đăng</th><th class="is-num">Clip</th><th class="is-num">Còn nợ</th></tr></thead>
     <tbody>
      @forelse($d['today']['rows'] as $row)
      <tr>
       <td><button type="button" class="f-person" x-on:click="window.scrollTo({top: 0, behavior: 'smooth'})" wire:click="$set('owner', '{{ $row['id'] }}')"><span class="f-avatar">{{ mb_substr($row['name'], 0, 1) }}</span><b>{{ $row['name'] }}</b></button></td>
       <td class="is-num"><span class="{{ $row['booked'] ? 'f-good' : 'f-muted' }}">{{ $row['booked'] }}</span></td>
       <td class="is-num"><span class="{{ $row['posted'] ? 'f-good' : 'f-muted' }}">{{ $row['posted'] }}</span></td>
       <td class="is-num">{{ $row['clips'] }}</td>
       <td class="is-num">{{ $money($row['owed']) }}@if($row['unknown_fee'])<span class="f-muted" title="{{ $row['unknown_fee'] }} chưa rõ phí"> *</span>@endif</td>
      </tr>
      @empty
      <tr><td colspan="5" class="f-empty">Chưa có nhân viên.</td></tr>
      @endforelse
      @if($d['today']['rows']->count() > 1)
      <tr class="is-total"><td>Cả đội</td><td class="is-num">{{ $d['today']['total']['booked'] }}</td><td class="is-num">{{ $d['today']['total']['posted'] }}</td><td class="is-num">{{ $d['today']['total']['clips'] }}</td><td class="is-num">{{ $money($d['today']['total']['owed']) }}</td></tr>
      @endif
     </tbody>
    </table>
   </div>
  </section>

  <section class="f-card">
   <div class="f-card-head">
    <h2>Tiến độ · {{ $monthLabel }}</h2>
    <a class="f-link" href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl() }}">Tất cả ›</a>
   </div>
   @if($d['pipeline'] === [])
   <div class="f-empty">Chưa có đợt nào.</div>
   @else
   <div class="f-pipe-bar" role="img" aria-label="Tiến độ các đợt">
    @foreach($d['pipeline'] as $p)<span class="is-{{ $p['color'] }}" style="width:{{ max(3, $p['count'] / $pipelineTotal * 100) }}%" title="{{ $p['label'] }}: {{ $p['count'] }}"></span>@endforeach
   </div>
   <ul class="f-pipe-list">
    @foreach($d['pipeline'] as $p)<li><i class="is-{{ $p['color'] }}"></i><span>{{ $p['label'] }}</span><b>{{ $p['count'] }}</b></li>@endforeach
   </ul>
   @endif
  </section>
 </div>

 {{-- Daily Chart + Top KOC --}}
 <div class="f-grid-2">
  <section class="f-card">
   @php($r = $report['rhythm'])
   <div class="f-card-head">
    <h2>Video theo ngày</h2>
    <span class="f-pill">{{ $report['clipCount'] }} clip</span>
   </div>
   <div class="f-rhythm">
    <span>Đỉnh<b>{{ $r['peakDay'] ? $r['peak'].' (ng '.$r['peakDay'].')' : '—' }}</b></span>
    <span>TB<b>{{ number_format($r['average'], 1, ',', '.') }}/ngày</b></span>
    <span>Trống<b>{{ $r['emptyDays'] }}/{{ $r['daysCounted'] }} ngày</b></span>
   </div>
   <div class="f-chart" role="img" aria-label="Biểu đồ video theo ngày">
    @php($peak = max(1, $report['daily']->max() ?? 1))
    @for($day = 1; $day <= $report['days']; $day++)
    @php($count = $report['daily']->get($day, 0))
    <div class="f-chart-col" title="Ngày {{ $day }}: {{ $count }} clip">
     <div class="f-bar-track"><div class="f-bar {{ $count ? '' : 'is-empty' }}" style="height:{{ $count ? max(5, ($count / $peak) * 100) : 2 }}%">@if($count)<span>{{ $count }}</span>@endif</div></div>
     <small>{{ $day === 1 || $day % 5 === 0 ? $day : '' }}</small>
    </div>
    @endfor
   </div>
  </section>

  <section class="f-card">
   <div class="f-card-head">
    <h2>Top KOC</h2>
    <span class="f-card-sub">Tháng {{ $monthLabel }}</span>
   </div>
   <div class="f-table-wrap">
    <table class="f-table">
     <thead><tr><th>#</th><th>KOC</th><th>Phụ trách</th><th class="is-num">Clip</th></tr></thead>
     <tbody>
      @forelse($d['topKoc'] as $i => $k)
      <tr>
       <td class="f-muted">{{ $i + 1 }}</td>
       <td><b>{{ $k['name'] }}</b> <span class="f-muted">{{ '@'.$k['handle'] }}</span></td>
       <td>{{ $k['owner'] }}</td>
       <td class="is-num"><span class="f-pill">{{ $k['clips'] }}</span></td>
      </tr>
      @empty
      <tr><td colspan="4" class="f-empty">Chưa có video.</td></tr>
      @endforelse
     </tbody>
    </table>
   </div>
  </section>
 </div>

 {{-- Staff Summary --}}
 <section class="f-card">
  <div class="f-card-head">
   <h2>Hiệu quả nhân viên · {{ $monthLabel }}</h2>
   <a class="f-link" href="{{ \App\Modules\Reporting\Presentation\Filament\Pages\CostReportPage::getUrl() }}">Chi tiết ›</a>
  </div>
  <div class="f-table-wrap">
   <table class="f-table">
    <thead><tr><th>Nhân viên</th><th class="is-num">Đợt</th><th class="is-num">Phí / Free / ?</th><th class="is-num">KOC</th><th class="is-num">Clip</th><th class="is-num">Tổng phí</th><th class="is-num">Còn nợ</th>@if($d['money']['gmv'])<th class="is-num">GMV</th><th class="is-num">ROAS</th>@endif</tr></thead>
    <tbody>
     @forelse($d['staff'] as $m)
     <tr>
      <td><button type="button" class="f-person" x-on:click="window.scrollTo({top: 0, behavior: 'smooth'})" wire:click="$set('owner', '{{ $m['id'] }}')"><span class="f-avatar">{{ mb_substr($m['name'], 0, 1) }}</span><b>{{ $m['name'] }}</b></button></td>
      <td class="is-num"><b>{{ $m['cast'] + $m['free'] + $m['unknown'] }}</b></td>
      <td class="is-num f-muted">{{ $m['cast'] }} / {{ $m['free'] }} / <span class="{{ $m['unknown'] ? 'f-warn' : '' }}">{{ $m['unknown'] }}</span></td>
      <td class="is-num">{{ $m['koc'] }}</td>
      <td class="is-num"><span class="f-pill">{{ $m['clips'] }}</span></td>
      <td class="is-num">{{ $money($m['cost']) }}</td>
      <td class="is-num"><b>{{ $money($m['balance']) }}</b></td>
      @if($d['money']['gmv'])<td class="is-num">{{ $money($m['gmv']) }}</td><td class="is-num">{{ $m['roas'] !== null ? number_format($m['roas'], 2, ',', '.') : '—' }}</td>@endif
     </tr>
     @empty
     <tr><td colspan="9" class="f-empty">Không có dữ liệu.</td></tr>
     @endforelse
    </tbody>
   </table>
  </div>
  @if($report['missingDates'])
  <div class="f-foot-note">{{ $report['missingDates'] }} video thiếu ngày đăng chưa tính vào số clip.</div>
  @endif
 </section>

</div>
</x-filament-panels::page>
