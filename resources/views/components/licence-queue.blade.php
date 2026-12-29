@props(['licences', 'empty'])
<ul class="divide-y divide-line">
    @forelse ($licences as $licence)
        <li><a href="{{ route('licences', ['licence' => $licence->id]) }}" class="flex items-center gap-3 py-3 hover:opacity-80">
            <x-avatar :initials="($licence->athlete ?? $licence->user)->initials" />
            <span class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1.5"><span class="min-w-0 flex-1 basis-52"><span class="block font-bold">{{ $licence->holder_name }}</span>
                <span class="block text-sm text-muted">{{ __('Licence :lower · :club', ['lower' => Str::lower($licence->function->label()), 'club' => $licence->club->name]) }}</span></span>
            <x-licence-status :status="$licence->currentStatus()" /></span>
        </a></li>
    @empty
        <li class="py-6 text-muted">{{ $empty }}</li>
    @endforelse
</ul>
