{{-- One procedural item, with no speaker. Its body is HTML the loader has already escaped. --}}
<div id="{{ $item->anchor }}" class="border-0 border-y border-solid border-slate-200 py-4 text-sm italic text-slate-600 [&_p]:mb-2 [&_p:last-child]:mb-0">{!! $item->epobject->body !!}</div>
