<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSeksiRequest;
use App\Http\Requests\UpdateSeksiRequest;
use App\Models\ActivityLog;
use App\Models\ActivityCategory;
use App\Models\RegistrationSubmission;
use App\Models\Seksi;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SeksiController extends Controller
{
    /**
     * Tampilkan daftar master seksi.
     */
    public function index(Request $request): Response
    {
        abort_unless($request->user()->isSuperadmin(), 403, 'Akses terbatas untuk Superadmin.');

        $search = $request->input('search');
        $status = $request->input('status');

        $query = Seksi::query()->withCount('users');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('kode', 'like', "%{$search}%")
                  ->orWhere('deskripsi', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $seksiList = $query->orderBy('nama')->paginate(15)->withQueryString();

        return Inertia::render('Seksi/Index', [
            'seksiList' => $seksiList,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    /**
     * Simpan seksi baru.
     */
    public function store(StoreSeksiRequest $request): RedirectResponse
    {
        $seksi = Seksi::create([
            'nama' => $request->nama,
            'kode' => strtoupper(trim($request->kode)),
            'deskripsi' => $request->deskripsi,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $actor = $request->user();
        ActivityLog::record([
            'user_id' => $actor->id,
            'user_name' => $actor->nama_lengkap ?? $actor->name,
            'user_role' => $actor->role,
            'user_seksi' => $actor->seksi,
            'action' => 'TAMBAH_SEKSI',
            'module' => 'Master Seksi',
            'description' => "Menambahkan master seksi baru: {$seksi->nama} ({$seksi->kode})",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => ['seksi_id' => $seksi->id, 'kode' => $seksi->kode],
        ]);

        return back()->with('success', 'Seksi baru berhasil ditambahkan.');
    }

    /**
     * Perbarui data seksi.
     */
    public function update(UpdateSeksiRequest $request, Seksi $seksi): RedirectResponse
    {
        if ($this->isReferenced($seksi) && $request->nama !== $seksi->nama) {
            return back()->withErrors(['nama' => 'Nama seksi masih digunakan. Pindahkan data terkait terlebih dahulu sebelum mengganti nama.']);
        }
        if ($this->isReferenced($seksi) && ! $request->boolean('is_active', true)) {
            return back()->withErrors(['is_active' => 'Seksi masih digunakan dan tidak dapat dinonaktifkan.']);
        }

        $seksi->update([
            'nama' => $request->nama,
            'kode' => strtoupper(trim($request->kode)),
            'deskripsi' => $request->deskripsi,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $actor = $request->user();
        ActivityLog::record([
            'user_id' => $actor->id,
            'user_name' => $actor->nama_lengkap ?? $actor->name,
            'user_role' => $actor->role,
            'user_seksi' => $actor->seksi,
            'action' => 'UPDATE_SEKSI',
            'module' => 'Master Seksi',
            'description' => "Memperbarui master seksi: {$seksi->nama} ({$seksi->kode})",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => ['seksi_id' => $seksi->id],
        ]);

        return back()->with('success', 'Data seksi berhasil diperbarui.');
    }

    /**
     * Toggle status aktif/nonaktif seksi.
     */
    public function toggleStatus(Request $request, Seksi $seksi): RedirectResponse
    {
        abort_unless($request->user()->isSuperadmin(), 403, 'Akses terbatas untuk Superadmin.');
        if ($seksi->is_active && $this->isReferenced($seksi)) {
            return back()->withErrors(['is_active' => 'Seksi masih digunakan dan tidak dapat dinonaktifkan.']);
        }

        $seksi->update([
            'is_active' => !$seksi->is_active,
        ]);

        $statusText = $seksi->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $actor = $request->user();
        ActivityLog::record([
            'user_id' => $actor->id,
            'user_name' => $actor->nama_lengkap ?? $actor->name,
            'user_role' => $actor->role,
            'user_seksi' => $actor->seksi,
            'action' => 'TOGGLE_STATUS_SEKSI',
            'module' => 'Master Seksi',
            'description' => "Mengubah status seksi '{$seksi->nama}' menjadi {$statusText}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => ['seksi_id' => $seksi->id, 'is_active' => $seksi->is_active],
        ]);

        return back()->with('success', "Seksi '{$seksi->nama}' berhasil {$statusText}.");
    }

    /**
     * Hapus aman (soft delete) seksi.
     */
    public function destroy(Request $request, Seksi $seksi): RedirectResponse
    {
        abort_unless($request->user()->isSuperadmin(), 403, 'Akses terbatas untuk Superadmin.');
        if ($this->isReferenced($seksi)) {
            return back()->withErrors(['seksi' => 'Seksi masih digunakan dan tidak dapat dihapus.']);
        }

        $nama = $seksi->nama;
        $id = $seksi->id;
        $seksi->delete();

        $actor = $request->user();
        ActivityLog::record([
            'user_id' => $actor->id,
            'user_name' => $actor->nama_lengkap ?? $actor->name,
            'user_role' => $actor->role,
            'user_seksi' => $actor->seksi,
            'action' => 'HAPUS_SEKSI',
            'module' => 'Master Seksi',
            'description' => "Menghapus seksi: {$nama}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'properties' => ['deleted_seksi_id' => $id],
        ]);

        return back()->with('success', "Seksi '{$nama}' berhasil dihapus (soft delete).");
    }

    private function isReferenced(Seksi $seksi): bool
    {
        return User::where('seksi_id', $seksi->id)->exists()
            || ActivityCategory::where('seksi_id', $seksi->id)->exists()
            || RegistrationSubmission::where('seksi', $seksi->nama)->exists();
    }
}
