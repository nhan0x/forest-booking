<x-filament-panels::page>
<style>
 .bw-wrap{display:flex;flex-direction:column;gap:22px;color:var(--ink,#20372e);font-variant-numeric:tabular-nums}
 .bw-hero{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px}
 .bw-eyebrow{display:inline-flex;align-items:center;gap:7px;font-size:11px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#4f6b5c;margin-bottom:6px}
 .bw-eyebrow-dot{width:7px;height:7px;border-radius:50%;background:#1f7a55;box-shadow:0 0 0 3px rgba(31,122,85,.16)}
 .bw-hero h1{font-size:26px;font-weight:700;letter-spacing:-.6px;line-height:1.2;color:#183026;margin:0}
 .bw-hero-sub{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:6px;font-size:12.5px;color:#66756d}
 .bw-hero-sub a{color:#214e3c;font-weight:600;text-decoration:none;border-bottom:1px solid rgba(33,78,60,.28)}
 .bw-hero-sub a:hover{border-bottom-color:#214e3c}
 .bw-hero-right{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
 .bw-month-select{appearance:none;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' fill='none' viewBox='0 0 24 24' stroke='%235a6b62' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E") no-repeat right 11px center;border:1px solid #d9e0d5;border-radius:10px;padding:8px 34px 8px 13px;font-size:13px;font-weight:600;color:#20372e;cursor:pointer;transition:border-color .15s,box-shadow .15s}
 .bw-month-select:hover,.bw-month-select:focus{border-color:#214e3c;outline:none;box-shadow:0 0 0 3px rgba(33,78,60,.08)}

 /* KPI Brand Cards */
 .bw-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
 .bw-card{position:relative;text-align:left;background:#fff;border:1px solid #e2e7de;border-radius:14px;padding:18px 20px;cursor:pointer;display:flex;flex-direction:column;gap:12px;transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease,background .16s ease}
 .bw-card:hover{transform:translateY(-2px);border-color:#c4d1c4;box-shadow:0 10px 24px -10px rgba(23,60,46,.12)}
 .bw-card.is-active{border-color:#214e3c;box-shadow:0 0 0 1px #214e3c,0 12px 28px -12px rgba(23,60,46,.18)}
 .bw-card-all.is-active{background:linear-gradient(180deg,#ffffff 0%,#f4f7f2 100%)}
 .bw-card-forest.is-active{border-color:#1f6f50;box-shadow:0 0 0 1px #1f6f50,0 12px 28px -12px rgba(31,111,80,.18);background:linear-gradient(180deg,#ffffff 0%,#eff8f3 100%)}
 .bw-card-yoneya.is-active{border-color:#5b4b8a;box-shadow:0 0 0 1px #5b4b8a,0 12px 28px -12px rgba(91,75,138,.18);background:linear-gradient(180deg,#ffffff 0%,#f5f3fb 100%)}
 .bw-card-dual.is-active{border-color:#b7791f;box-shadow:0 0 0 1px #b7791f,0 12px 28px -12px rgba(183,121,31,.18);background:linear-gradient(180deg,#ffffff 0%,#fefaf0 100%)}

 .bw-card-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
 .bw-card-brand{display:inline-flex;align-items:center;gap:8px;font-size:12px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:#4a5d52}
 .bw-brand-dot{width:9px;height:9px;border-radius:3px;flex:none}
 .bw-dot-all{background:#214e3c}
 .bw-dot-forest{background:#1f7a55}
 .bw-dot-yoneya{background:#635199}
 .bw-dot-dual{background:#d48806}
 .bw-card-tag{font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;background:#f2f5f0;color:#4f6357}
 .bw-card-forest .bw-card-tag{background:#e6f4ed;color:#1b6245}
 .bw-card-yoneya .bw-card-tag{background:#efecf9;color:#4f3f7d}
 .bw-card-dual .bw-card-tag{background:#fdf3dc;color:#945d06}

 .bw-card-main{display:flex;align-items:baseline;gap:7px}
 .bw-card-num{font-size:32px;font-weight:700;letter-spacing:-1.2px;line-height:1;color:#183026}
 .bw-card-unit{font-size:13.5px;font-weight:500;color:#6f7f76}

 .bw-card-foot{display:flex;flex-direction:column;gap:7px}
 .bw-progress{height:5px;border-radius:999px;background:#edf0ea;overflow:hidden}
 .bw-progress-bar{height:100%;border-radius:999px;transition:width .25s ease}
 .bw-bar-all{background:#214e3c}
 .bw-bar-forest{background:#1f7a55}
 .bw-bar-yoneya{background:#635199}
 .bw-bar-dual{background:#d48806}
 .bw-card-meta{display:flex;justify-content:space-between;align-items:center;font-size:11.5px;color:#6b7a71}
 .bw-card-meta b{color:#20372e;font-weight:600}

 /* Surface & Toolbar */
 .bw-surface{background:#fff;border:1px solid #e2e7de;border-radius:16px;overflow:hidden}
 .bw-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid #edf0e9;background:#fcfdfb}
 .bw-seg{display:inline-flex;background:#eef2eb;padding:4px;border-radius:11px;gap:4px}
 .bw-seg-btn{display:inline-flex;align-items:center;gap:7px;border:0;background:transparent;padding:7px 14px;border-radius:8px;font-size:13px;font-weight:600;color:#4f6257;cursor:pointer;transition:all .15s ease}
 .bw-seg-btn:hover{color:#183026}
 .bw-seg-btn.is-active{background:#fff;color:#183026;box-shadow:0 1px 3px rgba(15,41,30,.08),0 1px 1px rgba(15,41,30,.04)}
 .bw-seg-count{font-size:11px;font-weight:700;padding:1px 7px;border-radius:999px;background:#e5ebe1;color:#395244}
 .bw-seg-btn.is-active .bw-seg-count{background:#214e3c;color:#fff}

 .bw-controls{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
 .bw-pills{display:inline-flex;gap:4px;background:#f4f6f2;padding:3px;border-radius:9px;border:1px solid #e7ece3}
 .bw-pill-btn{border:0;background:transparent;padding:5px 11px;border-radius:6px;font-size:12px;font-weight:600;color:#5d6e64;cursor:pointer;transition:all .15s}
 .bw-pill-btn:hover{color:#183026}
 .bw-pill-btn.is-active{background:#fff;color:#183026;box-shadow:0 1px 2px rgba(0,0,0,.06)}

 .bw-search{position:relative;min-width:230px}
 .bw-search svg{position:absolute;left:11px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:#829188;pointer-events:none}
 .bw-search input{width:100%;border:1px solid #d9e0d5;border-radius:9px;padding:7px 12px 7px 33px;font-size:13px;color:#20372e;background:#fff;transition:border-color .15s,box-shadow .15s}
 .bw-search input::placeholder{color:#94a199}
 .bw-search input:focus{outline:none;border-color:#214e3c;box-shadow:0 0 0 3px rgba(33,78,60,.08)}

 .bw-section-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:13px 20px;background:#fff;border-bottom:1px solid #f0f3ec}
 .bw-section-bar h2{font-size:14.5px;font-weight:700;color:#183026;margin:0}
 .bw-section-bar p{font-size:12px;color:#74837a;margin:0}

 /* Clean Table */
 .bw-table-wrap{overflow-x:auto}
 .bw-table{width:100%;border-collapse:collapse;text-align:left}
 .bw-table th{padding:11px 20px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6c7c73;background:#f8faf6;border-bottom:1px solid #eaece6;white-space:nowrap}
 .bw-table td{padding:14px 20px;font-size:13px;vertical-align:middle;border-bottom:1px solid #f1f4ee;color:#20372e}
 .bw-table tbody tr{transition:background .12s ease}
 .bw-table tbody tr:hover{background:#fafcf8}
 .bw-table tbody tr:last-child td{border-bottom:0}

 .bw-koc-cell{display:flex;align-items:center;gap:11px;min-width:190px}
 .bw-avatar{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;font-size:13px;font-weight:700;flex:none;background:#eaf1e6;color:#214e3c;text-transform:uppercase}
 .bw-avatar.is-dual{background:#fef3d6;color:#945d06;border:1px solid #f3d58d}
 .bw-koc-meta{min-width:0}
 .bw-koc-handle{display:inline-flex;align-items:center;gap:4px;font-weight:700;font-size:13.5px;color:#183026;text-decoration:none}
 .bw-koc-handle:hover{color:#1f7a55;text-decoration:underline}
 .bw-koc-sub{font-size:11.5px;color:#7a8880;margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:210px}

 /* Badges */
 .bw-badges{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
 .bw-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600;white-space:nowrap;line-height:1.4}
 .bw-badge-dot{width:6px;height:6px;border-radius:50%;flex:none}
 .bw-badge-forest{background:#e7f5ee;color:#185c40}
 .bw-badge-forest .bw-badge-dot{background:#1f7a55}
 .bw-badge-yoneya{background:#f0edf9;color:#4a3a7a}
 .bw-badge-yoneya .bw-badge-dot{background:#635199}
 .bw-badge-dual{background:#fef5de;color:#8c5605;border:1px solid #f2d58b}
 .bw-badge-ok{background:#e7f6ec;color:#15623d}
 .bw-badge-warn{background:#fff2df;color:#9a4d09}
 .bw-badge-muted{background:#f2f4f0;color:#697870}

 .bw-prod-name{font-weight:600;color:#1f352b}
 .bw-prod-note{font-size:11.5px;color:#7a8880;margin-top:2px;max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

 /* Clip Links */
 .bw-clips{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
 .bw-clip-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:8px;background:#f3f6f1;border:1px solid #e1e8dd;color:#1d3b2e;font-size:12px;font-weight:600;text-decoration:none;transition:all .12s}
 .bw-clip-pill:hover{background:#214e3c;border-color:#214e3c;color:#fff}
 .bw-ads-dot{width:6px;height:6px;border-radius:50%;background:#1f7a55}
 .bw-clip-pill:hover .bw-ads-dot{background:#a7f3d0}

 .bw-detail-link{display:inline-flex;align-items:center;gap:3px;font-size:12.5px;font-weight:600;color:#214e3c;text-decoration:none;padding:5px 10px;border-radius:8px;transition:background .12s}
 .bw-detail-link:hover{background:#eef3ec}

 /* Dual Brand Side-by-side Boxes */
 .bw-brand-box{border-radius:11px;padding:10px 12px;min-width:210px;display:flex;flex-direction:column;gap:6px}
 .bw-brand-box.is-forest{background:#f4faf6;border:1px solid #d9ece0}
 .bw-brand-box.is-yoneya{background:#f7f5fc;border:1px solid #e2dcf3}
 .bw-brand-box-top{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:12px}
 .bw-brand-box-top strong{font-size:13px;color:#183026}
 .bw-brand-box-prod{font-size:11.5px;color:#5f6f66}

 .bw-empty{padding:48px 20px;text-align:center;color:#73837a}
 .bw-empty strong{display:block;font-size:14.5px;color:#20372e;margin-bottom:4px}
 .bw-empty p{font-size:12.5px;margin:0}

 @media(max-width:1100px){.bw-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
 @media(max-width:640px){.bw-grid{grid-template-columns:1fr}.bw-search{min-width:100%}.bw-toolbar{padding:14px}.bw-table th,.bw-table td{padding:12px 14px}}
</style>

<div class="bw-wrap">
 {{-- Loading pill --}}
 <div class="forest-loading" wire:loading.flex wire:target="selectBrand,selectMode,selectClip,month,brand,clip,search">
  <i></i> Đang lọc dữ liệu…
 </div>

 {{-- Hero header --}}
 <header class="bw-hero">
  <div>
   <div class="bw-eyebrow">
    <span class="bw-eyebrow-dot"></span>
    <span>Không gian làm việc 2 Brand · {{ $ownerName }}</span>
   </div>
   <h1>Forest Hair &amp; Yoneya</h1>
   <div class="bw-hero-sub">
    <span>Tách riêng 2 brand, tự nhận diện KOC nhận cả 2</span>
    <span>·</span>
    <span>Tự cập nhật <b>{{ $scheduleTime }}</b> mỗi tối</span>
    @if($lastRun)
     <span>·</span>
     <span>Gần nhất: <b>{{ $lastRun->created_at->timezone(config('sample_sheets.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m H:i') }}</b></span>
    @endif
    <span>·</span>
    <a href="{{ $syncUrl }}">Lịch sử đồng bộ</a>
   </div>
  </div>

  <div class="bw-hero-right">
   <select wire:model.live="month" class="bw-month-select" aria-label="Lọc theo tháng">
    <option value="all">Tất cả các tháng</option>
    @foreach($data['months'] as $m)
     <option value="{{ $m }}">Tháng {{ substr($m, 5, 2) }}/{{ substr($m, 0, 4) }}</option>
    @endforeach
   </select>
  </div>
 </header>

 @if(!$owner)
  <section class="bw-surface">
   <div class="bw-empty">
    <strong>Chưa tìm thấy tài khoản nhân viên {{ $ownerName }}</strong>
    <p>Kiểm tra lại tên tài khoản trong mục Quản trị → Tài khoản.</p>
   </div>
  </section>
 @else
  @php
   $s = $data['summary'];
   $pct = fn (int $done, int $total): int => $total > 0 ? (int) round(($done / $total) * 100) : 0;
   $allPct = $pct($s['all']['done'], $s['all']['bookings']);
   $forestPct = $pct($s['forest']['done'], $s['forest']['bookings']);
   $yoneyaPct = $pct($s['yoneya']['done'], $s['yoneya']['bookings']);
   $dualPct = $pct($s['dual']['both_done'], $s['dual']['kocs']);
  @endphp

  {{-- 4 Tactile Brand KPI Cards --}}
  <section class="bw-grid" aria-label="Tổng quan 2 Brand">
   <button type="button" wire:click="selectBrand('all')" class="bw-card bw-card-all {{ $brand === 'all' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-top">
     <span class="bw-card-brand"><span class="bw-brand-dot bw-dot-all"></span>Tổng 2 Brand</span>
     <span class="bw-card-tag">{{ $allPct }}% có clip</span>
    </div>
    <div class="bw-card-main">
     <span class="bw-card-num">{{ number_format($s['all']['bookings']) }}</span>
     <span class="bw-card-unit">đợt · {{ $s['all']['kocs'] }} KOC</span>
    </div>
    <div class="bw-card-foot">
     <div class="bw-progress"><div class="bw-progress-bar bw-bar-all" style="width:{{ $allPct }}%"></div></div>
     <div class="bw-card-meta"><span><b>{{ $s['all']['clips'] }}</b> clip đã đăng</span><span>{{ $s['all']['pending'] }} chờ clip</span></div>
    </div>
   </button>

   <button type="button" wire:click="selectBrand('forest')" class="bw-card bw-card-forest {{ $brand === 'forest' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-top">
     <span class="bw-card-brand"><span class="bw-brand-dot bw-dot-forest"></span>Forest Hair</span>
     <span class="bw-card-tag">{{ $forestPct }}% có clip</span>
    </div>
    <div class="bw-card-main">
     <span class="bw-card-num">{{ number_format($s['forest']['bookings']) }}</span>
     <span class="bw-card-unit">đợt · {{ $s['forest']['kocs'] }} KOC</span>
    </div>
    <div class="bw-card-foot">
     <div class="bw-progress"><div class="bw-progress-bar bw-bar-forest" style="width:{{ $forestPct }}%"></div></div>
     <div class="bw-card-meta"><span><b>{{ $s['forest']['clips'] }}</b> clip đã đăng</span><span>{{ $s['forest']['pending'] }} chờ clip</span></div>
    </div>
   </button>

   <button type="button" wire:click="selectBrand('yoneya')" class="bw-card bw-card-yoneya {{ $brand === 'yoneya' && $mode === 'list' ? 'is-active' : '' }}">
    <div class="bw-card-top">
     <span class="bw-card-brand"><span class="bw-brand-dot bw-dot-yoneya"></span>Yoneya</span>
     <span class="bw-card-tag">{{ $yoneyaPct }}% có clip</span>
    </div>
    <div class="bw-card-main">
     <span class="bw-card-num">{{ number_format($s['yoneya']['bookings']) }}</span>
     <span class="bw-card-unit">đợt · {{ $s['yoneya']['kocs'] }} KOC</span>
    </div>
    <div class="bw-card-foot">
     <div class="bw-progress"><div class="bw-progress-bar bw-bar-yoneya" style="width:{{ $yoneyaPct }}%"></div></div>
     <div class="bw-card-meta"><span><b>{{ $s['yoneya']['clips'] }}</b> clip đã đăng</span><span>{{ $s['yoneya']['pending'] }} chờ clip</span></div>
    </div>
   </button>

   <button type="button" wire:click="selectBrand('dual')" class="bw-card bw-card-dual {{ $mode === 'dual' || $brand === 'dual' ? 'is-active' : '' }}">
    <div class="bw-card-top">
     <span class="bw-card-brand"><span class="bw-brand-dot bw-dot-dual"></span>KOC nhận 2 Brand</span>
     <span class="bw-card-tag">{{ $dualPct }}% đủ 2 bên</span>
    </div>
    <div class="bw-card-main">
     <span class="bw-card-num">{{ number_format($s['dual']['kocs']) }}</span>
     <span class="bw-card-unit">KOC song song</span>
    </div>
    <div class="bw-card-foot">
     <div class="bw-progress"><div class="bw-progress-bar bw-bar-dual" style="width:{{ $dualPct }}%"></div></div>
     <div class="bw-card-meta"><span><b>{{ $s['dual']['both_done'] }}</b> đủ 2 · <b>{{ $s['dual']['partial'] }}</b> thiếu 1</span><span>{{ $s['dual']['none'] }} chưa đăng</span></div>
    </div>
   </button>
  </section>

  {{-- Main Workspace Surface --}}
  <section class="bw-surface">
   <div class="bw-toolbar">
    <div class="bw-seg" role="tablist">
     <button type="button" wire:click="selectMode('list')" class="bw-seg-btn {{ $mode === 'list' ? 'is-active' : '' }}">
      <span>Danh sách theo Brand</span>
      <span class="bw-seg-count">{{ count($data['rows']) }}</span>
     </button>
     <button type="button" wire:click="selectMode('dual')" class="bw-seg-btn {{ $mode === 'dual' ? 'is-active' : '' }}">
      <span>Đối chiếu KOC nhận 2 Brand</span>
      <span class="bw-seg-count">{{ count($data['dualKocs']) }}</span>
     </button>
    </div>

    <div class="bw-controls">
     <div class="bw-pills" role="group" aria-label="Lọc trạng thái clip">
      <button type="button" wire:click="selectClip('all')" class="bw-pill-btn {{ $clip === 'all' ? 'is-active' : '' }}">Tất cả</button>
      <button type="button" wire:click="selectClip('done')" class="bw-pill-btn {{ $clip === 'done' ? 'is-active' : '' }}">Đã có clip</button>
      <button type="button" wire:click="selectClip('pending')" class="bw-pill-btn {{ $clip === 'pending' ? 'is-active' : '' }}">Chờ clip</button>
     </div>

     <div class="bw-search">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z"/></svg>
      <input type="search" wire:model.live.debounce.250ms="search" placeholder="Tìm @handle, KOC, sản phẩm…" aria-label="Tìm KOC">
     </div>
    </div>
   </div>

   @if($mode === 'dual')
    <div class="bw-section-bar">
     <div>
      <h2>Đối chiếu KOC nhận cả 2 Brand</h2>
      <p>So sánh song song tiến độ trả clip giữa Forest Hair và Yoneya trên cùng một dòng.</p>
     </div>
    </div>

    <div class="bw-table-wrap">
     <table class="bw-table">
      <thead>
       <tr>
        <th>KOC</th>
        <th>Forest Hair</th>
        <th>Yoneya</th>
        <th>Tình trạng chung</th>
       </tr>
      </thead>
      <tbody>
       @forelse($data['dualKocs'] as $koc)
        <tr>
         <td>
          <div class="bw-koc-cell">
           <span class="bw-avatar is-dual">{{ mb_substr($koc['tiktok_id'], 0, 1) }}</span>
           <div class="bw-koc-meta">
            <a class="bw-koc-handle" href="https://www.tiktok.com/{{ '@'.$koc['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$koc['tiktok_id'] }}</a>
            @if($koc['creator_name'] && strtolower($koc['creator_name']) !== strtolower($koc['tiktok_id']))
             <div class="bw-koc-sub">{{ $koc['creator_name'] }}</div>
            @endif
           </div>
          </div>
         </td>
         <td>
          <div class="bw-brand-box is-forest">
           <div class="bw-brand-box-top">
            <strong>{{ $koc['forest']['clips'] }} clip</strong>
            <span class="bw-brand-box-prod">{{ $koc['forest']['bookings'] }} đợt</span>
           </div>
           <div class="bw-brand-box-prod">{{ implode(', ', $koc['forest']['products']) ?: 'Forest Hair' }}</div>
           @if($koc['forest']['videos'] !== [])
            <div class="bw-clips">
             @foreach($koc['forest']['videos'] as $i => $v)
              <a class="bw-clip-pill" href="{{ $v['url'] }}" target="_blank" rel="noopener">
               @if($v['has_ads'])<span class="bw-ads-dot" title="Đã có mã Spark Ads"></span>@endif
               <span>Clip {{ $i + 1 }}</span>
              </a>
             @endforeach
            </div>
           @endif
          </div>
         </td>
         <td>
          <div class="bw-brand-box is-yoneya">
           <div class="bw-brand-box-top">
            <strong>{{ $koc['yoneya']['clips'] }} clip</strong>
            <span class="bw-brand-box-prod">{{ $koc['yoneya']['bookings'] }} đợt</span>
           </div>
           <div class="bw-brand-box-prod">{{ implode(', ', $koc['yoneya']['products']) ?: 'Yoneya' }}</div>
           @if($koc['yoneya']['videos'] !== [])
            <div class="bw-clips">
             @foreach($koc['yoneya']['videos'] as $i => $v)
              <a class="bw-clip-pill" href="{{ $v['url'] }}" target="_blank" rel="noopener">
               @if($v['has_ads'])<span class="bw-ads-dot" title="Đã có mã Spark Ads"></span>@endif
               <span>Clip {{ $i + 1 }}</span>
              </a>
             @endforeach
            </div>
           @endif
          </div>
         </td>
         <td>
          @php($tone = $koc['status']['tone'])
          <span class="bw-badge {{ $tone === 'success' ? 'bw-badge-ok' : ($tone === 'warning' ? 'bw-badge-warn' : 'bw-badge-muted') }}">
           {{ $koc['status']['label'] }}
          </span>
         </td>
        </tr>
       @empty
        <tr>
         <td colspan="4">
          <div class="bw-empty">
           <strong>Không có KOC nhận 2 Brand nào khớp bộ lọc</strong>
           <p>Thử chuyển bộ lọc sang "Tất cả" hoặc xoá từ khoá tìm kiếm.</p>
          </div>
         </td>
        </tr>
       @endforelse
      </tbody>
     </table>
    </div>
   @else
    <div class="bw-section-bar">
     <div>
      <h2>
       @if($brand === 'forest') Forest Hair · Danh sách KOC
       @elseif($brand === 'yoneya') Yoneya · Danh sách KOC
       @elseif($brand === 'dual') KOC nhận cả 2 Brand
       @else Tất cả các đợt (Forest Hair &amp; Yoneya)
       @endif
      </h2>
      <p>Hiển thị {{ count($data['rows']) }} đợt · Chấm xanh trên nút Clip là đã có mã Spark Ads.</p>
     </div>
    </div>

    <div class="bw-table-wrap">
     <table class="bw-table">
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
         <td>
          <div class="bw-koc-cell">
           <span class="bw-avatar {{ $row['is_dual'] ? 'is-dual' : '' }}">{{ mb_substr($row['tiktok_id'], 0, 1) }}</span>
           <div class="bw-koc-meta">
            <a class="bw-koc-handle" href="https://www.tiktok.com/{{ '@'.$row['tiktok_id'] }}" target="_blank" rel="noopener">{{ '@'.$row['tiktok_id'] }}</a>
            <div class="bw-koc-sub">{{ $row['code'] }}</div>
           </div>
          </div>
         </td>
         <td>
          <div class="bw-badges">
           @if($row['brand'] === 'Yoneya')
            <span class="bw-badge bw-badge-yoneya"><span class="bw-badge-dot"></span>Yoneya</span>
           @else
            <span class="bw-badge bw-badge-forest"><span class="bw-badge-dot"></span>Forest Hair</span>
           @endif
           @if($row['is_dual'])
            <span class="bw-badge bw-badge-dual" title="KOC này nhận mẫu ở cả Forest Hair và Yoneya">2 Brand</span>
           @endif
          </div>
         </td>
         <td>
          <div class="bw-prod-name">{{ implode(', ', $row['products']) ?: '—' }}</div>
          @if($row['notes'])
           <div class="bw-prod-note" title="{{ $row['notes'] }}">{{ $row['notes'] }}</div>
          @endif
         </td>
         <td>
          <div style="font-weight:600">{{ $row['month'] }}</div>
          <div class="bw-koc-sub">Duyệt {{ $row['sent_at'] }}</div>
         </td>
         <td>
          @if($row['clips_count'] > 0)
           <div class="bw-clips">
            @foreach($row['videos'] as $i => $v)
             <a class="bw-clip-pill" href="{{ $v['url'] }}" target="_blank" rel="noopener">
              @if($v['has_ads'])<span class="bw-ads-dot" title="Đã có mã Spark Ads"></span>@endif
              <span>Clip {{ $i + 1 }}</span>
             </a>
            @endforeach
           </div>
          @else
           <span class="bw-badge bw-badge-muted">Chờ clip</span>
          @endif
         </td>
         <td style="text-align:right">
          <a class="bw-detail-link" href="{{ $bookingsUrl }}?search={{ urlencode($row['tiktok_id']) }}">Chi tiết ›</a>
         </td>
        </tr>
       @empty
        <tr>
         <td colspan="6">
          <div class="bw-empty">
           <strong>Không có đợt hợp tác nào khớp bộ lọc</strong>
           <p>Thử đổi tháng, chọn "Tất cả" hoặc bấm "Đồng bộ Sheet ngay" ở góc trên phải.</p>
          </div>
         </td>
        </tr>
       @endforelse
      </tbody>
     </table>
    </div>
   @endif
  </section>
 @endif
</div>
</x-filament-panels::page>
