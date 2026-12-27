@component('layouts.app')
    <h1 class="text-3xl font-extrabold">Bonjour {{ auth()->user()->first_name }}</h1>
    <p class="mt-2 text-muted">Vos rôles : {{ implode(', ', array_map(fn ($role) => $role->label(), auth()->user()->roles())) }}</p>
@endcomponent
