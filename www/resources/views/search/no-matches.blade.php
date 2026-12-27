{{-- What to say when a search matches nothing. $class adds to the paragraph's own. --}}
<p class="{{ $class ?? '!mb-0 !mt-3' }} text-slate-700">Nothing matched {{ $description ?: 'your search' }}. Try fewer words, or search every parliament.</p>
