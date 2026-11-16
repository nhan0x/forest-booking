@php($review = \App\Modules\Booking\Application\SheetReview::class)
<div class="forest-card forest-team">
 <div class="forest-table-scroll"><table><thead><tr><th>Tab · dòng</th><th>Lý do</th><th>Trạng thái</th></tr></thead><tbody>
  @foreach($rows as $row)
  <tr>
   <td><b>{{ $row->sheet }}</b><br><span class="forest-muted">Dòng {{ $row->source_row }}@if($row->source_fee) · phí “{{ $row->source_fee }}”@endif</span></td>
   <td style="white-space:normal">
    @forelse($row->issues as $reason)
    <div>{{ $review::explain($reason, $row) }} <span class="forest-muted">({{ $review::CATEGORIES[$review::categoryOf($reason)] }})</span></div>
    @empty
    <span class="forest-muted">Không có vấn đề</span>
    @endforelse
   </td>
   <td>@if($row->resolved_at)Đã xác nhận {{ $row->resolved_at->format('d/m') }}@if($row->resolver) · {{ $row->resolver->name }}@endif @elseif($row->issues === [])—@else<b>Chưa xác nhận</b>@endif</td>
  </tr>
  @endforeach
 </tbody></table></div>
 <div class="forest-table-note">Xem đủ mọi ô gốc của từng dòng: <a class="forest-text-link" href="{{ $rowsUrl }}">mở trong danh sách dòng nguồn</a>.</div>
</div>
