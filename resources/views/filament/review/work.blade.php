<x-filament-panels::page>
@php
 $review = \App\Modules\Booking\Application\SheetReview::class;
 $howTo = [
  'fee' => 'Nhập phí đã thỏa thuận và chọn cả đợt hay mỗi clip. Cột "Phí" của Sheet nằm ở bảng bên dưới. Không rõ thì hỏi KOC.',
  'fee_type' => 'Chọn phí đang ghi là cả đợt hay mỗi clip.',
  'clip_fee' => 'Có clip chưa có phí riêng. Nhập phí từng clip ở mục Video, hoặc đổi sang phí cả đợt ngay tại đây.',
  'commitment' => 'Nhập số clip đã hẹn với KOC (số thỏa thuận, không phải số link đang có).',
  'video' => 'Mở các link được đánh dấu ở bảng dưới. Clip trùng hoặc sai KOC/đợt: sửa ở mục Video. Xong thì tích "đã xem hết ghi chú".',
  'notes' => 'Đọc cột "Cần xem" ở bảng dưới, sửa ở đợt hoặc Video nếu cần, rồi tích "đã xem hết ghi chú".',
  'payment' => 'Việc của quản lý / kế toán: đối chiếu và ghi khoản đã trả ở "Sổ đã chuyển". Nhân viên không cần làm.',
 ];
@endphp
<div class="forest-dashboard forest-work">
 <section class="forest-card">
  <div class="forest-card-heading"><div><h2>Việc cần làm ở đợt này</h2><p>Làm theo thứ tự, xong bấm "Lưu & sang đợt tiếp theo" ở cuối trang.</p></div></div>
  @if($tasks === [])
  <div class="forest-attention-note">Đợt này không còn việc gì. Bấm "Bỏ qua" để sang đợt tiếp theo.</div>
  @else
  <ol class="forest-sheet-steps">
   @foreach($tasks as $task)
   <li><b>{{ $task['label'] }}</b> · {{ $howTo[$task['key']] ?? '' }}</li>
   @endforeach
  </ol>
  @endif
 </section>

 <section class="forest-card forest-team">
  <div class="forest-card-heading"><div><h2>Sheet ghi gì</h2><p>Giữ nguyên từ Google Sheet. Thanh toán (Sheet): {{ $booking->source_payment ?: 'trống' }} · Web đang ghi: {{ $booking->fee === null ? 'chưa có phí' : number_format($booking->fee, 0, ',', '.').' đ' }} · {{ $booking->videos->count() }} video</p></div>
   <div class="forest-sheet-links"><a class="forest-text-link" href="{{ $videosUrl }}" target="_blank">Video của đợt ↗</a> <a class="forest-text-link" href="{{ $bookingUrl }}" target="_blank">Mở đợt đầy đủ ↗</a> <a class="forest-text-link" href="{{ $rowsUrl }}" target="_blank">Mọi ô gốc ↗</a></div></div>
  <div class="forest-table-scroll"><table><thead><tr><th>Dòng</th><th>Phí</th><th>Ngày air</th><th>Link air</th><th>Cập nhật</th><th>Cần xem</th></tr></thead><tbody>
   @foreach($rows as $row)
   <tr>
    <td><b>{{ $row->source_row }}</b><br><span class="forest-muted">{{ $row->sheet }}</span></td>
    <td>{{ $row->source_fee ?: '—' }}</td>
    <td>{{ $row->source_date ?: '—' }}</td>
    <td style="white-space:normal;max-width:280px">@if($row->source_url)<a class="forest-text-link" href="{{ $row->source_url }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($row->source_url, 48) }}</a>@else — @endif</td>
    <td>{{ $row->source_status ?: '—' }}</td>
    <td style="white-space:normal;min-width:260px">
     @if($row->resolved_at)<span class="forest-muted">Đã xem {{ $row->resolved_at->format('d/m') }}{{ $row->resolver ? ' · '.$row->resolver->name : '' }}</span>
     @elseif($row->issues === [])<span class="forest-muted">—</span>
     @else @foreach($row->issues as $reason)<div>• {{ $review::explain($reason, $row) }}</div>@endforeach
     @endif
    </td>
   </tr>
   @endforeach
  </tbody></table></div>
 </section>

 <section class="forest-card forest-work-form">
  <div class="forest-card-heading"><div><h2>Điền vào web</h2><p>Chỉ hiện ô còn thiếu. Ô để trống giữ nguyên, không tự đoán.</p></div></div>
  <div class="forest-work-fields">{{ $this->form }}</div>
  <div class="forest-sheet-actions">{{ $this->saveNextAction }} {{ $this->saveAction }} {{ $this->skipAction }}</div>
 </section>
</div>
</x-filament-panels::page>
