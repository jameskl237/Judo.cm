<div class="space-y-5">
    <a href="{{ route('videos', ['competition' => $event->id]) }}" class="link">← {{ __('Vidéos de la compétition') }}</a>
    <x-page-header :title="$contest->draw->category->label.' · '.$contest->stage()" :subtitle="$event->title.' · '.$video->starts_at->timezone('Africa/Douala')->format(__('d/m/Y à H:i'))" />
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <x-video-player :src="$video->playback_url" :label="__('Vidéo du combat, :white contre :blue', ['white' => $contest->white->person_name, 'blue' => $contest->blue->person_name])" />
        <section class="card" aria-labelledby="fight-title">
            <h2 id="fight-title" class="text-lg font-extrabold">{{ __('Le combat') }}</h2>
            <div class="mt-2"><x-contest-sides :$contest links /></div>
            <p class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                <a href="{{ route('calendar.results', $event) }}#c-{{ $contest->draw->event_category_id }}" class="link">{{ __('Résultats de la catégorie') }}</a></p>
        </section>
    </div>
</div>
