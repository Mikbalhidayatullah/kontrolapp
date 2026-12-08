@php
    $currentPath = request()->path();
    $description = match (true) {
        request()->routeIs('dashboard') => 'Rekap data periode aktif.',
        request()->routeIs('lembar-kontrol') => 'Daftar transaksi kontrol.',
        request()->routeIs('add-data-kontrol') => 'Form input transaksi kontrol.',
        request()->routeIs('dana-saving.index') => 'Daftar dana saving.',
        request()->routeIs('dana-saving.create') => 'Form input dana saving.',
        request()->routeIs('dana-saving.edit') => 'Edit data dana saving.',
        request()->routeIs('perjadin') => 'Daftar perjalanan dinas.',
        request()->routeIs('add-perjadin') => 'Form input perjadin.',
        request()->routeIs('perjadin.show') => 'Detail data perjadin.',
        request()->routeIs('perjadin.edit') => 'Edit data perjadin.',
        request()->routeIs('perjadin-employees.*') => 'Data rekening penerima perjalanan dinas.',
        request()->routeIs('perjadin-registrations.*') => 'Penerimaan dan pemeriksaan bukti asli SPJ perjalanan dinas.',
        request()->routeIs('lrfk.*') => 'Laporan realisasi fisik dan keuangan.',
        request()->routeIs('users.index') => 'Kelola data user.',
        request()->routeIs('users.create') => 'Tambah user baru.',
        request()->routeIs('users.edit') => 'Edit data user.',
        default => 'Kelola data aplikasi.',
    };
@endphp

<header class="workspace-header">
    <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
        <div class="max-w-3xl">
            <h1 class="text-2xl font-semibold text-slate-900">{{ $slot }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
        </div>
    </div>
</header>
