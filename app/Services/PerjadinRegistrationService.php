<?php

namespace App\Services;

use App\Models\PerjadinRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PerjadinRegistrationService
{
    public function save(array $data, User $actor, ?PerjadinRegistration $registration = null): PerjadinRegistration
    {
        return DB::transaction(function () use ($data, $actor, $registration) {
            if ($registration) {
                $registration = PerjadinRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
                if ($registration->status === 'handed_over') {
                    throw ValidationException::withMessages(['status' => 'Berkas sudah diserahkan ke bendahara dan tidak dapat diubah.']);
                }
                if ($registration->revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => 'Data sudah diperbarui operator lain. Muat ulang halaman sebelum menyimpan.']);
                }
                $registration->revision++;
            } else {
                $year = now()->year;
                DB::table('perjadin_registration_counters')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
                $counter = DB::table('perjadin_registration_counters')->where('year', $year)->lockForUpdate()->first();
                $sequence = $counter->last_number + 1;
                DB::table('perjadin_registration_counters')->where('year', $year)->update(['last_number' => $sequence]);
                $registration = new PerjadinRegistration([
                    'year' => $year, 'sequence' => $sequence, 'number' => str_pad((string) $sequence, 3, '0', STR_PAD_LEFT).'/'.$year,
                    'created_by' => $actor->id, 'revision' => 1,
                ]);
            }
            unset($data['revision']);
            $receiver = User::whereKey($data['receiver_id'])->where('is_active', true)->first();
            if (! $receiver) throw ValidationException::withMessages(['receiver_id' => 'Pilih penerima dari akun aktif.']);
            $registration->fill($data);
            $registration->receiver_name = $receiver->name;
            $registration->status = in_array('missing', $data['checklist'], true) ? 'returned' : 'ready';
            $registration->save();
            $this->snapshot($registration, $actor, 'inspection');
            return $registration;
        }, 3);
    }

    public function handover(PerjadinRegistration $registration, User $actor): void
    {
        DB::transaction(function () use ($registration, $actor) {
            $registration = PerjadinRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            if ($registration->status !== 'ready') {
                throw ValidationException::withMessages(['status' => 'Hanya berkas lengkap yang belum diserahkan yang dapat diserahkan ke bendahara.']);
            }
            $registration->status = 'handed_over';
            $registration->handed_over_at = now();
            $registration->handed_over_by_name = $actor->name;
            $registration->revision++;
            $registration->save();
            $this->snapshot($registration, $actor, 'handover');
        }, 3);
    }

    private function snapshot(PerjadinRegistration $registration, User $actor, string $event): void
    {
        $registration->revisions()->create([
            'revision' => $registration->revision, 'event' => $event,
            'snapshot' => $registration->fresh()->attributesToArray(), 'actor_id' => $actor->id,
            'actor_name' => $actor->name, 'created_at' => now(),
        ]);
    }
}
