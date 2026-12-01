<x-filament-panels::page>
<div class="forest-dashboard">
 <section class="forest-card forest-team">
  <div class="forest-card-heading">
   <div>
    <h2>Nguồn Google Sheets đang theo dõi</h2>
    <p>Tài khoản sở hữu: <b>{{ $ownerName }}</b> · Lịch tự động: <b>{{ $scheduleTime }} mỗi tối (giờ VN)</b></p>
   </div>
  </div>
  <div class="forest-table-scroll">
   <table>
    <thead>
     <tr>
      <th>Nguồn</th>
      <th>Nhãn hàng</th>
      <th>Google Sheet</th>
     </tr>
    </thead>
    <tbody>
     @foreach($sources as $source)
     <tr>
      <td><b>{{ $source['label'] }}</b></td>
      <td>{{ $source['brand'] }}</td>
      <td><a class="forest-text-link" href="https://docs.google.com/spreadsheets/d/{{ $source['spreadsheet_id'] }}/edit" target="_blank" rel="noopener">Mở Sheet ↗</a></td>
     </tr>
     @endforeach
    </tbody>
   </table>
  </div>
 </section>

 @if($lastResults)
 <section class="forest-card forest-team">
  <div class="forest-card-heading">
   <div>
    <h2>Kết quả lần bấm vừa rồi</h2>
   </div>
  </div>
  <div class="forest-table-scroll">
   <table>
    <thead>
     <tr>
      <th>Nguồn</th>
      <th>Trạng thái</th>
      <th>KOC mới</th>
      <th>Đợt mới</th>
      <th>Đợt cập nhật</th>
      <th>Video mới</th>
      <th>Video cập nhật</th>
     </tr>
    </thead>
    <tbody>
     @foreach($lastResults as $r)
     <tr>
      <td><b>{{ $r['label'] }}</b></td>
      <td>
       @if($r['status'] === 'synced') Đã cập nhật
       @elseif($r['status'] === 'unchanged') Không có thay đổi
       @else Lỗi: {{ $r['error'] }}
       @endif
      </td>
      <td>{{ $r['stats']['creators_created'] ?? 0 }}</td>
      <td>{{ $r['stats']['bookings_created'] ?? 0 }}</td>
      <td>{{ $r['stats']['bookings_updated'] ?? 0 }}</td>
      <td>{{ $r['stats']['videos_created'] ?? 0 }}</td>
      <td>{{ $r['stats']['videos_updated'] ?? 0 }}</td>
     </tr>
     @endforeach
    </tbody>
   </table>
  </div>
 </section>
 @endif

 <section class="forest-card forest-team">
  <div class="forest-card-heading">
   <div>
    <h2>Lịch sử đồng bộ gần đây</h2>
   </div>
  </div>
  <div class="forest-table-scroll">
   <table>
    <thead>
     <tr>
      <th>Thời gian</th>
      <th>Nguồn</th>
      <th>Thực hiện</th>
      <th>Trạng thái</th>
      <th>Đợt mới</th>
      <th>Video mới</th>
      <th>Ghi chú</th>
     </tr>
    </thead>
    <tbody>
     @forelse($history as $run)
     @php($s = $run->stats ?? [])
     <tr>
      <td>{{ $run->created_at->timezone(config('sample_sheets.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i') }}</td>
      <td><b>{{ $run->label }}</b></td>
      <td>{{ $run->triggeredBy?->name ?? 'Tự động (Cron)' }}</td>
      <td>
       @if($run->status === 'synced') Đã cập nhật
       @elseif($run->status === 'unchanged') Không đổi
       @else Lỗi
       @endif
      </td>
      <td>{{ $s['bookings_created'] ?? 0 }}</td>
      <td>{{ $s['videos_created'] ?? 0 }}</td>
      <td>
       @if($run->error)
        {{ $run->error }}
       @elseif(!empty($run->warnings))
        {{ count($run->warnings) }} cảnh báo (vd: {{ $run->warnings[0] }})
       @else
        —
       @endif
      </td>
     </tr>
     @empty
     <tr><td colspan="7">Chưa có lần đồng bộ nào.</td></tr>
     @endforelse
    </tbody>
   </table>
  </div>
 </section>
</div>
</x-filament-panels::page>
