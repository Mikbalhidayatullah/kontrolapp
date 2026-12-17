<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    @php
        $inputClass = 'mt-2 block w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-3 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-100';
        $oldScalar = function ($key) { $value = old($key, ''); return is_scalar($value) ? (string) $value : ''; };
    @endphp
    <form data-form-heading data-summary-tone="info" method="POST" action="{{ route('perjadin-employees.store') }}" class="mx-auto max-w-3xl space-y-5">
        @csrf
        @include('perjadin-employees.profile-fields')
        <div class="grid gap-5 sm:grid-cols-2">
            <div><label for="name" class="text-sm font-medium">Nama Pegawai</label><input id="name" name="name" type="text" required maxlength="255" value="{{ $oldScalar('name') }}" class="{{ $inputClass }}" />@error('name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            <div><label for="nip" class="text-sm font-medium">NIP</label><input id="nip" name="nip" type="text" inputmode="numeric" required maxlength="64" value="{{ $oldScalar('nip') }}" class="{{ $inputClass }}" />@error('nip')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="institution" class="text-sm font-medium">Nama Instansi</label><input id="institution" name="institution" type="text" maxlength="255" value="{{ $oldScalar('institution') }}" class="{{ $inputClass }}" />@error('institution')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
        <div><label for="bank_account_name" class="text-sm font-medium">Nama Pemilik Rekening</label><input id="bank_account_name" name="bank_account_name" type="text" required maxlength="255" value="{{ $oldScalar('bank_account_name') }}" class="{{ $inputClass }}" />@error('bank_account_name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div><label for="bank_account_number" class="text-sm font-medium">Nomor Rekening</label><input id="bank_account_number" name="bank_account_number" type="text" inputmode="numeric" required pattern="[0-9]{6,34}" maxlength="34" value="{{ $oldScalar('bank_account_number') }}" class="{{ $inputClass }}" />@error('bank_account_number')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            <div><label for="bank_name" class="text-sm font-medium">Nama Bank</label><input id="bank_name" name="bank_name" list="employee-bank-list" type="text" required maxlength="100" value="{{ $oldScalar('bank_name') }}" class="{{ $inputClass }}" /><datalist id="employee-bank-list">@foreach ($banks as $bank)<option value="{{ $bank }}"></option>@endforeach</datalist>@error('bank_name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
        </div>
        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 pt-5"><a href="{{ route('perjadin-employees.index') }}" class="rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm">Batal</a><button type="submit" class="rounded-lg bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">Simpan Rekening</button></div>
    </form>
</x-layout>
