<section class="aq-card overflow-hidden">
    <h2 class="font-semibold p-4">{{ $heading }}</h2>
    <div class="overflow-x-auto">
        <table class="aq-table w-full">
            <thead><tr>@foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>@foreach ($columns as $key=>$label)<td>{{ $row[$key] ?? '—' }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="text-center py-6 text-slate-500">No records match your filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
