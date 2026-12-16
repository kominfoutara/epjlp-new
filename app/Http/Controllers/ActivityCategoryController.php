<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\Seksi;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityCategoryController extends Controller
{
    /**
     * Bandingkan seksi setelah normalisasi input ke nilai kanonis database.
     */
    protected function isSameSeksi(?string $a, ?string $b): bool
    {
        if (!$a || !$b) {
            return false;
        }

        return User::isSameSeksi($a, $b);
    }

    protected function resolveSeksiInput(Request $request): void
    {
        if (!$request->filled('seksi_id') && $request->filled('seksi')) {
            $name = $request->input('seksi');
            $id = Seksi::active()->get(['id', 'nama'])
                ->first(fn (Seksi $s) => $this->isSameSeksi($s->nama, $name))?->id;
            $request->merge(['seksi_id' => $id]);
        }
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isKasi = $user->isKasi();
        $isKasudin = $user->isKasudin();

        // Ambil daftar seksi aktif dari tabel master.
        $seksiList = Seksi::active()->orderBy('nama')->get(['id', 'nama']);

        // Tentukan filter seksi awal:
        // Jika Kasi dan belum memilih filter di query, default ke seksinya
        $filterSeksi = $request->input('seksi_id');
        if ($isKasi || $user->isPjlp()) {
            $filterSeksi = $user->seksi_id;
            abort_unless($filterSeksi, 403, 'Seksi pengguna belum ditentukan.');
        } elseif (!$filterSeksi && $request->filled('seksi')) {
            $filterSeksi = $seksiList->first(fn (Seksi $s) => $this->isSameSeksi($s->nama, $request->input('seksi')))?->id;
        }

        $query = ActivityCategory::query();

        if ($filterSeksi && $filterSeksi !== 'all') {
            $query->where('seksi_id', $filterSeksi);
        }

        $categories = $query->with('seksiData')->orderBy('seksi_id')->orderBy('nama')->paginate(50)->withQueryString();

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
            'seksiList' => $seksiList,
            'filters' => [
                'seksi_id' => $filterSeksi,
            ],
            'canManage' => !$user->isPjlp() && !$isKasudin,
            'isKasi' => $isKasi,
            'isScoped' => $isKasi || $user->isPjlp(),
            'userSeksi' => $user->seksi,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp() || $user->isKasudin()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang mengelola kategori aktivitas.');
        }

        $this->resolveSeksiInput($request);
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'seksi_id' => ['required', 'integer', Rule::exists('seksi', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ]);

        if ($user->isKasi() && (int) $validated['seksi_id'] !== $user->seksi_id) {
            abort(403, 'Akses ditolak: Anda hanya dapat menambahkan kategori untuk seksi Anda.');
        }

        ActivityCategory::create($validated);

        return back()->with('success', 'Kategori aktivitas berhasil ditambahkan.');
    }

    public function update(Request $request, ActivityCategory $category): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp() || $user->isKasudin()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang mengelola kategori aktivitas.');
        }

        if ($user->isKasi() && $category->seksi_id !== $user->seksi_id) {
            abort(403, 'Akses ditolak: Anda hanya dapat mengubah kategori untuk seksi Anda.');
        }

        $this->resolveSeksiInput($request);
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'seksi_id' => ['required', 'integer', Rule::exists('seksi', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ]);

        if ($user->isKasi() && (int) $validated['seksi_id'] !== $user->seksi_id) {
            abort(403, 'Akses ditolak: Anda tidak dapat memindahkan kategori ke seksi lain.');
        }

        $category->update($validated);

        return back()->with('success', 'Kategori aktivitas berhasil diperbarui.');
    }

    public function destroy(Request $request, ActivityCategory $category): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp() || $user->isKasudin()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang menghapus kategori aktivitas.');
        }

        if ($user->isKasi() && $category->seksi_id !== $user->seksi_id) {
            abort(403, 'Akses ditolak: Anda hanya dapat menghapus kategori untuk seksi Anda.');
        }

        $category->delete();

        return back()->with('success', 'Kategori aktivitas berhasil dihapus.');
    }
}
