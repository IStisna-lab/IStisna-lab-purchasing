<?php

namespace App\Http\Controllers;

use App\Models\CustomItem;
use Illuminate\Http\Request;

class CustomItemController extends Controller
{
    public function index(Request $request)
    {
        $query = CustomItem::query();

        if ($request->filled('q')) {
            $search = $this->escapeLikeWildcard(trim((string) $request->input('q')));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('last_supplier', 'like', "%{$search}%")
                    ->orWhere('last_spesifikasi', 'like', "%{$search}%");
            });
        }

        $items = $query
            ->orderByDesc('usage_count')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('custom_items.index', compact('items'));
    }

    public function update(Request $request, CustomItem $customItem)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_supplier' => ['nullable', 'string', 'max:500'],
            'last_spesifikasi' => ['nullable', 'string', 'max:500'],
            'last_price' => ['nullable', 'numeric', 'min:0'],
        ], [
            'name.required' => 'Nama barang wajib diisi.',
            'name.max' => 'Nama barang maksimal 255 karakter.',
            'last_price.numeric' => 'Harga harus berupa angka.',
            'last_price.min' => 'Harga tidak boleh negatif.',
        ]);

        $cleanName = trim(preg_replace('/\s+/u', ' ', $validated['name']) ?? $validated['name']);
        $normalized = CustomItem::normalizeName($cleanName);

        if ($normalized === '') {
            return redirect()->route('custom-items.index')
                ->withErrors(['name' => 'Nama barang tidak valid.'])
                ->withInput();
        }

        $duplicate = CustomItem::where('normalized_name', $normalized)
            ->where('id', '!=', $customItem->id)
            ->exists();

        if ($duplicate) {
            return redirect()->route('custom-items.index')
                ->withErrors(['name' => "Barang manual \"{$cleanName}\" sudah ada di daftar."])
                ->withInput();
        }

        $customItem->update([
            'name' => $cleanName,
            'normalized_name' => $normalized,
            'last_supplier' => ($validated['last_supplier'] ?? null) !== null && trim((string) $validated['last_supplier']) !== ''
                ? trim((string) $validated['last_supplier'])
                : null,
            'last_spesifikasi' => ($validated['last_spesifikasi'] ?? null) !== null && trim((string) $validated['last_spesifikasi']) !== ''
                ? trim((string) $validated['last_spesifikasi'])
                : null,
            'last_price' => isset($validated['last_price']) && $validated['last_price'] !== ''
                ? round((float) $validated['last_price'], 2)
                : null,
        ]);

        return redirect()->route('custom-items.index')
            ->with('success', "Barang manual \"{$customItem->name}\" berhasil diperbarui.");
    }

    public function destroy(CustomItem $customItem)
    {
        $name = $customItem->name;
        $customItem->delete();

        return redirect()->route('custom-items.index')
            ->with('success', "Barang manual \"{$name}\" berhasil dihapus.");
    }
}
