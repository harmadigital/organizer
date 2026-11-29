{{-- Photos of one laporan in the LPJ PDF, two per row. $photos: list of data URIs. --}}
@if ($photos !== [])
    <table class="photos">
        @foreach (array_chunk($photos, 2) as $pair)
            <tr>
                @foreach ($pair as $uri)
                    <td><img src="{{ $uri }}" alt=""></td>
                @endforeach
                @if (count($pair) === 1)
                    <td></td>
                @endif
            </tr>
        @endforeach
    </table>
@endif
