<div class="grid gap-5 sm:grid-cols-2">
    @foreach (['division_name' => 'Bidang / Unit Kerja', 'position_name' => 'Jabatan'] as $field => $label)
        @php($value = old($field, isset($employee) ? $employee->{$field} : ''))
        <div>
            <label for="{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
            <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="255" value="{{ is_scalar($value) ? $value : '' }}" class="{{ $inputClass }}" />
            @error($field)<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
@php($status = old('employee_status', isset($employee) ? $employee->employee_status : ''))
<div>
    <label for="employee_status" class="text-sm font-medium">Status Pegawai</label>
    <select id="employee_status" name="employee_status" class="{{ $inputClass }}">
        <option value="">Belum diisi</option>
        @foreach (\App\Models\PerjadinEmployee::EMPLOYEE_STATUSES as $option)
            <option value="{{ $option }}" @selected($status === $option)>{{ $option }}</option>
        @endforeach
    </select>
    @error('employee_status')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
</div>
