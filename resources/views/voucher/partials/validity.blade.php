{{-- Fixed Period validity. Renders nothing for Standard Validity vouchers. --}}
@if ($validity)
    <dl class="{{ $class ?? 'mt-3' }} space-y-1 text-xs leading-5 text-slate-600" data-voucher-validity>
        @foreach ($validity->rows() as $label => $value)
            <div class="flex flex-wrap gap-x-3">
                <dt class="font-medium text-slate-700">{{ $label }}:</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@endif
