<?php

namespace App\Http\Controllers;

use App\Models\PerjadinEmployee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerjadinEmployeeController extends Controller
{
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
