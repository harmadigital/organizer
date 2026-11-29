{{--
    One button for adding photos (and documents where allowed). It opens the chooser
    (Kamera / Galeri / Dokumen, see layouts.mobile); the chosen files are compressed and
    previewed by app.js and sent as files[] with the form.
--}}
@php($documents = $documents ?? false)
<div class="app-picker" data-picker>
    <button type="button" class="app-attach" data-picker-open @if ($documents) data-picker-documents @endif>
        <span class="app-attach-icon"><x-mobile.icon name="camera" /></span>
        <span class="app-attach-text">
            <strong>{{ $label ?? 'Tambah foto' }}</strong>
            <small>{{ $documents ? 'Kamera, galeri, atau dokumen maks. '.intdiv(\App\Rules\UploadSize::DOCUMENT_KILOBYTES, 1024).' MB' : 'Kamera atau galeri' }} · foto dikompres otomatis</small>
        </span>
        <span class="app-attach-plus"><x-mobile.icon name="plus" /></span>
    </button>
    <input type="file" name="files[]" accept="image/*" capture="environment" data-photo-input data-picker-source="camera" hidden />
    <input type="file" name="files[]" accept="image/*" multiple data-photo-input data-picker-source="gallery" hidden />
    @if ($documents)
        <input type="file" name="files[]" accept="{{ $documentAccept ?? '.pdf' }}" multiple data-photo-input data-picker-source="file" hidden />
    @endif
</div>
