<x-filament-panels::page>
<style>
 .bw{display:flex;flex-direction:column;gap:18px;color:var(--ink,#20372e);font-variant-numeric:tabular-nums}
 .bw-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
 .bw-head-left{display:flex;align-items:baseline;gap:12px;flex-wrap:wrap}
 .bw-head h1{font-size:24px;font-weight:700;letter-spacing:-.5px;color:#183026;margin:0}
 .bw-sync-meta{display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#74837a;text-decoration:none}
 .bw-sync-meta:hover{color:#214e3c}
 .bw-sync-dot{width:6px;height:6px;border-radius:50%;background:#1f7a55}
 .bw-month{appearance:none;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='13' height='13' fill='none' viewBox='0 0 24 24' stroke='%235a6b62' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E") no-repeat right 10px center;border:1px solid #dce2d8;border-radius:9px;padding:7px 30px 7px 12px;font-size:12.5px;font-weight:600;color:#20372e;cursor:pointer}
 .bw-month:focus{outline:none;border-color:#214e3c}

 /* 4 Compact Brand Cards */
 .bw-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
 .bw-card{text-align:left;background:#fff;border:1px solid #e3e8df;border-radius:13px;padding:15px 17px;cursor:pointer;display:flex;flex-direction:column;gap:10px;transition:all .15s ease}
 .bw-card:hover{border-color:#c6d3c6;box-shadow:0 6px 18px -10px rgba(23,60,46,.14)}
 .bw-card.is-active{border-color:#214e3c;box-shadow:0 0 0 1px #214e3c}
 .bw-card-forest.is-active{border-color:#1f7a55;box-shadow:0 0 0 1px #1f7a55;background:#f5fbf7}
 .bw-card-yoneya.is-active{border-color:#5f4e94;box-shadow:0 0 0 1px #5f4e94;background:#f8f6fd}
 .bw-card-dual.is-active{border-color:#c07d14;box-shadow:0 0 0 1px #c07d14;background:#fffcf4}

 .bw-card-label{display:flex;align-items:center;justify-content:space-between;font-size:12px;font-weight:600;color:#5a6b61}
 .bw-card-label>span:first-child{display:inline-flex;align-items:center;gap:7px}
 .bw-dot{width:8px;height:8px;border-radius:3px;flex:none}
 .bw-dot-all{background:#214e3c}
 .bw-dot-forest{background:#1f7a55}
 .bw-dot-yoneya{background:#635199}
 .bw-dot-dual{background:#d48806}
 .bw-pct{font-size:11.5px;font-weight:600;color:#7a8880}

 .bw-val{display:flex;align-items:baseline;justify-content:space-between;gap:8px}
 .bw-num{font-size:28px;font-weight:700;letter-spacing:-1px;line-height:1;color:#183026}
 .bw-sub{font-size:12px;color:#74837a}

 .bw-bar{height:4px;border-radius:999px;background:#eef1ec;overflow:hidden}
 .bw-bar>i{display:block;height:100%;border-radius:999px}
 .bw-bar-all>i{background:#214e3c}
 .bw-bar-forest>i{background:#1f7a55}
 .bw-bar-yoneya>i{background:#635199}
 .bw-bar-dual>i{background:#d48806}

 /* Main Surface */
 .bw-box{background:#fff;border:1px solid #e3e8df;border-radius:14px;overflow:hidden}
 .bw-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 16px;border-bottom:1px solid #eef1ea;background:#fcfdfb}
 .bw-seg{display:inline-flex;background:#eef2eb;padding:3px;border-radius:9px;gap:3px}
 .bw-seg button{display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;padding:6px 12px;border-radius:7px;font-size:12.5px;font-weight:600;color:#55665c;cursor:pointer;transition:all .12s}
 .bw-seg button.is-active{background:#fff;color:#183026;box-shadow:0 1px 2px rgba(0,0,0,.07)}
 .bw-seg small{font-size:11px;font-weight:700;color:#74837a}
 .bw-seg button.is-active small{color:#214e3c}

 .bw-right{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
 .bw-pills{display:inline-flex;gap:2px;background:#f3f5f1;padding:3px;border-radius:8px}
 .bw-pills button{border:0;background:transparent;padding:4px 10px;border-radius:6px;font-size:12px;font-weight:600;color:#627369;cursor:pointer}
 .bw-pills button.is-active{background:#fff;color:#183026;box-shadow:0 1px 2px rgba(0,0,0,.06)}

 .bw-search{position:relative;width:210px}
 .bw-search svg{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:14px;height:14px;color:#8a978f;pointer-events:none}
 .bw-search input{width:100%;border:1px solid #dce2d8;border-radius:8px;padding:6px 10px 6px 30px;font-size:12.5px;color:#20372e;background:#fff}
 .bw-search input:focus{outline:none;border-color:#214e3c}

 /* Minimal Table */
 .bw-scroll{overflow-x:auto}
 .bw-tbl{width:100%;border-collapse:collapse;text-align:left}
 .bw-tbl th{padding:10px 16px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:#78877e;background:#f9faf7;border-bottom:1px solid #edf0e9;white-space:nowrap}
 .bw-tbl td{padding:12px 16px;font-size:13px;vertical-align:middle;border-bottom:1px solid #f2f5ef;color:#20372e}
 .bw-tbl tbody tr:hover{background:#fafcf9}
 .bw-tbl tbody tr:last-child td{border-bottom:0}

 .bw-koc{display:flex;align-items:center;gap:10px}
 .bw-av{width:30px;height:30px;border-radius:8px;display:grid;place-items:center;font-size:12px;font-weight:700;background:#edf2ea;color:#214e3c;text-transform:uppercase;flex:none}
 .bw-av.is-dual{background:#fef3d6;color:#945d06}
 .bw-handle{font-weight:600;color:#183026;text-decoration:none}
 .bw-handle:hover{color:#1f7a55;text-decoration:underline}

 .bw-tags{display:inline-flex;align-items:center;gap:5px}
 .bw-tag{display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:600;white-space:nowrap}
 .bw-tag-forest{background:#e7f5ee;color:#185c40}
 .bw-tag-yoneya{background:#f0edf9;color:#4a3a7a}
 .bw-tag-dual{background:#fef4da;color:#8c5605}
 .bw-tag-ok{background:#e7f6ec;color:#15623d}
 .bw-tag-warn{background:#fff1dc;color:#9a4d09}
 .bw-tag-muted{background:#f2f4f0;color:#728078}

 .bw-clips{display:flex;flex-wrap:wrap;gap:5px}
 .bw-clip{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:6px;background:#f3f6f1;border:1px solid #e2e8de;color:#20372e;font-size:11.5px;font-weight:600;text-decoration:none}
 .bw-clip:hover{background:#214e3c;border-color:#214e3c;color:#fff}
 .bw-clip-ads{width:5px;height:5px;border-radius:50%;background:#1f7a55}
 .bw-clip:hover .bw-clip-ads{background:#a7f3d0}

 .bw-dual-cell{display:flex;flex-direction:column;gap:5px}
 .bw-dual-top{display:flex;align-items:center;gap:8px;font-size:12.5px}
 .bw-dual-top b{color:#183026}
 .bw-dual-top span{font-size:11.5px;color:#74837a}

 .bw-go{color:#74837a;text-decoration:none;font-size:16px;padding:4px 8px;border-radius:6px}
 .bw-go:hover{background:#eef2eb;color:#183026}
 .bw-empty{padding:36px 16px;text-align:center;color:#7a8880;font-size:13px}

 @media(max-width:1100px){.bw-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
 @media(max-width:640px){.bw-grid{grid-template-columns:1fr}.bw-search{width:100%}.bw-tbl th,.bw-tbl td{padding:10px 12px}}
</style>

<div class="bw">
 <div class="forest-loading" wire:loading.flex wire:target="selectBrand,selectMode,selectClip,month,brand,clip,search">
  <i></i> Đang tải…
 </div>

 <header class="bw-head">
  <div class="bw-head-left">
   <h1>Forest Hair &amp; Yoneya</h1>
   <a href="{{ $syncUrl }}" class="bw-sync-meta" title="Xem lịch sử đồng bộ">
    <span class="bw-sync-dot"></span>
    <span>{{ $lastRun ? $lastRun->created_at->timezone(config('sample_sheets.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m H:i') : $scheduleTime }}</span>
   </a>
  </div>
  <select wire:model.live="month" class="bw-month" aria-label="Tháng">
   <option value="all">Tất cả tháng</option>
   @foreach($data['months'] as $m)
    <option value="{{ $m }}">Tháng {{ substr($m, 5, 2) }}/{{ substr($m, 0, 4) }}</option>
   @endforeach
  </select>
 </header>

 @if(!$owner)
  <section class="bw-box"><div class="bw-empty">Chưa tìm thấy tài khoản {{ $ownerName }}.</div></section>
 @else
  @php
   $s = $data['summary'];
   $pct = fn (int $done, int $total): int => $total > 0 ? (int) round(($done / $total) * 100) : 0;
   $allPct = $pct($s['all']['done'], $s['all']['bookings']);
   $forestPct = $pct($s['forest']['done'], $s['forest']['bookings']);
   $yoneyaPct = $pct($s['yoneya']['done'], $s['yoneya']['bookings']);
   $dualPct = $pct($s['dual']['both_done'], $s['dual']['kocs']);
  @endphp

  <section class="bw-grid">
   <button type="button" wire:click="selectBrand('all')" class="bw-card {{ $brand === 'all' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-label"><span><i class="bw-dot bw-dot-all"></i>Tất cả</span><span class="bw-pct">{{ $allPct }}%</span></div>
    <div class="bw-val"><span class="bw-num">{{ number_format($s['all']['bookings']) }}</span><span class="bw-sub">{{ $s['all']['clips'] }} clip</span></div>
    <div class="bw-bar bw-bar-all"><i style="width:{{ $allPct }}%"></i></div>
   </button>

   <button type="button" wire:click="selectBrand('forest')" class="bw-card bw-card-forest {{ $brand === 'forest' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-label"><span><i class="bw-dot bw-dot-forest"></i>Forest Hair</span><span class="bw-pct">{{ $forestPct }}%</span></div>
    <div class="bw-val"><span class="bw-num">{{ number_format($s['forest']['bookings']) }}</span><span class="bw-sub">{{ $s['forest']['clips'] }} clip</span></div>
    <div class="bw-bar bw-bar-forest"><i style="width:{{ $forestPct }}%"></i></div>
   </button>

   <button type="button" wire:click="selectBrand('yoneya')" class="bw-card bw-card-yoneya {{ $brand === 'yoneya' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-label"><span><i class="bw-dot bw-dot-yoneya"></i>Yoneya</span><span class="bw-pct">{{ $yoneyaPct }}%</span></div>
    <div class="bw-val"><span class="bw-num">{{ number_format($s['yoneya']['bookings']) }}</span><span class="bw-sub">{{ $s['yoneya']['clips'] }} clip</span></div>
    <div class="bw-bar bw-bar-yoneya"><i style="width:{{ $yoneyaPct }}%"></i></div>
   </button>

   <button type="button" wire:click="selectBrand('dual')" class="bw-card bw-card-dual {{ $mode === 'dual' || $brand === 'dual' ? 'is-active' : '' }}">
    <div class="bw-card-label"><span><i class="bw-dot bw-dot-dual"></i>Nhận 2 Brand</span><span class="bw-pct">{{ $dualPct }}%</span></div>
    <div class="bw-val"><span class="bw-num">{{ number_format($s['dual']['kocs']) }}</span><span class="bw-sub">{{ $s['dual']['both_done'] }} đủ 2</span></div>
    <div class="bw-bar bw-bar-dual"><i style="width:{{ $dualPct }}%"></i></div>
   </button>
  </section>

  <section class="bw-box">
   <div class="bw-toolbar">
    <div class="bw-seg" role="tablist">
     <button type="button" wire:click="selectMode('list')" class="{{ $mode === 'list' ? 'is-active' : '' }}">
      Danh sách <small>{{ count($data['rows']) }}</small>
     </button>
     <button type="button" wire:click="selectMode('dual')" class="{{ $mode === 'dual' ? 'is-active' : '' }}">
      Đối chiếu 2 Brand <small>{{ count($data['dualKocs']) }}</small>
     </button>
    </div>

    <div class="bw-right">
     <div class="bw-pills">
      <button type="button" wire:click="selectClip('all')" class="{{ $clip === 'all' ? 'is-active' : '' }}">Tất cả</button>
      <button type="button" wire:click="selectClip('done')" class="{{ $clip === 'done' ? 'is-active' : '' }}">Có clip</button>
      <button type="button" wire:click="selectClip('pending')" class="{{ $clip === 'pending' ? 'is-active' : '' }}">Chờ</button>
     </div>
     <div class="bw-search">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/></svg>
      <input type="search" wire:model.live.debounce.250ms="search" placeholder="Tìm KOC…" aria-label="Tìm KOC">
     </div>
    </div>
   </div>

   <div class="bw-scroll">
    @if($mode === 'dual')
     <table class="bw-tbl">
      <thead>
       <tr>
        <th>KOC</th>
        <th>Forest Hair</th>
        <th>Yoneya</th>
        <th>Trạng thái</th>
       </tr>
      </thead>
      <tbody>
       @forelse($data['dualKocs'] as $koc)
        <tr>
         <td>
          <div class="bw-koc">
           <span class="bw-av is-dual">{{ mb_substr($koc['tiktok_id'], 0, 1) }}</span>
           <a class="bw-handle" href="https://www.tiktok.com/{{ '@'.$koc['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$koc['tiktok_id'] }}</a>
          </div>
         </td>
         <td>
          <div class="bw-dual-cell">
           <div class="bw-dual-top"><b>{{ $koc['forest']['clips'] }} clip</b><span>{{ implode(', ', $koc['forest']['products']) }}</span></div>
           @if($koc['forest']['videos'] !== [])
            <div class="bw-clips">
             @foreach($koc['forest']['videos'] as $i => $v)
              <a class="bw-clip" href="{{ $v['url'] }}" target="_blank" rel="noopener">@if($v['has_ads'])<i class="bw-clip-ads"></i>@endif Clip {{ $i + 1 }}</a>
             @endforeach
            </div>
           @endif
          </div>
         </td>
         <td>
          <div class="bw-dual-cell">
           <div class="bw-dual-top"><b>{{ $koc['yoneya']['clips'] }} clip</b><span>{{ implode(', ', $koc['yoneya']['products']) }}</span></div>
           @if($koc['yoneya']['videos'] !== [])
            <div class="bw-clips">
             @foreach($koc['yoneya']['videos'] as $i => $v)
              <a class="bw-clip" href="{{ $v['url'] }}" target="_blank" rel="noopener">@if($v['has_ads'])<i class="bw-clip-ads"></i>@endif Clip {{ $i + 1 }}</a>
             @endforeach
            </div>
           @endif
          </div>
         </td>
         <td>
          @php($k = $koc['status']['key'])
          <span class="bw-tag {{ $k === 'both_done' ? 'bw-tag-ok' : ($k === 'none' ? 'bw-tag-muted' : 'bw-tag-warn') }}">
           {{ match ($k) { 'both_done' => 'Đủ 2 Brand', 'missing_yoneya' => 'Thiếu Yoneya', 'missing_forest' => 'Thiếu Forest', default => 'Chờ clip' } }}
          </span>
         </td>
        </tr>
       @empty
        <tr><td colspan="4" class="bw-empty">Không có KOC nào khớp bộ lọc.</td></tr>
       @endforelse
      </tbody>
     </table>
    @else
     <table class="bw-tbl">
      <thead>
       <tr>
        <th>KOC</th>
        <th>Brand</th>
        <th>Sản phẩm</th>
        <th>Duyệt</th>
        <th>Clip</th>
        <th></th>
       </tr>
      </thead>
      <tbody>
       @forelse($data['rows'] as $row)
        <tr>
         <td>
          <div class="bw-koc">
           <span class="bw-av {{ $row['is_dual'] ? 'is-dual' : '' }}">{{ mb_substr($row['tiktok_id'], 0, 1) }}</span>
           <a class="bw-handle" href="https://www.tiktok.com/{{ '@'.$row['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$row['tiktok_id'] }}</a>
          </div>
         </td>
         <td>
          <div class="bw-tags">
           <span class="bw-tag {{ $row['brand'] === 'Yoneya' ? 'bw-tag-yoneya' : 'bw-tag-forest' }}">{{ $row['brand'] }}</span>
           @if($row['is_dual'])<span class="bw-tag bw-tag-dual" title="Nhận cả 2 Brand">2 Brand</span>@endif
          </div>
         </td>
         <td>{{ implode(', ', $row['products']) ?: '—' }}</td>
         <td style="color:#6c7b72">{{ $row['sent_at'] }}</td>
         <td>
          @if($row['clips_count'] > 0)
           <div class="bw-clips">
            @foreach($row['videos'] as $i => $v)
             <a class="bw-clip" href="{{ $v['url'] }}" target="_blank" rel="noopener">@if($v['has_ads'])<i class="bw-clip-ads"></i>@endif Clip {{ $i + 1 }}</a>
            @endforeach
           </div>
          @else
           <span style="color:#9aa69e">—</span>
          @endif
         </td>
         <td style="text-align:right">
          <a class="bw-go" href="{{ $bookingsUrl }}?search={{ urlencode($row['tiktok_id']) }}" title="Xem chi tiết">›</a>
         </td>
        </tr>
       @empty
        <tr><td colspan="6" class="bw-empty">Không có dữ liệu khớp bộ lọc.</td></tr>
       @endforelse
      </tbody>
     </table>
    @endif
   </div>
  </section>
 @endif
</div>
</x-filament-panels::page>
