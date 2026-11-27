<x-layout>
    <x-slot:title>{{ $title }}</x-slot:title>
    @php($latest = $registration->revisions->first())
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div><h2 class="text-2xl font-semibold">{{ $registration->number }}</h2><p class="mt-2 font-medium {{ $registration->status === 'returned' ? 'text-amber-800' : 'text-emerald-800' }}">{{ \App\Models\PerjadinRegistration::STATUSES[$registration->status] }}</p></div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('perjadin-registrations.index') }}" class="rounded-lg border border-slate-300 px-4 py-3 text-sm">Daftar Registrasi</a>
                @if ($registration->status !== 'handed_over')<a href="{{ route('perjadin-registrations.edit', $registration) }}" class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-700">Pemeriksaan Ulang / Edit</a>@endif
                <a href="{{ route('perjadin-registrations.print', [$registration, $registration->revision]) }}" target="_blank" rel="noopener" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">Cetak Bukti</a>
            </div>
        </div>
        <dl class="grid gap-5 border-y border-slate-200 py-5 sm:grid-cols-2">
            @foreach (['Uraian SPJ' => $registration->description, 'Bidang / Tujuan' => $registration->division.' / '.$registration->destination, 'Pengantar' => $registration->deliverer_name, 'Tanggal pemeriksaan' => $registration->received_on->format('d/m/Y'), 'Penerima' => $registration->receiver_name, 'Penginput pemeriksaan terakhir' => $latest->actor_name] as $label => $value)
                <div class="min-w-0"><dt class="text-sm text-slate-500">{{ $label }}</dt><dd class="mt-1 break-words font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="border-b border-slate-300"><tr><th class="py-3">Bukti asli</th><th class="py-3">Hasil pemeriksaan</th></tr></thead><tbody class="divide-y divide-slate-200">@foreach (\App\Models\PerjadinRegistration::PROOFS as $key => $label)<tr><td class="py-3">{{ $label }}</td><td class="py-3 {{ $registration->checklist[$key] === 'missing' ? 'font-semibold text-amber-800' : '' }}">{{ \App\Models\PerjadinRegistration::CHECK_STATES[$registration->checklist[$key]] }}</td></tr>@endforeach</tbody></table></div>
        <section><h3 class="font-semibold">Catatan pemeriksaan</h3><p class="mt-2 whitespace-pre-line break-words text-sm">{{ $registration->notes ?: '-' }}</p></section>
        @if ($registration->status === 'ready')
            <form method="POST" action="{{ route('perjadin-registrations.handover', $registration) }}" onsubmit="return confirm('Catat bahwa berkas asli sudah diserahkan ke bendahara? Data tidak dapat diedit setelah penyerahan.');">@csrf<button class="rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700">Sudah Diserahkan ke Bendahara</button></form>
        @elseif ($registration->status === 'handed_over')
            <p class="border-l-4 border-emerald-500 pl-4 text-sm">Diserahkan oleh {{ $registration->handed_over_by_name }} pada {{ $registration->handed_over_at->format('d/m/Y H:i') }}.</p>
        @endif
        <section class="border-t border-slate-200 pt-5"><h3 class="text-lg font-semibold">Riwayat Pemeriksaan dan Penyerahan</h3><ol class="mt-4 divide-y divide-slate-200">@foreach ($registration->revisions as $record)<li class="flex flex-wrap items-center justify-between gap-3 py-4"><div><p class="font-medium">#{{ $record->revision }} · {{ \App\Models\PerjadinRegistration::STATUSES[$record->snapshot['status']] }}</p><p class="mt-1 text-sm text-slate-500">{{ $record->created_at->format('d/m/Y H:i') }} · {{ $record->actor_name }}</p><p class="mt-1 whitespace-pre-line break-words text-sm">{{ $record->snapshot['notes'] ?: '-' }}</p></div><a target="_blank" rel="noopener" href="{{ route('perjadin-registrations.print', [$registration, $record->revision]) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Cetak Bukti #{{ $record->revision }}</a></li>@endforeach</ol></section>
    </div>
</x-layout>
