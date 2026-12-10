<x-filament-panels::page>
<div class="forest-dashboard">
 <div class="forest-toolbar">
  <div class="forest-filters">
   <label>Từ tháng <input aria-label="Từ tháng" type="month" wire:model.live="from"></label>
   <label>Đến tháng <input aria-label="Đến tháng" type="month" wire:model.live="to"></label>
   <label>Xem theo <select aria-label="Nhóm theo" wire:model.live="groupBy">@foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
   @if(auth()->user()->role!=='staff')
   <label>Phụ trách <select aria-label="Lọc nhân viên" wire:model.live="owner"><option value="">Toàn bộ nhân viên</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label>
   @endif
  </div>
 </div>
 @php($t = $report['total'])
 <div class="forest-stats">
  <article><div class="forest-stat-label">Phí booking <span>₫</span></div><strong>{{ number_format($t['cost'],0,',','.') }}<small>đ</small></strong><p>{{ $t['bookings'] }} đợt · {{ $t['unknown'] }} đợt chưa rõ phí chưa tính</p></article>
  <article><div class="forest-stat-label">Đã trả / còn nợ <span>⇄</span></div><strong>{{ number_format($t['paid'],0,',','.') }}<small>đ</small></strong><p>Còn nợ {{ number_format($t['balance'],0,',','.') }}đ</p></article>
  <article><div class="forest-stat-label">GMV từ clip đã book <span>↗</span></div><strong>{{ number_format($t['gmv'],0,',','.') }}<small>đ</small></strong><p>{{ number_format($t['items'],0,',','.') }} món · {{ $t['clips'] }} clip</p></article>
  <article class="forest-stat-accent"><div class="forest-stat-label">ROAS <span>×</span></div><strong>{{ $t['roas'] !== null ? number_format($t['roas'],2,',','.') : '—' }}</strong><p>Phí / món: {{ $t['cost_per_item'] ? number_format($t['cost_per_item'],0,',','.').'đ' : '—' }}</p></article>
 </div>
 @if(!$report['gmvPeriods'])
 <div class="forest-attention-note" role="status">Chưa có dữ liệu GMV. Vào "Doanh thu video" để tải file xuất từ Seller Center.</div>
 @else
 <div class="forest-attention-note">GMV gồm các kỳ đã nhập: {{ $report['gmvPeriods'] }}.@if(in_array($groupBy, ['product','brand'])) Phí theo sản phẩm là ước tính: phí mỗi đợt chia đều cho số clip.@endif</div>
 @endif
 <section class="forest-card forest-team">
  <div class="forest-table-scroll"><table><thead><tr><th>{{ $groups[$groupBy] }}</th><th>Đợt</th><th>Clip</th><th>Phí</th><th>Chưa rõ phí</th><th>Đã trả</th><th>Còn nợ</th><th>GMV</th><th>Số món</th><th>ROAS</th><th>Phí / món</th></tr></thead><tbody>
   @forelse($report['rows'] as $row)
   <tr><td><b>{{ $row['label'] }}</b></td><td>{{ $row['bookings'] }}</td><td>{{ $row['clips'] }}</td><td>{{ number_format($row['cost'],0,',','.') }}đ</td><td>{{ $row['unknown'] ?: '' }}</td><td>{{ number_format($row['paid'],0,',','.') }}đ</td><td>{{ number_format($row['balance'],0,',','.') }}đ</td><td><b>{{ number_format($row['gmv'],0,',','.') }}đ</b></td><td>{{ number_format($row['items'],0,',','.') }}</td><td><span class="forest-count-pill {{ $row['roas'] !== null && $row['roas'] < 1 ? 'is-low' : '' }}">{{ $row['roas'] !== null ? number_format($row['roas'],2,',','.') : '—' }}</span></td><td>{{ $row['cost_per_item'] ? number_format($row['cost_per_item'],0,',','.').'đ' : '—' }}</td></tr>
   @empty
   <tr><td colspan="11">Không có dữ liệu trong bộ lọc này.</td></tr>
   @endforelse
  </tbody></table></div>
  <div class="forest-table-note">Sắp xếp theo GMV giảm dần. ROAS dưới 1 (tô đỏ) nghĩa là GMV thấp hơn phí đã bỏ ra.</div>
 </section>
</div>
</x-filament-panels::page>
