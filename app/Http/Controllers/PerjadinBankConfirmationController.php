<?php

namespace App\Http\Controllers;

use App\Models\PerjadinEmployee;
use App\Services\PerjadinEmployeeService;
use App\Services\PerjadinBankTransferExcelExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PerjadinBankConfirmationController extends Controller
{
    public function preview(Request $request): View|RedirectResponse
    {
        $data = $request->validate(['payment_group_ids' => ['required', 'array', 'min:1', 'max:500'], 'payment_group_ids.*' => ['integer', Rule::exists('perjadin_payment_groups', 'id')]], ['payment_group_ids.required' => 'Pilih minimal satu surat tugas.']);
        $ids = array_unique(array_map('intval', $data['payment_group_ids']));
        $groups = app(PerjadinPaymentController::class)->exportGroupsForIds($ids);
        $this->checkGroups($groups);
        $token = Str::random(40);
        $snapshots = collect($request->session()->get('payment_bank_confirmations', []))->filter(fn ($v) => ($v['expires'] ?? 0) > now()->timestamp)->take(-4)->all();
        $snapshots[$token] = ['ids' => $ids, 'fingerprint' => $this->fingerprint($groups), 'expires' => now()->addMinutes(30)->timestamp];
        $request->session()->put('payment_bank_confirmations', $snapshots);

        return $this->show($request, $token);
    }

    public function show(Request $request, string $token): View|RedirectResponse
    {
        try {
            $snapshot = $this->snapshot($request, $token);
            $groups = app(PerjadinPaymentController::class)->exportGroupsForIds($snapshot['ids']);
            $this->checkFingerprint($groups, $snapshot);
        } catch (ValidationException $e) {
            return redirect()->route('perjadin-payments.index')->withErrors($e->errors());
        }
        $service = app(PerjadinEmployeeService::class);
        $recipients = $groups->flatMap(fn ($group) => $group['entries'])->map(function ($entry) use ($service) {
            $employee = $entry->employee ?? $service->suggest($entry->executor_name, $entry->employee_nip);

            return ['entry' => $entry, 'employee' => $employee];
        });

        return view('perjadin-payments.confirm', ['title' => 'Konfirmasi Rekening Penerima', 'confirmationToken' => $token, 'recipients' => $recipients, 'grandTotal' => $groups->sum('total'), 'banks' => PerjadinEmployee::whereNotNull('bank_name')->distinct()->orderBy('bank_name')->pluck('bank_name')->merge(['BPD MALUKU', 'BCA', 'BNI', 'BRI', 'BTN', 'Mandiri', 'BSI'])->unique()->sort()->values()]);
    }

    public function download(Request $request, PerjadinBankTransferExcelExporter $exporter): BinaryFileResponse|RedirectResponse
    {
        $token = $request->input('confirmation_token');
        try {
            if (! is_string($token)) {
                throw ValidationException::withMessages(['confirmation_token' => 'Konfirmasi rekening terlebih dahulu sebelum download Excel.']);
            }
            $snapshot = $this->snapshot($request, $token);
            $groups = app(PerjadinPaymentController::class)->exportGroupsForIds($snapshot['ids']);
            $this->checkFingerprint($groups, $snapshot);
            $entries = $groups->flatMap(fn ($g) => $g['entries'])->keyBy('id');
            if ($request->has('recipient_payload')) {
                $payload = $request->input('recipient_payload');
                if (! is_string($payload) || strlen($payload) > 2000000) {
                    throw ValidationException::withMessages(['recipient_payload' => 'Data rekening terlalu besar atau tidak valid.']);
                }
                try {
                    $decoded = json_decode($payload, true, 10, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw ValidationException::withMessages(['recipient_payload' => 'Data rekening tidak valid. Muat ulang konfirmasi.']);
                }
                if (! is_array($decoded)) {
                    throw ValidationException::withMessages(['recipient_payload' => 'Data rekening tidak valid.']);
                }
                $request->merge(['recipients' => $decoded]);
            }
            $recipients = $request->input('recipients');
            if (is_array($recipients)) {
                foreach ($recipients as $key => $recipient) {
                    if (is_array($recipient) && array_key_exists('nip', $recipient)) {
                        $recipients[$key]['nip'] = PerjadinEmployeeService::normalizeNip($recipient['nip']);
                    }
                }
                $request->merge(['recipients' => $recipients]);
            }
            $data = $request->validate([
                'confirmed' => ['accepted'],
                'transfer' => ['sometimes', 'array:heading,clearing_heading,date'],
                'transfer.heading' => ['sometimes', 'required', 'string', 'max:255'],
                'transfer.clearing_heading' => ['sometimes', 'required', 'string', 'max:255'],
                'transfer.date' => ['sometimes', 'required', 'date_format:Y-m-d'],
                'recipients' => ['required', 'array', 'size:'.$entries->count()],
                'recipients.*' => ['required', 'array:employee_id,nip,bank_version,bank_account_name,bank_account_number,bank_name,link_confirmed,bank_deduction,clearing,account_code'],
                'recipients.*.employee_id' => ['nullable', 'integer', Rule::exists('perjadin_employees', 'id')],
                'recipients.*.nip' => ['nullable', 'string', 'regex:/^\d{18}$/D'],
                'recipients.*.bank_version' => ['required', 'integer', 'min:0'],
                'recipients.*.bank_account_name' => ['nullable', 'string', 'max:255'],
                'recipients.*.bank_account_number' => ['nullable', 'string', 'regex:/^\d{6,34}$/D'],
                'recipients.*.bank_name' => ['nullable', 'string', 'max:100'],
                'recipients.*.link_confirmed' => ['sometimes', 'accepted'],
                'recipients.*.bank_deduction' => ['nullable', 'integer', 'min:0'],
                'recipients.*.clearing' => ['sometimes', 'boolean'],
                'recipients.*.account_code' => ['nullable', 'string', 'max:64', 'regex:/^[0-9]+(?:\.[0-9]+)*$/D'],
            ], ['confirmed.accepted' => 'Setujui hasil pemeriksaan rekening sebelum mengunduh.', 'recipients.*.nip.regex' => 'NIP harus tepat 18 angka.', 'recipients.*.bank_account_number.regex' => 'Rekening harus berupa 6-34 angka tanpa spasi.']);
            foreach (array_keys($data['recipients']) as $key) {
                if (! ctype_digit((string) $key) || (string) (int) $key !== (string) $key || (int) $key < 1) {
                    throw ValidationException::withMessages(['recipients' => 'Identitas baris penerima tidak valid.']);
                }
            }
            $postedIds = array_map('intval', array_keys($data['recipients']));
            sort($postedIds);
            $entryIds = $entries->keys()->sort()->values()->all();
            if ($postedIds !== $entryIds) {
                throw ValidationException::withMessages(['recipients' => 'Daftar penerima tidak sesuai konfirmasi. Ulangi dari halaman Bayar.']);
            }
            $perNip = [];
            foreach ($data['recipients'] as $id => $recipient) {
                if ((int) ($recipient['bank_deduction'] ?? 0) > (int) $entries[$id]->grand_total) {
                    throw ValidationException::withMessages(['recipients.'.$id.'.bank_deduction' => 'Potongan bank tidak boleh melebihi bruto penerima.']);
                }
                if (! $this->bankFieldsAreBlank($recipient)) {
                    $missing = [];
                    foreach (['nip' => 'NIP', 'bank_account_name' => 'Nama pemilik rekening', 'bank_account_number' => 'Nomor rekening', 'bank_name' => 'Nama bank'] as $field => $label) {
                        if (blank($recipient[$field] ?? null)) {
                            $missing['recipients.'.$id.'.'.$field] = $label.' wajib diisi jika data rekening dimasukkan.';
                        }
                    }
                    if ($missing !== []) {
                        throw ValidationException::withMessages($missing);
                    }
                }
                if (blank($recipient['nip'] ?? null)) {
                    continue;
                }
                $signature = collect($recipient)->only(['employee_id', 'bank_version', ...PerjadinEmployeeService::BANK_FIELDS])->all();
                if (isset($perNip[$recipient['nip']]) && $perNip[$recipient['nip']] !== $signature) {
                    throw ValidationException::withMessages(['recipients.'.$id.'.nip' => 'Pegawai yang sama memiliki isian rekening berbeda. Samakan seluruh isian penerimanya.']);
                }
                $perNip[$recipient['nip']] = $signature;
            }
            $path = DB::transaction(function () use ($request, $snapshot, $data, $exporter) {
                $groups = app(PerjadinPaymentController::class)->exportGroupsForIds($snapshot['ids'], true);
                $this->checkFingerprint($groups, $snapshot);
                $saved = [];
                $service = app(PerjadinEmployeeService::class);
                $identities = [];
                foreach ($groups->flatMap(fn ($g) => $g['entries']) as $entry) {
                    $recipient = $data['recipients'][$entry->id];
                    $blankBank = $this->bankFieldsAreBlank($recipient);
                    $signature = $blankBank ? ['blank'] : collect($recipient)->only(['nip', ...PerjadinEmployeeService::BANK_FIELDS])->all();
                    foreach ($service->bankIdentityKeys($entry, $recipient) as $key) {
                        if (isset($identities[$key]) && $identities[$key] !== $signature) {
                            throw ValidationException::withMessages(['recipients.'.$entry->id.'.nip' => 'Pegawai yang sama memiliki isian rekening berbeda. Samakan seluruh isian penerimanya.']);
                        }
                        $identities[$key] = $signature;
                    }
                    if ($blankBank && ! $service->canLeaveBankBlank($entry, $recipient)) {
                        throw ValidationException::withMessages(['recipients.'.$entry->id.'.bank_account_name' => 'Rekening pegawai sudah tersimpan. Pilih rekening tersimpan atau lengkapi isian sebelum mengunduh.']);
                    }
                }
                foreach ($groups->flatMap(fn ($g) => $g['entries']) as $entry) {
                    $recipient = $data['recipients'][$entry->id];
                    if ($this->bankFieldsAreBlank($recipient)) {
                        $entry->setRelation('employee', null);

                        continue;
                    }
                    if (isset($saved[$recipient['nip']])) {
                        $recipient['bank_version'] = $saved[$recipient['nip']]->bank_version;
                    }
                    $saved[$recipient['nip']] = $service->saveBank($entry, $recipient, $request->user());
                }

                return $exporter->export($groups, [...($data['transfer'] ?? []), 'recipients' => $data['recipients']]);
            }, 3);
            $request->session()->forget('payment_bank_confirmations.'.$token);

            return response()->download($path, 'pemindahbukuan-perjadin-'.now()->format('Ymd-His').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
        } catch (ValidationException $e) {
            if (is_string($token) && ! isset($e->errors()['confirmation_token'])) {
                return redirect()->route('perjadin-payments.confirm.show', $token)->withErrors($e->errors())->withInput($request->except('recipient_payload'));
            }

            return redirect()->route('perjadin-payments.index')->withErrors($e->errors());
        }
    }

    private function bankFieldsAreBlank(array $recipient): bool
    {
        return collect(PerjadinEmployeeService::BANK_FIELDS)->every(fn ($field) => blank($recipient[$field] ?? null));
    }

    private function snapshot(Request $request, string $token): array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/D', $token)) {
            throw ValidationException::withMessages(['confirmation_token' => 'Konfirmasi tidak valid. Pilih ulang surat tugas.']);
        }
        $snapshot = $request->session()->get('payment_bank_confirmations.'.$token);
        if (! is_array($snapshot) || ! is_int($snapshot['expires'] ?? null) || $snapshot['expires'] <= now()->timestamp || ! is_array($snapshot['ids'] ?? null) || ! is_string($snapshot['fingerprint'] ?? null)) {
            throw ValidationException::withMessages(['confirmation_token' => 'Konfirmasi sudah berakhir. Pilih ulang surat tugas dari halaman Bayar.']);
        }

        return $snapshot;
    }

    private function checkGroups(Collection $groups): void
    {
        if ($groups->isEmpty()) {
            throw ValidationException::withMessages(['payment_group_ids' => 'Data tidak tersedia atau sudah dicetak.']);
        }
        if ($groups->contains(fn ($g) => blank($g['paymentGroup']->purpose))) {
            throw ValidationException::withMessages(['purpose' => 'Lengkapi tujuan/kegiatan setiap surat tugas terlebih dahulu.']);
        }
    }

    private function fingerprint(Collection $groups): string
    {
        return hash('sha256', json_encode($groups->map(fn ($g) => ['group' => $g['paymentGroup']->getAttributes(), 'entries' => $g['entries']->map(fn ($e) => $e->getAttributes())->all()])->all()));
    }

    private function checkFingerprint(Collection $groups, array $snapshot): void
    {
        if (! hash_equals($snapshot['fingerprint'], $this->fingerprint($groups))) {
            throw ValidationException::withMessages(['confirmation_token' => 'Data Perjadin berubah setelah konfirmasi dibuka. Pilih ulang surat tugas dan periksa kembali.']);
        }
    }
}
