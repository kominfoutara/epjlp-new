<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_can_update_profile_photo(): void
    {
        $user = User::factory()->create([
            'role' => 'PJLP',
            'nik' => '3172010101900001',
            'foto' => 'default.png',
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->image('my_avatar.jpg', 400, 400)->size(500);

        $response = $this
            ->actingAs($user)
            ->post('/profile/photo', [
                'foto' => $file,
                'fotoLama' => 'default.png',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Profil Berhasil Diedit')
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertNotNull($user->foto);
        $this->assertStringContainsString('3172010101900001_foto', $user->foto);

        // Cleanup test file created in public/upload/foto
        $filePath = public_path('upload/foto/' . $user->foto);
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    public function test_photo_validation_rejects_files_larger_than_2mb(): void
    {
        $user = User::factory()->create();

        $largeFile = \Illuminate\Http\UploadedFile::fake()->image('large.jpg')->size(2500); // 2.5 MB

        $response = $this
            ->actingAs($user)
            ->post('/profile/photo', [
                'foto' => $largeFile,
            ]);

        $response->assertSessionHasErrors('foto');
    }

    public function test_photo_validation_rejects_invalid_file_types(): void
    {
        $user = User::factory()->create();

        $invalidFile = \Illuminate\Http\UploadedFile::fake()->create('document.pdf', 500, 'application/pdf');

        $response = $this
            ->actingAs($user)
            ->post('/profile/photo', [
                'foto' => $invalidFile,
            ]);

        $response->assertSessionHasErrors('foto');
    }

    public function test_legacy_profil_route_redirects_to_profile(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profil');

        $response->assertRedirect('/profile');
    }

    public function test_user_can_update_no_wa_and_email_independently(): void
    {
        $user = User::factory()->create([
            'nik' => '3172010101900001',
            'no_wa' => '081211112222',
            'email' => 'old_user@example.com',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'nik' => '3172010101900099',
                'no_wa' => '081299998888',
                'email' => 'updated_user@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('3172010101900099', $user->nik);
        $this->assertSame('081299998888', $user->no_wa);
        $this->assertSame('updated_user@example.com', $user->email);
    }

    public function test_user_cannot_update_invalid_no_wa_format(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'no_wa' => 'not-a-valid-phone',
                'email' => 'user_valid@example.com',
            ]);

        $response->assertSessionHasErrors('no_wa');
    }

    public function test_user_cannot_take_another_users_email(): void
    {
        $otherUser = User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $user = User::factory()->create([
            'email' => 'current@example.com',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'no_wa' => '08123456789',
                'email' => 'taken@example.com',
            ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_user_cannot_update_nik_with_less_than_16_digits(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'nik' => '31720101019000', // 14 digits
                'email' => 'valid@example.com',
            ]);

        $response->assertSessionHasErrors('nik');
    }

    public function test_user_cannot_update_nik_with_more_than_16_digits(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'nik' => '31720101019000001', // 17 digits
                'email' => 'valid@example.com',
            ]);

        $response->assertSessionHasErrors('nik');
    }

    public function test_user_cannot_update_nik_with_letters(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'nik' => '317201010190000a', // contains letter
                'email' => 'valid@example.com',
            ]);

        $response->assertSessionHasErrors('nik');
    }
}
