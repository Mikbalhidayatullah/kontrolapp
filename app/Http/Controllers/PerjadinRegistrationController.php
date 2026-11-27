<?php

namespace App\Http\Controllers;

use App\Models\PerjadinRegistration;
use App\Models\User;
use App\Services\PerjadinRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerjadinRegistrationController extends Controller
{
    public function index(Request $request)
    {
        $keyword = trim($request->string('keyword')->toString());
        $status = $request->string('status')->toString();
        $entries = PerjadinRegistration::query()
            ->when(isset(PerjadinRegistration::STATUSES[$status]), fn ($query) => $query->where('status', $status))
            ->when($keyword !== '', fn ($query) => $query->where(function ($query) use ($keyword) {
                foreach (['number', 'description', 'division', 'destination', 'deliverer_name', 'receiver_name'] as $column) {
                    $query->orWhere($column, 'like', '%'.$keyword.'%');
                }
            }))->latest('id')->paginate(20)->withQueryString();
        return view('perjadin-registrations.index', compact('entries', 'keyword', 'status') + ['title' => 'Registrasi SPJ Perjadin']);
    }

    public function create()
    {
        return $this->form();
    }

    public function edit(PerjadinRegistration $registration)
    {
        abort_if($registration->status === 'handed_over', 403, 'Berkas sudah diserahkan ke bendahara.');
        return $this->form($registration);
    }

    private function form(?PerjadinRegistration $registration = null)
    {
        return view('perjadin-registrations.form', [
            'title' => $registration ? 'Pemeriksaan Ulang SPJ' : 'Tambah Registrasi SPJ',
            'registration' => $registration,
            'receivers' => User::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, PerjadinRegistrationService $service)
    {
        $entry = $service->save($this->validated($request), $request->user());
        return to_route('perjadin-registrations.show', $entry)->with('status', 'Pemeriksaan tersimpan. Bukti registrasi siap dicetak.');
    }

    public function update(Request $request, PerjadinRegistration $registration, PerjadinRegistrationService $service)
    {
        $service->save($this->validated($request, true), $request->user(), $registration);
        return to_route('perjadin-registrations.show', $registration)->with('status', 'Pemeriksaan baru tersimpan dengan nomor registrasi yang sama.');
    }

    public function show(PerjadinRegistration $registration)
    {
        $registration->load(['revisions' => fn ($query) => $query->orderByDesc('revision')]);
        return view('perjadin-registrations.show', ['title' => 'Detail Registrasi SPJ', 'registration' => $registration]);
    }

    public function print(PerjadinRegistration $registration, int $revision)
    {
        $record = $registration->revisions()->where('revision', $revision)->firstOrFail();
        return response()->view('perjadin-registrations.print', ['record' => $record, 'data' => $record->snapshot])
            ->header('Cache-Control', 'private, no-store');
    }

    public function handover(Request $request, PerjadinRegistration $registration, PerjadinRegistrationService $service)
    {
        $service->handover($registration, $request->user());
        return to_route('perjadin-registrations.show', $registration)->with('status', 'Penyerahan ke bendahara sudah dicatat.');
    }

    private function validated(Request $request, bool $editing = false): array
    {
        $rules = [
            'description' => ['required', 'string', 'max:1000'], 'division' => ['required', 'string', 'max:150'],
            'destination' => ['required', 'string', 'max:200'], 'deliverer_name' => ['required', 'string', 'max:200'],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'receiver_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'checklist' => ['required', 'array:'.implode(',', array_keys(PerjadinRegistration::PROOFS))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
        foreach (PerjadinRegistration::PROOFS as $key => $label) {
            $rules['checklist.'.$key] = ['required', Rule::in(array_keys(PerjadinRegistration::CHECK_STATES))];
        }
        if ($editing) $rules['revision'] = ['required', 'integer', 'min:1'];
        $validator = validator($request->all(), $rules, [], [
            'description' => 'uraian SPJ', 'division' => 'bidang', 'destination' => 'tujuan',
            'deliverer_name' => 'nama pengantar', 'received_on' => 'tanggal penyerahan', 'receiver_id' => 'penerima',
            ...collect(PerjadinRegistration::PROOFS)->mapWithKeys(fn ($label, $key) => ['checklist.'.$key => $label])->all(),
        ]);
        $validator->after(function ($validator) use ($request) {
            $checklist = $request->input('checklist');
            if (!is_array($checklist)) return;
            $notes = $request->input('notes');
            if (in_array('missing', $checklist, true) && (!is_string($notes) || trim($notes) === '')) {
                $validator->errors()->add('notes', 'Isi catatan kekurangan berkas sebelum mengembalikannya.');
            }
            if (!in_array('present', $checklist, true)) {
                $validator->errors()->add('checklist', 'Minimal satu bukti harus diperiksa dan berstatus Ada.');
            }
        });
        return $validator->validate();
    }
}
