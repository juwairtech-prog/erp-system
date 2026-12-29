@if (session('ok'))
    <p role="status" class="print:hidden mb-5 rounded-md border border-teal-300 bg-teal-50 px-4 py-3 text-teal-900">{{ session('ok') }}</p>
@endif
@if ($errors->any())
    <div role="alert" class="print:hidden mb-5 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-red-800">
        @foreach (array_unique($errors->all()) as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif
