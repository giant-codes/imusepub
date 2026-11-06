@foreach($questions as $question)
    @include('quesvi._card')
    @php($insertion = $adInsertions[$loop->iteration] ?? [])
    @if($adPlacement && $insertion)
        <x-marketplace-ad :placement="$adPlacement" :device="count($insertion) > 1 ? 'both' : array_key_first($insertion)" :rotation="$adOffset + $loop->iteration" />
    @endif
@endforeach
