<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityCategoryController extends Controller
{
    /**
     * Helper perbandingan kesamaan nama Seksi (dengan atau tanpa prefix 'Seksi').
     */
    protected function isSameSeksi(?string $a, ?string $b): bool
    {
        if (!$a || !$b) {
            return false;
        }

        $cleanA = strtoupper(trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $a)));
        $cleanB = strtoupper(trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $b)));

        return $cleanA === $cleanB || stripos($a, $cleanB) !== false || stripos($b, $cleanA) !== false;
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isKasi = $user->isKasi();
        $isKasudin = $user->isKasudin();

        // Ambil daftar seksi resmi yang memiliki kategori di sistem
        $seksiList = ActivityCategory::whereNotNull('seksi')
            ->where('seksi', '!=', '')
            ->distinct()
            ->orderBy('seksi')
            ->pluck('seksi')
            ->values();

        if ($seksiList->isEmpty()) {
            $seksiList = collect(['Seksi ASTIK', 'Seksi ID', 'Seksi KIP']);
        }

        // Tentukan filter seksi awal:
        // Jika Kasi dan belum memilih filter di query, default ke seksinya
        $filterSeksi = $request->input('seksi');
        if ($filterSeksi === null) {
            if ($isKasi && $user->seksi) {
                $matched = $seksiList->first(fn($s) => $this->isSameSeksi($s, $user->seksi));
                $filterSeksi = $matched ?: $user->seksi;
            } else {
                $filterSeksi = '';
            }
        }

        $query = ActivityCategory::query();

        if ($filterSeksi && $filterSeksi !== 'all') {
            $rawSeksi = trim($filterSeksi);
            $cleanSeksi = trim(preg_replace('/^(seksi|subbagian)\s+/i', '', $rawSeksi));

            $query->where(function ($q) use ($rawSeksi, $cleanSeksi) {
                $q->where('seksi', $rawSeksi)
                  ->orWhere('seksi', $cleanSeksi)
                  ->orWhere('seksi', 'Seksi ' . $cleanSeksi)
                  ->orWhere('seksi', 'Seksi ' . strtoupper($cleanSeksi))
                  ->orWhere('seksi', 'like', '%' . $cleanSeksi . '%');
            });
        }

        $categories = $query->orderBy('seksi')->orderBy('nama')->paginate(50)->withQueryString();

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
            'seksiList' => $seksiList,
            'filters' => [
                'seksi' => $filterSeksi,
            ],
            'canManage' => !$user->isPjlp() && (!$isKasudin || $user->isSuperadmin() || $isKasi),
            'isKasi' => $isKasi,
            'userSeksi' => $user->seksi,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang mengelola kategori aktivitas.');
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'seksi' => 'required|string|max:100',
        ]);

        if ($user->isKasi() && $user->seksi && !$this->isSameSeksi($validated['seksi'], $user->seksi)) {
            abort(403, 'Akses ditolak: Anda hanya dapat menambahkan kategori untuk seksi Anda.');
        }

        ActivityCategory::create($validated);

        return back()->with('success', 'Kategori aktivitas berhasil ditambahkan.');
    }

    public function update(Request $request, ActivityCategory $category): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang mengelola kategori aktivitas.');
        }

        if ($user->isKasi() && $user->seksi && !$this->isSameSeksi($category->seksi, $user->seksi)) {
            abort(403, 'Akses ditolak: Anda hanya dapat mengubah kategori untuk seksi Anda.');
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'seksi' => 'required|string|max:100',
        ]);

        if ($user->isKasi() && $user->seksi && !$this->isSameSeksi($validated['seksi'], $user->seksi)) {
            abort(403, 'Akses ditolak: Anda tidak dapat memindahkan kategori ke seksi lain.');
        }

        $category->update($validated);

        return back()->with('success', 'Kategori aktivitas berhasil diperbarui.');
    }

    public function destroy(Request $request, ActivityCategory $category): RedirectResponse
    {
        $user = $request->user();
        if ($user->isPjlp()) {
            abort(403, 'Akses ditolak: PJLP tidak berwenang menghapus kategori aktivitas.');
        }

        if ($user->isKasi() && $user->seksi && !$this->isSameSeksi($category->seksi, $user->seksi)) {
            abort(403, 'Akses ditolak: Anda hanya dapat menghapus kategori untuk seksi Anda.');
        }

        $category->delete();

        return back()->with('success', 'Kategori aktivitas berhasil dihapus.');
    }
}
