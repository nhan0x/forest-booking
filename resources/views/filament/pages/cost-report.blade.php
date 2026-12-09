<x-filament-panels::page>
<div class="f-page">

 <div class="f-head">
  <div class="f-controls">
   <input class="f-input" aria-label="Từ tháng" type="month" wire:model.live="from">
   <span class="f-muted">→</span>
   <input class="f-input" aria-label="Đến tháng" type="month" wire:model.live="to">
   <select class="f-input" aria-label="Nhóm theo" wire:model.live="groupBy">
    @foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
   </select>
   @if(auth()->user()->role !== 'staff')
   <select class="f-input" aria-label="Lọc nhân viên" wire:model.live="owner">
    <option value="">Tất cả nhân viên</option>
    @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
   </select>
   @endif
  </div>
 </div>

 @php($t = $report['total'])
 <div class="f-kpis">
  <article class="f-kpi">
   <span class="f-kpi-label">Phí booking</span>
   <div class="f-kpi-val">{{ number_format($t['cost'], 0, ',', '.') }}<small>đ</small></div>
   <div class="f-kpi-meta"><span>{{ $t['bookings'] }} đợt</span>@if($t['unknown'])<span>{{ $t['unknown'] }} chưa rõ phí</span>@endif</div>
  </article>
  <article class="f-kpi">
   <span class="f-kpi-label">Đã trả</span>
   <div class="f-kpi-val">{{ number_format($t['paid'], 0, ',', '.') }}<small>đ</small></div>
   <div class="f-kpi-meta"><span>Còn nợ <b>{{ number_format($t['balance'], 0, ',', '.') }}đ</b></span></div>
  </article>
  <article class="f-kpi">
   <span class="f-kpi-label">GMV</span>
   <div class="f-kpi-val">{{ number_format($t['gmv'], 0, ',', '.') }}<small>đ</small></div>
   <div class="f-kpi-meta"><span>{{ number_format($t['items'], 0, ',', '.') }} món</span><span>{{ $t['clips'] }} clip</span></div>
  </article>
  <article class="f-kpi is-accent">
   <span class="f-kpi-label">ROAS</span>
   <div class="f-kpi-val">{{ $t['roas'] !== null ? number_format($t['roas'], 2, ',', '.') : '—' }}</div>
   <div class="f-kpi-meta"><span>Phí/món <b>{{ $t['cost_per_item'] ? number_format($t['cost_per_item'], 0, ',', '.').'đ' : '—' }}</b></span></div>
  </article>
 </div>

 <section class="f-card">
  <div class="f-table-wrap">
   <table class="f-table">
    <thead>
     <tr>
      <th>{{ $groups[$groupBy] }}</th>
      <th class="is-num">Đợt</th>
      <th class="is-num">Clip</th>
      <th class="is-num">Phí</th>
      <th class="is-num">?</th>
      <th class="is-num">Đã trả</th>
      <th class="is-num">Còn nợ</th>
      <th class="is-num">GMV</th>
      <th class="is-num">Món</th>
      <th class="is-num">ROAS</th>
      <th class="is-num">Phí/món</th>
     </tr>
    </thead>
    <tbody>
     @forelse($report['rows'] as $row)
     <tr>
      <td><b>{{ $row['label'] }}</b></td>
      <td class="is-num">{{ $row['bookings'] }}</td>
      <td class="is-num">{{ $row['clips'] }}</td>
      <td class="is-num">{{ number_format($row['cost'], 0, ',', '.') }}đ</td>
      <td class="is-num f-muted">{{ $row['unknown'] ?: '' }}</td>
      <td class="is-num">{{ number_format($row['paid'], 0, ',', '.') }}đ</td>
      <td class="is-num">{{ number_format($row['balance'], 0, ',', '.') }}đ</td>
      <td class="is-num"><b>{{ number_format($row['gmv'], 0, ',', '.') }}đ</b></td>
      <td class="is-num">{{ number_format($row['items'], 0, ',', '.') }}</td>
      <td class="is-num"><span class="f-pill {{ $row['roas'] !== null && $row['roas'] < 1 ? 'is-low' : '' }}">{{ $row['roas'] !== null ? number_format($row['roas'], 2, ',', '.') : '—' }}</span></td>
      <td class="is-num">{{ $row['cost_per_item'] ? number_format($row['cost_per_item'], 0, ',', '.').'đ' : '—' }}</td>
     </tr>
     @empty
     <tr><td colspan="11" class="f-empty">Không có dữ liệu.</td></tr>
     @endforelse
    </tbody>
   </table>
  </div>
  @if($report['gmvPeriods'])
  <div class="f-foot-note">Kỳ GMV: {{ $report['gmvPeriods'] }}</div>
  @endif
 </section>

</div>
</x-filament-panels::page>
