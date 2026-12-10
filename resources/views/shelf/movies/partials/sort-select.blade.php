{{-- Sortierung der Filmliste; die Wahl wird am Konto bzw. bei Gaesten in der Sitzung gemerkt. --}}
{{-- Nach dem Umstellen wieder zur Liste springen: sie entsteht erst per Alpine, der Browser findet den Anker allein nicht. --}}
<form action="{{ route('movies.sort') }}" method="POST" class="min-w-0"
    x-init="if (location.hash === '#filmliste') setTimeout(() => $el.scrollIntoView({ block: 'center' }), 100)">
    @csrf
    <label for="movie-sort" class="sr-only">{{ __('Sort by') }}</label>
    <select id="movie-sort" name="sort" @change="$el.form.submit()" title="{{ __('Sort by') }}"
        class="max-w-full bg-white/5 border border-white/10 text-gray-400 rounded-xl py-2 text-xs focus:outline-none focus:border-rose-500/50 cursor-pointer truncate">
        @foreach(\App\Support\MovieSort::labels() as $key => $label)
            <option value="{{ $key }}" @selected(\App\Support\MovieSort::current() === $key) class="bg-zinc-900 text-white">{{ $label }}</option>
        @endforeach
    </select>
</form>
