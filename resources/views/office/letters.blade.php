@extends('layouts.app')
@section('title', __('خطابات الشركة'))
@section('actions')<a class="btn" href="{{ route('letters.create') }}">{{ __('خطاب جديد') }}</a>@endsection
@section('content')
<form class="mb-5 flex gap-3 max-w-lg"><label class="sr-only" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الرقم أو الموضوع أو الجهة') }}"><button class="btn-quiet">{{ __('بحث') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الموضوع') }}</th><th>{{ __('موجه إلى') }}</th><th>{{ __('الفرع') }}</th></tr></thead><tbody>
@forelse ($letters as $l)<tr><td><a class="link num whitespace-nowrap" href="{{ route('letters.show', $l) }}"><bdi dir="ltr">{{ $l->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $l->date->format('Y-m-d') }}</bdi></td><td>{{ $l->subject }}</td><td>{{ $l->recipient }}</td><td>{{ $l->branch->name }}</td></tr>
@empty<tr><td colspan="5" class="text-muted">{{ __('لا توجد خطابات بعد.') }}</td></tr>@endforelse
</tbody></table></div>
{{ $letters->links() }}
@endsection
