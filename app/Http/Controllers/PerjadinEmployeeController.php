<?php

namespace App\Http\Controllers;

use App\Models\PerjadinEmployee;
use App\Services\PerjadinEmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PerjadinEmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $data = $request->validate(['keyword' => ['nullable', 'string', 'max:255']]);
        $keyword = trim($data['keyword'] ?? '');
        $employees = PerjadinEmployee::query()
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($query) use ($keyword): void {
                    foreach (['name', 'nip', 'institution', ...PerjadinEmployeeService::BANK_FIELDS] as $field) {
                        $query->orWhere($field, 'like', '%'.$keyword.'%');
                    }
                });
            })->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();

        return response()->view('perjadin-employees.index', ['title' => 'Daftar Rekening Pegawai', 'employees' => $employees, 'keyword' => $keyword])
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(): Response
    {
        return response()->view('perjadin-employees.create', [
            'title' => 'Tambahkan Rekening Pegawai',
            'banks' => PerjadinEmployee::whereNotNull('bank_name')->distinct()->orderBy('bank_name')->pluck('bank_name')->push('BPD MALUKU')->unique()->sort()->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PerjadinEmployeeService $service): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['required', 'string', 'regex:/^\d{18}$/D', 'unique:perjadin_employees,nip'],
            'institution' => ['nullable', 'string', 'max:255'],
            'bank_account_name' => ['required', 'string', 'max:255'],
            'bank_account_number' => ['required', 'string', 'regex:/^\d{6,34}$/D'],
            'bank_name' => ['required', 'string', 'max:100'],
        ], [
            'nip.regex' => 'NIP harus berisi tepat 18 angka.',
            'nip.unique' => 'NIP sudah terdaftar. Cari pegawai tersebut di daftar rekening lalu gunakan Edit.',
            'bank_account_number.regex' => 'Nomor rekening harus berisi 6-34 angka tanpa spasi.',
        ], ['name' => 'nama pegawai', 'nip' => 'NIP', 'institution' => 'nama instansi', 'bank_account_name' => 'nama pemilik rekening', 'bank_account_number' => 'nomor rekening', 'bank_name' => 'nama bank']);
        $employee = $service->createBankAccount($data, $request->user());

        return redirect()->route('perjadin-employees.edit', $employee)->with('status', 'Rekening pegawai berhasil ditambahkan.');
    }

    public function edit(PerjadinEmployee $employee): Response
    {
        return response()->view('perjadin-employees.edit', [
            'title' => 'Edit Rekening Pegawai',
            'employee' => $employee,
            'banks' => PerjadinEmployee::whereNotNull('bank_name')->distinct()->orderBy('bank_name')->pluck('bank_name')->push('BPD MALUKU')->unique()->sort()->values(),
            'changes' => DB::table('perjadin_employee_bank_changes')->where('employee_id', $employee->id)->orderByDesc('id')->limit(5)->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, PerjadinEmployee $employee, PerjadinEmployeeService $service): RedirectResponse
    {
        $data = $request->validate([
            'institution' => ['nullable', 'string', 'max:255'],
            'bank_version' => ['required', 'integer', 'min:0'],
            'bank_account_name' => ['required', 'string', 'max:255'],
            'bank_account_number' => ['required', 'string', 'regex:/^\d{6,34}$/D'],
            'bank_name' => ['required', 'string', 'max:100'],
        ], ['bank_account_number.regex' => 'Nomor rekening harus berisi 6-34 angka tanpa spasi.'], [
            'institution' => 'nama instansi', 'bank_account_name' => 'nama pemilik rekening', 'bank_account_number' => 'nomor rekening', 'bank_name' => 'nama bank', 'bank_version' => 'versi rekening',
        ]);
        $service->updateBankAccount($employee, $data, $request->user());

        return redirect()->route('perjadin-employees.edit', $employee)->with('status', 'Rekening pegawai berhasil disimpan.');
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $keyword = trim($data['q'] ?? '');
        if (mb_strlen($keyword) < 2) {
            return response()->json([])->header('Cache-Control', 'private, no-store');
        }
        $columns = ['id', 'nip', 'name', 'institution'];
        if (in_array($request->user()->role, ['admin', 'bendahara'], true)) {
            $columns = [...$columns, 'bank_account_name', 'bank_account_number', 'bank_name', 'bank_version'];
        }

        return response()->json(PerjadinEmployee::where(fn ($q) => $q->where('name', 'like', '%'.$keyword.'%')->orWhere('nip', 'like', '%'.$keyword.'%'))
            ->orderBy('name')->limit(20)->get($columns))->header('Cache-Control', 'private, no-store');
    }
}
