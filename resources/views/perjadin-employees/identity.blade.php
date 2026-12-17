@php
    $oldEmployeeId = old('employee_id', $employeeEntry?->employee_id);
    $oldEmployeeId = is_scalar($oldEmployeeId) && ctype_digit((string) $oldEmployeeId) ? (string) $oldEmployeeId : '';
    $selectedEmployee = $oldEmployeeId !== '' ? \App\Models\PerjadinEmployee::find($oldEmployeeId) : null;
    $oldEmployeeNip = old('employee_nip', $employeeEntry?->employee_nip);
    $oldEmployeeNip = is_scalar($oldEmployeeNip) ? (string) $oldEmployeeNip : '';
@endphp
<div class="mt-4 min-w-0 space-y-3" data-employee-picker data-executor-target="executor_name" data-status-target="employee_status" data-search-url="{{ route('perjadin-employees.search') }}">
    <div class="relative">
        <label for="employee_search" class="block text-sm font-medium text-slate-700">Pegawai Tersimpan</label>
        <input id="employee_search" type="search" autocomplete="off" data-employee-search aria-controls="employee-search-results" aria-expanded="false" placeholder="Cari nama atau NIP" class="mt-2 block w-full min-w-0 rounded-lg border border-slate-300 px-3 py-3 text-sm" />
        <div id="employee-search-results" data-employee-results hidden class="absolute left-0 right-0 z-10 mt-1 max-h-48 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg"></div>
    </div>
    <p data-employee-selected class="break-words text-xs text-sky-700">{{ $selectedEmployee ? $selectedEmployee->name.' / '.$selectedEmployee->nip : '' }}</p>
    <input type="hidden" name="employee_id" data-employee-field="id" value="{{ $oldEmployeeId }}" />
    <div>
        <label for="employee_nip" class="block text-sm font-medium text-slate-700">NIP Pelaksana</label>
        <input id="employee_nip" name="employee_nip" data-employee-field="nip" type="text" inputmode="numeric" maxlength="64" value="{{ $oldEmployeeNip }}" class="mt-2 block w-full rounded-lg border border-slate-300 px-3 py-3 text-sm" />
        @error('employee_nip')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    </div>
    <label class="flex items-start gap-2 text-xs text-slate-600"><input type="checkbox" name="employee_link_confirmed" value="1" @checked(in_array(old('employee_link_confirmed'), ['1', 1, true, 'yes', 'on'], true)) class="mt-0.5 h-4 w-4 shrink-0" data-employee-consent />Saya memastikan pegawai yang dipilih adalah orang yang sama, meskipun penulisan nama/gelar berbeda.</label>
    @error('employee_link_confirmed')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
    @error('employee_id')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
</div>
