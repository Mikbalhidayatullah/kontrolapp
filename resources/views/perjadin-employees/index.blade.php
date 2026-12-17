<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    <div class="space-y-5">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-5 lg:flex-row lg:items-end">
            <p class="text-sm text-slate-500">{{ number_format($employees->total(), 0, ',', '.') }} pegawai</p>
            <a href="{{ route('perjadin-employees.create') }}" class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"><span aria-hidden="true">+</span>Tambahkan Rekening</a>
            <form method="GET" action="{{ route('perjadin-employees.index') }}" class="workspace-filter w-full lg:w-auto">
                <label for="account-status" class="sr-only">Status rekening</label>
                <select id="account-status" name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="active" @selected($accountStatus === 'active')>Aktif</option><option value="archived" @selected($accountStatus === 'archived')>Arsip</option></select>
                <label for="account-keyword" class="sr-only">Cari rekening pegawai</label>
                <input id="account-keyword" name="keyword" type="search" value="{{ $keyword }}" maxlength="255" placeholder="Cari nama, NIP, rekening, bank..." class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm lg:w-80" />
                <button class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Cari</button>
                @if ($keyword !== '')<a href="{{ route('perjadin-employees.index', ['status' => $accountStatus]) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-600">Reset</a>@endif
            </form>
        </div>
        <div class="overflow-x-auto border border-slate-200 bg-white" tabindex="0" role="region" aria-label="Daftar rekening pegawai">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-950 text-left text-slate-100"><tr>
                    @foreach (['Pegawai / NIP', 'Status Pegawai', 'Instansi', 'Bidang / Unit Kerja', 'Jabatan', 'Nama Pemilik Rekening', 'Nomor Rekening', 'Bank', 'Aksi'] as $label)<th scope="col" class="whitespace-nowrap px-4 py-3 font-medium">{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        <tr class="hover:bg-slate-50">
                            <td class="min-w-52 px-4 py-3 align-top"><p class="font-semibold text-slate-900">{{ $employee->name }}</p><p class="mt-1 whitespace-nowrap text-xs text-slate-500">{{ $employee->nip }}</p></td>
                            <td class="whitespace-nowrap px-4 py-3 align-top">{{ $employee->employee_status ?: 'Belum diisi' }}</td>
                            <td class="min-w-40 px-4 py-3 align-top text-slate-600">{{ $employee->institution ?: '-' }}</td>
                            <td class="min-w-48 px-4 py-3 align-top">{{ $employee->division_name ?: '-' }}</td>
                            <td class="min-w-48 px-4 py-3 align-top">{{ $employee->position_name ?: '-' }}</td>
                            <td class="min-w-48 px-4 py-3 align-top">{{ $employee->bank_account_name ?: '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 align-top font-medium">{{ $employee->bank_account_number ?: '-' }}</td>
                            <td class="min-w-36 px-4 py-3 align-top">{{ $employee->bank_name ?: '-' }}</td>
                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap gap-2">
                                    @if ($accountStatus === 'archived')
                                        <form method="POST" action="{{ route('perjadin-employees.restore', $employee->id) }}" onsubmit="return confirm('Pulihkan rekening pegawai ini ke daftar aktif?');">
                                            @csrf
                                            <input type="hidden" name="bank_version" value="{{ $employee->bank_version }}" />
                                            <button type="submit" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100" aria-label="Pulihkan rekening {{ $employee->name }}">Pulihkan</button>
                                        </form>
                                    @else
                                        <a href="{{ route('perjadin-employees.edit', $employee) }}" aria-label="Edit rekening {{ $employee->name }}" class="inline-flex rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm font-semibold text-sky-700 hover:bg-sky-100">Edit</a>
                                        <form method="POST" action="{{ route('perjadin-employees.destroy', $employee) }}" onsubmit="return confirm('Hapus rekening ini dari daftar aktif? Data akan masuk Arsip dan dapat dipulihkan. Rekening yang terhubung ke Perjadin tidak dapat dihapus.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="bank_version" value="{{ $employee->bank_version }}" />
                                            <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100" aria-label="Hapus rekening {{ $employee->name }}">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-5 py-10 text-center text-slate-500">Tidak ada rekening pegawai yang sesuai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $employees->links() }}
    </div>
</x-layout>
