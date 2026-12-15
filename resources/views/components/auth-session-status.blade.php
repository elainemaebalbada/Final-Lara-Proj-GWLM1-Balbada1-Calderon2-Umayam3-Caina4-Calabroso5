@props(['status'])

@if ($status)
    <div role="status"
         {{ $attributes->merge([
             'class' => 'rounded-lg border border-emerald-200
                         bg-emerald-50 p-4 text-sm font-medium
                         text-emerald-800'
         ]) }}>

        {{ $status }}
    </div>
@endif
