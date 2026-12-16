<?php

namespace App\Http\Requests;

use App\Models\Seksi;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (!$this->filled('seksi_id') && $this->filled('seksi')) {
            $name = User::normalizeSeksi($this->input('seksi'));
            $id = Seksi::active()->get(['id', 'nama'])->first(fn (Seksi $s) => User::isSameSeksi($s->nama, $name))?->id;
            $this->merge(['seksi_id' => $id]);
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
        $userId = $this->route('user') ? $this->route('user')->id : null;

        return [
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'unique:users,username,' . $userId],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $userId],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['required', 'in:Superadmin,Kasudin,Kasi,PJLP'],
            'seksi_id' => ['required', 'integer', Rule::exists('seksi', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'nik' => ['nullable', 'string', 'max:50'],
            'no_wa' => ['nullable', 'string', 'max:50'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'nrk' => ['nullable', 'string', 'max:50'],
            'pin' => ['nullable', 'string', 'max:50'],
            'posisi_pekerjaan' => ['nullable', 'string', 'max:255'],
            'jam_masuk' => ['nullable', 'string'],
            'jam_pulang' => ['nullable', 'string'],
            'status_user' => ['required', 'in:Aktif,Menunggu,Suspend'],
            'jenis_kelamin' => ['nullable', 'string', 'max:45'],
            'status_pernikahan' => ['nullable', 'string', 'max:45'],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:100'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'mulai_bekerja' => ['nullable', 'date'],
            'nama_instansi' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_lengkap.required' => 'Nama lengkap pengguna wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.unique' => 'Username sudah terdaftar pada pengguna lain.',
            'email.required' => 'Email wajib diisi.',
            'email.unique' => 'Email sudah terdaftar pada pengguna lain.',
            'password.min' => 'Password minimal terdiri dari 6 karakter.',
            'role.required' => 'Role pengguna wajib dipilih.',
            'seksi_id.required' => 'Seksi / Penugasan wajib dipilih.',
            'seksi_id.exists' => 'Seksi harus dipilih dari daftar seksi aktif.',
            'status_user.required' => 'Status pengguna wajib dipilih.',
        ];
    }
}
