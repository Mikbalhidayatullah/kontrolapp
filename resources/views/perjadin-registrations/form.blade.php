<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    @php
        $values = old('checklist', $registration?->checklist ?? []);
        $inputClass = 'mt-2 block w-full rounded-lg border border-slate-300 bg-white px-3 py-3 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-100';
    @endphp
    <form method="POST" action="{{ $registration ? route('perjadin-registrations.update', $registration) : route('perjadin-registrations.store') }}" class="space-y-7">
        @csrf
        @if ($registration)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $registration->revision) }}" />
            <p class="border-b border-slate-200 pb-4 text-lg font-semibold">Registrasi {{ $registration->number }} · Pemeriksaan ke-{{ $registration->revision + 1 }}</p>
        @endif
        <section data-form-heading data-summary-tone="info" class="grid gap-5 md:grid-cols-2">
            <div class="md:col-span-2"><label for="description" class="text-sm font-medium">Uraian SPJ</label><textarea id="description" name="description" rows="2" maxlength="1000" required class="{{ $inputClass }}">{{ old('description', $registration?->description) }}</textarea></div>
            @foreach (['division' => ['Bidang', 150], 'destination' => ['Tujuan perjalanan', 200], 'deliverer_name' => ['Nama pengantar', 200]] as $name => [$label, $max])
                <div><label for="{{ $name }}" class="text-sm font-medium">{{ $label }}</label><input id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $registration?->{$name}) }}" required maxlength="{{ $max }}" class="{{ $inputClass }}" /></div>
            @endforeach
            <div><label for="received_on" class="text-sm font-medium">Tanggal penyerahan / pemeriksaan</label><input type="date" id="received_on" name="received_on" required value="{{ old('received_on', $registration?->received_on?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" class="{{ $inputClass }}" /></div>
            <div><label for="receiver_id" class="text-sm font-medium">Penerima / pemeriksa berkas</label><select id="receiver_id" name="receiver_id" required class="{{ $inputClass }}"><option value="">Pilih penerima</option>@foreach ($receivers as $receiver)<option value="{{ $receiver->id }}" @selected((string) old('receiver_id', $registration?->receiver_id ?? auth()->id()) === (string) $receiver->id)>{{ $receiver->name }}</option>@endforeach</select></div>
            <div><p class="text-sm font-medium">Penginput pemeriksaan</p><p class="mt-2 rounded-lg border border-slate-200 bg-slate-100 px-3 py-3 text-sm">{{ auth()->user()->name }}</p></div>
        </section>
        <section>
            <h2 data-form-heading data-summary-tone="history" class="mb-4 text-lg font-semibold">Pemeriksaan Bukti Asli</h2>
            <div class="divide-y divide-slate-200 border-y border-slate-200">
                @foreach (\App\Models\PerjadinRegistration::PROOFS as $key => $label)
                    <fieldset class="grid gap-3 py-4 md:grid-cols-[220px_1fr]">
                        <legend class="float-left w-full text-sm font-medium md:w-52">{{ $label }}</legend>
                        <div class="flex flex-wrap gap-x-5 gap-y-2">
                            @foreach (\App\Models\PerjadinRegistration::CHECK_STATES as $value => $stateLabel)
                                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm"><input type="radio" name="checklist[{{ $key }}]" value="{{ $value }}" required @checked(($values[$key] ?? '') === $value) class="h-4 w-4 accent-blue-600" />{{ $stateLabel }}</label>
                            @endforeach
                        </div>
                        @error('checklist.'.$key)<p class="text-sm text-rose-700 md:col-span-2">{{ $message }}</p>@enderror
                    </fieldset>
                @endforeach
            </div>
        </section>
        <div><label for="notes" class="text-sm font-medium">Catatan pemeriksaan / rincian kekurangan (wajib jika ada bukti tidak ada)</label><textarea id="notes" name="notes" rows="4" maxlength="5000" class="{{ $inputClass }}">{{ old('notes', $registration?->notes) }}</textarea>@error('notes')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror</div>
        <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 pt-5"><a href="{{ $registration ? route('perjadin-registrations.show', $registration) : route('perjadin-registrations.index') }}" class="rounded-lg border border-slate-300 px-5 py-3 text-sm">Batal</a><button class="rounded-lg bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">Simpan Pemeriksaan</button></div>
    </form>
</x-layout>
