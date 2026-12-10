<x-filament-panels::page>
<div class="forest-dashboard" wire:poll.30s>
 <div class="forest-toolbar">
  <div class="forest-demo"><span class="forest-dot"></span> {{ now()->format('d/m/Y') }} <span class="forest-muted">· {{ collect($tasks['groups'])->sum('total') }} việc</span></div>
  @if(auth()->user()->role!=='staff')
  <div class="forest-filters"><label>Phụ trách <select aria-label="Lọc nhân viên" wire:model.live="owner"><option value="">Toàn bộ nhân viên</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></label></div>
  @endif
 </div>
 @if($tasks['review'])
 <a class="forest-card forest-task" href="{{ \App\Modules\Booking\Presentation\Filament\Resources\BookingReviewResource::getUrl() }}"><span class="forest-task-icon gray">≡</span><div><b>Dữ liệu từ Sheet cần đối chiếu</b><p>Số đợt và dòng chưa ghép đợt còn tiền, số clip cam kết hoặc video chưa rõ</p></div><strong>{{ number_format($tasks['review'],0,',','.') }}</strong><span>›</span></a>
 @endif
 <div class="forest-task-grid">
  @foreach($tasks['groups'] as $group)
  <section class="forest-card forest-task-group" data-group="{{ $group['key'] }}">
   <div class="forest-card-heading"><div class="forest-task-title"><span class="forest-task-icon {{ $group['tone'] }}">{{ $group['icon'] }}</span><div><h2>{{ $group['title'] }}</h2><p>{{ $group['hint'] }}</p></div></div><span class="forest-number {{ $group['total'] ? 'is-'.$group['tone'] : '' }}">{{ $group['total'] }}</span></div>
   @forelse($group['items'] as $item)
   @php($url = $group['key']==='missing_ads' ? \App\Modules\Content\Presentation\Filament\Resources\VideoResource::getUrl(parameters: ['search'=>$item['code']]) : \App\Modules\Booking\Presentation\Filament\Resources\BookingResource::getUrl(parameters: ['search'=>$item['code']]))
   <a href="{{ $url }}" class="forest-task-row"><div><b>{{ $item['koc'] }}</b>@if(auth()->user()->role!=='staff')<span class="forest-muted"> · {{ $item['owner'] }}</span>@endif<p>{{ $item['detail'] }}</p></div><code>{{ $item['code'] }}</code><span>›</span></a>
   @empty
   <div class="forest-task-empty">Không có việc nào.</div>
   @endforelse
   @if($group['total'] > count($group['items']))<div class="forest-attention-note">Đang hiện {{ count($group['items']) }}/{{ $group['total'] }}. Lọc thêm trong Hợp tác.</div>@endif
  </section>
  @endforeach
 </div>
</div>
</x-filament-panels::page>
