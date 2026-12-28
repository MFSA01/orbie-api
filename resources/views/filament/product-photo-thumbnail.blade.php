@props(['photo' => null, 'alt' => ''])

@if ($photo)
    <img src="{{ $photo->url }}" alt="{{ $alt }}" loading="lazy"
        style="width:2.5rem;height:2.5rem;object-fit:cover;border-radius:.375rem;background:#f3f4f6">
@else
    <span class="text-xs text-gray-500">Belum ada foto</span>
@endif
