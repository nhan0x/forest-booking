<x-filament-panels::page>
@php
 $columns = ['source_rows' => 'Dòng mới', 'bookings_created' => 'Đợt mới', 'videos_created' => 'Video mới', 'duplicates' => 'Video trùng', 'unmapped' => 'Thiếu ID KOC', 'skipped' => 'Không đổi', 'changed' => 'Sheet đã sửa'];
 $reviewUrl = \App\Modules\Booking\Presentation\Filament\Resources\BookingSourceRowResource::getUrl();
@endphp
<div class="forest-dashboard">
 @if($preview)
 <section class="forest-card forest-team forest-sheet-import" data-step="preview">
  <div class="forest-card-heading"><div><h2>Kết quả kiểm tra · chưa lưu gì</h2><p>{{ $pendingName }} · năm {{ $pendingYear }} · đọc {{ number_format($preview['total'],0,',','.') }} dòng</p></div></div>
  <div class="forest-table-scroll"><table><thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
   <tr>@foreach($columns as $key => $label)<td><b>{{ number_format($preview['stats'][$key] ?? 0,0,',','.') }}</b></td>@endforeach</tr>
  </tbody></table></div>
  @foreach($preview['skipped_owners'] as $name => $count)
  <div class="forest-attention-note" role="status">Bỏ qua {{ $count }} dòng của "{{ $name }}": chưa khớp tài khoản nhân viên. Điền người phụ trách trên Sheet hoặc tạo tài khoản đúng tên đó rồi nhập lại.</div>
  @endforeach
  @if(($preview['stats']['source_rows'] ?? 0) === 0 && ($preview['stats']['changed'] ?? 0) === 0)
  <div class="forest-attention-note">Web đã có đủ dữ liệu của file này. Không cần nhập.</div>
  @endif
  <div class="forest-sheet-actions">{{ $this->importAction }} {{ $this->cancelAction }}</div>
 </section>
 @elseif($result)
 <section class="forest-card forest-team forest-sheet-import" data-step="done">
  <div class="forest-card-heading"><div><h2>Đã nhập xong</h2><p>File đã được xoá khỏi máy chủ.</p></div></div>
  <div class="forest-table-scroll"><table><thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
   <tr>@foreach($columns as $key => $label)<td><b>{{ number_format($result['stats'][$key] ?? 0,0,',','.') }}</b></td>@endforeach</tr>
  </tbody></table></div>
  @if(($result['stats']['changed'] ?? 0) > 0)
  <div class="forest-attention-note">Có {{ $result['stats']['changed'] }} dòng Sheet đã sửa. Xem tại <a class="forest-text-link" href="{{ $reviewUrl }}">Dòng cần xử lý</a>, lọc "Sheet đã sửa sau khi nhập".</div>
  @endif
 </section>
 @else
 <section class="forest-card forest-sheet-import" data-step="start">
  <div class="forest-card-heading"><div><h2>Cách nhập</h2></div></div>
  <ol class="forest-sheet-steps">
   <li>Mở Google Sheet "BOOKING FOREST HAIR", chọn <b>Tệp → Tải xuống → Microsoft Excel (.xlsx)</b>.</li>
   <li>Bấm <b>Chọn file Sheet</b> ở góc phải, chọn file vừa tải. Web kiểm tra và báo số dòng mới, dòng đã sửa. Chưa lưu gì ở bước này.</li>
   <li>Xem kết quả rồi bấm <b>Nhập vào web</b>. Nhập nhiều lần cũng không bị trùng.</li>
  </ol>
 </section>
 @endif
 <section class="forest-card forest-team">
  <div class="forest-card-heading"><div><h2>Các lần nhập gần đây</h2></div></div>
  <div class="forest-table-scroll"><table><thead><tr><th>Thời gian</th><th>Người nhập</th><th>Dòng mới</th><th>Video mới</th><th>Sheet đã sửa</th></tr></thead><tbody>
   @forelse($history as $log)
   @php($c = $log->getAttribute('changes') ?? [])
   <tr><td>{{ $log->created_at->format('d/m/Y H:i') }}</td><td>{{ $log->actor?->name ?? 'Máy chủ' }}</td><td>{{ $c['source_rows'] ?? 0 }}</td><td>{{ $c['videos_created'] ?? 0 }}</td><td>{{ $c['changed'] ?? 0 }}</td></tr>
   @empty
   <tr><td colspan="5">Chưa có lần nhập nào.</td></tr>
   @endforelse
  </tbody></table></div>
 </section>
</div>
</x-filament-panels::page>
