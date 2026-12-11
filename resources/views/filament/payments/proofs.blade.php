@php
    /** @var \Illuminate\Support\Collection<int, \App\Modules\Payments\Infrastructure\Persistence\Payment> $payments */
@endphp
<div style="display:flex;flex-direction:column;gap:1.25rem">
    @forelse ($payments as $payment)
        <section>
            <p style="margin:0 0 .6rem;font-size:.875rem;color:#374151">
                <strong>{{ \App\Shared\Money::format($payment->amount) }}</strong>
                · chuyển ngày {{ $payment->paid_at->format('d/m/Y') }}
                @if ($payment->reference)
                    · Mã GD: {{ $payment->reference }}
                @endif
            </p>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.75rem">
                @foreach ($payment->proofImages() as $index => $path)
                    @php($url = route('payment-proofs.show', ['payment' => $payment, 'index' => $index]))
                    <figure style="margin:0;border:1px solid #e5e7eb;border-radius:.5rem;overflow:hidden;background:#fff">
                        <a href="{{ $url }}" target="_blank" rel="noopener">
                            <img src="{{ $url }}" alt="Ảnh chuyển khoản {{ $index + 1 }}" loading="lazy" style="display:block;width:100%;height:260px;object-fit:contain;background:#f9fafb">
                        </a>
                        <figcaption style="display:flex;justify-content:space-between;gap:.5rem;padding:.45rem .65rem;font-size:.8rem;border-top:1px solid #e5e7eb">
                            <a href="{{ $url }}" target="_blank" rel="noopener" style="color:#047857;font-weight:500">Mở lớn ↗</a>
                            <a href="{{ $url }}?download=1" style="color:#047857;font-weight:500">Tải về</a>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @empty
        <p style="margin:0;color:#6b7280">Chưa có ảnh chuyển khoản.</p>
    @endforelse
</div>
