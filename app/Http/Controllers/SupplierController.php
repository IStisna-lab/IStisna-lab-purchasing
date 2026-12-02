<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\OrderItemRejection;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = Supplier::query();

        if ($request->filled('q')) {
            $searchTerm = $this->escapeLikeWildcard($request->q);
            $query->where(function ($sub) use ($searchTerm) {
                $sub->where('nama_supplier', 'like', '%'.$searchTerm.'%')
                    ->orWhere('contact_person', 'like', '%'.$searchTerm.'%')
                    ->orWhere('telepon', 'like', '%'.$searchTerm.'%')
                    ->orWhere('email', 'like', '%'.$searchTerm.'%')
                    ->orWhere('alamat', 'like', '%'.$searchTerm.'%');
            });
        }

        // Sort: terbaru (id desc) | terlama (id asc) | nama A-Z | nama Z-A
        $query->orderBy(match ($request->filter) {
            'terlama' => 'id',
            'nama' => 'nama_supplier',
            'nama_desc' => 'nama_supplier',
            default => 'id',
        }, match ($request->filter) {
            'terlama' => 'asc',
            'nama' => 'asc',
            'nama_desc' => 'desc',
            default => 'desc',
        });

        $allowedPerPage = [5, 10, 25, 50];
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 10;
        }

        $suppliers = $query->paginate($perPage)->appends($request->all());

        return view('supplier.supplier', compact('suppliers'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatedData($request, true);
        Supplier::create($validated);
        Cache::forget(Supplier::DROPDOWN_CACHE_KEY);

        return redirect()->back()->with('success', 'Supplier berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $supplier = Supplier::findOrFail($id);
        $validated = $this->validatedData($request, false);
        $newName = trim($validated['nama_supplier']);

        // Jika nama baru sudah dipakai supplier lain -> gabungkan (merge) ke supplier tsb.
        $existing = Supplier::where('id', '!=', $supplier->id)
            ->whereRaw('LOWER(TRIM(nama_supplier)) = ?', [mb_strtolower($newName)])
            ->first();

        if ($existing) {
            OrderItem::where('supplier_id', $supplier->id)->update(['supplier_id' => $existing->id, 'supplier' => $existing->nama_supplier]);
            OrderItemRejection::where('supplier_id', $supplier->id)->update(['supplier_id' => $existing->id, 'supplier' => $existing->nama_supplier]);
            $supplier->delete();
            Cache::forget(Supplier::DROPDOWN_CACHE_KEY);

            return redirect()->back()->with('success', 'Supplier digabungkan ke data yang sudah ada.');
        }

        if (mb_strtolower($newName) !== mb_strtolower($supplier->nama_supplier)) {
            OrderItem::where('supplier_id', $supplier->id)->update(['supplier' => $newName]);
            OrderItemRejection::where('supplier_id', $supplier->id)->update(['supplier' => $newName]);
        }

        $supplier->update($validated);
        Cache::forget(Supplier::DROPDOWN_CACHE_KEY);

        return redirect()->back()->with('success', 'Supplier berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $supplier = Supplier::findOrFail($id);

        $usedCount = $supplier->orderItems()->count();
        if ($usedCount > 0) {
            $supplier->update(['is_active' => false]);
            Cache::forget(Supplier::DROPDOWN_CACHE_KEY);

            return redirect()->back()->with('error', "Supplier sedang dipakai {$usedCount} item order. Dibuat nonaktif, tidak dihapus permanen.");
        }

        $supplier->delete();
        Cache::forget(Supplier::DROPDOWN_CACHE_KEY);

        return redirect()->back()->with('success', 'Supplier berhasil dihapus.');
    }

    private function validatedData(Request $request, bool $checkUnique): array
    {
        return $request->validate([
            'nama_supplier' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($checkUnique) {
                    if (! $checkUnique) {
                        return;
                    }
                    $exists = Supplier::whereRaw('LOWER(TRIM(nama_supplier)) = ?', [mb_strtolower(trim($value))])->exists();
                    if ($exists) {
                        $fail('Nama supplier sudah terdaftar.');
                    }
                },
            ],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'nama_supplier.required' => 'Nama supplier wajib diisi.',
            'telepon.max' => 'Nomor telepon maksimal 25 karakter.',
            'email.email' => 'Format email tidak valid.',
        ]);
    }
}
