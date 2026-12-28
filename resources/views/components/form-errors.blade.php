@props(['name'])
{{-- Tous les messages d'un champ, par exemple un par athlète refusé. --}}
@if ($errors->has($name))
    <ul role="alert" {{ $attributes->class('space-y-1 rounded-xl bg-rose p-4 text-sm font-medium text-rose-ink') }}>
        @foreach ($errors->get($name) as $message) <li>{{ $message }}</li> @endforeach
    </ul>
@endif
