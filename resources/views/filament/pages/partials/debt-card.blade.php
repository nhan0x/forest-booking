{{-- Money owed to KOC, always with its scope written next to the number. --}}
<div class="forest-card forest-debt {{ $class ?? '' }}">
 <div class="forest-card-heading"><div><h2>Công nợ KOC</h2><p>Tính trên {{ $debt['bookings'] }} đợt đang chạy, mọi tháng</p></div></div>
 <dl>
  <div class="is-main"><dt>Đang nợ KOC<small>Phí của clip đã đăng và đợt trả cả gói, trừ phần đã trả</small></dt><dd>{{ $money($debt['owed']) }}</dd></div>
  <div><dt>Sẽ phát sinh thêm<small>Đợt tính theo clip, khi KOC đăng đủ số clip đã hẹn</small></dt><dd>+{{ $money($debt['upcoming']) }}</dd></div>
  <div class="is-total"><dt>Tổng nếu KOC đăng đủ</dt><dd>{{ $money($debt['owed'] + $debt['upcoming']) }}</dd></div>
  @if($debt['unknown'])<div class="is-warn"><dt>Chưa tính được<small>Chưa có phí hoặc số clip cam kết</small></dt><dd>{{ $debt['unknown'] }} đợt</dd></div>@endif
 </dl>
 <div class="forest-debt-month">Riêng các đợt tháng {{ $monthLabel }}: phí {{ $money($monthMoney['cost']) }} · đã trả {{ $money($monthMoney['paid']) }} · còn nợ {{ $money($monthMoney['balance']) }}</div>
</div>
