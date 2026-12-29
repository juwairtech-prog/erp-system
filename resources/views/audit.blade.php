@extends('layouts.app')
@section('title', 'سجل العمليات')
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4">
    <div><label class="mb-1.5 block font-semibold" for="user_id">المستخدم</label>
        <select class="field" name="user_id" id="user_id"><option value="">الكل</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
    <div><label class="mb-1.5 block font-semibold" for="from">من تاريخ</label><input class="field" type="date" name="from" id="from" value="{{ request('from') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">إلى تاريخ</label><input class="field" type="date" name="to" id="to" value="{{ request('to') }}"></div>
    <button class="btn-quiet">تصفية</button>
</form>
<div class="card overflow-x-auto">@include('partials.logs', ['details' => true])</div>
{{ $logs->links() }}
@endsection
