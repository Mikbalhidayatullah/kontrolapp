<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    @php
        $inputClass = 'mt-2 block w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-3 text-sm text-slate-900 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100';
        $oldScalar = function ($key, $default = '') {
            $value = old($key, $default);
            return is_scalar($value) ? (string) $value : '';
        };
    @endphp
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-5">
            <div><h2 class="text-xl font-semibold text-slate-900">Konfirmasi Rekening Penerima</h2><p class="mt-2 text-sm text-slate-500">{{ $recipients->count() }} penerima &middot; Rp {{ number_format($grandTotal, 0, ',', '.') }}</p></div>
            <a href="{{ route('perjadin-payments.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm">Kembali</a>
        </div>
        <form action="{{ route('perjadin-payments.export.xlsx') }}" method="POST" data-bank-confirmation-form class="space-y-6">
            @csrf
            <input type="hidden" name="confirmation_token" value="{{ $confirmationToken }}" />
            <datalist id="payment-bank-list">@foreach ($banks as $bank)<option value="{{ $bank }}"></option>@endforeach</datalist>
            @foreach ($recipients as $recipient)
                @php
                    $entry = $recipient['entry']; $employee = $recipient['employee']; $prefix = 'recipients.'.$entry->id;
                    $fieldName = 'recipients['.$entry->id.']';
                    $oldId = $oldScalar($prefix.'.employee_id', $employee?->id);
                    if (ctype_digit($oldId) && (int) $oldId !== $employee?->id) $employee = \App\Models\PerjadinEmployee::find((int) $oldId);
                @endphp
                <section class="space-y-4 border-b border-slate-200 pb-6" data-employee-picker data-search-url="{{ route('perjadin-employees.search') }}">
                    <div class="flex flex-wrap justify-between gap-2"><div><h3 class="font-semibold text-slate-900">{{ $entry->executor_name }}</h3><p class="mt-1 text-xs text-slate-500">{{ $entry->skpd_name }} &middot; {{ $entry->assignment_number }}</p></div><p class="font-semibold text-slate-900">Rp {{ number_format($entry->grand_total, 0, ',', '.') }}</p></div>
                    <div class="grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <div class="relative min-w-0">
                            <label for="employee-search-{{ $entry->id }}" class="text-sm font-medium">Pegawai Tersimpan</label>
                            <input id="employee-search-{{ $entry->id }}" type="search" autocomplete="off" data-employee-search aria-controls="employee-results-{{ $entry->id }}" aria-expanded="false" placeholder="Cari nama atau NIP" class="{{ $inputClass }}" />
                            <div id="employee-results-{{ $entry->id }}" data-employee-results hidden class="absolute left-0 right-0 z-10 mt-1 max-h-48 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg"></div>
                            <p data-employee-selected class="mt-1 break-words text-xs text-sky-700">{{ $employee?->name ?? 'Belum terhubung' }}</p>
                        </div>
                        <input type="hidden" name="{{ $fieldName }}[employee_id]" data-employee-field="id" value="{{ $oldId }}" />
                        <input type="hidden" name="{{ $fieldName }}[bank_version]" data-employee-field="bank_version" value="{{ $oldScalar($prefix.'.bank_version', $employee?->bank_version ?? 0) }}" />
                        @foreach (['nip' => 'NIP', 'bank_account_name' => 'Nama Pemilik Rekening', 'bank_account_number' => 'Nomor Rekening', 'bank_name' => 'Nama Bank'] as $field => $label)
                            <div class="min-w-0"><label for="{{ $field }}-{{ $entry->id }}" class="text-sm font-medium">{{ $label }}</label><input id="{{ $field }}-{{ $entry->id }}" name="{{ $fieldName }}[{{ $field }}]" data-employee-field="{{ $field }}" type="text" required value="{{ $oldScalar($prefix.'.'.$field, $employee?->{$field} ?? ($field === 'nip' ? $entry->employee_nip : '')) }}" @if(in_array($field, ['nip', 'bank_account_number'])) inputmode="numeric" pattern="{{ $field === 'nip' ? '[0-9]{18}' : '[0-9]{6,34}' }}" maxlength="{{ $field === 'nip' ? 18 : 34 }}" @else maxlength="{{ $field === 'bank_name' ? 100 : 255 }}" @endif @if($field === 'bank_name') list="payment-bank-list" @endif class="{{ $inputClass }}" />@error($prefix.'.'.$field)<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror</div>
                        @endforeach
                    </div>
                    <label class="flex items-start gap-2 text-sm text-slate-600"><input type="checkbox" name="{{ $fieldName }}[link_confirmed]" value="1" data-employee-consent @checked(in_array($oldScalar($prefix.'.link_confirmed'), ['1', 'yes', 'on'], true)) class="mt-0.5 h-4 w-4 shrink-0" />Saya memastikan identitas pegawai ini sesuai, termasuk jika ejaan nama atau gelarnya berbeda.</label>
                    @error($prefix.'.link_confirmed')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                    @error($prefix.'.bank_version')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                </section>
            @endforeach
            <label class="flex items-start gap-3 text-sm font-medium text-slate-700"><input type="checkbox" name="confirmed" value="1" required class="mt-0.5 h-5 w-5 shrink-0" />Saya sudah memeriksa seluruh nama pemilik rekening, nomor rekening, dan bank penerima.</label>
            @error('confirmed')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm font-semibold text-emerald-700 hover:bg-emerald-100"><span aria-hidden="true">&darr;</span>Simpan dan Download Excel</button>
        </form>
    </div>
</x-layout>
