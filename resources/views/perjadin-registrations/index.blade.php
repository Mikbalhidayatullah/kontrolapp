<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-xl font-semibold text-slate-900">Registrasi SPJ</h2>
            <a href="{{ route('perjadin-registrations.create') }}" class="rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700">Tambah Registrasi</a>
        </div>
        <form method="GET" class="flex flex-wrap gap-3">
            <input name="keyword" value="{{ $keyword }}" aria-label="Cari registrasi" placeholder="Nomor, bidang, tujuan, pengantar..." class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm" />
            <select name="status" aria-label="Status berkas" class="max-w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm">
                <option value="">Semua status</option>
                @foreach (\App\Models\PerjadinRegistration::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-3 text-sm font-semibold text-white">Cari</button>
            <a href="{{ route('perjadin-registrations.index') }}" class="rounded-lg border border-slate-300 px-4 py-3 text-sm">Reset</a>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="w-full min-w-[950px] text-left text-sm">
                <thead class="bg-slate-950 text-white"><tr>
                    @foreach (['Registrasi', 'Uraian SPJ', 'Pengantar', 'Penerima', 'Status', 'Aksi'] as $label)<th class="px-4 py-3 font-medium">{{ $label }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($entries as $entry)
                        <tr>
                            <td class="px-4 py-4 align-top"><a class="font-semibold text-blue-700" href="{{ route('perjadin-registrations.show', $entry) }}">{{ $entry->number }}</a><p class="mt-1 text-xs text-slate-500">{{ $entry->received_on->format('d/m/Y') }}</p></td>
                            <td class="max-w-sm break-words px-4 py-4 align-top"><p class="font-medium">{{ $entry->description }}</p><p class="mt-1 text-slate-500">{{ $entry->division }} · {{ $entry->destination }}</p></td>
                            <td class="px-4 py-4 align-top">{{ $entry->deliverer_name }}</td>
                            <td class="px-4 py-4 align-top">{{ $entry->receiver_name }}</td>
                            <td class="px-4 py-4 align-top"><span class="inline-block rounded-md px-2 py-1 text-xs font-semibold {{ $entry->status === 'returned' ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800' }}">{{ \App\Models\PerjadinRegistration::STATUSES[$entry->status] }}</span></td>
                            <td class="px-4 py-4 align-top"><div class="flex gap-3"><a class="font-medium text-blue-700" href="{{ route('perjadin-registrations.show', $entry) }}">Detail</a><a class="font-medium text-emerald-700" href="{{ route('perjadin-registrations.print', [$entry, $entry->revision]) }}" target="_blank" rel="noopener">Cetak</a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada registrasi yang sesuai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </div>
</x-layout>
