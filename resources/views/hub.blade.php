@extends('layouts.app')
@section('title', $title)
@section('content')
<div class="grid gap-6 max-w-4xl">
@foreach ($groups as $name => $items)
    <section><h2 class="mb-3">{{ $name }}</h2><ul class="card grid sm:grid-cols-2">
    @foreach ($items as $i)<li><a class="block p-4 hover:bg-canvas rounded-lg" href="{{ route(...(array) $i[0]) }}"><span class="link">{{ $i[1] }}</span><span class="mt-1 block text-sm text-muted">{{ $i[4] }}</span></a></li>@endforeach
    </ul></section>
@endforeach
</div>
@endsection
