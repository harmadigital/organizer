{{-- Photos of a laporan (acara or seksi) on the Penutupan tab. --}}
@if ($photos !== [])
    <div class="ui-closeout-photos mt-4">
        @foreach ($photos as $photo)
            <div class="ui-closeout-photo" data-report-photo>
                <a href="{{ $photo['url'] }}" target="_blank" rel="noopener"><img src="{{ $photo['url'] }}" alt="{{ $photo['title'] }}" loading="lazy"></a>
                @if ($canRemove)
                    <button type="button" class="btn btn-icon btn-sm btn-light-danger" data-report-photo-delete="{{ $photo['delete_url'] }}" title="Hapus foto" aria-label="Hapus foto {{ $photo['title'] }}"><i class="ki-duotone ki-trash fs-5"><span class="path1"></span><span class="path2"></span><span class="path3"></span><span class="path4"></span><span class="path5"></span></i></button>
                @endif
            </div>
        @endforeach
    </div>
@endif
