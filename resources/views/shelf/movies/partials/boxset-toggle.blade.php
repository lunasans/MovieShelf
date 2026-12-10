{{-- Alpine-Stand zum Ausklappen eines Box-Sets, als Attribut der Huelle um Kachel und Teile. --}}
x-data="{
    partsOpen: false,
    parts: null,
    hits: {{ json_encode($movie->boxset_hits ?? []) }},
    async toggleParts() {
        this.partsOpen = !this.partsOpen;
        if (!this.partsOpen || this.parts) return;
        try {
            this.parts = (await (await fetch('{{ route('movies.boxset', $movie) }}')).json()).children;
        } catch (e) {
            this.partsOpen = false;
        }
    }
}"
