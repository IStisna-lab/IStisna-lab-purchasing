<?php

namespace App\Http\Requests;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Form mengirim item sebagai satu hidden input berisi JSON. Decode lebih awal
     * supaya tiap field item bisa divalidasi dengan rule Laravel biasa (bukan
     * dibuang diam-diam seperti sebelumnya).
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items_data');

        if (is_string($items)) {
            $decoded = json_decode($items, true);

            if (is_array($decoded)) {
                $this->merge(['items_data' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        $isCreate = $this->route('id') === null;
        $todayDate = now()->timezone('Asia/Jakarta')->format('Y-m-d');

        return [
            'tanggal_order' => ['nullable', 'date'],
            'project_type' => ['required', 'string', Rule::in([...Order::PROJECT_TYPES, Order::PROJECT_TYPE_OTHER])],
            'project_type_other' => ['nullable', 'string', 'max:255'],
            'project_name' => ['required', 'string', 'max:255'],
            'request_date' => $isCreate
                ? ['required', 'date', 'after_or_equal:'.$todayDate]
                : ['required', 'date'],
            'deliver_date' => ['required', 'date', 'after_or_equal:today', 'after_or_equal:request_date'],
            'deliver_to' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'pic_approved' => ['required', 'exists:ar_employee,id'],
            'items_data' => ['present', 'array'],
            'items_data.*' => ['array'],
            'items_data.*.item_name' => ['required', 'string', 'max:255'],
            // Bisa nama supplier atau tautan (link Tokopedia/Shopee, dsb.).
            'items_data.*.supplier' => ['nullable', 'string', 'max:1000'],
            'items_data.*.spesifikasi' => ['nullable', 'string', 'max:1000'],
            'items_data.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'items_data.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['string', 'max:255'],
            'attachment' => ['nullable', 'array', 'max:10'],
            'attachment.*' => [
                'file',
                'max:10240',
                'mimes:pdf,doc,docx,xls,xlsx,csv,jpg,jpeg,png,gif,webp,zip,rar,7z',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'project_type.required' => 'Jenis project wajib dipilih.',
            'project_type.in' => 'Jenis project tidak valid.',
            'project_type_other.max' => 'Nama jenis project maksimal 255 karakter.',
            'project_name.required' => 'Nama project wajib diisi.',
            'request_date.required' => 'Request date wajib diisi.',
            'request_date.after_or_equal' => 'Request date tidak boleh sebelum hari ini.',
            'deliver_date.required' => 'Deliver date wajib diisi.',
            'deliver_date.after_or_equal' => 'Deliver date tidak boleh sebelum hari ini atau lebih awal dari request date.',
            'deliver_to.required' => 'Deliver to wajib dipilih.',
            'address.required' => 'Address wajib diisi.',
            'pic_approved.required' => 'PIC Approved wajib dipilih.',
            'items_data.present' => 'Tambahkan minimal satu item.',
            'items_data.array' => 'Data item tidak valid.',
            'items_data.*.item_name.required' => 'Nama item wajib diisi.',
            'items_data.*.price.required' => 'Harga item wajib diisi.',
            'items_data.*.price.numeric' => 'Harga item harus berupa angka.',
            'items_data.*.price.min' => 'Harga item tidak boleh negatif.',
            'items_data.*.price.max' => 'Harga item terlalu besar.',
            'items_data.*.qty.required' => 'Qty item wajib diisi.',
            'items_data.*.qty.integer' => 'Qty item harus berupa bilangan bulat.',
            'items_data.*.qty.min' => 'Qty item minimal 1.',
            'items_data.*.qty.max' => 'Qty item terlalu besar.',
            'attachment.*.max' => 'Ukuran setiap lampiran maksimal 10 MB.',
            'attachment.*.mimes' => 'Format lampiran tidak didukung.',
        ];
    }
}
