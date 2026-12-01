<x-filament-panels::page>
<style>
 .fb-bw-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px;margin-bottom:16px}
 .fb-bw-head h1{font-size:1.45rem;font-weight:700;color:#0f291e;margin:0}
 .fb-bw-head p{font-size:.875rem;color:#52665c;margin:4px 0 0}
 .fb-bw-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:16px}
 .fb-bw-card{text-align:left;background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:14px 16px;cursor:pointer;transition:all .15s ease;display:flex;flex-direction:column;gap:6px}
 .fb-bw-card:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(15,41,30,.07)}
 .fb-bw-card.is-active{border-width:2px}
 .fb-bw-card.is-all.is-active{border-color:#0f291e;background:#f8faf9}
 .fb-bw-card.is-forest{border-left:4px solid #10b981}
 .fb-bw-card.is-forest.is-active{border-color:#059669;background:#ecfdf5}
 .fb-bw-card.is-yoneya{border-left:4px solid #6366f1}
 .fb-bw-card.is-yoneya.is-active{border-color:#4f46e5;background:#eef2ff}
 .fb-bw-card.is-dual{border-left:4px solid #f59e0b}
 .fb-bw-card.is-dual.is-active{border-color:#d97706;background:#fffbeb}
 .fb-bw-card-title{font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#475569;display:flex;justify-content:space-between;align-items:center}
 .fb-bw-card-num{font-size:1.55rem;font-weight:800;color:#0f172a;line-height:1.1}
 .fb-bw-card-meta{font-size:.78rem;color:#64748b}
 .fb-bw-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;margin-bottom:14px}
 .fb-bw-tabs{display:flex;gap:6px;flex-wrap:wrap}
 .fb-bw-tab{padding:7px 14px;border-radius:9px;font-size:.85rem;font-weight:600;border:1px solid #cbd5e1;background:#fff;color:#334155;cursor:pointer}
 .fb-bw-tab.is-active{background:#0f291e;border-color:#0f291e;color:#fff}
 .fb-bw-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
 .fb-bw-filters select,.fb-bw-filters input{font-size:.85rem;padding:6px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#0f172a}
 .fb-bw-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:.75rem;font-weight:700;white-space:nowrap}
 .fb-bw-badge-forest{background:#d1fae5;color:#065f46}
 .fb-bw-badge-yoneya{background:#e0e7ff;color:#3730a3}
 .fb-bw-badge-dual{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
 .fb-bw-badge-ok{background:#dcfce7;color:#166534}
 .fb-bw-badge-warn{background:#ffedd5;color:#9a3412}
 .fb-bw-badge-gray{background:#f1f5f9;color:#475569}
 .fb-bw-links{display:flex;flex-wrap:wrap;gap:5px}
 .fb-bw-link{display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:6px;background:#f1f5f9;color:#0f172a;font-size:.75rem;font-weight:600;text-decoration:none}
 .fb-bw-link:hover{background:#e2e8f0}
 .fb-bw-koc a{font-weight:700;color:#0f291e;text-decoration:none}
 .fb-bw-koc a:hover{text-decoration:underline}
 .fb-bw-sub{font-size:.76rem;color:#64748b;margin-top:2px}
 .fb-bw-dual-cell{min-width:190px}
</style>

<div class="forest-dashboard">
 <div class="fb-bw-head">
  <div>
   <h1>Không gian 2 Brand · {{ $ownerName }}</h1>
   <p>
    Tách rõ <b>Forest Hair</b> và <b>Yoneya</b>, tự động đánh dấu KOC nhận cả 2 brand.
    @if($lastRun)
     · Đồng bộ gần nhất: <b>{{ $lastRun->created_at->timezone(config('sample_sheets.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i') }}</b>
    @endif
    · Tự cập nhật <b>{{ $scheduleTime }}</b> mỗi tối · <a class="forest-text-link" href="{{ $syncUrl }}">Lịch sử đồng bộ</a>
   </p>
  </div>
 </div>

 @if(!$owner)
  <section class="forest-card">
   <p>Chưa tìm thấy tài khoản nhân viên <b>{{ $ownerName }}</b>. Kiểm tra lại cấu hình tài khoản.</p>
  </section>
 @else
  @php($s = $data['summary'])

  {{-- 4 clickable brand summary cards --}}
  <div class="fb-bw-cards">
   <button type="button" wire:click="selectBrand('all')" class="fb-bw-card is-all {{ $brand === 'all' && $mode === 'list' ? 'is-active' : '' }}">
    <span class="fb-bw-card-title">Tất cả (2 Brand)</span>
    <span class="fb-bw-card-num">{{ number_format($s['all']['bookings']) }} đợt</span>
    <span class="fb-bw-card-meta">{{ $s['all']['kocs'] }} KOC · {{ $s['all']['clips'] }} clip · {{ $s['all']['pending'] }} chờ clip</span>
   </button>

   <button type="button" wire:click="selectBrand('forest')" class="fb-bw-card is-forest {{ $brand === 'forest' && $mode === 'list' ? 'is-active' : '' }}">
    <span class="fb-bw-card-title"><span>🌿 Forest Hair</span><span class="fb-bw-badge fb-bw-badge-forest">Brand 1</span></span>
    <span class="fb-bw-card-num">{{ number_format($s['forest']['bookings']) }} đợt</span>
    <span class="fb-bw-card-meta">{{ $s['forest']['kocs'] }} KOC · {{ $s['forest']['clips'] }} clip · {{ $s['forest']['pending'] }} chờ clip</span>
   </button>

   <button type="button" wire:click="selectBrand('yoneya')" class="fb-bw-card is-yoneya {{ $brand === 'yoneya' && $mode === 'list' ? 'is-active' : '' }}">
    <span class="fb-bw-card-title"><span>✨ Yoneya</span><span class="fb-bw-badge fb-bw-badge-yoneya">Brand 2</span></span>
    <span class="fb-bw-card-num">{{ number_format($s['yoneya']['bookings']) }} đợt</span>
    <span class="fb-bw-card-meta">{{ $s['yoneya']['kocs'] }} KOC · {{ $s['yoneya']['clips'] }} clip · {{ $s['yoneya']['pending'] }} chờ clip</span>
   </button>

   <button type="button" wire:click="selectBrand('dual')" class="fb-bw-card is-dual {{ $mode === 'dual' || $brand === 'dual' ? 'is-active' : '' }}">
    <span class="fb-bw-card-title"><span>🔥 KOC nhận cả 2 Brand</span><span class="fb-bw-badge fb-bw-badge-dual">2 Brand</span></span>
    <span class="fb-bw-card-num">{{ number_format($s['dual']['kocs']) }} KOC</span>
    <span class="fb-bw-card-meta">{{ $s['dual']['both_done'] }} đủ cả 2 · {{ $s['dual']['partial'] }} thiếu 1 bên · {{ $s['dual']['none'] }} chưa đăng</span>
   </button>
  </div>

  {{-- Mode switcher + filters --}}
  <div class="fb-bw-bar">
   <div class="fb-bw-tabs">
    <button type="button" wire:click="selectMode('list')" class="fb-bw-tab {{ $mode === 'list' ? 'is-active' : '' }}">
     Danh sách theo Brand ({{ count($data['rows']) }})
    </button>
    <button type="button" wire:click="selectMode('dual')" class="fb-bw-tab {{ $mode === 'dual' ? 'is-active' : '' }}">
     Đối chiếu KOC nhận 2 Brand ({{ count($data['dualKocs']) }})
    </button>
   </div>

   <div class="fb-bw-filters">
    <select wire:model.live="month" aria-label="Lọc theo tháng">
     <option value="all">Tất cả tháng</option>
     @foreach($data['months'] as $m)
      <option value="{{ $m }}">Tháng {{ substr($m, 5, 2) }}/{{ substr($m, 0, 4) }}</option>
     @endforeach
    </select>

    @if($mode === 'list')
     <select wire:model.live="brand" aria-label="Lọc theo brand">
      <option value="all">Cả 2 Brand</option>
      <option value="forest">Chỉ Forest Hair</option>
      <option value="yoneya">Chỉ Yoneya</option>
      <option value="dual">Chỉ KOC nhận cả 2 Brand</option>
     </select>
    @endif

    <select wire:model.live="clip" aria-label="Lọc theo clip">
     <option value="all">Tất cả trạng thái clip</option>
     <option value="done">Đã có clip</option>
     <option value="pending">Chưa có / còn thiếu clip</option>
    </select>

    <input type="search" wire:model.live.debounce.250ms="search" placeholder="Tìm @handle, tên KOC, sản phẩm…" aria-label="Tìm KOC">
   </div>
  </div>

  @if($mode === 'dual')
   {{-- Side-by-side matrix for KOCs working with BOTH brands --}}
   <section class="forest-card forest-team">
    <div class="forest-card-heading">
     <div>
      <h2>Đối chiếu KOC nhận cả 2 Brand (Forest Hair + Yoneya)</h2>
      <p>Mỗi dòng là 1 KOC nhận song song cả 2 brand — nhìn 1 lần biết ngay bên nào đã trả clip, bên nào còn thiếu.</p>
     </div>
    </div>
    <div class="forest-table-scroll">
     <table>
      <thead>
       <tr>
        <th>KOC</th>
        <th>🌿 Forest Hair</th>
        <th>✨ Yoneya</th>
        <th>Tình trạng 2 Brand</th>
       </tr>
      </thead>
      <tbody>
       @forelse($data['dualKocs'] as $koc)
        <tr>
         <td class="fb-bw-koc">
          <a href="https://www.tiktok.com/{{ '@'.$koc['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$koc['tiktok_id'] }}</a>
          @if($koc['creator_name'] && strtolower($koc['creator_name']) !== strtolower($koc['tiktok_id']))
           <div class="fb-bw-sub">{{ $koc['creator_name'] }}</div>
          @endif
         </td>
         <td class="fb-bw-dual-cell">
          <div><b>{{ $koc['forest']['clips'] }} clip</b> · {{ $koc['forest']['bookings'] }} đợt</div>
          <div class="fb-bw-sub">{{ implode(', ', $koc['forest']['products']) ?: 'Forest Hair' }}</div>
          @if($koc['forest']['videos'] !== [])
           <div class="fb-bw-links" style="margin-top:4px">
            @foreach($koc['forest']['videos'] as $i => $v)
             <a class="fb-bw-link" href="{{ $v['url'] }}" target="_blank" rel="noopener">Clip {{ $i + 1 }}{{ $v['has_ads'] ? ' · Ads' : '' }} ↗</a>
            @endforeach
           </div>
          @endif
         </td>
         <td class="fb-bw-dual-cell">
          <div><b>{{ $koc['yoneya']['clips'] }} clip</b> · {{ $koc['yoneya']['bookings'] }} đợt</div>
          <div class="fb-bw-sub">{{ implode(', ', $koc['yoneya']['products']) ?: 'Yoneya' }}</div>
          @if($koc['yoneya']['videos'] !== [])
           <div class="fb-bw-links" style="margin-top:4px">
            @foreach($koc['yoneya']['videos'] as $i => $v)
             <a class="fb-bw-link" href="{{ $v['url'] }}" target="_blank" rel="noopener">Clip {{ $i + 1 }}{{ $v['has_ads'] ? ' · Ads' : '' }} ↗</a>
            @endforeach
           </div>
          @endif
         </td>
         <td>
          @php($tone = $koc['status']['tone'])
          <span class="fb-bw-badge {{ $tone === 'success' ? 'fb-bw-badge-ok' : ($tone === 'warning' ? 'fb-bw-badge-warn' : 'fb-bw-badge-gray') }}">
           {{ $koc['status']['label'] }}
          </span>
         </td>
        </tr>
       @empty
        <tr><td colspan="4">Không có KOC nào khớp bộ lọc hiện tại.</td></tr>
       @endforelse
      </tbody>
     </table>
    </div>
   </section>
  @else
   {{-- Brand-separated booking list --}}
   <section class="forest-card forest-team">
    <div class="forest-card-heading">
     <div>
      <h2>
       @if($brand === 'forest') Danh sách 🌿 Forest Hair
       @elseif($brand === 'yoneya') Danh sách ✨ Yoneya
       @elseif($brand === 'dual') Các đợt của KOC nhận cả 2 Brand
       @else Danh sách tất cả các đợt (2 Brand)
       @endif
      </h2>
      <p>Hiển thị {{ count($data['rows']) }} đợt hợp tác. Bấm vào KOC để mở TikTok hoặc sang bảng Hợp tác để thêm/sửa clip.</p>
     </div>
    </div>
    <div class="forest-table-scroll">
     <table>
      <thead>
       <tr>
        <th>KOC</th>
        <th>Brand</th>
        <th>Sản phẩm</th>
        <th>Tháng / Duyệt</th>
        <th>Clip đã đăng</th>
        <th></th>
       </tr>
      </thead>
      <tbody>
       @forelse($data['rows'] as $row)
        <tr>
         <td class="fb-bw-koc">
          <a href="https://www.tiktok.com/{{ '@'.$row['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$row['tiktok_id'] }}</a>
          <div class="fb-bw-sub">{{ $row['code'] }}</div>
         </td>
         <td>
          <div style="display:flex;flex-wrap:wrap;gap:4px">
           @if($row['brand'] === 'Yoneya')
            <span class="fb-bw-badge fb-bw-badge-yoneya">✨ Yoneya</span>
           @else
            <span class="fb-bw-badge fb-bw-badge-forest">🌿 Forest Hair</span>
           @endif
           @if($row['is_dual'])
            <span class="fb-bw-badge fb-bw-badge-dual" title="KOC này nhận mẫu ở cả Forest Hair và Yoneya">2 Brand</span>
           @endif
          </div>
         </td>
         <td>
          <b>{{ implode(', ', $row['products']) ?: '—' }}</b>
          @if($row['notes'])
           <div class="fb-bw-sub">{{ \Illuminate\Support\Str::limit($row['notes'], 70) }}</div>
          @endif
         </td>
         <td>
          <div>{{ $row['month'] }}</div>
          <div class="fb-bw-sub">Duyệt: {{ $row['sent_at'] }}</div>
         </td>
         <td>
          @if($row['clips_count'] > 0)
           <div class="fb-bw-links">
            @foreach($row['videos'] as $i => $v)
             <a class="fb-bw-link" href="{{ $v['url'] }}" target="_blank" rel="noopener">Clip {{ $i + 1 }}{{ $v['has_ads'] ? ' · Ads' : '' }} ↗</a>
            @endforeach
           </div>
          @else
           <span class="fb-bw-badge fb-bw-badge-gray">Chưa có clip</span>
          @endif
         </td>
         <td>
          <a class="forest-text-link" href="{{ $bookingsUrl }}?search={{ urlencode($row['tiktok_id']) }}">Chi tiết ›</a>
         </td>
        </tr>
       @empty
        <tr><td colspan="6">Không có đợt nào khớp bộ lọc hiện tại.</td></tr>
       @endforelse
      </tbody>
     </table>
    </div>
   </section>
  @endif
 @endif
</div>
</x-filament-panels::page>
