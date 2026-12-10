<?php

namespace App\Http\Requests;

use App\Support\Phone;
use App\Support\SchoolYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'whatsapp' => Phone::normalize($this->input('whatsapp')),
            'parent_name' => trim((string) $this->input('parent_name')),
        ]);
    }

    public function rules(): array
    {
        return [
            'parent_name' => ['required', 'string', 'min:3', 'max:120'],
            'whatsapp' => ['required', 'string', 'max:20'],
            'levels' => ['required', 'array', 'min:1'],
            'levels.*' => ['string', Rule::in(array_keys(config('crm.levels')))],
            'school_year' => ['required', Rule::in(array_keys(SchoolYear::options()))],
            'current_school' => ['nullable', 'string', 'max:150'],
            'interest_open_house' => ['nullable', 'boolean'],
            'interest_kk_fair' => ['nullable', 'boolean'],
            'heard_from' => ['nullable', 'array'],
            'heard_from.*' => ['string', Rule::in(array_keys(config('crm.heard_from_options')))],
            'heard_from_other' => [
                Rule::requiredIf(fn () => in_array('lainnya', (array) $this->input('heard_from', []), true)),
                'nullable', 'string', 'max:150',
            ],
            'consent_whatsapp' => ['accepted'],
            'privacy_accepted' => ['accepted'],
            // Hidden: atribusi kampanye
            'src' => ['nullable', 'string', 'max:50'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            // Honeypot anti-spam: harus kosong
            'website' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! Phone::isValidIndonesianMobile($this->input('whatsapp'))) {
                    $validator->errors()->add('whatsapp', 'Nomor WhatsApp tidak valid. Contoh: 812 3456 7890.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'parent_name' => 'nama orang tua/wali',
            'whatsapp' => 'nomor WhatsApp',
            'levels' => 'jenjang',
            'school_year' => 'tahun ajaran',
            'current_school' => 'asal sekolah',
            'heard_from_other' => 'keterangan lainnya',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'min' => 'Kolom :attribute terlalu pendek.',
            'max' => 'Kolom :attribute terlalu panjang.',
            'levels.required' => 'Silakan pilih minimal satu jenjang.',
            'levels.*.in' => 'Pilihan jenjang tidak valid.',
            'school_year.required' => 'Silakan pilih tahun ajaran.',
            'school_year.in' => 'Pilihan tahun ajaran tidak valid.',
            'heard_from.*.in' => 'Pilihan tidak valid.',
            'heard_from_other.required' => 'Mohon tuliskan dari mana Anda mengetahui SKKKPS.',
            'privacy_accepted.accepted' => 'Mohon setujui Kebijakan Privasi untuk melanjutkan.',
            'consent_whatsapp.accepted' => 'Mohon centang persetujuan agar kami dapat menghubungi Anda melalui WhatsApp.',
            'website.prohibited' => 'Terjadi kesalahan, silakan coba lagi.',
        ];
    }
}
