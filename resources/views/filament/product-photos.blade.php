@props(['photos' => [], 'illustrationOnly' => false])

<div class="grid gap-3">
    @if ($illustrationOnly)
        <p class="text-sm text-gray-500">Ilustrasi (belum ada foto asli)</p>
    @endif

    @if ($photos)
        <div class="flex flex-wrap gap-3">
            @foreach ($photos as $photo)
                <img src="{{ $photo->url }}" alt="" loading="lazy"
                    style="width:10rem;height:10rem;object-fit:cover;border-radius:.5rem;background:#f3f4f6">
            @endforeach
        </div>
    @else
        <p class="text-sm text-gray-500">Belum ada foto</p>
    @endif
</div>
