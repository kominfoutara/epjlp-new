<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'userData' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile photo (matches legacy function in ProfilController.php).
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate([
            'foto' => ['required', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'foto.required' => 'File foto wajib dipilih.',
            'foto.file' => 'Berkas harus berupa file yang valid.',
            'foto.image' => 'File yang diunggah harus berupa gambar.',
            'foto.mimes' => 'Format foto hanya .png / .jpg / .jpeg / .webp.',
            'foto.max' => 'Tidak bisa mengunggah foto, maksimal size 2 MB.',
        ]);

        $user = $request->user();
        $no = $user->role === 'PJLP'
            ? ($user->nik ?: $user->username)
            : ($user->nrk ?: $user->nik ?: $user->username);

        $file = $request->file('foto');
        if ($file && $file->isValid()) {
            $oldPhoto = (string) ($user->foto ?? $request->input('fotoLama'));
            $oldPhoto = basename($oldPhoto);

            $isDefaultPhoto = preg_match('/^default(?:_.+)?\.(png|jpe?g|gif|webp)$/i', $oldPhoto) === 1;
            if (! $isDefaultPhoto && $oldPhoto !== '') {
                $oldPath = public_path('upload/foto/' . $oldPhoto);
                if (File::exists($oldPath) && is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $destination = public_path('upload/foto');
            if (! File::isDirectory($destination)) {
                File::makeDirectory($destination, 0755, true, true);
            }

            $extension = $file->getClientOriginalExtension() ?: 'jpg';
            $cleanNo = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $no);
            $filename = date('s') . '_' . $cleanNo . '_foto.' . $extension;

            $file->move($destination, $filename);

            $user->foto = $filename;
            $user->save();
        }

        return redirect()->route('profile.edit')->with('success', 'Profil Berhasil Diedit');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (array_key_exists('name', $validated) && ($validated['name'] === null || $validated['name'] === '')) {
            unset($validated['name']);
        }

        $request->user()->fill($validated);

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('success', 'Data Profil & Kontak Berhasil Diperbarui');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
