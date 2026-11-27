<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Bukti Registrasi {{ $data['number'] }} - Pemeriksaan {{ $record->revision }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 12px/1.5 Arial, sans-serif; color: #111; background: #eef2f6; }
        main { max-width: 180mm; margin: 24px auto; padding: 24px; background: white; }
        header { text-align: center; border-bottom: 2px solid #111; padding-bottom: 12px; }
        h1 { font-size: 17px; margin: 16px 0 4px; text-align: center; }
        h2 { font-size: 15px; margin: 0; }
        p { margin: 5px 0; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { border: 1px solid #555; padding: 6px 8px; text-align: left; overflow-wrap: anywhere; }
        th { background: #eee; }
        .notes { white-space: pre-line; border: 1px solid #555; padding: 10px; }
        .signatures { display: flex; justify-content: space-between; gap: 25px; margin-top: 22px; break-inside: avoid; }
        .signatures > div { width: 46%; text-align: center; }
        .signatures strong { display: block; margin-top: 55px; text-decoration: underline; overflow-wrap: anywhere; }
        .toolbar { text-align: center; margin: 15px; }
        button { cursor: pointer; padding: 10px 18px; border: 0; border-radius: 6px; background: #155eef; color: white; font: inherit; }
        @media (max-width: 600px) { main { margin: 0; padding: 16px; } }
        @media print { body { background: white; } main { margin: 0; padding: 0; max-width: none; } .toolbar { display: none; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Cetak Bukti</button></div>
    <main>
        <header><h2>DINAS PENDIDIKAN DAN KEBUDAYAAN</h2><p>PROVINSI MALUKU UTARA · BAGIAN KEUANGAN</p></header>
        <h1>{{ $data['status'] === 'returned' ? 'Bukti Pemeriksaan dan Pengembalian Berkas' : 'Tanda Terima Berkas Asli SPJ' }}</h1>
        <p style="text-align:center"><strong>No. Registrasi {{ $data['number'] }}</strong> · Pemeriksaan #{{ $record->revision }}</p>
        <table><tbody>
            @foreach (['Uraian SPJ' => $data['description'], 'Bidang' => $data['division'], 'Tujuan' => $data['destination'], 'Pengantar' => $data['deliverer_name'], 'Tanggal pemeriksaan' => \Illuminate\Support\Carbon::parse($data['received_on'])->format('d/m/Y'), 'Penerima / pemeriksa' => $data['receiver_name'], 'Penginput' => $record->actor_name, 'Status' => \App\Models\PerjadinRegistration::STATUSES[$data['status']]] as $label => $value)<tr><th style="width:32%">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach
        </tbody></table>
        <table><thead><tr><th>Bukti asli</th><th style="width:32%">Hasil pemeriksaan</th></tr></thead><tbody>@foreach (\App\Models\PerjadinRegistration::PROOFS as $key => $label)<tr><td>{{ $label }}</td><td>{{ \App\Models\PerjadinRegistration::CHECK_STATES[$data['checklist'][$key]] }}</td></tr>@endforeach</tbody></table>
        <p><strong>Catatan pemeriksaan / kekurangan berkas</strong></p><div class="notes">{{ $data['notes'] ?: '-' }}</div>
        @if ($data['status'] === 'returned')<p><strong>Berkas dikembalikan untuk dilengkapi. Bukti ini bukan tanda terima berkas lengkap.</strong></p>@else<p>Bukti asli yang berstatus Ada telah diterima untuk diproses.</p>@endif
        @if ($data['handed_over_at'] ?? null)<p>Diserahkan ke bendahara pada {{ \Illuminate\Support\Carbon::parse($data['handed_over_at'])->format('d/m/Y H:i') }} oleh {{ $data['handed_over_by_name'] }}.</p>@endif
        <div class="signatures"><div>Pengantar berkas<strong>{{ $data['deliverer_name'] }}</strong></div><div>Penerima / pemeriksa<strong>{{ $data['receiver_name'] }}</strong></div></div>
        <p style="margin-top:20px;font-size:10px">Pemeriksaan dicatat pada {{ $record->created_at->format('d/m/Y H:i') }} oleh {{ $record->actor_name }}.</p>
    </main>
</body>
</html>
