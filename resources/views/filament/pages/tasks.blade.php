<x-filament-panels::page>
@php
 $activeGroups = collect($tasks['groups'])->filter(fn ($g) => $g['total'] > 0)->values();
 $totalTasks = $activeGroups->sum('total');
@endphp
<div class="f-page" wire:poll.60s>

 <div class="f-head">
  <div class="f-head-title">
   <span class="f-head-meta">{{ now()->format('d/m/Y') }} · <b>{{ $totalTasks }}</b> việc cần làm</span>
  </div>
  @if(auth()->user()->role !== 'staff')
  <div class="f-controls">
   <select class="f-input" aria-label="Lọc nhân viên" wire:model.live="owner">
    <option value="">Tất cả nhân viên</option>
    @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
   </select>
  </div>
  @endif
 </div>

 @if($tasks['review'])
 <a class="f-strip" href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource::getUrl() }}" style="text-decoration:none">
  <span><b>{{ number_format($tasks['review'], 0, ',', '.') }}</b> dòng Sheet cần đối chiếu</span>
  <span class="f-link">Mở ›</span>
 </a>
 @endif

 <div class="f-task-pills">
  @foreach($tasks['groups'] as $group)
  <a href="{{ $group['total'] ? '#task-'.$group['key'] : '#' }}" class="f-task-pill {{ $group['total'] ? 'is-'.$group['tone'] : '' }}" @if(!$group['total']) style="opacity:.5;pointer-events:none" @endif>
   <span>{{ $group['title'] }}</span>
   <b>{{ $group['total'] }}</b>
  </a>
  @endforeach
 </div>

 @if($activeGroups->isNotEmpty())
 <div class="f-task-grid">
  @foreach($activeGroups as $group)
  <section id="task-{{ $group['key'] }}" class="f-card" data-group="{{ $group['key'] }}">
   <div class="f-card-head">
    <h2>{{ $group['title'] }}</h2>
    <span class="f-task-badge is-{{ $group['tone'] }}">{{ $group['total'] }}</span>
   </div>
   <div>
    @foreach($group['items'] as $item)
    @php($url = in_array($group['key'], ['missing_ads', 'payment_overdue', 'payment_due_soon'], true)
        ? \App\Modules\Content\Presentation\Filament\Resources\VideoResource::getUrl(parameters: ['search' => $item['code']])
        : \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl(parameters: ['search' => $item['code']]))
    <a href="{{ $url }}" class="f-task-row">
     <div class="f-task-row-main">
      <div class="f-task-row-title">{{ $item['koc'] }}@if(auth()->user()->role !== 'staff')<span class="f-muted" style="font-weight:400"> · {{ $item['owner'] }}</span>@endif</div>
      <div class="f-task-row-sub">{{ $item['detail'] }}</div>
     </div>
     <div class="f-task-row-right">
      <code>{{ $item['code'] }}</code>
      <span>›</span>
     </div>
    </a>
    @endforeach
   </div>
   @if($group['total'] > count($group['items']))
   <div class="f-foot-note">Hiện {{ count($group['items']) }}/{{ $group['total'] }}</div>
   @endif
  </section>
  @endforeach
 </div>
 @else
 <div class="f-clear-state">
  <b>Hôm nay đã xong hết</b>
  Không có việc nào cần xử lý.
 </div>
 @endif

</div>
</x-filament-panels::page>
