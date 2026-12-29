@props(['licences', 'empty'])
<ul class="divide-y divide-line">
    @forelse ($licences as $licence)
        <li><a href="{{ route('licences', ['licence' => $licence->id]) }}" class="flex items-center gap-3 py-3 hover:opacity-80">
            <x-avatar :initials="($licence->athlete ?? $licence->user)->initials" />
            <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ $licence->holder_name }}</span>
                <span class="block truncate text-sm text-muted">{{ __('Licence :lower · :club', ['lower' => Str::lower($licence->function->label()), 'club' => $licence->club->name]) }}</span></span>
            <x-licence-status :status="$licence->currentStatus()" />
        </a></li>
    @empty
        <li class="py-6 text-muted">{{ $empty }}</li>
    @endforelse
</ul>
