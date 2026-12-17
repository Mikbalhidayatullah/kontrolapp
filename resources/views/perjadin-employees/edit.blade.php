<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    @php
        $inputClass = 'mt-2 block w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-3 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-100';
        $oldScalar = function ($key, $default) { $value = old($key, $default); return is_scalar($value) ? (string) $value : ''; };
    @endphp
    <div class="mx-auto max-w-3xl space-y-7">
        <div data-form-heading data-summary-tone="info" class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-5">
            <div><h2 class="break-words text-xl font-semibold">{{ $employee->name }}</h2><p class="mt-2 text-sm text-slate-600">NIP {{ $employee->nip }}</p><p class="mt-1 text-sm text-slate-500">{{ $employee->institution ?: '-' }}</p></div>
            <a href="{{ route('perjadin-employees.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm">Kembali ke Daftar</a>
        </div>
        <form data-form-heading data-summary-tone="finance" method="POST" action="{{ route('perjadin-employees.update', $employee) }}" class="space-y-5">
            @csrf
            @method('PUT')
            @include('perjadin-employees.profile-fields')
            <input type="hidden" name="bank_version" value="{{ $oldScalar('bank_version', $employee->bank_version) }}" />
            @error('bank_version')<div class="text-sm text-amber-700">{{ $message }} <a href="{{ route('perjadin-employees.edit', $employee) }}" class="font-semibold underline">Muat Ulang</a></div>@enderror
            <div class="grid gap-5 sm:grid-cols-2">
                <div><label for="name" class="text-sm font-medium">Nama Pegawai</label><input id="name" name="name" type="text" required maxlength="255" value="{{ $oldScalar('name', $employee->name) }}" class="{{ $inputClass }}" />@error('name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
                <div><label for="nip" class="text-sm font-medium">NIP</label><input id="nip" name="nip" type="text" inputmode="numeric" required maxlength="64" value="{{ $oldScalar('nip', $employee->nip) }}" class="{{ $inputClass }}" />@error('nip')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            </div>
            <div><label for="institution" class="text-sm font-medium">Nama Instansi</label><input id="institution" name="institution" type="text" maxlength="255" value="{{ $oldScalar('institution', $employee->institution) }}" class="{{ $inputClass }}" />@error('institution')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            <div><label for="bank_account_name" class="text-sm font-medium">Nama Pemilik Rekening</label><input id="bank_account_name" name="bank_account_name" required maxlength="255" value="{{ $oldScalar('bank_account_name', $employee->bank_account_name) }}" class="{{ $inputClass }}" />@error('bank_account_name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            <div class="grid gap-5 sm:grid-cols-2">
                <div><label for="bank_account_number" class="text-sm font-medium">Nomor Rekening</label><input id="bank_account_number" name="bank_account_number" type="text" inputmode="numeric" required pattern="[0-9]{6,34}" maxlength="34" value="{{ $oldScalar('bank_account_number', $employee->bank_account_number) }}" class="{{ $inputClass }}" />@error('bank_account_number')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
                <div><label for="bank_name" class="text-sm font-medium">Nama Bank</label><input id="bank_name" name="bank_name" list="employee-bank-list" required maxlength="100" value="{{ $oldScalar('bank_name', $employee->bank_name) }}" class="{{ $inputClass }}" /><datalist id="employee-bank-list">@foreach ($banks as $bank)<option value="{{ $bank }}"></option>@endforeach</datalist>@error('bank_name')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
            </div>
            <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 pt-5"><a href="{{ route('perjadin-employees.index') }}" class="rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm">Batal</a><button type="submit" class="rounded-lg bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">Simpan Rekening</button></div>
        </form>
        @if ($changes->isNotEmpty())
            <section class="border-t border-slate-200 pt-5"><h3 class="text-sm font-semibold">Perubahan Terakhir</h3><ul class="mt-3 divide-y divide-slate-200">@foreach ($changes as $change)<li class="flex flex-wrap justify-between gap-2 py-3 text-sm"><span>{{ $change->actor_name }}</span><time class="text-slate-500">{{ \Illuminate\Support\Carbon::parse($change->created_at)->translatedFormat('d M Y H:i') }}</time></li>@endforeach</ul></section>
        @endif
    </div>
</x-layout>
