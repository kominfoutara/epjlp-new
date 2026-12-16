<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeksiRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('nama') && is_string($this->input('nama'))) {
            $this->merge(['nama' => User::normalizeSeksi($this->input('nama'))]);
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isSuperadmin();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $seksiId = $this->route('seksi') ? $this->route('seksi')->id : null;

        return [
            'nama' => ['required', 'string', 'max:150', Rule::unique('seksi', 'nama')->ignore($seksiId)->whereNull('deleted_at')],
            'kode' => ['required', 'string', 'max:50', 'unique:seksi,kode,' . $seksiId],
            'deskripsi' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama Seksi wajib diisi.',
            'nama.unique' => 'Nama seksi sudah terdaftar.',
            'kode.required' => 'Kode Seksi wajib diisi.',
            'kode.unique' => 'Kode Seksi sudah digunakan oleh seksi lain.',
        ];
    }
}
